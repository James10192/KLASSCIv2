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

        // Ce contrôle du guichet exclut uniquement l’installation et le paywall.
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

    private function reserver(?string $precedente = null): string
    {
        $cle = $this->postJson(route('esbtp.inscriptions.versements.reserver', $this->inscription), [
            'submission_token' => $precedente,
        ])->assertOk()->assertJsonPath('state', 'created')->json('submission_token');
        $this->assertTrue(Str::isUuid($cle));

        return $cle;
    }

    public function test_4195_un_autre_poste_retrouve_le_recu_sans_connaitre_la_cle(): void
    {
        $etat = route('esbtp.inscriptions.versements.etat', $this->inscription);
        $reserver = route('esbtp.inscriptions.versements.reserver', $this->inscription);
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $this->getJson($etat)->assertOk()->assertJsonPath('state', 'empty');
        $cle = $this->reserver();
        $donnees = ['submission_token' => $cle] + $this->saisie(100000);
        $initial = $this->postJson($url, $donnees)->assertOk();

        // Réponse perdue. Même caissière sur une nouvelle session, sans UUID.
        $this->flushSession();
        $this->actingAs($this->caissier);
        $this->travel(42)->seconds();
        $confirmation = [
            'state' => 'recorded',
            'numero_recu' => $initial->json('numero_recu'),
            'paiement_id' => $initial->json('paiement_id'),
            'submission_token' => $cle,
        ];
        $this->getJson($etat)->assertOk()->assertJson($confirmation)
            ->assertJsonPath('montant', 100000)
            ->assertHeaderContains('Cache-Control', 'no-store');
        // Un formulaire déjà ouvert qui demande une première clé ne doit pas en recevoir une neuve.
        $this->postJson($reserver)->assertOk()->assertJson($confirmation);
        $this->postJson($url, $donnees)->assertOk()->assertJsonPath('replayed', true);
        $this->assertSame(1, $this->inscription->paiements()->count());
        $this->assertEquals(50000, 150000 - $this->inscription->paiements()->sum('montant'));
    }

    public function test_2700_une_seule_nouvelle_cle_apres_confirmation_du_premier_recu(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $cle = $this->reserver();
        $premier = $this->postJson($url, ['submission_token' => $cle] + $this->saisie(150000))->assertOk();
        $this->travel(507)->seconds();
        $suivante = $this->reserver($cle);
        $this->assertNotSame($cle, $suivante);
        $reserver = route('esbtp.inscriptions.versements.reserver', $this->inscription);
        $this->postJson($reserver, ['submission_token' => $cle])->assertOk()
            ->assertJsonPath('state', 'reserved')->assertJsonPath('submission_token', $suivante);
        $this->postJson($url, ['submission_token' => $suivante] + $this->saisie(80000))
            ->assertUnprocessable()->assertJsonValidationErrors('montant');
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->tenue->id,
            'amount' => 80000,
            'created_by' => $this->caissier->id,
        ]);
        $second = $this->postJson($url, ['submission_token' => $suivante] + $this->saisie(80000, $this->tenue))->assertOk();
        $this->assertNotSame($premier->json('numero_recu'), $second->json('numero_recu'));
        // La confirmation retardée du premier reçu ne lance pas une troisième remise.
        $this->postJson($reserver, ['submission_token' => $cle])->assertOk()
            ->assertJsonPath('state', 'recorded')->assertJsonPath('numero_recu', $second->json('numero_recu'));
        $this->assertSame(2, $this->inscription->paiements()->count());
        $this->assertEquals(230000, $this->inscription->paiements()->sum('montant'));
    }

    public function test_reservation_partagee_avant_ecriture_et_protection_meme_si_le_solde_suffit(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $reserver = route('esbtp.inscriptions.versements.reserver', $this->inscription);
        $cle = $this->reserver();
        $this->travel(1)->day();
        $this->getJson(route('esbtp.inscriptions.versements.etat', $this->inscription))
            ->assertOk()->assertJsonPath('state', 'reserved')->assertJsonPath('submission_token', $cle);
        $this->postJson($reserver)->assertOk()->assertJsonPath('state', 'reserved')->assertJsonPath('submission_token', $cle);
        $this->assertSame(0, $this->inscription->paiements()->count());
        $this->postJson($url, ['submission_token' => null] + $this->saisie(50000))->assertConflict();
        $this->postJson($url, $this->saisie(50000))->assertConflict();
        $donnees = ['submission_token' => $cle] + $this->saisie(50000);
        $premier = $this->postJson($url, $donnees)->assertOk();
        $this->postJson($url, $donnees)->assertOk()->assertJsonPath('paiement_id', $premier->json('paiement_id'));
        $this->postJson($url, $this->saisie(50000))->assertConflict();
        $this->assertSame(1, $this->inscription->paiements()->count());
        $this->assertEquals(50000, $this->inscription->paiements()->sum('montant'));
    }

    public function test_un_autre_agent_ne_peut_ni_consulter_ni_consommer_la_reservation(): void
    {
        $etat = route('esbtp.inscriptions.versements.etat', $this->inscription);
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $cle = $this->reserver();
        $autre = User::factory()->create();
        $autre->givePermissionTo(['admin.access', 'paiements.create', 'inscriptions.view']);
        $this->actingAs($autre);
        $this->getJson($etat)->assertOk()->assertJsonPath('state', 'empty')->assertDontSee($cle);
        $donnees = ['submission_token' => $cle] + $this->saisie(40000);
        $this->postJson($url, $donnees)->assertConflict();
        $this->actingAs($this->caissier);
        $recu = $this->postJson($url, $donnees)->assertOk()->json('numero_recu');
        $this->actingAs($autre);
        $this->getJson($etat)->assertOk()->assertJsonPath('state', 'empty')->assertDontSee($recu);
        $this->actingAs($this->caissier);
        $this->caissier->revokePermissionTo('paiements.create');
        $this->getJson($etat)->assertForbidden();
        $this->postJson(route('esbtp.inscriptions.versements.reserver', $this->inscription))->assertForbidden();
        $this->assertSame(1, $this->inscription->paiements()->count());
    }

    public function test_dernier_recu_avant_migration_et_retrait_ulterieur(): void
    {
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $etat = route('esbtp.inscriptions.versements.etat', $this->inscription);
        $saisie = $this->saisie(50000);
        $premier = $this->postJson($url, $saisie)->assertOk();
        $this->getJson($etat)->assertOk()->assertJsonPath('state', 'recorded')
            ->assertJsonPath('numero_recu', $premier->json('numero_recu'));
        $this->inscription->paiements()->firstOrFail()->delete();
        $this->getJson($etat)->assertOk()->assertJsonPath('state', 'withdrawn');
        $this->postJson($url, $saisie)->assertConflict();
        $this->assertSame(1, $this->inscription->paiements()->withTrashed()->count());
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
