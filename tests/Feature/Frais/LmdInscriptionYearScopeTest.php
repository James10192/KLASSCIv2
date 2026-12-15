<?php

namespace Tests\Feature\Frais;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisConfiguration;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDDomaine;
use App\Models\ESBTPLMDMention;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPNiveauEtude;
use App\Models\User;
use App\Services\ApplicableFraisResolver;
use App\Services\Frais\SouscriptionsObligatoiresManquantes;
use App\Services\FraisScopeResolver;
use Spatie\Permission\Models\Permission;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LmdInscriptionYearScopeTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lmd_scope_uses_the_inscription_year_instead_of_the_reused_class_year(): void
    {
        [$inscription, $configuration, $anneeInscription] = $this->makeLmdInscriptionWithAnnualFee();

        $scope = app(FraisScopeResolver::class)->resolveForInscription($inscription);
        $fee = app(ApplicableFraisResolver::class)
            ->resolveMandatoryFeesForInscription($inscription)
            ->first();

        $this->assertSame(FraisScopeResolver::SYSTEME_LMD, $scope['systeme']);
        $this->assertSame($anneeInscription->id, $scope['annee_universitaire_id']);
        $this->assertNull($scope['filiere_id']);
        $this->assertSame($configuration->parcours_id, $scope['parcours_id']);
        $this->assertNotNull($fee);
        $this->assertTrue($configuration->is($fee['configuration']));
        $this->assertSame(350000.0, $fee['amount']);
    }

    public function test_regeneration_creates_the_lmd_subscription_from_the_inscription_year_barème(): void
    {
        [$inscription, $configuration] = $this->makeLmdInscriptionWithAnnualFee();
        $inscription->status = 'terminée';
        $inscription->save();
        $user = User::findOrFail($inscription->created_by);
        // Même environnement HTTP que RegenerationMontantsFraisTest :
        // installation et abonnement ne sont pas le sujet de ce test.
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        $user->givePermissionTo(
            Permission::findOrCreate('admin.access', 'web'),
            Permission::findOrCreate('inscriptions.edit', 'web'),
            Permission::findOrCreate('inscriptions.edit_completed', 'web'),
        );
        $this->actingAs($user);

        $service = app(SouscriptionsObligatoiresManquantes::class);
        $ordinaryPreview = $service->executer(false, null, [$inscription->id], true, null, null, false);
        $this->assertSame(0, $ordinaryPreview['total_ajouter']);

        $preview = $this->postJson(route('esbtp.inscriptions.frais-manquants.preview'), [
            'inscription_ids' => [$inscription->id],
        ]);
        $preview->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_ajouter', 1)
            ->assertJsonPath('lignes.0.montant', 350000);

        $this->postJson(route('esbtp.inscriptions.frais-manquants.apply'), [
            'inscription_ids' => [$inscription->id],
        ])->assertOk()->assertJsonPath('total_ajouter', 1);

        $subscription = ESBTPFraisSubscription::query()
            ->where('inscription_id', $inscription->id)
            ->where('frais_category_id', $configuration->frais_category_id)
            ->first();

        $this->assertNotNull($subscription);
        $this->assertSame(350000.0, (float) $subscription->amount);
        $this->assertTrue($configuration->is($subscription->fresh()->frais_configuration));
    }

    public function test_legacy_lmd_global_and_annual_override_count_as_one_category(): void
    {
        [$inscription, $annual, $year] = $this->makeLmdInscriptionWithAnnualFee();

        $global = $annual->replicate();
        $global->annee_universitaire_id = null;
        $global->filiere_id = $inscription->filiere_id;
        $global->amount = 150000;
        $global->amount_affecte = 150000;
        $global->save();

        $secondCategory = ESBTPFraisCategory::create([
            'name' => 'Frais de dossier LMD',
            'code' => 'DOSSIER-LMD-OBLIGATOIRE',
            'is_mandatory' => true,
            'is_active' => true,
            'category_type' => 'academic',
            'sort_order' => 2,
            'default_amount' => 0,
            'payment_deadline_days' => 30,
        ]);
        $globalSecond = $global->replicate();
        $globalSecond->frais_category_id = $secondCategory->id;
        $globalSecond->amount = 75000;
        $globalSecond->amount_affecte = 75000;
        $globalSecond->amount_reaffecte = 75000;
        $globalSecond->amount_non_affecte = 75000;
        $globalSecond->save();

        $scope = app(FraisScopeResolver::class)->resolveForInscription($inscription);
        $effective = ESBTPFraisConfiguration::getConfigurationsForScope($scope, $year->id);
        $this->assertCount(2, $effective);
        $this->assertTrue($annual->is($effective->firstWhere('frais_category_id', $annual->frais_category_id)));
        $this->assertTrue($globalSecond->is($effective->firstWhere('frais_category_id', $secondCategory->id)));

        $builder = app(\App\Services\FraisConfigurationPageBuilder::class);
        $expectedByMode = [
            'global' => [
                $global->frais_category_id => $global,
                $secondCategory->id => $globalSecond,
            ],
            'annual' => [
                $annual->frais_category_id => $annual,
                $secondCategory->id => $globalSecond,
            ],
        ];

        foreach ($expectedByMode as $mode => $expectedConfigurations) {
            $card = $builder->build($mode, $year->id)['lmdClasses']->first(
                fn ($card) => (int) $card->scope['parcours_id'] === (int) $annual->parcours_id
                    && (int) $card->scope['niveau_id'] === (int) $annual->niveau_id
            );

            $this->assertNotNull($card);
            $this->assertSame(2, $card->obligatoires_configures);
            $actual = $card->configurations->keyBy('frais_category_id');
            $this->assertCount(2, $actual);

            foreach ($expectedConfigurations as $categoryId => $expected) {
                $this->assertTrue($expected->is($actual->get($categoryId)));
            }
        }
    }

    /**
     * @return array{0: ESBTPInscription, 1: ESBTPFraisConfiguration, 2: ESBTPAnneeUniversitaire}
     */
    private function makeLmdInscriptionWithAnnualFee(): array
    {
        $user = User::factory()->create();
        $ancienneAnnee = ESBTPAnneeUniversitaire::factory()->create();
        $anneeInscription = ESBTPAnneeUniversitaire::factory()->create();
        $niveau = ESBTPNiveauEtude::factory()->create([
            'code' => 'L1',
            'type' => 'Licence',
            'year' => 1,
        ]);
        $filiere = ESBTPFiliere::factory()->create();
        $etudiant = ESBTPEtudiant::factory()->create();

        $domaine = ESBTPLMDDomaine::create([
            'name' => 'Sciences et techniques',
            'code' => 'ST',
            'is_active' => true,
        ]);
        $mention = ESBTPLMDMention::create([
            'name' => 'Travaux Publics',
            'code' => 'TP',
            'domaine_id' => $domaine->id,
            'is_active' => true,
        ]);
        $parcours = ESBTPLMDParcours::create([
            'name' => 'Licence Travaux Publics',
            'code' => 'LTP',
            'mention_id' => $mention->id,
            'filiere_id' => $filiere->id,
            'is_active' => true,
        ]);

        $classe = ESBTPClasse::factory()->create([
            'name' => 'L1 Licence1 Travaux Publics',
            'filiere_id' => $filiere->id,
            'niveau_etude_id' => $niveau->id,
            // La classe est réutilisée : son année historique ne doit pas
            // décider du barème de la nouvelle inscription.
            'annee_universitaire_id' => $ancienneAnnee->id,
            'systeme_academique' => FraisScopeResolver::SYSTEME_LMD,
            'parcours_id' => $parcours->id,
        ]);

        $category = ESBTPFraisCategory::create([
            'name' => 'Scolarité',
            'code' => 'SCOLARITE-LMD-ANNUELLE',
            'is_mandatory' => true,
            'is_active' => true,
            'category_type' => 'academic',
            'sort_order' => 1,
            'default_amount' => 0,
            'payment_deadline_days' => 30,
        ]);

        $configuration = ESBTPFraisConfiguration::create([
            'frais_category_id' => $category->id,
            'systeme_academique' => FraisScopeResolver::SYSTEME_LMD,
            'filiere_id' => null,
            'parcours_id' => $parcours->id,
            'niveau_id' => $niveau->id,
            'annee_universitaire_id' => $anneeInscription->id,
            'amount' => 350000,
            'amount_affecte' => 350000,
            'amount_reaffecte' => 350000,
            'amount_non_affecte' => 350000,
            'payment_deadline_days' => 30,
            'effective_date' => now()->toDateString(),
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $inscription = ESBTPInscription::create([
            'etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $anneeInscription->id,
            'filiere_id' => $filiere->id,
            'niveau_id' => $niveau->id,
            'classe_id' => $classe->id,
            'date_inscription' => now()->toDateString(),
            'type_inscription' => 'première_inscription',
            'status' => 'active',
            'workflow_step' => 'etudiant_cree',
            'affectation_status' => ESBTPInscription::DEFAULT_AFFECTATION_STATUS,
            'montant_scolarite' => 350000,
            'frais_inscription' => 0,
            'created_by' => $user->id,
        ]);

        return [$inscription, $configuration, $anneeInscription];
    }
}
