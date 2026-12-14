<?php

namespace Tests\Feature\AcademicPilotage;

use App\Http\Controllers\AcademicPilotage\AcademicCoverageController;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPMatiereFilierNiveau;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

/**
 * L'adresse qui sert la couverture d'une classe.
 *
 * Ce qui compte ici n'est pas le contenu — il est teste ailleurs, sur le
 * service — mais l'ordre des operations : le perimetre est verifie AVANT toute
 * lecture de cache, et une ecriture de note fait oublier ce qui etait en cache.
 */
class CouvertureEndpointTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    private User $acteur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLaClasse();

        foreach (['module.academic_pilotage.access', 'academic_health.view', 'academic_pilotage.view_all', 'academic_health.recalculate'] as $nom) {
            Permission::findOrCreate($nom, 'web');
        }

        $superAdmin = Role::findOrCreate('superAdmin', 'web');
        User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()])
            ->assignRole($superAdmin);

        $this->acteur = User::factory()->create([
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        // `view_all` donne le perimetre global : l'acteur voit toutes les classes.
        $this->acteur->givePermissionTo([
            'module.academic_pilotage.access',
            'academic_health.view',
            'academic_pilotage.view_all',
        ]);

        $matiere = ESBTPMatiere::factory()->create(['unite_enseignement_id' => null]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id,
            'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id,
        ]);
    }

    private function demander(?User $acteur = null)
    {
        return $this->actingAs($acteur ?? $this->acteur)->getJson(route(
            'esbtp.pilotage-academique.classes.couverture',
            ['classe' => $this->classe->id, 'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1']
        ));
    }

    public function test_la_couverture_est_servie_et_mise_en_cache(): void
    {
        $reponse = $this->demander()->assertOk();

        self::assertTrue($reponse->json('ok'));
        self::assertSame((int) $this->classe->id, $reponse->json('classe.id'));

        // Le second appel doit trouver la reponse en cache.
        self::assertTrue(Cache::has(
            AcademicCoverageController::cle((int) $this->classe->id, (int) $this->annee->id, 'semestre1')
        ));
    }

    public function test_le_bandeau_ne_requiert_pas_le_module_de_pilotage(): void
    {
        $this->acteur->revokePermissionTo('module.academic_pilotage.access');

        self::assertFalse($this->acteur->can('module.academic_pilotage.access'));
        $this->demander()->assertOk();

        $this->actingAs($this->acteur)->get(route('esbtp.pilotage-academique.index'))
            ->assertForbidden();
    }

    public function test_le_perimetre_seul_ne_donne_pas_acces_a_la_couverture(): void
    {
        $this->acteur->revokePermissionTo('academic_health.view');
        $this->demander()->assertForbidden();
    }

    public function test_une_classe_hors_perimetre_est_refusee(): void
    {
        $intrus = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        // Acces au module, mais aucun perimetre global : sa liste de classes
        // autorisees est vide.
        $intrus->givePermissionTo(['module.academic_pilotage.access', 'academic_health.view']);

        $this->demander($intrus)->assertForbidden();
    }

    public function test_le_perimetre_est_verifie_avant_toute_lecture_de_cache(): void
    {
        // Un acteur legitime remplit le cache.
        $this->demander()->assertOk();
        $cle = AcademicCoverageController::cle((int) $this->classe->id, (int) $this->annee->id, 'semestre1');
        self::assertTrue(Cache::has($cle));

        $intrus = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        $intrus->givePermissionTo(['module.academic_pilotage.access', 'academic_health.view']);

        // Le cache est chaud : si le perimetre etait verifie apres, l'intrus
        // recevrait le contenu mis en cache par quelqu'un d'autre.
        $this->demander($intrus)->assertForbidden();
    }

    public function test_recalculer_force_le_recalcul(): void
    {
        $this->acteur->givePermissionTo('academic_health.recalculate');
        $this->demander()->assertOk();
        $cle = AcademicCoverageController::cle((int) $this->classe->id, (int) $this->annee->id, 'semestre1');
        Cache::put($cle, ['ok' => false, 'message' => 'valeur perimee'], 600);

        $reponse = $this->actingAs($this->acteur)->getJson(route(
            'esbtp.pilotage-academique.classes.couverture',
            [
                'classe' => $this->classe->id,
                'annee_universitaire_id' => $this->annee->id,
                'periode' => 'semestre1',
                'recalculer' => 1,
            ]
        ))->assertOk();

        self::assertTrue($reponse->json('ok'));
    }

    public function test_un_lecteur_ne_peut_pas_forcer_le_recalcul(): void
    {
        $this->demander()->assertOk();
        $cle = AcademicCoverageController::cle((int) $this->classe->id, (int) $this->annee->id, 'semestre1');
        $avant = Cache::get($cle);

        $this->actingAs($this->acteur)->getJson(route(
            'esbtp.pilotage-academique.classes.couverture',
            [
                'classe' => $this->classe->id,
                'annee_universitaire_id' => $this->annee->id,
                'periode' => 'semestre1',
                'recalculer' => 1,
            ]
        ))->assertForbidden();

        self::assertSame($avant, Cache::get($cle));
        $this->demander()->assertOk();
    }

    public function test_la_couverture_individuelle_ne_lit_pas_les_notes_des_autres_et_conserve_zero(): void
    {
        $matiere = $this->matiereConfiguree();
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id, 'niveau_etude_id' => $this->niveau->id,
        ]);
        $etudiant = $this->etudiantInscrit();
        $autre = $this->etudiantInscrit();
        $evaluation = $this->evaluationDe($matiere);
        $evaluation->forceFill(['date_evaluation' => now()->subDay()])->save();
        $this->noter($etudiant, $evaluation, 0);
        $this->noter($autre, $evaluation, 17);
        $inscription = \App\Models\ESBTPInscription::where('etudiant_id', $etudiant->id)->firstOrFail();
        $service = app(\App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService::class);
        $payload = $service->summarize((int) $this->annee->id, 'semestre1', null, (int) $this->classe->id, null, $inscription);

        self::assertTrue($payload['ok']);
        self::assertSame(1, $payload['summary']['students_expected']);
        $ligne = collect($payload['subjects'])->firstWhere('id', $matiere->id);
        self::assertCount(1, $ligne['evaluations'][0]['students']);
        $note = $ligne['evaluations'][0]['students'][0];
        self::assertSame((int) $etudiant->id, $note['student']['id']);
        self::assertSame('numeric', $note['status']);
        self::assertSame(0.0, (float) $note['note']);

        $this->acteur->revokePermissionTo('academic_health.view');
        self::assertNull(app(\App\Services\Reinscription\DiagnosticMaquetteReinscription::class)->pour($inscription, $this->acteur));
    }

    public function test_la_couverture_groupee_est_individuelle_et_sans_requetes_par_eleve(): void
    {
        $matiere = $this->matiereConfiguree();
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id, 'niveau_etude_id' => $this->niveau->id,
        ]);
        $evaluation = $this->evaluationDe($matiere);
        $evaluation->forceFill(['date_evaluation' => now()->subDay()])->save();
        $zero = $this->etudiantInscrit();
        $manquant = $this->etudiantInscrit();
        $horsLot = $this->etudiantInscrit();
        $this->noter($zero, $evaluation, 0);
        $this->noter($horsLot, $evaluation, 17);
        $lire = fn ($ids) => \App\Models\ESBTPInscription::whereIn('etudiant_id', $ids)->get();
        $mesurer = function ($lot) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();
            try {
                $r = app(\App\Services\Reinscription\CouvertureReinscriptionGroupee::class)->pour($lot, $this->acteur);
            } finally {
                $log = \Illuminate\Support\Facades\DB::getQueryLog();
                \Illuminate\Support\Facades\DB::disableQueryLog();
            }
            $nb = collect($log)->filter(fn ($q) => preg_match('/\b(?:esbtp_notes|esbtp_evaluations|esbtp_grade_sheet_entries)\b/i', $q['query']))->count();
            return [$r, $nb];
        };
        [$seul, $nb1] = $mesurer($lire([$zero->id]));
        $lot = $lire([$zero->id, $manquant->id]);
        [$groupe, $nb2] = $mesurer($lot);
        self::assertCount(2, $groupe);
        self::assertSame($nb1, $nb2);
        foreach ($lot as $i) {
            $individuel = app(\App\Services\Reinscription\DiagnosticMaquetteReinscription::class)->pour($i, $this->acteur, false);
            self::assertSame(array_sum(array_column($individuel, 'notes_manquantes')), $groupe[$i->id]['notes_manquantes']);
            self::assertSame(array_sum(array_column($individuel, 'matieres_a_verifier')), $groupe[$i->id]['matieres_a_verifier']);
        }
        self::assertSame(0, $groupe[$lot->firstWhere('etudiant_id', $zero->id)->id]['notes_manquantes']);
        self::assertSame(1, $groupe[$lot->firstWhere('etudiant_id', $manquant->id)->id]['notes_manquantes']);
        $this->acteur->revokePermissionTo('academic_health.view');
        self::assertSame([], app(\App\Services\Reinscription\CouvertureReinscriptionGroupee::class)->pour($lot, $this->acteur));
    }

    public function test_la_couverture_separe_la_journee_en_cours_et_demain_sans_date_sur_colonne(): void
    {
        $matiere = $this->matiereConfiguree();
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id, 'niveau_etude_id' => $this->niveau->id,
        ]);
        $this->etudiantInscrit();
        $aujourdhui = $this->evaluationDe($matiere);
        $demain = $this->evaluationDe($matiere);
        $aujourdhui->forceFill(['date_evaluation' => now()->endOfDay()])->save();
        $demain->forceFill(['date_evaluation' => now()->addDay()->startOfDay()])->save();

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        try {
            $payload = app(\App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService::class)
                ->summarize((int) $this->annee->id, 'semestre1', null, (int) $this->classe->id);
        } finally {
            $log = \Illuminate\Support\Facades\DB::getQueryLog();
            \Illuminate\Support\Facades\DB::disableQueryLog();
        }
        self::assertTrue($payload['ok']);
        $ligne = collect($payload['subjects'])->firstWhere('id', $matiere->id);
        self::assertSame([$aujourdhui->id], array_column($ligne['evaluations'], 'id'));
        self::assertSame(1, $ligne['evaluations_programmees_count']);
        foreach ($log as $query) {
            self::assertDoesNotMatchRegularExpression('/date\s*\(\s*[\x60"]?date_evaluation/i', $query['query']);
        }
    }

    public function test_une_note_enregistree_fait_oublier_le_cache(): void
    {
        $this->demander()->assertOk();
        $cle = AcademicCoverageController::cle((int) $this->classe->id, (int) $this->annee->id, 'semestre1');
        self::assertTrue(Cache::has($cle));

        // Une note qui arrive change ce que la couverture raconte : l'ecran ne
        // doit pas continuer a servir l'etat d'avant.
        $matiere = $this->matiereConfiguree();
        $etudiant = $this->etudiantInscrit();
        $this->noter($etudiant, $this->evaluationDe($matiere));

        self::assertFalse(Cache::has($cle));
    }
}
