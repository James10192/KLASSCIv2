<?php

namespace Tests\Feature\Dashboard;

use App\Domain\Comptabilite\TableauDeBord\IndicateursWidgetsFinanciers;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ESBTP\MesPaiementsController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\Chatbot\Tools\GetDashboardKpisTool;
use App\Services\Finances\ResumeEtudiant;
use App\Services\UnpaidStudentCountService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IndicateursFinanciersTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reste_individuel_et_caisse_du_mois_distinguent_les_credits_et_les_reliquats(): void
    {
        $this->travelTo(now()->setDate(2036, 11, 12));
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2036-2037', 'start_date' => '2036-09-01',
            'end_date' => '2037-07-31', 'is_current' => true,
        ]);
        ESBTPAnneeUniversitaire::flushCurrentCache();
        $classe = ESBTPClasse::factory()->create();
        $categorie = ESBTPFraisCategory::factory()->create(['is_active' => true, 'is_mandatory' => true]);
        $createur = User::factory()->create();
        foreach ([[270000, 280000], [220000, 180000]] as [$du, $versement]) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'status' => 'active',
            ]);
            ESBTPFraisSubscription::factory()->create([
                'inscription_id' => $inscription->id, 'frais_category_id' => $categorie->id,
                'amount' => $du, 'is_active' => true, 'satisfied_in_kind' => false,
                'created_by' => $createur->id,
            ]);
            $paiements = ESBTPPaiement::factory()->pour($inscription)->surCategorie($categorie->id);
            $paiements->montant($versement)->create();
            $paiements->montant(80000)->enAttente()->create();
            $resume = app(ResumeEtudiant::class)->pour($inscription);
            $this->assertEquals($du, $resume['du']);
            $this->assertEquals($versement, $resume['paye']);
            $this->assertEquals(max(0, $versement - $du), $resume['credit']);
            $this->assertEquals(max(0, $du - $versement), $resume['courant']);
        }

        $paiements->montant(20000)->reliquat()->create();
        $paiements->montant(10000)->create(['date_paiement' => today()->subMonth()->toDateString()]);
        $paiements->montant(5000)->create(['date_paiement' => today()->addDay()->toDateString()]);
        $paiements->montant(2000)->create(['nature' => 'avoir', 'avoir_kind' => 'refund']);
        $widgets = app(IndicateursWidgetsFinanciers::class);
        $this->assertEquals(478000, $widgets->encaissementsDuMois()->sum('total'));
        $this->assertEquals(4, $widgets->encaissementsDuMois()->sum('count'));
        $this->assertEquals(27000, $widgets->resteAnnuel($annee->id));

        foreach (['month-total' => '478 000', 'by-mode' => '478 000', 'outstanding-balance' => '27 000'] as $nom => $valeur) {
            $this->view('dashboard.widgets.paiements-'.$nom, [
                'widget' => ['label' => 'Paiements'],
                'financesWidgets' => $widgets,
            ])->assertSee($valeur);
        }

        $precedente = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2035-2036', 'start_date' => '2035-09-01',
            'end_date' => '2036-07-31', 'is_current' => false,
        ]);
        $ancienne = ESBTPInscription::factory()->create([
            'etudiant_id' => $inscription->etudiant_id,
            'classe_id' => $classe->id, 'annee_universitaire_id' => $precedente->id,
            'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
            'status' => 'active',
        ]);
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $ancienne->id, 'frais_category_id' => $categorie->id,
            'amount' => 17000, 'is_active' => true, 'satisfied_in_kind' => false,
            'created_by' => $createur->id,
        ]);
        ESBTPPaiement::factory()->pour($ancienne)->montant(7000)->create();
        $this->assertEquals(478000, app(IndicateursWidgetsFinanciers::class)->encaissementsDuMois()->sum('total'));
        $this->actingAs($createur);
        $inscription->etudiant->forceFill(['user_id' => $createur->id])->save();
        $vue = app(MesPaiementsController::class)->index(request());
        $kpis = $vue->getData()['kpiStats'];
        $this->assertEquals(193000, $kpis['totalPaye']);
        $this->assertEquals(27000, $kpis['resteAnnuel']);
        $this->assertEquals(10000, $kpis['arrieres']);
        $this->assertEquals(37000, $kpis['resteDu']);

        $methode = new \ReflectionMethod(DashboardController::class, 'financesInscription');
        $finances = $methode->invoke(app(DashboardController::class), $inscription);
        $this->assertEquals(193000, $finances['total_paye']);
        $this->assertEquals(37000, $finances['reste_du']);
        $this->assertEquals(27000, $finances['reste_annuel']);
        $this->assertEquals(10000, $finances['arrieres']);

        $autorise = new class {
            public function can(string $permission): bool
            {
                return $permission === 'finances.etudiants.voir';
            }
        };
        $outil = app(GetDashboardKpisTool::class);
        $kpisEcole = $outil->execute(['focus' => 'finance'], $autorise)['kpis'];
        $this->assertSame('493 000 FCFA', $kpisEcole['total_paiements']);
        $this->assertEquals(2, $kpisEcole['paiements_en_attente']);
        $this->assertArrayNotHasKey('total_paiements', $outil->execute(['focus' => 'finance'], null)['kpis']);

        $compteur = app(UnpaidStudentCountService::class);
        $this->assertSame(1, $compteur->count($annee->id));
        $this->assertSame(1, $compteur->count($precedente->id));
        // Un versement sans catégorie solde le dossier sans solder ses postes.
        $paiements->surCategorie(null)->montant(27000)->create();
        $this->assertSame(0, $compteur->count());
        $this->assertEquals(0, $widgets->resteAnnuel($annee->id));
        $this->assertSame(1, $compteur->count($precedente->id));
    }
}
