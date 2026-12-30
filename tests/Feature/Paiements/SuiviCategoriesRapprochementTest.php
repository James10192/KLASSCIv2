<?php

namespace Tests\Feature\Paiements;

use App\Http\Controllers\ESBTPPaiementController;
use App\Http\Controllers\ESBTPPaiementSuiviController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

class SuiviCategoriesRapprochementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_categories_cartes_et_detail_ajax_utilisent_les_souscriptions_de_l_annee_filtree(): void
    {
        $createur = User::factory()->create();
        $this->actingAs($createur);
        $classe = ESBTPClasse::factory()->create();
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2098-2099', 'start_date' => '2098-09-01',
            'end_date' => '2099-07-31', 'is_current' => false,
        ]);
        $categorie = ESBTPFraisCategory::factory()->create([
            'is_active' => true, 'is_mandatory' => true,
        ]);

        foreach ([[270000, 280000], [220000, 180000], [0, 20000]] as [$du, $versement]) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'status' => 'active',
            ]);
            if ($du) {
                ESBTPFraisSubscription::factory()->create([
                    'inscription_id' => $inscription->id, 'frais_category_id' => $categorie->id,
                    'amount' => $du, 'is_active' => true, 'satisfied_in_kind' => false,
                    'created_by' => $createur->id,
                ]);
            }
            $recu = ESBTPPaiement::factory()->pour($inscription)->surCategorie($categorie->id);
            $recu->montant($versement)->create(['status' => 'validé']);
            $recu->montant(10000)->create(['status' => 'en_attente']);
        }

        $request = Request::create('/suivi', 'GET', ['annee_id' => $annee->id, 'category_id' => $categorie->id]);
        $controller = app(ESBTPPaiementSuiviController::class);
        $data = $controller->suiviCategories($request)->getData();
        $this->assertEquals(490000, $data['detailsCategorie']['montant_total_attendu']);
        $this->assertEquals(450000, $data['detailsCategorie']['montant_total_recu']);
        $this->assertEquals(480000, $data['vueEnsemble']['net_valide']);
        $this->assertEquals(40000, $data['vueEnsemble']['reste_annuel']);
        $this->assertEquals(30000, $data['vueEnsemble']['credit']);

        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $refresh = $controller->suiviCategoriesRefresh($request)->getData(true);
        $this->assertStringContainsString('450 000', $refresh['content']);
        $response = app(ESBTPPaiementController::class)->loadStudentsByStatut($request, 'en_retard');
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertSame(1, $response->getData()->total);
        $this->assertStringContainsString('40 000', $response->getData()->html);
    }
}
