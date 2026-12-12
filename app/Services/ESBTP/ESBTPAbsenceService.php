<?php

namespace App\Services\ESBTP;

use App\Domain\BtsTroncCommun\BtsAnnualClassMapResolver;
use App\Enums\JustificationStatus;
use App\Models\ESBTPAttendance;
use App\Support\Attendance\ManualHoursSnapshot;
use Carbon\Carbon;

class ESBTPAbsenceService
{
    public function __construct(
        protected ManualHoursResolver $resolver,
        protected BtsAnnualClassMapResolver $classMapResolver,
    ) {
    }

    /**
     * Calcule les détails des absences pour un étudiant.
     *
     * Si $anneeUniversitaireId et $periode sont fournis, la saisie manuelle par matière
     * (table esbtp_attendance_manual_hours) devient prioritaire sur le calcul session-based
     * pour les matières concernées. La ligne "globale" (matiere_id NULL) est également
     * sommée au total étudiant (mais n'est jamais ventilée par matière, cf.
     * `calculerAbsencesParMatiere`).
     */
    public function calculerDetailAbsences(
        $etudiantId,
        $classeId,
        $dateDebut = null,
        $dateFin = null,
        $anneeUniversitaireId = null,
        $periode = null
    ) {
        if (!$dateDebut) {
            $dateDebut = Carbon::now()->startOfMonth()->format('Y-m-d');
        }
        if (!$dateFin) {
            $dateFin = Carbon::now()->format('Y-m-d');
        }

        // Annuel : agréger les deux semestres (chacun avec sa règle d'écrasement),
        // en ne comptant les séances réelles qu'UNE seule fois sur l'année.
        if ($anneeUniversitaireId && $periode !== null
            && $this->normalizePeriode((string) $periode) === 'annuel') {
            return $this->aggregateAnnualAbsences(
                (int) $etudiantId,
                (int) $classeId,
                (int) $anneeUniversitaireId,
                $dateDebut,
                $dateFin
            );
        }

        $snapshot = $this->snapshot($etudiantId, $classeId, $anneeUniversitaireId, $periode);

        // PRIORITÉ 1 — Saisie GLOBALE par semestre : c'est le total autoritaire du
        // semestre. Elle ÉCRASE les séances réelles ET la saisie manuelle par matière
        // (on n'additionne pas — sinon le chiffre n'aurait aucun sens : le global EST
        // le total des heures d'absence du semestre).
        if ($snapshot->global !== null) {
            return $this->buildGlobalResult($snapshot);
        }

        // PRIORITÉ 2 — Saisie manuelle PAR MATIÈRE : elle ÉCRASE les séances réelles de
        // sa matière. Les autres matières restent comptées via les séances réelles.
        $sommes = $this->sumSessions((int) $etudiantId, [(int) $classeId], $dateDebut, $dateFin,
            $snapshot->matiereIdsWithManual(), (int) $anneeUniversitaireId, $periode === null ? null : $this->normalizePeriode((string) $periode));

        return $this->buildSessionsWithPerMatiere((int) $etudiantId, (int) $classeId, $dateDebut, $dateFin, $snapshot, $sommes);
    }

    /**
     * Même calcul que le chemin unitaire, pour des étudiants de la même classe
     * et d'un même semestre. Lots bornés pour éviter de charger une année de
     * présences de toute une promotion en mémoire sur un hébergement mutualisé.
     *
     * @return array<int, array>
     */
    public function calculerTotauxAbsencesPourCohorte(array $etudiantIds, int $classeId, $dateDebut, $dateFin, int $anneeId, string $periode): array
    {
        if (! in_array($periode, ['semestre1', 'semestre2'], true)) {
            throw new \InvalidArgumentException('Le calcul groupé attend un semestre canonique.');
        }
        $dateDebut = $dateDebut ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $dateFin = $dateFin ?: Carbon::now()->format('Y-m-d');
        $resultats = [];

        foreach (array_chunk(array_values(array_unique(array_map('intval', $etudiantIds))), 50) as $ids) {
            $snapshots = $this->resolver->snapshotsPourCohorte($ids, $classeId, $anneeId, $periode);
            $sansGlobal = array_values(array_filter($ids, fn ($id) => $snapshots[$id]->global === null));
            $sessions = collect();
            if ($sansGlobal !== []) {
                $sessions = $this->requeteSessionsCohorte($sansGlobal, $classeId, $dateDebut, $dateFin)
                    ->get()
                    ->groupBy('etudiant_id');
            }

            foreach ($ids as $id) {
                $snapshot = $snapshots[$id];
                if ($snapshot->global !== null) {
                    $resultats[$id] = $this->totaux($this->buildGlobalResult($snapshot));
                    continue;
                }
                $exclusions = array_map('intval', $snapshot->matiereIdsWithManual());
                [$lignes] = $this->selectionSemestre($this->appelsRetenus($sessions->get($id, collect())), $classeId, $anneeId, $periode);
                $lignes = $lignes->filter(fn ($ligne) =>
                    $ligne->matiere_id === null || ! in_array((int) $ligne->matiere_id, $exclusions, true));
                $resultats[$id] = $this->totaux($this->buildSessionsWithPerMatiere(
                    $id, $classeId, $dateDebut, $dateFin, $snapshot, $this->sumSessionRows($lignes)
                ));
            }
        }

        return $resultats;
    }

    /**
     * Totaux annuels, avec le même calcul que calculerDetailAbsences.
     * Les couples de classes S1/S2 peuvent différer après orientation : ne
     * jamais appliquer les exclusions d'un étudiant à un autre.
     *
     * @return array<int, array>
     */
    public function calculerTotauxAnnuelsPourCohorte(array $etudiantIds, int $classeId, $dateDebut, $dateFin, int $anneeId): array
    {
        $dateDebut = $dateDebut ?: Carbon::now()->startOfMonth()->format('Y-m-d');
        $dateFin = $dateFin ?: Carbon::now()->format('Y-m-d');
        $resultats = [];

        foreach (array_chunk(array_values(array_unique(array_map('intval', $etudiantIds))), 50) as $ids) {
            $this->classMapResolver->prechargerPourCohorte($ids, $classeId, $anneeId);
            $groupes = [];
            foreach ($ids as $id) {
                $map = $this->classMapResolver->resolve($id, $classeId, $anneeId);
                $s1 = (int) ($map['semestre1_classe_id'] ?? $classeId);
                $s2 = (int) ($map['semestre2_classe_id'] ?? $classeId);
                $groupes[$s1][$s2][] = $id;
            }

            foreach ($groupes as $classeS1 => $groupesS2) {
                foreach ($groupesS2 as $classeS2 => $eleves) {
                    $s1 = $this->resolver->snapshotsPourCohorte($eleves, $classeS1, $anneeId, 'semestre1');
                    $s2 = $this->resolver->snapshotsPourCohorte($eleves, $classeS2, $anneeId, 'semestre2');
                    $sansGlobal = array_values(array_filter($eleves, fn ($id) => $s1[$id]->global === null || $s2[$id]->global === null));
                    $sessions = collect();
                    if ($sansGlobal !== []) {
                        $classes = array_values(array_unique(array_filter([$classeS1, $classeS2], fn ($id) => $id > 0)));
                        $sessions = $this->requeteSessionsCohorte($sansGlobal, 0, $dateDebut, $dateFin)
                            ->when($classes !== [], fn ($q) => $q->whereIn('esbtp_attendances.classe_id', $classes))
                            ->get()->groupBy('etudiant_id');
                    }

                    foreach ($eleves as $id) {
                        $resultats[$id] = $this->totaux($this->resultatAnnuelVentile(
                            $id, (int) $classeS1, (int) $classeS2, $anneeId, $dateDebut, $dateFin,
                            $s1[$id], $s2[$id], $this->appelsRetenus($sessions->get($id, collect()))
                        ));
                    }
                }
            }
        }

        return $resultats;
    }

    /**
     * Lecture fraîche bornée pour l'audit, avec les mêmes priorités et le
     * même calcul que le bulletin. Aucun cache ni repli sur les dates du jour.
     * Le rattachement au semestre vient de la séance et de son emploi du temps.
     */
    public function totauxPourAudit(int $etudiantId, int $classeId, int $anneeId, string $periode, $debut, $fin): array
    {
        if (\Illuminate\Support\Facades\DB::transactionLevel() === 0) {
            throw new \LogicException('Une transaction du consommateur est obligatoire.');
        }
        if (! in_array($periode, ['semestre1', 'semestre2'], true) || ! $debut || ! $fin || $debut > $fin) {
            throw new \InvalidArgumentException('fenetre_absences_invalide');
        }
        $rows = $this->resolver->requeteCohorte([$etudiantId], $classeId, $anneeId, $periode)
            ->without('matiere')->orderBy('id')->limit(501)->lockForUpdate()->get();
        if ($rows->count() > 500) {
            throw new \InvalidArgumentException('volume_heures_manuelles_excessif');
        }
        $vues = [];
        foreach ($rows as $row) {
            $cle = $row->matiere_id === null ? 'global' : 'matiere:'.$row->matiere_id;
            if (isset($vues[$cle]) || $row->periode !== $periode) {
                throw new \InvalidArgumentException('heures_manuelles_ambigues');
            }
            $vues[$cle] = true;
            foreach (['heures_absence_justifiees', 'heures_absence_non_justifiees'] as $colonne) {
                $v = $row->getRawOriginal($colonne);
                if (! is_numeric($v) || ! is_finite((float) $v) || (float) $v < 0) {
                    throw new \InvalidArgumentException('heures_manuelles_invalides');
                }
            }
            // Le détail nominatif est écarté du rapport ; pas de N+1 pour
            // le nom des matières dans le calcul des totaux.
            $row->setRelation('matiere', null);
        }
        $snapshot = new ManualHoursSnapshot($rows->whereNotNull('matiere_id')->keyBy('matiere_id'), $rows->firstWhere('matiere_id', null));
        if ($snapshot->global !== null) {
            return $this->totaux($this->buildGlobalResult($snapshot)) + ['heures_seances' => 0.0, 'ventilation_semestre' => false];
        }

        $exclusions = $snapshot->matiereIdsWithManual();
        $sessions = $this->requeteSessionsCohorte([$etudiantId], $classeId, $debut, $fin)
            ->orderBy('esbtp_attendances.id')->limit(5001)->lockForUpdate()->get();
        if ($sessions->count() > 5000) {
            throw new \InvalidArgumentException('volume_seances_excessif');
        }
        // Contrôler les coordonnées avant de retenir un appel. Une séance
        // dont les appels portent des matières différentes reste ambiguë.
        $coordonnees = [];
        foreach ($sessions as $session) {
            if ((int) $session->annee_universitaire_id !== $anneeId) {
                throw new \InvalidArgumentException('annee_seance_divergente');
            }
            if ($session->seance_cours_id !== null) {
                $id = (int) $session->seance_cours_id;
                $matiere = (string) $session->matiere_id;
                if (isset($coordonnees[$id]) && $coordonnees[$id] !== $matiere) {
                    throw new \InvalidArgumentException('coordonnees_appels_divergentes');
                }
                $coordonnees[$id] = $matiere;
            }
        }
        [$sessions, $ventilee] = $this->selectionSemestre($this->appelsRetenus($sessions), $classeId, $anneeId, $periode);
        $sessions = $sessions->filter(fn ($session) =>
            $session->matiere_id === null || ! in_array((int) $session->matiere_id, $exclusions, true));
        foreach ($sessions as $session) {
            $absence = $this->isApprovedOrExcused($session) || $session->statut === 'absent';
            if ($absence && (! $session->heure_debut || ! $session->heure_fin)) {
                throw new \InvalidArgumentException('horaire_absence_incomplet');
            }
            if ($absence && $session->heure_fin <= $session->heure_debut) {
                throw new \InvalidArgumentException('horaire_absence_invalide');
            }
            if ($absence && $session->call_type === 'end') {
                throw new \InvalidArgumentException('appel_fin_non_fusionne');
            }
        }
        $sommes = $this->sumSessionRows($sessions);

        return $this->totaux($this->buildSessionsWithPerMatiere(
            $etudiantId, $classeId, $debut, $fin, $snapshot, $sommes
        )) + ['heures_seances' => $sommes[0] + $sommes[1], 'ventilation_semestre' => $ventilee];
    }

    /** Builder commun au calcul groupé et au diagnostic EXPLAIN. */
    public function requeteSessionsCohorte(array $ids, int $classeId, $dateDebut, $dateFin): \Illuminate\Database\Eloquent\Builder
    {
        return ESBTPAttendance::query()
            ->leftJoin('esbtp_seance_cours as seance_audit', 'seance_audit.id', '=', 'esbtp_attendances.seance_cours_id')
            ->leftJoin('esbtp_emploi_temps as edt_audit', 'edt_audit.id', '=', 'seance_audit.emploi_temps_id')
            ->whereIn('esbtp_attendances.etudiant_id', $ids)
            ->whereBetween('esbtp_attendances.date', [$dateDebut, $dateFin])
            ->when($classeId > 0, fn ($q) => $q->where('esbtp_attendances.classe_id', $classeId))
            ->select(array_map(fn ($colonne) => 'esbtp_attendances.'.$colonne,
                ['id', 'etudiant_id', 'seance_cours_id', 'call_type', 'classe_id', 'annee_universitaire_id', 'matiere_id', 'date', 'heure_debut', 'heure_fin', 'commentaire', 'justification_status', 'statut']))
            ->addSelect(['seance_audit.classe_id as seance_classe', 'seance_audit.annee_universitaire_id as seance_annee',
                'edt_audit.classe_id as edt_classe', 'edt_audit.annee_universitaire_id as edt_annee',
                'edt_audit.semestre as edt_semestre', 'edt_audit.date_debut as edt_debut', 'edt_audit.date_fin as edt_fin']);
    }

    private function totaux(array $resultat): array
    {
        return array_intersect_key($resultat, array_flip(['justifiees', 'non_justifiees', 'total', 'has_global']));
    }

    /**
     * Résultat lorsqu'une saisie globale par semestre est présente : elle écrase
     * séances + manuel par matière et devient l'unique total du semestre.
     */
    private function buildGlobalResult(ManualHoursSnapshot $snapshot): array
    {
        $gJust = (float) $snapshot->global->heures_absence_justifiees;
        $gNonJust = (float) $snapshot->global->heures_absence_non_justifiees;

        $detailJust = [];
        $detailNon = [];
        $commentaire = $snapshot->global->notes ?? 'Saisie globale (sans matière)';
        if ($gJust > 0) {
            $detailJust[] = ['date' => null, 'duree' => $gJust, 'commentaire' => $commentaire, 'source' => 'manual_global', 'matiere_id' => null];
        }
        if ($gNonJust > 0) {
            $detailNon[] = ['date' => null, 'duree' => $gNonJust, 'commentaire' => $commentaire, 'source' => 'manual_global', 'matiere_id' => null];
        }

        return [
            'justifiees' => $gJust,
            'non_justifiees' => $gNonJust,
            'total' => $gJust + $gNonJust,
            'detail' => ['justifiees' => $detailJust, 'non_justifiees' => $detailNon],
            'manual_matieres' => $snapshot->matiereIdsWithManual(),
            'has_global' => true,
        ];
    }

    /**
     * Résultat séances réelles + manuel par matière : le manuel par matière écrase
     * les séances de SA matière (exclusion dans la requête), les autres matières
     * restent comptées via les séances.
     */
    private function buildSessionsWithPerMatiere(int $etudiantId, int $classeId, $dateDebut, $dateFin, ManualHoursSnapshot $snapshot, ?array $sommes = null): array
    {
        $manualByMatiere = $snapshot->perMatiere;
        $manualMatiereIds = $snapshot->matiereIdsWithManual();

        [$sJust, $sNon, $sDetailJust, $sDetailNon] = $sommes ?? $this->sumSessions($etudiantId, [$classeId], $dateDebut, $dateFin, $manualMatiereIds);

        $absencesJustifiees = $sJust;
        $absencesNonJustifiees = $sNon;
        $detailJustifiees = $sDetailJust;
        $detailNonJustifiees = $sDetailNon;

        foreach ($manualByMatiere as $row) {
            $absencesJustifiees += (float) $row->heures_absence_justifiees;
            $absencesNonJustifiees += (float) $row->heures_absence_non_justifiees;

            $commentaire = $row->notes ?? 'Saisie manuelle ('.optional($row->matiere)->name.')';
            if ((float) $row->heures_absence_justifiees > 0) {
                $detailJustifiees[] = ['date' => null, 'duree' => (float) $row->heures_absence_justifiees, 'commentaire' => $commentaire, 'source' => 'manual', 'matiere_id' => $row->matiere_id];
            }
            if ((float) $row->heures_absence_non_justifiees > 0) {
                $detailNonJustifiees[] = ['date' => null, 'duree' => (float) $row->heures_absence_non_justifiees, 'commentaire' => $commentaire, 'source' => 'manual', 'matiere_id' => $row->matiere_id];
            }
        }

        return [
            'justifiees' => $absencesJustifiees,
            'non_justifiees' => $absencesNonJustifiees,
            'total' => $absencesJustifiees + $absencesNonJustifiees,
            'detail' => ['justifiees' => $detailJustifiees, 'non_justifiees' => $detailNonJustifiees],
            'manual_matieres' => $manualMatiereIds,
            'has_global' => false,
        ];
    }

    /**
     * Somme les séances réelles (esbtp_attendances) sur la fenêtre de dates, en
     * excluant les matières couvertes par une saisie manuelle (celles-ci sont écrasées).
     *
     * @return array{0: float, 1: float, 2: array, 3: array} [justifiees, non_justifiees, detailJust, detailNon]
     */
    /**
     * @param array<int, int> $classeIds Classes à scoper (vide = toutes classes, comportement legacy)
     */
    private function lignesSessions(int $etudiantId, array $classeIds, $dateDebut, $dateFin): \Illuminate\Support\Collection
    {
        $classeIds = array_values(array_filter($classeIds, fn ($id) => (int) $id > 0));

        return $this->appelsRetenus($this->requeteSessionsCohorte([$etudiantId], 0, $dateDebut, $dateFin)
            ->when($classeIds !== [], fn ($q) => $q->whereIn('esbtp_attendances.classe_id', $classeIds))->get());
    }

    private function sumSessions(int $etudiantId, array $classeIds, $dateDebut, $dateFin, array $excludeMatiereIds, int $anneeId = 0, ?string $periode = null): array
    {
        $sessions = $this->lignesSessions($etudiantId, $classeIds, $dateDebut, $dateFin);
        if (count($classeIds) === 1) {
            [$sessions] = $this->selectionSemestre($sessions, (int) $classeIds[0], $anneeId, $periode);
        }
        $exclusions = array_map('intval', $excludeMatiereIds);

        return $this->sumSessionRows($sessions->filter(fn ($ligne) =>
            $ligne->matiere_id === null || ! in_array((int) $ligne->matiere_id, $exclusions, true)));
    }

    /**
     * L'emploi du temps lié à la séance est la source du semestre. Les EDT
     * historiques, même désactivés, restent lisibles ; aucun semestre déduit
     * du mois, d'une maquette actuelle ou d'un EDT d'une autre classe.
     */
    private function periodeSeance(ESBTPAttendance $ligne, int $anneeId): ?string
    {
        if ($anneeId <= 0 || $ligne->seance_cours_id === null || (int) $ligne->annee_universitaire_id !== $anneeId
            || (int) $ligne->seance_annee !== $anneeId || (int) $ligne->edt_annee !== $anneeId
            || (int) $ligne->classe_id <= 0 || (int) $ligne->seance_classe !== (int) $ligne->classe_id
            || (int) $ligne->edt_classe !== (int) $ligne->classe_id
            || ! $ligne->date || ! $ligne->edt_debut || ! $ligne->edt_fin) {
            return null;
        }
        $date = $ligne->date->toDateString();
        if ($date < $ligne->edt_debut || $date > $ligne->edt_fin) {
            return null;
        }
        try {
            $periode = (new \App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer())->normalize((string) $ligne->edt_semestre);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return in_array($periode, ['semestre1', 'semestre2'], true) ? $periode : null;
    }

    private function estAbsence(ESBTPAttendance $ligne): bool
    {
        return $this->isApprovedOrExcused($ligne) || $ligne->statut === 'absent';
    }

    /**
     * Si une absence n'est pas rattachable, conserver le calcul historique
     * plutôt que la faire disparaître. L'audit signale ce repli.
     */
    private function selectionSemestre(\Illuminate\Support\Collection $sessions, int $classeId, int $anneeId, ?string $periode): array
    {
        if ($classeId <= 0 || $anneeId <= 0 || ! in_array($periode, ['semestre1', 'semestre2'], true)) {
            return [$sessions, false];
        }
        $absences = $sessions->filter(fn ($ligne) => $this->estAbsence($ligne));
        if ($absences->contains(fn ($ligne) => $this->periodeSeance($ligne, $anneeId) === null)) {
            return [$sessions, false];
        }

        return [$absences->filter(fn ($ligne) => $this->periodeSeance($ligne, $anneeId) === $periode), true];
    }

    /**
     * Même règle pour le détail, les cohortes, l'annuel et le bulletin.
     * Une fusion supplante le début, puis le plus récent ID de même rang
     * tranche comme finalOnly(). Un appel de fin isolé reste lisible pour
     * compatibilité mais l'audit strict refuse de le certifier.
     * Sans identifiant de séance, ne pas fusionner des lignes historiques.
     */
    private function appelsRetenus(iterable $sessions): \Illuminate\Support\Collection
    {
        $retenus = [];
        $priorite = static fn ($ligne): int => match ($ligne->call_type) {
            'merged' => 3,
            'start', null => 2,
            default => 1,
        };
        foreach ($sessions as $ligne) {
            if ($ligne->seance_cours_id === null) {
                $retenus['ligne:'.$ligne->id] = $ligne;

                continue;
            }
            $cle = implode(':', ['seance', $ligne->etudiant_id, $ligne->classe_id,
                $ligne->annee_universitaire_id, $ligne->seance_cours_id]);
            $avant = $retenus[$cle] ?? null;
            if ($avant === null || $priorite($ligne) > $priorite($avant)
                || ($priorite($ligne) === $priorite($avant) && (int) $ligne->id > (int) $avant->id)) {
                $retenus[$cle] = $ligne;
            }
        }

        return collect(array_values($retenus));
    }

    private function sumSessionRows(iterable $sessions): array
    {
        $justifiees = 0.0;
        $nonJustifiees = 0.0;
        $detailJust = [];
        $detailNon = [];

        foreach ($sessions as $absence) {
            if (!$absence->heure_debut || !$absence->heure_fin) {
                continue;
            }

            $duree = $this->durationInHours(Carbon::parse($absence->heure_debut), Carbon::parse($absence->heure_fin));
            $detail = ['date' => $absence->date, 'duree' => $duree, 'commentaire' => $absence->commentaire ?? '', 'source' => 'sessions'];

            if ($this->isApprovedOrExcused($absence)) {
                $justifiees += $duree;
                $detailJust[] = $detail;
            } elseif ($absence->statut === 'absent') {
                $nonJustifiees += $duree;
                $detailNon[] = $detail;
            }
        }

        return [$justifiees, $nonJustifiees, $detailJust, $detailNon];
    }

    /**
     * Total annuel = total semestre 1 + total semestre 2, chacun calculé avec la
     * règle d'écrasement (global > par matière > séances). Les séances réelles sont
     * comptées UNE SEULE fois sur l'année (elles ne sont pas datées par semestre ici).
     *
     * Règle sur les séances quand un global existe : une saisie globale est le total
     * autoritaire de SON semestre → elle remplace les séances. Comme les séances ne
     * sont pas ventilées par semestre, dès qu'un semestre a un global on ne rajoute
     * pas les séances (le global couvre l'assiduité réelle).
     */
    private function aggregateAnnualAbsences(int $etudiantId, int $classeId, int $anneeId, $dateDebut, $dateFin): array
    {
        // Un étudiant BTS orienté a suivi le S1 en classe tronc commun et le S2 en
        // classe de spécialité. Ses absences (manuelles ET séances) sont donc
        // scopées sur DEUX classes distinctes selon le semestre. On résout la
        // classe porteuse de chaque semestre via le class-map (le même que les
        // moyennes). Pour un étudiant non orienté / LMD, les deux valeurs sont
        // identiques à $classeId → comportement inchangé.
        $classMap = $this->classMapResolver->resolve($etudiantId, $classeId, $anneeId);
        $classeIdS1 = (int) ($classMap['semestre1_classe_id'] ?? $classeId);
        $classeIdS2 = (int) ($classMap['semestre2_classe_id'] ?? $classeId);

        $s1 = $this->resolver->snapshot($etudiantId, $classeIdS1, $anneeId, 'semestre1');
        $s2 = $this->resolver->snapshot($etudiantId, $classeIdS2, $anneeId, 'semestre2');

        $sessions = $s1->global !== null && $s2->global !== null ? collect()
            : $this->lignesSessions($etudiantId, [$classeIdS1, $classeIdS2], $dateDebut, $dateFin);

        return $this->resultatAnnuelVentile($etudiantId, $classeIdS1, $classeIdS2, $anneeId, $dateDebut, $dateFin, $s1, $s2, $sessions);
    }

    /**
     * Appliquer la priorité des saisies au BON semestre si chaque absence
     * est rattachable au parcours. Sinon, conserver le contrat annuel legacy.
     */
    private function resultatAnnuelVentile(int $id, int $classeS1, int $classeS2, int $anneeId, $debut, $fin,
        ManualHoursSnapshot $s1, ManualHoursSnapshot $s2, \Illuminate\Support\Collection $sessions): array
    {
        $absences = $sessions->filter(fn ($ligne) => $this->estAbsence($ligne));
        $parSemestre = [];
        foreach ($absences as $ligne) {
            $periode = $this->periodeSeance($ligne, $anneeId);
            if ($periode === null || (int) $ligne->classe_id !== ($periode === 'semestre1' ? $classeS1 : $classeS2)) {
                return $this->buildAnnualResult($s1, $s2, function (array $exclusions) use ($sessions) {
                    $exclusions = array_map('intval', $exclusions);

                    return $this->sumSessionRows($sessions->filter(fn ($ligne) =>
                        $ligne->matiere_id === null || ! in_array((int) $ligne->matiere_id, $exclusions, true)));
                });
            }
            $parSemestre[$periode][] = $ligne;
        }

        $resultats = [];
        foreach (['semestre1' => [$classeS1, $s1], 'semestre2' => [$classeS2, $s2]] as $periode => [$classe, $snapshot]) {
            $exclusions = array_map('intval', $snapshot->matiereIdsWithManual());
            $lignes = collect($parSemestre[$periode] ?? [])->filter(fn ($ligne) =>
                $ligne->matiere_id === null || ! in_array((int) $ligne->matiere_id, $exclusions, true));
            $resultats[] = $snapshot->global !== null ? $this->buildGlobalResult($snapshot)
                : $this->buildSessionsWithPerMatiere($id, $classe, $debut, $fin, $snapshot, $this->sumSessionRows($lignes));
        }
        [$a, $b] = $resultats;

        return [
            'justifiees' => $a['justifiees'] + $b['justifiees'],
            'non_justifiees' => $a['non_justifiees'] + $b['non_justifiees'],
            'total' => $a['total'] + $b['total'],
            'detail' => ['justifiees' => array_merge($a['detail']['justifiees'], $b['detail']['justifiees']),
                'non_justifiees' => array_merge($a['detail']['non_justifiees'], $b['detail']['non_justifiees'])],
            'manual_matieres' => array_values(array_unique(array_merge($a['manual_matieres'], $b['manual_matieres']))),
            'has_global' => $a['has_global'] || $b['has_global'],
        ];
    }

    /** La priorité annuelle et les détails restent communs aux deux chemins. */
    private function buildAnnualResult(ManualHoursSnapshot $s1, ManualHoursSnapshot $s2, callable $lireSeances): array
    {
        $justifiees = 0.0;
        $nonJustifiees = 0.0;
        $detailJust = [];
        $detailNon = [];
        $handledMatiereIds = array_values(array_unique(array_merge($s1->matiereIdsWithManual(), $s2->matiereIdsWithManual())));
        $anyGlobal = ($s1->global !== null) || ($s2->global !== null);

        foreach ([$s1, $s2] as $snap) {
            if ($snap->global !== null) {
                // Global : total autoritaire du semestre (écrase séances + par matière).
                $gJust = (float) $snap->global->heures_absence_justifiees;
                $gNon = (float) $snap->global->heures_absence_non_justifiees;
                $justifiees += $gJust;
                $nonJustifiees += $gNon;
                $commentaire = $snap->global->notes ?? 'Saisie globale (sans matière)';
                if ($gJust > 0) {
                    $detailJust[] = ['date' => null, 'duree' => $gJust, 'commentaire' => $commentaire, 'source' => 'manual_global', 'matiere_id' => null];
                }
                if ($gNon > 0) {
                    $detailNon[] = ['date' => null, 'duree' => $gNon, 'commentaire' => $commentaire, 'source' => 'manual_global', 'matiere_id' => null];
                }
                continue;
            }

            // Pas de global : contributions manuelles par matière du semestre.
            foreach ($snap->perMatiere as $row) {
                $justifiees += (float) $row->heures_absence_justifiees;
                $nonJustifiees += (float) $row->heures_absence_non_justifiees;
                $commentaire = $row->notes ?? 'Saisie manuelle ('.optional($row->matiere)->name.')';
                if ((float) $row->heures_absence_justifiees > 0) {
                    $detailJust[] = ['date' => null, 'duree' => (float) $row->heures_absence_justifiees, 'commentaire' => $commentaire, 'source' => 'manual', 'matiere_id' => $row->matiere_id];
                }
                if ((float) $row->heures_absence_non_justifiees > 0) {
                    $detailNon[] = ['date' => null, 'duree' => (float) $row->heures_absence_non_justifiees, 'commentaire' => $commentaire, 'source' => 'manual', 'matiere_id' => $row->matiere_id];
                }
            }
        }

        // Séances réelles : une seule fois sur l'année, pour les matières sans saisie
        // manuelle, et seulement si aucun semestre n'a de saisie globale.
        if (!$anyGlobal) {
            [$sJust, $sNon, $sDetailJust, $sDetailNon] = $lireSeances($handledMatiereIds);
            $justifiees += $sJust;
            $nonJustifiees += $sNon;
            $detailJust = array_merge($detailJust, $sDetailJust);
            $detailNon = array_merge($detailNon, $sDetailNon);
        }

        return [
            'justifiees' => $justifiees,
            'non_justifiees' => $nonJustifiees,
            'total' => $justifiees + $nonJustifiees,
            'detail' => ['justifiees' => $detailJust, 'non_justifiees' => $detailNon],
            'manual_matieres' => $handledMatiereIds,
            'has_global' => $anyGlobal,
        ];
    }

    /**
     * Calcule les absences par matière pour un étudiant (en heures).
     *
     * Si $anneeUniversitaireId et $periode sont fournis, la saisie manuelle devient prioritaire
     * par matière. Chaque entrée du tableau retourné contient 'source' = 'manual' | 'sessions'.
     */
    public function calculerAbsencesParMatiere(
        $etudiantId,
        $classeId,
        $dateDebut = null,
        $dateFin = null,
        $anneeUniversitaireId = null,
        $periode = null
    ) {
        if (!$dateDebut) {
            $dateDebut = Carbon::now()->startOfYear()->format('Y-m-d');
        }
        if (!$dateFin) {
            $dateFin = Carbon::now()->format('Y-m-d');
        }

        $snapshot = $this->snapshot($etudiantId, $classeId, $anneeUniversitaireId, $periode);
        $manualByMatiere = $snapshot->perMatiere;
        $manualMatiereIds = $snapshot->matiereIdsWithManual();

        [$sessions] = $this->selectionSemestre($this->lignesSessions((int) $etudiantId, [(int) $classeId], $dateDebut, $dateFin),
            (int) $classeId, (int) $anneeUniversitaireId, $periode === null ? null : $this->normalizePeriode((string) $periode));
        $exclusions = array_map('intval', $manualMatiereIds);
        $absences = $sessions->filter(fn ($ligne) => $ligne->matiere_id !== null
            && $this->estAbsence($ligne) && ! in_array((int) $ligne->matiere_id, $exclusions, true));

        $parMatiere = [];
        $totalHeures = 0.0;

        foreach ($absences as $absence) {
            $matiereId = $absence->matiere_id;
            if (!$absence->heure_debut || !$absence->heure_fin) {
                continue;
            }
            $heureDebut = Carbon::parse($absence->heure_debut);
            $heureFin = Carbon::parse($absence->heure_fin);
            $duree = $this->durationInHours($heureDebut, $heureFin);

            if (!isset($parMatiere[$matiereId])) {
                $parMatiere[$matiereId] = [
                    'matiere_id' => $matiereId,
                    'total_heures' => 0,
                    'justifiees' => 0,
                    'non_justifiees' => 0,
                    'source' => 'sessions',
                ];
            }

            $parMatiere[$matiereId]['total_heures'] += $duree;
            $totalHeures += $duree;

            if ($this->isApprovedOrExcused($absence)) {
                $parMatiere[$matiereId]['justifiees'] += $duree;
            } else {
                $parMatiere[$matiereId]['non_justifiees'] += $duree;
            }
        }

        foreach ($manualByMatiere as $matiereId => $row) {
            $justif = (float) $row->heures_absence_justifiees;
            $nonJustif = (float) $row->heures_absence_non_justifiees;
            $total = $justif + $nonJustif;

            $parMatiere[$matiereId] = [
                'matiere_id' => $matiereId,
                'total_heures' => $total,
                'justifiees' => $justif,
                'non_justifiees' => $nonJustif,
                'source' => 'manual',
                'heures_presence' => (float) $row->heures_presence,
                'notes' => $row->notes,
            ];
            $totalHeures += $total;
        }

        return [
            'par_matiere' => $parMatiere,
            'total_heures' => $totalHeures,
            'manual_matieres' => $manualMatiereIds,
            'has_global' => $snapshot->global !== null,
            'global' => $snapshot->global ? [
                'justifiees' => (float) $snapshot->global->heures_absence_justifiees,
                'non_justifiees' => (float) $snapshot->global->heures_absence_non_justifiees,
                'presence' => (float) $snapshot->global->heures_presence,
                'notes' => $snapshot->global->notes,
            ] : null,
        ];
    }

    private function isApprovedOrExcused(ESBTPAttendance $absence): bool
    {
        return $absence->justification_status === JustificationStatus::APPROVED
            || in_array($absence->statut, ['excuse', 'absent_excuse'], true);
    }

    private function durationInHours(Carbon $start, Carbon $end): float
    {
        return round($start->diffInMinutes($end) / 60, 2);
    }

    /**
     * Wrapper autour du resolver qui absorbe la normalisation de période
     * (les appels historiques passent parfois '1'/'S1' au lieu de
     * 'semestre1'). Retourne un snapshot vide si aucun contexte de
     * période n'est fourni.
     */
    private function snapshot($etudiantId, $classeId, $anneeUniversitaireId, $periode): ManualHoursSnapshot
    {
        if (!$anneeUniversitaireId || !$periode) {
            return ManualHoursSnapshot::empty();
        }

        $normalized = $this->normalizePeriode((string) $periode);

        // Un bulletin annuel doit agréger les saisies manuelles des deux semestres :
        // sinon `periode = 'annuel'` seul rate les heures stockées en semestre1/semestre2.
        if ($normalized === 'annuel') {
            return $this->resolver->annualSnapshot(
                (int) $etudiantId,
                (int) $classeId,
                (int) $anneeUniversitaireId
            );
        }

        return $this->resolver->snapshot(
            (int) $etudiantId,
            (int) $classeId,
            (int) $anneeUniversitaireId,
            $normalized
        );
    }

    /**
     * Normalise les variantes de période ('1', '2', 'S1', 'S2') en clé canonique
     * compatible avec esbtp_attendance_manual_hours.periode.
     */
    private function normalizePeriode(string $periode): string
    {
        $periode = trim($periode);

        if ($periode === '1' || strcasecmp($periode, 'S1') === 0) {
            return 'semestre1';
        }
        if ($periode === '2' || strcasecmp($periode, 'S2') === 0) {
            return 'semestre2';
        }

        return $periode ?: 'semestre1';
    }
}
