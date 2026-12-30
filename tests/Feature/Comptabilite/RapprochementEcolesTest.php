<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\BuildDashboardDataAction;
use App\Domain\Analytics\DTOs\AnalyticsContext;
use App\Services\Analytics\CashFlowProjectionService;
use App\Domain\Comptabilite\SuiviClasses\SituationClassesService;
use App\DTOs\Comptabilite\ComptabiliteFilters;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\RelanceCalculationService;
use App\Services\Finances\BilanAnnuelInscription;
use App\Services\Frais\MontantsParFrais;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\DossiersAuditFinancier;
use Tests\TestCase;

class RapprochementEcolesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tarifs_hors_dossier_frais_nuls_et_report_anterieur(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-29 12:00:00'));
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
        ]);
        $auteur = User::factory()->create();
        $categorie = ESBTPFraisCategory::factory()->create(['is_mandatory' => true]);
        $classe = ESBTPClasse::factory()->create();
        $inscriptions = collect();
        foreach (['tarif-1' => [313000, 30500], 'tarif-2' => [153000, 50000], 'gratuit-1' => [0, 0], 'gratuit-2' => [0, 0], 'report' => [220000, 0]] as $numero => [$du, $bareme]) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'date_inscription' => today(), 'status' => 'active',
            ]);
            $inscriptions->put($numero, $inscription);
            if ($bareme) {
                ESBTPFraisCategory::factory()->create(['is_mandatory' => true, 'default_amount' => $bareme]);
            }
            ESBTPFraisSubscription::factory()->create([
                'inscription_id' => $inscription->id, 'frais_category_id' => $categorie->id,
                'amount' => $du, 'is_active' => true, 'satisfied_in_kind' => false, 'created_by' => $auteur->id,
            ]);
        }

        $courante = $inscriptions['report'];
        ESBTPPaiement::factory()->pour($courante)->surCategorie($categorie->id)->montant(180000)->create();
        $ancienne = ESBTPInscription::factory()->create(['etudiant_id' => $courante->etudiant_id]);
        $source = ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $ancienne->id, 'frais_category_id' => $categorie->id,
            'amount' => 220000, 'is_active' => true, 'created_by' => $auteur->id,
        ]);
        \App\Models\ESBTPReliquatDetail::create([
            'inscription_source_id' => $ancienne->id, 'inscription_destination_id' => $courante->id,
            'frais_subscription_id' => $source->id, 'montant_attendu' => 220000, 'montant_paye' => 0,
            'montant_reliquat' => 220000, 'montant_regle' => 0, 'statut' => 'actif',
            'date_creation' => now(), 'created_by' => $auteur->id,
        ]);

        $calcul = app(RelanceCalculationService::class)->preloadForInscriptions($inscriptions);
        foreach (['tarif-1' => 313000, 'tarif-2' => 153000, 'gratuit-1' => 0, 'gratuit-2' => 0] as $id => $attendu) {
            $this->assertEquals($attendu, $calcul->calculerTotalDu($inscriptions[$id]), (string) $id);
        }
        $ligne = $calcul->buildRow($courante);
        $this->assertEquals(40000, $ligne->remainingTotal);
        $this->assertEquals(0, $ligne->overdueAmount);
        $this->assertEquals(220000, $ligne->soldeRestant);
        $this->assertEquals(260000, $ligne->resteTotal);

        $tableau = app(BuildDashboardDataAction::class)(new ComptabiliteFilters($annee->id, null, $classe->id), $annee);
        $this->assertEquals(686000, $tableau['totalDue']);
        $this->assertEquals(3, $tableau['countDue']);
        $this->assertEquals(506000, $tableau['totalRemaining']);
        $this->assertEquals(220000, $tableau['totalArrears']);
        $this->assertEquals(220000, $tableau['totalOverdue']);
    }

    public function test_les_fiches_les_classes_et_le_tableau_de_bord_concordent_par_ecole(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-29 12:00:00'));
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-08-31',
        ]);
        $auteur = User::factory()->create();
        $principal = ESBTPFraisCategory::factory()->create(['is_mandatory' => true]);
        $autre = ESBTPFraisCategory::factory()->create(['is_mandatory' => true, 'default_amount' => 30500]);
        $hors = ESBTPFraisCategory::factory()->create(['is_mandatory' => true, 'default_amount' => 50000]);
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');
        $comptable = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        foreach (['comptabilite.access', 'comptabilite.dashboard.view'] as $droit) {
            $comptable->givePermissionTo(Permission::findOrCreate($droit, 'web'));
        }
        $this->actingAs($comptable);

        $dossiers = collect(DossiersAuditFinancier::versements())->groupBy(fn ($v, $cle) => explode(' ', $cle)[0], true);
        foreach ($dossiers as $ecole => $cas) {
            $classe = ESBTPClasse::factory()->create();
            $inscriptions = collect();
            foreach ($cas as $nom => [$du, $net, $regle, $reste]) {
                $inscription = ESBTPInscription::factory()->create([
                    'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                    'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                    'date_inscription' => today(), 'status' => 'active',
                ]);
                $inscriptions->put($nom, $inscription);
                // Deux postes synthétiques reproduisent les agrégats lus sur la fiche.
                foreach ([$principal->id => $regle, $autre->id => $reste] as $id => $montant) {
                    if ($montant > 0) {
                        ESBTPFraisSubscription::factory()->create([
                            'inscription_id' => $inscription->id, 'frais_category_id' => $id,
                            'amount' => $montant, 'is_active' => true, 'satisfied_in_kind' => false,
                            'created_by' => $auteur->id,
                        ]);
                    }
                }
                ESBTPPaiement::factory()->pour($inscription)->surCategorie($principal->id)->montant($regle)->create();
                ESBTPPaiement::factory()->pour($inscription)->surCategorie($hors->id)->montant($net - $regle)->create();
            }

            $imputations = app(MontantsParFrais::class)->netParInscriptionEtFrais($inscriptions->pluck('id')->all());
            $service = app(RelanceCalculationService::class)->preloadForInscriptions($inscriptions);
            foreach ($inscriptions as $nom => $inscription) {
                $etat = $service->getFinancialState($inscription);
                $fiche = BilanAnnuelInscription::calculer(
                    $inscription->fraisSubscriptions, $inscription->paiements, $imputations[$inscription->id]
                );
                foreach (['attendu', 'net_valide', 'regle', 'reste_par_frais',
                    'solde_annuel', 'reste_annuel', 'credit', 'a_ventiler'] as $index => $champ) {
                    $this->assertEquals($cas[$nom][$index], $fiche[$champ], "$nom fiche $champ");
                }
                foreach (['total_due', 'total_paid_validated', 'total_paid', 'remaining_by_fee',
                    'balance', 'remaining_total', 'credit_amount', 'unallocated_amount'] as $index => $champ) {
                    $this->assertEquals($cas[$nom][$index], $etat[$champ], "$nom $champ");
                }
                $this->assertLessThanOrEqual($cas[$nom][5], $etat['overdue_amount'], $nom);
            }
            $contexte = new AnalyticsContext($annee->id, null, $classe->id, null);
            $previsions = app(CashFlowProjectionService::class)->scheduledRevenueByMonth($contexte, 12);
            $this->assertEquals($cas->sum(5), array_sum($previsions), $ecole);

            $tableau = app(BuildDashboardDataAction::class)(new ComptabiliteFilters($annee->id, null, $classe->id), $annee);
            $rapport = app(SituationClassesService::class)->build(['annee' => $annee->id, 'classe' => $classe->id], pagination: false);
            foreach (['totalDue' => 'attendu', 'totalStudentPaid' => 'net_valide', 'totalApplied' => 'regle',
                'totalRemaining' => 'reste_annuel', 'totalCredit' => 'credit', 'totalUnallocated' => 'a_ventiler'] as $cle => $champ) {
                $this->assertEquals($rapport['totaux'][$champ], $tableau[$cle], "$ecole $champ");
            }
            $filtres = ['annee' => $annee->id, 'classe' => $classe->id];
            $reponse = $this->getJson(route('esbtp.comptabilite.dashboard.data', $filtres))
                ->assertOk()->assertJson(collect($tableau)->only([
                    'totalDue', 'totalStudentPaid', 'totalApplied', 'totalRemaining', 'totalCredit', 'totalUnallocated',
                ])->all());
            $this->assertNull($reponse->json('liensRapprochement.classes'));
            $comptable->givePermissionTo(Permission::findOrCreate('comptabilite.suivi_classes.view', 'web'));
            $this->getJson(route('esbtp.comptabilite.dashboard.data', $filtres))
                ->assertOk()->assertJsonPath('liensRapprochement.classes', route('esbtp.comptabilite.suivi-classes.index', $filtres));
            $comptable->revokePermissionTo('comptabilite.suivi_classes.view');

            $this->assertEquals($cas->sum(1), $tableau['totalStudentPaid']);
            $this->assertEquals($cas->sum(2), $tableau['totalApplied']);
            $this->assertEquals($cas->sum(0), $tableau['totalDue']);
            $this->assertEquals($cas->sum(5), $tableau['totalRemaining']);
            $this->assertEquals($cas->sum(7), $tableau['totalUnallocated']);
            $this->assertEquals($cas->sum(6), $tableau['totalCredit']);
        }
    }
}
