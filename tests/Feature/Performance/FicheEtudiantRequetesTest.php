<?php

namespace Tests\Feature\Performance;

use App\Domain\BtsTroncCommun\BtsAnnualClassMapResolver;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscriptionPhase;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use App\Models\ESBTPUniteEnseignement;
use App\Models\User;
use App\Services\ESBTP\BtsCurrentResultSnapshotService;
use App\Services\RankingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Feature\Performance\Concerns\ConstruitUneClasseNotee;
use Tests\TestCase;

/**
 * La fiche etudiant affiche le rang de l'eleve dans sa classe. Ce rang se
 * calculait en relisant, pour CHAQUE camarade, ses notes, ses moyennes
 * enregistrees et la configuration des matieres : une quarantaine de requetes
 * par camarade. Mesure sur esbtp-abidjan (octobre 2026) : 8 a 9 s par fiche.
 *
 * Notes, moyennes et types de formation se lisent desormais une fois pour la
 * classe. Ce qui reste par camarade est la note d'assiduite (`BulletinService`,
 * `ESBTPAbsenceService`) : ces tests la bornent, et prouvent que le rang et les
 * moyennes sont ceux du calcul eleve par eleve.
 */
class FicheEtudiantRequetesTest extends TestCase
{
    use RefreshDatabase;
    use ConstruitUneClasseNotee;

    /** Tables dont la lecture ne doit plus suivre la taille de la classe. */
    private const TABLES_PAR_CLASSE = [
        'esbtp_notes', 'esbtp_resultats', 'esbtp_evaluations', 'esbtp_matieres',
        'esbtp_config_matieres', 'esbtp_matiere_filiere_niveau', 'esbtp_classes',
    ];

    /**
     * Ce qui reste lu par camarade, et pourquoi : la note d'assiduite du
     * classement (annee, absences, heures saisies, par semestre). Elle vit
     * dans `BulletinService`, hors du perimetre de ce correctif.
     */
    private const REQUETES_D_ASSIDUITE_PAR_CAMARADE = 6;

    private ESBTPAnneeUniversitaire $annee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('superAdmin', 'web'));
        $this->actingAs($user);

        $this->annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2025-2026', 'start_date' => '2025-09-01', 'end_date' => '2026-07-31', 'is_current' => true,
        ]);
    }

    public function test_un_semestre_sans_moyenne_ne_lit_pas_les_absences(): void
    {
        $classe = $this->classeBts();
        $eleve = ESBTPEtudiant::factory()->create();
        $this->inscrire($eleve, $classe, $this->annee);
        $snapshot = null;
        $requetes = $this->requetesParTable(function () use ($eleve, $classe, &$snapshot) {
            $snapshot = app(BtsCurrentResultSnapshotService::class)
                ->getPeriodeSnapshot($eleve->id, $classe->id, $this->annee->id, 'semestre1');
        });
        $this->assertSame('no_data', $snapshot['state']);
        $this->assertNull($snapshot['raw_total']);
        $this->assertNull($snapshot['effective_total']);
        $this->assertNull($snapshot['attendance_note']);
        $this->assertSame(0, $requetes['esbtp_attendances'] ?? 0);
        $this->assertSame(0, $requetes['esbtp_attendance_manual_hours'] ?? 0);

        // Des notes toutes absentes peuvent exister sans produire de moyenne.
        \App\Helpers\SettingsHelper::setOrCreate(\App\Services\NoteCalculationService::REGLAGE_ABSENCES_SEULES_COMPTENT_ZERO, '0', 'bulletin');
        $evaluation = $this->evaluation($classe, ESBTPMatiere::factory()->create(), 'semestre1');
        ESBTPNote::withoutEvents(fn () => ESBTPNote::factory()->create([
            'evaluation_id' => $evaluation->id, 'etudiant_id' => $eleve->id,
            'matiere_id' => $evaluation->matiere_id, 'classe_id' => $classe->id,
            'annee_universitaire' => $this->annee->name, 'note' => 0, 'valeur' => 0, 'is_absent' => true,
        ]));
        $groupe = [];
        $requetes = $this->requetesParTable(function () use ($eleve, $classe, &$groupe) {
            $groupe = app(BtsCurrentResultSnapshotService::class)
                ->getPeriodeSnapshotsPourCohorte([$eleve->id], $classe->id, $this->annee->id, 'semestre1');
        });
        $this->assertNull($groupe[$eleve->id]['raw_total']);
        $this->assertNull($groupe[$eleve->id]['attendance_note']);
        $this->assertSame(0, $requetes['esbtp_attendances'] ?? 0);
        $this->assertSame(0, $requetes['esbtp_attendance_manual_hours'] ?? 0);
    }

    public function test_assiduite_groupee_preserve_les_totaux_et_borne_les_requetes(): void
    {
        $contexte = $this->classeNotee($this->annee, 8);
        $classe = $contexte['classe'];
        $matiere = $contexte['matieres']->first();
        $ids = $contexte['etudiants']->pluck('id')->map(fn ($id) => (int) $id)->all();
        $autreClasse = $this->classeBts();

        $ligne = [
            'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1', 'heures_absence_justifiees' => 1.5,
            'heures_absence_non_justifiees' => 3,
        ];
        $manuel = \App\Models\ESBTPAttendanceManualHours::class;
        $manuel::create($ligne + ['etudiant_id' => $ids[0], 'matiere_id' => null]);
        $manuel::create(array_merge($ligne, ['etudiant_id' => $ids[0], 'matiere_id' => $matiere->id, 'heures_absence_non_justifiees' => 9]));
        $manuel::create($ligne + ['etudiant_id' => $ids[1], 'matiere_id' => $matiere->id]);
        $manuel::create(array_merge($ligne, ['etudiant_id' => $ids[1], 'classe_id' => $autreClasse->id, 'matiere_id' => null]));
        $manuel::create(array_merge($ligne, ['etudiant_id' => $ids[2], 'matiere_id' => null, 'periode' => 'semestre2']));

        $this->creerSeancesPourAssiduite($classe, $contexte['matieres']->all(), $ids);

        $service = fn () => app(\App\Services\ESBTP\ESBTPAbsenceService::class);
        $groupe = [];
        $requetes = $this->requetesParTable(function () use ($service, $ids, $classe, &$groupe) {
            $groupe = $service()->calculerTotauxAbsencesPourCohorte($ids, $classe->id, '2025-09-01', '2026-07-31', $this->annee->id, 'semestre1');
        });
        $this->assertSame(1, $requetes['esbtp_attendance_manual_hours'] ?? 0);
        $this->assertSame(1, $requetes['esbtp_attendances'] ?? 0);
        $this->assertSame(3.0, $groupe[$ids[0]]['non_justifiees']); // global prioritaire
        $this->assertSame(3.0, $groupe[$ids[1]]['non_justifiees']); // séance de la matière manuelle exclue
        $this->assertSame(3.0, $groupe[$ids[1]]['justifiees']); // 1,5 manuel + 1,5 validée ailleurs
        $this->assertSame(1.5, $groupe[$ids[2]]['non_justifiees']); // justification en attente
        $this->assertSame(0.0, $groupe[$ids[3]]['total']); // présence et absence supprimée
        $this->assertArrayNotHasKey('detail', $groupe[$ids[1]]);
        foreach ($ids as $id) {
            $unitaire = $service()->calculerDetailAbsences($id, $classe->id, '2025-09-01', '2026-07-31', $this->annee->id, 'semestre1');
            foreach (['justifiees', 'non_justifiees', 'total', 'has_global'] as $cle) {
                $this->assertSame($unitaire[$cle], $groupe[$id][$cle]);
            }
        }

        // Annuel : deux saisies semestrielles, séances lues une seule fois.
        // Même budget pour 2 et 8 élèves du même couple de classes.
        $annuels = [];
        foreach ([array_slice($ids, 0, 2), $ids] as $lot) {
            $requetes = $this->requetesParTable(function () use ($service, $lot, $classe, &$annuels) {
                $annuels = $service()->calculerTotauxAnnuelsPourCohorte($lot, $classe->id, '2025-09-01', '2026-07-31', $this->annee->id);
            });
            $this->assertSame(2, $requetes['esbtp_attendance_manual_hours'] ?? 0);
            $this->assertSame(1, $requetes['esbtp_attendances'] ?? 0);
        }
        $this->assertSame(3.0, $annuels[$ids[0]]['non_justifiees']); // global S1
        $this->assertSame(3.0, $annuels[$ids[1]]['non_justifiees']); // manuel matière
        $this->assertSame(4.5, $annuels[$ids[2]]['non_justifiees']); // global S2 + séance explicitement S1
        $this->assertSame(0.0, $annuels[$ids[3]]['total']); // présence, soft delete
        foreach ($ids as $id) {
            $unitaire = $service()->calculerDetailAbsences($id, $classe->id, '2025-09-01', '2026-07-31', $this->annee->id, 'annuel');
            $this->assertSame(array_intersect_key($unitaire, array_flip(['justifiees', 'non_justifiees', 'total', 'has_global'])), $annuels[$id]);
        }
        $this->assertSame([], $service()->calculerTotauxAnnuelsPourCohorte([], $classe->id, null, null, $this->annee->id));

        // Le repli historique sans filtre de classe transmet 0 : les séances
        // restent toutes classes, les saisies manuelles restent scopées à 0.
        $toutesClasses = [];
        $requetes = $this->requetesParTable(function () use ($service, $ids, &$toutesClasses) {
            $toutesClasses = $service()->calculerTotauxAbsencesPourCohorte($ids, 0, '2025-09-01', '2026-07-31', $this->annee->id, 'semestre1');
        });
        $this->assertSame(1, $requetes['esbtp_attendance_manual_hours'] ?? 0);
        $this->assertSame(1, $requetes['esbtp_attendances'] ?? 0);
        $this->assertSame(1.5, $toutesClasses[$ids[0]]['non_justifiees']);
        foreach ($ids as $id) {
            $unitaire = $service()->calculerDetailAbsences($id, 0, '2025-09-01', '2026-07-31', $this->annee->id, 'semestre1');
            foreach (['justifiees', 'non_justifiees', 'total', 'has_global'] as $cle) {
                $this->assertSame($unitaire[$cle], $toutesClasses[$id][$cle]);
            }
        }

        \App\Helpers\SettingsHelper::setOrCreate('bulletin_show_attendance_note', '1', 'bulletin', 'boolean');
        \Illuminate\Support\Facades\Cache::forget('setting_bulletin_show_attendance_note');
        $snapshots = [];
        $requetes = $this->requetesParTable(function () use ($ids, $classe, &$snapshots) {
            $snapshots = app(BtsCurrentResultSnapshotService::class)->getPeriodeSnapshotsPourCohorte($ids, $classe->id, $this->annee->id, 'semestre1');
        });
        $this->assertSame(1, $requetes['esbtp_attendance_manual_hours'] ?? 0);
        $this->assertSame(1, $requetes['esbtp_attendances'] ?? 0);
        foreach ($ids as $id) {
            $this->assertSame(app(BtsCurrentResultSnapshotService::class)->getPeriodeSnapshot($id, $classe->id, $this->annee->id, 'semestre1'), $snapshots[$id]);
        }
    }

    private function creerSeancesPourAssiduite(ESBTPClasse $classe, array $matieres, array $ids): void
    {
        $teacher = \App\Models\ESBTPTeacher::create([
            'user_id' => User::factory()->create()->id, 'matricule' => 'ENS-PERF-ASSIDUITE', 'status' => 'active',
        ]);
        $planning = \App\Models\ESBTPEmploiTemps::create([
            'titre' => 'Planning assiduité', 'classe_id' => $classe->id,
            'annee_universitaire_id' => $this->annee->id, 'semestre' => 'semestre1',
            'date_debut' => '2025-09-01', 'date_fin' => '2026-01-31', 'is_active' => true, 'is_current' => true,
        ]);
        $seances = [];
        foreach ($matieres as $index => $matiere) {
            $debut = $index === 0 ? '08:00:00' : '10:00:00';
            $fin = $index === 0 ? '09:30:00' : '11:30:00';
            $seances[] = \App\Models\ESBTPSeanceCours::create([
                'emploi_temps_id' => $planning->id, 'classe_id' => $classe->id,
                'matiere_id' => $matiere->id, 'teacher_id' => $teacher->id,
                'jour' => 'lundi', 'heure_debut' => $debut, 'heure_fin' => $fin,
                'annee_universitaire_id' => $this->annee->id, 'date_seance' => '2025-10-06',
                'type' => \App\Models\ESBTPSeanceCours::TYPE_COURSE, 'type_seance' => 'cours', 'is_active' => true,
            ]);
        }
        foreach ([
            [0, 0, 'absent', null, false],
            [1, 0, 'absent', null, false],
            [1, 1, 'absent', 'approved', false],
            [2, 0, 'absent', 'pending', false],
            [3, 0, 'present', null, false],
            [3, 1, 'absent', null, true],
        ] as [$eleve, $matiere, $statut, $justification, $supprime]) {
            $seance = $seances[$matiere];
            DB::table('esbtp_attendances')->insert([
                'seance_cours_id' => $seance->id, 'etudiant_id' => $ids[$eleve],
                'classe_id' => $classe->id, 'matiere_id' => $seance->matiere_id,
                'teacher_id' => $teacher->id, 'annee_universitaire_id' => $this->annee->id,
                'date' => '2025-10-06', 'heure_debut' => $matiere === 0 ? '08:00:00' : '10:00:00',
                'heure_fin' => $matiere === 0 ? '09:30:00' : '11:30:00',
                'statut' => $statut, 'call_type' => 'merged', 'justification_status' => $justification,
                'deleted_at' => $supprime ? now() : null,
            ]);
        }
    }

    public function test_la_fiche_ne_relit_plus_les_notes_de_chaque_camarade(): void
    {
        $classe = $this->classeNotee($this->annee, 2);
        $eleve = $classe['etudiants']->first();
        $this->ouvrirLaFiche($eleve); // rechauffe les caches de la requete, hors mesure

        $avec2 = $this->requetesParTable(fn () => $this->ouvrirLaFiche($eleve));
        $this->classeNotee($this->annee, 6, $classe['classe']);
        $avec8 = $this->requetesParTable(fn () => $this->ouvrirLaFiche($eleve));

        foreach (self::TABLES_PAR_CLASSE as $table) {
            $this->assertSame(
                $avec2[$table] ?? 0,
                $avec8[$table] ?? 0,
                "La fiche lit `{$table}` une fois par camarade de classe."
            );
        }

        // `settings` est mis de cote : un reglage absent n'est pas mis en cache
        // (Setting::get), ce qui releve d'un autre correctif.
        $total = fn (array $parTable) => array_sum($parTable) - ($parTable['settings'] ?? 0);
        $this->assertLessThanOrEqual(
            6 * self::REQUETES_D_ASSIDUITE_PAR_CAMARADE,
            $total($avec8) - $total($avec2),
            'Six camarades de plus ne doivent couter que leur note d\'assiduite.'
        );
    }

    /**
     * La cohorte melange expres ce que le prechargement doit trier eleve par
     * eleve : un oriente du tronc commun (classe du S1 differente de celle du
     * S2) a cote de camarades restes en specialite, dont l'un porte une note
     * et une moyenne egarees dans le tronc commun ; une ECUE effacee en douceur
     * et notee dans la classe BTS ; une moyenne enregistree sur une ECUE ; une
     * evaluation annulee ; une evaluation d'une autre annee. Le calcul groupe
     * doit rendre exactement le calcul unitaire.
     */
    public function test_le_rang_et_les_moyennes_sont_ceux_du_calcul_eleve_par_eleve(): void
    {
        $classe = $this->classeNotee($this->annee, 7);
        $specialite = $classe['classe'];
        $camarades = $classe['etudiants'];
        $matiere = $classe['matieres']->first();
        $classeId = (int) $specialite->id;

        $troncCommun = $this->classeBts();
        $oriente = $this->etudiantOriente($specialite, $troncCommun, $matiere);
        $this->camaradeEgareDansLeTroncCommun($camarades->first(), $troncCommun, $matiere);
        $this->bruitQueLeCalculDoitEcarter($specialite, $camarades->get(1), $matiere);

        $ids = $camarades->pluck('id')->push($oriente->id)->map(fn ($id) => (int) $id)->all();
        $service = fn () => app(BtsCurrentResultSnapshotService::class);

        // Chaque calcul part d'un conteneur neuf : `BtsAnnualClassMapResolver`,
        // `BtsPhaseResolver` et le compteur de cohorte sont `scoped`, donc
        // partages par tous les appels d'un meme test. Sans cela, le calcul
        // unitaire relirait la carte des classes que le calcul groupe a deja
        // posee (`prechargerPourCohorte()`), et ne la confronterait jamais a
        // celle que `resolveUncached()` aurait elue.
        $this->app->forgetScopedInstances();
        $this->assertNotSame(
            $classeId,
            (int) app(BtsAnnualClassMapResolver::class)
                ->resolve($oriente->id, $classeId, $this->annee->id)['semestre1_classe_id'],
            'Le decor doit orienter l\'eleve : son semestre 1 est en tronc commun.'
        );

        foreach (['annuel', 'semestre1', 'semestre2'] as $periode) {
            $this->app->forgetScopedInstances();
            $groupes = $service()->getPeriodeSnapshotsPourCohorte($ids, $classeId, $this->annee->id, $periode);
            foreach ($ids as $id) {
                $this->app->forgetScopedInstances();
                $this->assertSame(
                    $service()->getPeriodeSnapshot($id, $classeId, $this->annee->id, $periode),
                    $groupes[$id],
                    "Snapshot {$periode} different pour l'etudiant {$id}."
                );
            }
        }

        // Le rang suit la moyenne affichee : on le recalcule a la main.
        $attendus = collect($ids)
            ->mapWithKeys(fn ($id) => [$id => $service()
                ->getPeriodeSnapshot($id, $classeId, $this->annee->id, 'annuel')['effective_total']])
            ->sortDesc();
        $rangs = app(RankingService::class)->calculerRangsClasse($classeId, $this->annee->id, 'annuel');
        $this->assertSame(count($ids), $rangs['total']);
        foreach ($rangs['rows'] as $ligne) {
            $mieux = $attendus->filter(fn ($moyenne) => $moyenne > $attendus[$ligne['etudiant_id']])->count();
            $this->assertSame($mieux + 1, $ligne['rang'], "Rang faux pour l'etudiant {$ligne['etudiant_id']}.");
        }
    }

    /** Inscrit en specialite, semestre 1 en tronc commun, note des deux cotes. */
    private function etudiantOriente(ESBTPClasse $specialite, ESBTPClasse $troncCommun, ESBTPMatiere $matiere): ESBTPEtudiant
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $inscription = $this->inscrire($etudiant, $specialite, $this->annee);
        foreach ([[$troncCommun, 'tronc_commun', 1, 1, false], [$specialite, 'specialisation', 2, null, true]] as [$c, $type, $debut, $fin, $actif]) {
            ESBTPInscriptionPhase::create([
                'inscription_id' => $inscription->id,
                'type_phase' => $type,
                'classe_id' => $c->id,
                'filiere_id' => $c->filiere_id,
                'semestre_debut' => $debut,
                'semestre_fin' => $fin,
                'is_active' => $actif,
            ]);
        }
        $this->noterDans($etudiant, $this->evaluation($troncCommun, $matiere, 'semestre1'), 17);
        $this->noterDans($etudiant, $this->evaluation($specialite, $matiere, 'semestre2'), 9);

        return $etudiant;
    }

    /**
     * Note et moyenne d'un eleve NON oriente, posees dans le tronc commun : son
     * calcul unitaire ne les lit pas, le prechargement de la cohorte (qui lit
     * le tronc commun pour l'oriente) doit donc les lui retirer.
     */
    private function camaradeEgareDansLeTroncCommun(ESBTPEtudiant $etudiant, ESBTPClasse $troncCommun, ESBTPMatiere $matiere): void
    {
        $this->noterDans($etudiant, $this->evaluation($troncCommun, $matiere, 'semestre1'), 2);
        // Le job de la note peut déjà avoir créé le résultat : la fixture
        // représente une moyenne manuelle divergente, pas un doublon actif.
        ESBTPResultat::updateOrCreate([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $troncCommun->id,
            'matiere_id' => $matiere->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
        ], ['moyenne' => 1, 'coefficient' => 1]);
    }

    /** ECUE effacee notee, moyenne sur une ECUE, evaluation annulee, autre annee. */
    private function bruitQueLeCalculDoitEcarter(ESBTPClasse $classe, ESBTPEtudiant $etudiant, ESBTPMatiere $matiere): void
    {
        $ue = ESBTPUniteEnseignement::create([
            'name' => 'UE perf', 'code' => 'UE-PERF', 'credit' => 6, 'semestre' => 1, 'is_active' => true,
        ]);
        $ecue = ESBTPMatiere::factory()->create(['unite_enseignement_id' => $ue->id, 'is_active' => true]);

        // Les gardes refusent aujourd'hui ces ecritures : on reproduit un heritage.
        $evaluationEcue = ESBTPEvaluation::withoutEvents(fn () => $this->evaluation($classe, $ecue, 'semestre1'));
        $this->noterDans($etudiant, $evaluationEcue, 3);
        ESBTPResultat::withoutEvents(fn () => ESBTPResultat::create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classe->id,
            'matiere_id' => $ecue->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre2',
            'moyenne' => 4,
            'coefficient' => 1,
        ]));
        $ecue->delete();

        $annulee = $this->evaluation($classe, $matiere, 'semestre1');
        $annulee->update(['status' => 'cancelled']);
        $this->noterDans($etudiant, $annulee, 0.5);

        $autreAnnee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2024-2025', 'start_date' => '2024-09-01', 'end_date' => '2025-07-31', 'is_current' => false,
        ]);
        $this->noterDans($etudiant, $this->evaluation($classe, $matiere, 'semestre2', $autreAnnee), 1);
    }

    private function evaluation(ESBTPClasse $classe, ESBTPMatiere $matiere, string $periode, ?ESBTPAnneeUniversitaire $annee = null): ESBTPEvaluation
    {
        return ESBTPEvaluation::factory()->create([
            'matiere_id' => $matiere->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => ($annee ?? $this->annee)->id,
            'periode' => $periode,
            'coefficient' => 1,
            'bareme' => 20,
            'status' => 'completed',
        ]);
    }

    private function noterDans(ESBTPEtudiant $etudiant, ESBTPEvaluation $evaluation, float $note): void
    {
        ESBTPNote::factory()->create([
            'evaluation_id' => $evaluation->id,
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $evaluation->matiere_id,
            'classe_id' => $evaluation->classe_id,
            'annee_universitaire' => $this->annee->name,
            'note' => $note,
            'valeur' => $note,
            'is_absent' => false,
        ]);
    }

    private function ouvrirLaFiche($etudiant): void
    {
        $this->get(route('esbtp.etudiants.show', $etudiant))->assertOk();
    }

    /** @return array<string, int> nombre de requetes par table lue */
    private function requetesParTable(callable $operation): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $operation();
        } finally {
            $log = DB::getQueryLog();
            DB::disableQueryLog();
        }

        return collect($log)
            ->map(fn ($q) => preg_match('/from `([a-z_]+)`/', $q['query'], $m) ? $m[1] : 'autre')
            ->countBy()
            ->all();
    }
}
