<?php

namespace Tests\Feature\Inscriptions;

use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RepriseVersementTest extends TestCase
{
    use DatabaseTransactions;

    private User $caissier;

    private ESBTPInscription $inscription;

    private ESBTPFraisCategory $scolarite;

    private ESBTPFraisCategory $tenue;

    protected function setUp(): void
    {
        parent::setUp();

        // Deux middlewares hors sujet renverraient la requête ailleurs :
        // l'assistant d'installation et le paywall, qui interroge l'API du SaaS
        // maître. Neutralisés nommément — `withoutMiddleware()` sans argument
        // désactiverait aussi la résolution des routes.
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);

        Permission::findOrCreate('admin.access', 'web');
        Permission::findOrCreate('paiements.create', 'web');
        Permission::findOrCreate('paiements.validate', 'web');
        Cache::flush();

        $this->caissier = User::factory()->create();
        Permission::findOrCreate('inscriptions.view', 'web');
        // Lire le reste dû passe par le groupe de consultation des inscriptions.
        $this->caissier->givePermissionTo(['admin.access', 'paiements.create', 'inscriptions.view']);
        $this->actingAs($this->caissier);

        $classe = ESBTPClasse::factory()->create();
        $this->inscription = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'annee_universitaire_id' => $classe->annee_universitaire_id,
            'created_by' => $this->caissier->id,
        ]);

        $this->scolarite = ESBTPFraisCategory::factory()->ordre(1)->create(['name' => 'Scolarite']);
        $this->tenue = ESBTPFraisCategory::factory()->ordre(2)->create(['name' => 'Tenue']);

        // L'étudiant doit la scolarité. Il n'est PAS souscrit à la tenue.
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->scolarite->id,
            'amount' => 150000,
            'created_by' => $this->caissier->id,
        ]);
    }

    public function test_reprise_4195_apres_perte_de_la_reponse(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $data = $this->saisie(100000);
        $verification = route('esbtp.inscriptions.versements.verifier', [$this->inscription, $data['submission_token']]);
        $this->getJson($verification)->assertNotFound();

        $initial = $this->postJson($url, $data)->assertOk()->assertJsonPath('replayed', false);
        $id = $initial->json('paiement_id');
        $this->assertNotEmpty($initial->json('numero_recu'));
        $this->travel(42)->seconds();

        $this->getJson($verification)->assertOk()->assertJsonPath('paiement_id', $id);
        $this->postJson($url, $data)->assertOk()->assertJsonPath('paiement_id', $id)
            ->assertJsonPath('numero_recu', $initial->json('numero_recu'))->assertJsonPath('replayed', true);
        $this->postJson($url, $this->saisie(100000))->assertStatus(422)->assertJsonValidationErrors('montant');
        $this->assertSame(1, $this->inscription->paiements()->count());
        $this->assertEquals(50000, 150000 - $this->inscription->paiements()->sum('montant'));
    }

    public function test_2700_deux_remises_distinctes_sur_des_frais_exigibles(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $premier = $this->postJson($url, $this->saisie(150000))->assertOk();
        $this->travel(507)->seconds();
        $this->postJson($url, $this->saisie(80000))->assertStatus(422);
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->tenue->id,
            'amount' => 80000,
            'created_by' => $this->caissier->id,
        ]);
        $second = $this->postJson($url, $this->saisie(80000, $this->tenue))->assertOk();
        $this->assertNotSame($premier->json('numero_recu'), $second->json('numero_recu'));
        $this->assertEquals(230000, $this->inscription->paiements()->sum('montant'));
    }

    public function test_deux_remises_identiques_immediates_et_reprise_a_solde_nul(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $data = $this->saisie(75000);
        $first = $this->postJson($url, $data)->assertOk();
        $autre = array_replace($data, ['submission_token' => (string) Str::uuid()]);
        $second = $this->postJson($url, $autre)->assertOk();
        $this->assertNotSame($first->json('numero_recu'), $second->json('numero_recu'));
        $this->postJson($url, $data)->assertOk()->assertJsonPath('paiement_id', $first->json('paiement_id'));
        $this->assertSame(2, $this->inscription->paiements()->count());
    }

    public function test_cle_personnelle_et_non_reutilisable_apres_modification_ou_retrait(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $data = $this->saisie(30000);
        $this->postJson($url, $data)->assertOk();
        $this->postJson($url, array_replace($data, ['montant' => 20000]))->assertConflict();
        $this->postJson($url, array_replace($data, ['validate_payment' => true]))->assertConflict();
        $autre = User::factory()->create();
        $autre->givePermissionTo(['admin.access', 'paiements.create', 'inscriptions.view']);
        $this->actingAs($autre);
        $this->getJson(route('esbtp.inscriptions.versements.verifier', [$this->inscription, $data['submission_token']]))->assertNotFound();
        $this->postJson($url, $data)->assertConflict();
        $this->actingAs($this->caissier);
        $this->inscription->paiements()->firstOrFail()->delete();
        $this->postJson($url, $data)->assertConflict();
        $this->assertSame(1, $this->inscription->paiements()->withTrashed()->count());
    }

    public function test_reference_invalide_avant_toute_ecriture(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $data = array_replace($this->saisie(20000), ['submission_token' => 'invalide']);
        $this->postJson($url, $data)->assertStatus(422)->assertJsonValidationErrors('submission_token');
        $this->assertSame(0, $this->inscription->paiements()->count());
    }

    public function test_rejet_corrige_avec_la_meme_cle(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $data = $this->saisie(250000);
        $this->postJson($url, $data)->assertStatus(422);
        $data['montant'] = 50000;
        $this->postJson($url, $data)->assertOk();
        $this->assertSame(1, $this->inscription->paiements()->count());
    }

    private function saisie(int $montant, ?ESBTPFraisCategory $categorie = null): array
    {
        return [
            'submission_token' => (string) Str::uuid(),
            'montant' => $montant,
            'fee_category_id' => ($categorie ?? $this->scolarite)->id,
            'mode_paiement' => 'especes',
            'date_paiement' => now()->toDateString(),
        ];
    }
}
