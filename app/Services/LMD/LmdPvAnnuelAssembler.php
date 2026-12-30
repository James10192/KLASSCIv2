<?php

namespace App\Services\LMD;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use App\Services\AppreciationScaleService;
use Illuminate\Support\Collection;

class LmdPvAnnuelAssembler
{
    use AnneesAcquisitionPv;

    public function forJury(ESBTPLMDJury $jury): array
    {
        $jury->loadMissing(['anneeUniversitaire', 'parcours.filiere', 'classe.filiere', 'classe.niveau']);

        $bulletins = ESBTPLMDBulletin::query()
            ->with(['etudiant', 'resultatsUEs.uniteEnseignement', 'resultatsUEs.resultatsECUEs.matiere'])
            ->where('annee_universitaire_id', $jury->annee_universitaire_id)
            ->when($jury->classe_id, fn ($q) => $q->where('classe_id', $jury->classe_id)->cohorteInterannuelle())
            ->when($jury->parcours_id, fn ($q) => $q->where('parcours_id', $jury->parcours_id))
            ->orderBy('etudiant_id')
            ->orderBy('semestre')
            ->get()
            ->groupBy('etudiant_id');

        $decisions = ESBTPLMDJuryDecision::query()
            ->where('jury_id', $jury->id)
            ->get(['etudiant_id', 'decision', 'mention'])
            ->keyBy('etudiant_id');

        [$premierSemestre, $secondSemestre] = $this->semestresDeLAnnee($jury, $bulletins);
        $entetes = [$premierSemestre => [], $secondSemestre => []];
        $bulletins = $bulletins->map(fn ($groupe) => collect(AgregatDeLaPeriode::parSemestre($groupe))
            ->keyBy('semestre')->only(array_keys($entetes)))->filter->isNotEmpty();
        // La publication annuelle peut projeter sa décision sur le dernier bulletin.
        $semestrielles = ESBTPLMDJuryDecision::query()
            ->whereIn('bulletin_id', $bulletins->flatten(1)->pluck('id'))
            ->whereHas('jury', fn ($q) => $q->whereIn('semestre', array_keys($entetes))
                ->where('annee_universitaire_id', $jury->annee_universitaire_id)
                ->whereIn('status', ['publie', 'archive'])->whereNotNull('publie_at'))
            ->with('jury:id,semestre,publie_at')
            ->get(['jury_id', 'etudiant_id', 'bulletin_id', 'decision', 'mention'])
            ->filter(fn ($d) => $d->jury !== null)
            ->sortBy('jury.publie_at')
            ->keyBy(fn ($d) => "{$d->bulletin_id}:{$d->etudiant_id}:{$d->jury->semestre}");

        $annee = $this->anneeCivile($jury->anneeUniversitaire);
        $acquises = $this->anneesDAcquisitionAnterieures((int) $jury->annee_universitaire_id, $bulletins->flatten(1), $annee);
        $bareme = app(AppreciationScaleService::class)->scale('lmd');

        $rows = [];
        $ordre = 1;
        foreach ($bulletins as $etudiantId => $byEtudiant) {
            $etudiant = $byEtudiant->first()?->etudiant;
            if (! $etudiant) {
                continue;
            }
            $s1 = $byEtudiant->get($premierSemestre);
            $s2 = $byEtudiant->get($secondSemestre);
            $moyAnnuelle = $s1 && $s2 ? AgregatDeLaPeriode::moyenne($byEtudiant) : null;
            $decision = $decisions->get($etudiantId);
            $annuelle = $jury->semestre === null ? $decision : null;
            $details = [];
            foreach ($byEtudiant as $semestre => $bulletin) {
                $details[$semestre] = $this->detailSemestre(
                    $bulletin, $entetes[$semestre], $annee, $acquises, $bareme,
                    $jury->semestre === $semestre ? $decision : $semestrielles->get("{$bulletin->id}:{$etudiantId}:{$semestre}")
                );
            }

            $rows[] = [
                'ordre' => $ordre++,
                'matricule' => $etudiant->matricule,
                'nom' => $etudiant->nom,
                'prenoms' => $etudiant->prenoms,
                'date_naissance' => optional($etudiant->date_naissance)->format('d/m/Y'),
                'lieu_naissance' => $etudiant->lieu_naissance,
                'sexe' => $etudiant->sexe,
                'nationalite' => $etudiant->nationalite,
                'moy_s1' => $s1?->moyenne_generale,
                'credits_s1' => $s1?->credits_capitalises,
                'moy_s2' => $s2?->moyenne_generale,
                'credits_s2' => $s2?->credits_capitalises,
                'moy_annuelle' => $moyAnnuelle,
                'credits_annuels' => $s1 && $s2 && AgregatDeLaPeriode::creditsDisponibles($byEtudiant)
                    ? AgregatDeLaPeriode::creditsObtenus($byEtudiant) : null,
                'decision' => ESBTPLMDJuryDecision::libelleDecision($annuelle?->decision),
                'mention_annuelle' => $this->mention($annuelle, $moyAnnuelle, $bareme),
                'details' => $details,
                'ues' => $this->mapUes($byEtudiant),
                'ues_non_validees' => $this->uesNonValidees($byEtudiant),
            ];
        }

        foreach ($entetes as $numero => $unites) {
            uasort($unites, fn ($a, $b) => strcmp((string) $a['code'], (string) $b['code']));
            foreach ($unites as $id => $unite) {
                asort($unites[$id]['ecues'], SORT_STRING);
            }
            $entetes[$numero] = $unites;
        }

        $logo = SettingsHelper::resolveLogoBase64();
        $pdfSettings = SettingsHelper::getPdfSettings();

        return [
            'ecole' => SettingsHelper::getSchoolInfo(),
            'annee' => $jury->anneeUniversitaire?->name ?? $jury->anneeUniversitaire?->display_name,
            'parcours' => $jury->parcours?->name ?? $jury->classe?->filiere?->name,
            'niveau' => $jury->classe?->niveau?->name,
            'classe' => $jury->classe?->name,
            'semestres' => ['premier' => $premierSemestre, 'second' => $secondSemestre],
            'primary' => $pdfSettings['primary_color'] ?? '#0453cb',
            'logo_binary' => $logo ? base64_decode($logo['b64'], true) : null,
            'departement' => $jury->classe?->filiere?->name ?? $jury->parcours?->filiere?->name,
            'details' => $entetes,
            'ues_header' => array_merge(...array_map('array_values', array_values($entetes))),
            'rows' => $rows,
        ];
    }

    /**
     * Les deux semestres que couvre le PV annuel.
     *
     * Les semestres LMD sont numerotes en continu sur le cursus : une Licence 2
     * porte les semestres 3 et 4, une Licence 3 les semestres 5 et 6. Chercher
     * les bulletins « du semestre 1 et du semestre 2 » ne trouvait donc rien
     * des la deuxieme annee, et le PV annuel sortait vide pour deux niveaux
     * sur trois.
     *
     * @param  Collection<int, Collection<int, ESBTPLMDBulletin>>  $bulletins
     * @return array{0:int, 1:int}
     */
    private function semestresDeLAnnee(ESBTPLMDJury $jury, Collection $bulletins): array
    {
        $annee = $jury->classe?->niveau?->year;
        if ($annee !== null && (int) $annee > 0) {
            return $jury->classe->getSemestresLMD();
        }

        // Jury sans classe (jury de parcours) : le semestre porte par le jury
        // suffit a situer l'annee, un semestre impair ouvrant toujours l'annee.
        $semestreJury = (int) ($jury->semestre ?? 0);
        if ($semestreJury > 0) {
            $premier = $semestreJury % 2 === 1 ? $semestreJury : $semestreJury - 1;

            return [$premier, $premier + 1];
        }

        // Dernier recours : les semestres reellement presents dans les bulletins.
        $presents = $bulletins->flatten()
            ->pluck('semestre')
            ->map(fn ($semestre): int => (int) $semestre)
            ->filter(fn (int $semestre): bool => $semestre > 0)
            ->unique()
            ->sort()
            ->values();

        if ($presents->isNotEmpty()) {
            $premier = (int) $presents->first();
            $premier = $premier % 2 === 1 ? $premier : $premier - 1;

            return [$premier, $premier + 1];
        }

        return [1, 2];
    }

    private function mapUes(Collection $bulletins): array
    {
        $out = [];
        foreach ($bulletins as $bulletin) {
            foreach ($bulletin->resultatsUEs as $ue) {
                $out[] = [
                    'code' => $ue->uniteEnseignement?->code_affiche,
                    'name' => $ue->uniteEnseignement?->name,
                    'moyenne' => $ue->moyenne,
                    'mention' => $ue->mention,
                    'credit' => $ue->credit,
                    'statut' => $ue->statut,
                    'ecues' => $ue->resultatsECUEs->map(fn ($e) => $e->moyenne)->all(),
                ];
            }
        }

        return array_values($out);
    }

    private function uesNonValidees(Collection $bulletins): array
    {
        $failed = [];
        foreach ($bulletins as $bulletin) {
            foreach ($bulletin->resultatsUEs as $ue) {
                if (! $ue->isValidee()) {
                    $failed[] = [
                        'ue' => $ue->uniteEnseignement?->code_affiche.' — '.$ue->uniteEnseignement?->name,
                        'statut' => $ue->statut,
                        'moyenne' => $ue->moyenne,
                        'ie' => $ue->resultatsECUEs
                            ->filter(fn ($e) => (float) $e->moyenne < 10)
                            ->map(fn ($e) => $e->matiere?->code_affiche ?? $e->id)
                            ->values()
                            ->all(),
                    ];
                }
            }
        }

        return $failed;
    }

    private function mention(?ESBTPLMDJuryDecision $decision, ?float $note, array $bareme): ?string
    {
        // Une décision sans mention reste sans mention, même si le barème qualifie la note.
        if ($decision !== null) {
            return blank($decision->mention) ? null : ESBTPLMDJuryDecision::libelleMention($decision->mention);
        }

        return $note === null ? null : AppreciationScaleService::classificationDansBareme($note, $bareme)['label'];
    }

    private function detailSemestre(ESBTPLMDBulletin $b, array &$entetes, ?string $annee, array $acquises, array $bareme, ?ESBTPLMDJuryDecision $decision): array
    {
        $traces = [];
        $preuve = $b->generation_proof;
        if (($preuve['schema'] ?? null) === 2 && ($preuve['bulletin_id'] ?? null) === $b->id
            && is_array($preuve['unites'] ?? null)) {
            foreach ($preuve['unites'] ?? [] as $unite) {
                if (! isset($unite['ue_id']) || ! is_array($unite['ecues'] ?? null)) {
                    continue;
                }
                foreach ($unite['ecues'] as $ecue) {
                    if (! isset($ecue['matiere_id']) || ! is_array($ecue['session_normale']['notes'] ?? null)) {
                        continue;
                    }
                    $traces[$unite['ue_id']][$ecue['matiere_id']] = $ecue['session_normale']['notes'];
                }
            }
        }

        $ues = [];
        $rattrapage = false;
        foreach ($b->resultatsUEs as $ue) {
            $id = $ue->unite_enseignement_id;
            $entetes[$id] ??= [
                'name' => $ue->uniteEnseignement?->name,
                'code' => $ue->uniteEnseignement?->code_affiche,
                'credit' => $ue->credit,
                'ecues' => [],
            ];
            $ecues = [];
            $sr = false;
            foreach ($ue->resultatsECUEs as $e) {
                $mid = $e->matiere_id;
                $entetes[$id]['ecues'][$mid] ??= $e->matiere?->code_affiche ?: ($e->matiere?->name ?: "ECUE $mid");
                $sr = $sr || $e->note_rattrapage !== null;
                $ecues[$mid] = ['moyenne' => $e->moyenne] + $this->composantes($traces[$id][$mid] ?? []);
            }
            $rattrapage = $rattrapage || $sr;
            $ues[$id] = [
                'ecues' => $ecues, 'moyenne' => $ue->moyenne, 'mention' => $ue->mention,
                'annee' => $ue->isValidee() ? ($acquises[$b->etudiant_id.':'.$id] ?? $annee) : null,
                'session' => $sr ? PvSemestreDetailleAssembler::SESSION_RATTRAPAGE : PvSemestreDetailleAssembler::SESSION_NORMALE,
            ];
        }

        return [
            'ues' => $ues, 'moyenne' => $b->moyenne_generale, 'credits' => $b->credits_capitalises,
            'decision' => ESBTPLMDJuryDecision::libelleDecision($decision?->decision),
            'mention' => $this->mention($decision, $b->moyenne_generale, $bareme),
            'annee' => $annee, 'session' => $rattrapage ? PvSemestreDetailleAssembler::SESSION_RATTRAPAGE : PvSemestreDetailleAssembler::SESSION_NORMALE,
        ];
    }

    /** Ne jamais remplacer des notes historiques absentes par les évaluations actuelles. */
    private function composantes(array $notes): array
    {
        $sommes = $poids = ['cc' => 0, 'cm' => 0];
        foreach ($notes as $note) {
            if (! ($note['comptee'] ?? false)) {
                continue;
            }
            if (! is_string($note['type'] ?? null) || ! is_bool($note['absent'] ?? null)
                || ! is_numeric($note['coefficient_effectif'] ?? null) || ! is_numeric($note['bareme_effectif'] ?? null)
                || (! $note['absent'] && ! is_numeric($note['valeur'] ?? null))) {
                return ['cc' => null, 'cm' => null];
            }
            $type = $note['type'] === ESBTPEvaluation::TYPE_EXAMEN ? 'cm' : 'cc';
            $coefficient = $note['coefficient_effectif'];
            $valeur = $note['absent'] ? 0 : $note['valeur'];
            if ($valeur === null || $note['bareme_effectif'] <= 0 || $coefficient <= 0) {
                return ['cc' => null, 'cm' => null];
            }
            $sommes[$type] += $valeur / $note['bareme_effectif'] * 20 * $coefficient;
            $poids[$type] += $coefficient;
        }

        return [
            'cc' => $poids['cc'] ? round($sommes['cc'] / $poids['cc'], 2) : null,
            'cm' => $poids['cm'] ? round($sommes['cm'] / $poids['cm'], 2) : null,
        ];
    }
}
