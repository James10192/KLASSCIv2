<?php

namespace Tests\Feature\Etudiants;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPClasse;
use Illuminate\Support\Facades\DB;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * La fiche etudiant rendue pour un profil pedagogique.
 *
 * Constate sur esbtp-abidjan (septembre 2026) : un directeur des etudes, sans
 * aucune permission financiere, lisait sur la fiche le montant paye, le
 * pourcentage regle et tout l'onglet Finances, alors que /esbtp/paiements lui
 * repondait 403.
 */
class FicheEtudiantFinancesMasqueesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('superAdmin', 'web');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);

        foreach (['admin.access', 'students.view', 'paiements.view', 'paiements.create'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Cache::flush();

        ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
    }

    private function ficheVuePar(array $permissions): string
    {
        $user = User::factory()->create();
        $user->givePermissionTo($permissions);
        $etudiant = ESBTPEtudiant::factory()->create();

        return $this->actingAs($user->fresh())
            ->get(route('esbtp.etudiants.show', $etudiant))
            ->assertOk()
            ->getContent();
    }

    public function test_les_classes_de_reparation_ne_sont_chargees_que_pour_un_doublon(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', 'students.view']);
        $etudiant = ESBTPEtudiant::factory()->create();
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        $classes = ESBTPClasse::factory()->count(2)->create([
            'annee_universitaire_id' => $annee->id,
            'systeme_academique' => 'BTS',
            'is_active' => true,
        ]);
        $niveauLmd = \App\Models\ESBTPNiveauEtude::factory()->create(['type' => 'Licence', 'year' => 1]);
        $lmd = ESBTPClasse::factory()->create([
            'niveau_etude_id' => $niveauLmd->id,
            'annee_universitaire_id' => $annee->id,
            'systeme_academique' => 'LMD',
            'is_active' => true,
        ]);
        $this->assertSame('LMD', $lmd->fresh()->systeme_academique);
        $inscrire = fn ($classe) => ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $annee->id,
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
        ]);
        $inscrire($classes[0]);
        $this->actingAs($user->fresh());
        $url = route('esbtp.etudiants.show', $etudiant);
        $db = DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $ordinaire = $this->get($url)->assertOk();
            $queries = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $ordinaire->assertViewHas('inscriptionRepairClasses', fn ($c) => $c->isEmpty());
        $ordinaire->assertDontSee('id="inscriptionRepairPanel"', false);
        $this->assertCount(0, array_filter($queries, static function (array $q): bool {
            $sql = strtolower($q['query']);
            return str_contains($sql, 'esbtp_classes') && str_contains($sql, 'places_totales')
                && str_contains($sql, 'places_occupees') && str_contains($sql, 'order by');
        }));

        $inscrire($classes[1]);
        $this->get($url)->assertOk()
            ->assertViewHas('inscriptionRepairClasses', fn ($c) =>
                $c->contains('id', $classes[0]->id) && $c->contains('id', $classes[1]->id)
                && ! $c->contains('id', $lmd->id))
            ->assertSee('id="inscriptionRepairPanel"', false);
    }

    public function test_les_relations_de_parcours_bts_sont_chargees_en_un_lot_sur_la_fiche(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $filiere = \App\Models\ESBTPFiliere::factory()->create(['is_tronc_commun' => true, 'semestres_tronc_commun' => 1]);
        $niveau = \App\Models\ESBTPNiveauEtude::factory()->create(['type' => 'BTS', 'year' => 1]);
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
            $classe = ESBTPClasse::factory()->create([
                'filiere_id' => $filiere->id, 'niveau_etude_id' => $niveau->id,
                'annee_universitaire_id' => $annee->id, 'systeme_academique' => 'BTS',
            ]);
            $inscription = ESBTPInscription::factory()->create([
                'etudiant_id' => $etudiant->id, 'classe_id' => $classe->id,
                'filiere_id' => $filiere->id, 'niveau_id' => $niveau->id,
                'annee_universitaire_id' => $annee->id,
            ]);
            $ids[] = $inscription->id;
            \App\Models\ESBTPInscriptionPhase::create([
                'inscription_id' => $inscription->id, 'classe_id' => $classe->id,
                'filiere_id' => $filiere->id, 'type_phase' => 'tronc_commun',
                'semestre_debut' => 1, 'semestre_fin' => 1, 'is_active' => true,
            ]);
        }

        $presenter = app(\App\Domain\BtsTroncCommun\BtsUiPresenter::class);
        $attendus = [];
        foreach ($ids as $id) {
            $attendus[$id] = $presenter->forInscription(ESBTPInscription::findOrFail($id))['timeline'];
        }
        $fiche = $etudiant->fresh(['inscriptions']);
        $db = DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $presenter->attacherAuxInscriptions($fiche);
            $requetes = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $phases = array_filter($requetes, fn ($q) => str_contains(strtolower($q['query']), 'esbtp_inscription_phases'));
        $this->assertCount(1, $phases);
        foreach ($fiche->inscriptions as $inscription) {
            $this->assertSame($attendus[$inscription->id], $inscription->bts_journey_ui['timeline']);
            $this->assertTrue($inscription->relationLoaded('phases'));
        }
    }

    public function test_un_profil_sans_permission_financiere_ne_voit_aucune_finance(): void
    {
        $html = $this->ficheVuePar(['admin.access', 'students.view']);

        $this->assertStringNotContainsString('data-tab="finances"', $html);
        $this->assertStringNotContainsString('id="tab-finances"', $html);
        $this->assertStringNotContainsString('Payé (FCFA)', $html);
        $this->assertStringNotContainsString('Paiements réglés', $html);
    }

    public function test_un_profil_financier_voit_l_onglet_finances(): void
    {
        $html = $this->ficheVuePar(['admin.access', 'students.view', 'paiements.view']);

        $this->assertStringContainsString('data-tab="finances"', $html);
        $this->assertStringContainsString('id="tab-finances"', $html);
    }


    public function test_la_situation_globale_est_secondaire_et_les_autres_annees_restent_accessibles(): void
    {
        $html = $this->ficheVuePar(['admin.access', 'students.view', 'paiements.view']);
        $this->assertStringContainsString('id="fin-global-multi"', $html);
        $this->assertStringContainsString('Situation financière sur toutes les inscriptions', $html);
        $this->assertTrue(strpos($html, 'fin-reference-empty') !== false || strpos($html, 'class="fin-hero"') !== false);
    }

    public function test_une_ancienne_inscription_a_solder_peut_ouvrir_la_modale_de_paiement(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', 'students.view', 'paiements.view', 'paiements.create']);
        $etudiant = ESBTPEtudiant::factory()->create();
        $ancienne = ESBTPAnneeUniversitaire::factory()->create([
            'is_current' => false,
            'name' => '2024-2025',
        ]);
        $inscription = ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $ancienne->id,
        ]);
        $categorie = ESBTPFraisCategory::factory()->create(['name' => 'Scolarite historique']);

        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $inscription->id,
            'frais_category_id' => $categorie->id,
            'amount' => 100000,
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $html = $this->actingAs($user->fresh())
            ->get(route('esbtp.etudiants.show', $etudiant))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="etudiantPaymentModal"', $html);
        $this->assertStringContainsString(
            'onclick="prepareEtudiantPaymentModal('.$inscription->id.', true)"',
            $html
        );
        $this->assertStringContainsString('Enregistrer un paiement', $html);
    }
}
