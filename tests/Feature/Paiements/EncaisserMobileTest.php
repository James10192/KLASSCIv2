<?php

namespace Tests\Feature\Paiements;

use App\Enums\CashSessionStatus;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPCashSession;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Encaisser en pas-a-pas plein ecran (shell mobile, profil caissier).
 *
 * L'ecran mobile n'a AUCUN endpoint d'ecriture a lui : il envoie les memes
 * champs au meme store() que le formulaire de bureau, en fetch JSON. Ce que
 * l'on verifie ici, c'est donc la frontiere : la page rend bien le pas-a-pas
 * a cote du DOM de bureau, store() repond en JSON quand on le lui demande
 * (avec de quoi aller au recu), et le formulaire classique garde sa
 * redirection.
 */
class EncaisserMobileTest extends TestCase
{
    use DatabaseTransactions;

    private User $caissier;

    private ESBTPInscription $inscription;

    private ESBTPFraisCategory $scolarite;

    private ESBTPFraisCategory $tenue;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);

        Permission::findOrCreate('admin.access', 'web');
        Permission::findOrCreate('paiements.create', 'web');
        Permission::findOrCreate('paiements.create.mobile_money', 'web');
        Permission::findOrCreate('paiements.create.non_cash', 'web');
        Permission::findOrCreate('paiements.create.prise_en_charge', 'web');
        Permission::findOrCreate('paiements.validate', 'web');
        // Le profil mobile « caissier » se deduit de cette permission.
        Permission::findOrCreate('module.caisse.access', 'web');
        SettingsHelper::setOrCreate('comptabilite.period_locked_until', '', 'comptabilite', 'string');
        Cache::flush();

        $this->caissier = User::factory()->create();
        $this->caissier->givePermissionTo(['admin.access', 'paiements.create', 'module.caisse.access']);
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
        $this->doit($this->scolarite, 150000);
        $this->doit($this->tenue, 100000);
    }

    public function test_la_page_rend_le_pas_a_pas_mobile_a_cote_du_formulaire_de_bureau(): void
    {
        $reponse = $this->get(route('esbtp.paiements.create'));

        $reponse->assertOk()
            // Les deux DOM cohabitent, chacun derriere sa bascule.
            ->assertSee('m-only-desktop', false)
            ->assertSee('m-only-mobile m-screen mab-screen', false)
            ->assertSee('window.mabEncaisser', false)
            ->assertSee('data-m-sheet="mab-abandon"', false)
            ->assertSee('Solder tout')
            // Le mode especes est propose a qui porte paiements.create.
            ->assertSee('data-canon="especes"', false)
            // Le formulaire de bureau est toujours la, intact.
            ->assertSee('id="payment-form"', false)
            ->assertSee('js/payment-intent.js', false)
            ->assertSee('window.KlassciPaymentIntent.send(', false)
            ->assertSee('await intent.send(', false)
            // Bureau et mobile portent tous deux une date modifiable.
            ->assertSee('name="date_paiement"', false)
            ->assertSee('x-model="datePaiement"', false)
            ->assertSee('Date réelle du versement')
            ->assertSee('Aujourd’hui');
    }

    public function test_le_montant_propose_se_remplace_au_premier_chiffre(): void
    {
        // Incident ISLG (septembre 2026) : le reste dû etait pre-rempli, et le
        // premier chiffre tape s'y ajoutait. 120 000 puis « 25 000 » donnait
        // 12 000 025 000 FCFA, que l'ecran proposait d'encaisser.
        $reponse = $this->get(route('esbtp.paiements.create'));

        $reponse->assertOk()
            ->assertSee('let v = this.propose ? 0 : Math.round(this.montant);', false)
            ->assertSee('Tout le reste dû est proposé. Tapez un chiffre pour saisir un autre montant.')
            // Le recapitulatif precede les modes, qui sont des tuiles.
            ->assertSeeInOrder(['class="mab-recap"', 'class="mab-modes"'], false);
    }

    public function test_le_formulaire_de_bureau_n_invente_plus_de_tranches(): void
    {
        // Les suggestions de 25 000 et 50 000 FCFA etaient ecrites en dur,
        // quel que soit le tarif de l'ecole.
        $this->get(route('esbtp.paiements.create'))
            ->assertOk()
            ->assertDontSee('Tranche 25,000', false)
            ->assertDontSee('Tranche 50,000', false)
            ->assertSeeInOrder(['class="pc-main"', 'class="pc-aside"', 'id="submit-section"'], false);
    }

    public function test_la_page_pre_remplie_depuis_une_fiche_porte_l_inscription_dans_la_configuration(): void
    {
        $reponse = $this->get(route('esbtp.paiements.create', [
            'etudiant_id' => $this->inscription->etudiant_id,
            'inscription_id' => $this->inscription->id,
        ]));

        // La configuration arrive dans un attribut HTML echappe : les guillemets
        // JSON y sont des &quot;.
        $reponse->assertOk()
            ->assertSee('&quot;inscription&quot;:{&quot;id&quot;:'.$this->inscription->id, false);
    }

    public function test_la_preselection_explicite_ne_charge_pas_l_historique_des_inscriptions(): void
    {
        $reponse = $this->get(route('esbtp.paiements.create', [
            'etudiant_id' => $this->inscription->etudiant_id,
            'inscription_id' => $this->inscription->id,
        ]))->assertOk();

        $this->assertFalse($reponse->viewData('etudiant')->relationLoaded('inscriptions'));
        $this->assertSame($this->inscription->id, $reponse->viewData('inscription')->id);
        $this->assertTrue($reponse->viewData('inscription')->relationLoaded('classe'));
        $reponse->assertSee('&quot;inscription&quot;:{&quot;id&quot;:'.$this->inscription->id, false);
    }

    public function test_la_preselection_par_etudiant_conserve_le_choix_de_l_inscription(): void
    {
        $reponse = $this->get(route('esbtp.paiements.create', [
            'etudiant_id' => $this->inscription->etudiant_id,
        ]))->assertOk();

        $inscription = $reponse->viewData('inscription');
        $this->assertSame($this->inscription->id, $inscription->id);
        $this->assertSame($reponse->viewData('etudiant'), $inscription->etudiant);
        $this->assertFalse($reponse->viewData('etudiant')->relationLoaded('inscriptions'));
        $reponse->assertSee('&quot;inscription&quot;:{&quot;id&quot;:'.$this->inscription->id, false);
    }

    public function test_sans_le_droit_especes_seuls_les_modes_mobiles_sont_proposes(): void
    {
        $mobile = User::factory()->create();
        $mobile->givePermissionTo(['admin.access', 'paiements.create.mobile_money', 'module.caisse.access']);

        $reponse = $this->actingAs($mobile)->get(route('esbtp.paiements.create'));

        $reponse->assertOk()
            ->assertSee('data-canon="wave"', false)
            ->assertDontSee('data-canon="especes"', false)
            ->assertDontSee('data-canon="cheque"', false);
    }

    /**
     * Le comptable « hors espèces » (septembre 2026, ISLG et USAT) : il n'a ni
     * la caisse ni `paiements.create`, et ne trouvait plus l'écran. Il le voit
     * dans son menu, y trouve tous les modes sauf les espèces, et les espèces
     * lui restent refusées à l'enregistrement.
     */
    public function test_agent_prise_en_charge_ne_voit_que_ce_mode_et_ne_peut_pas_poster_des_especes(): void
    {
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.prise_en_charge']);
        $this->actingAs($agent)->get(route('esbtp.paiements.create'))
            ->assertOk()
            ->assertSee('data-canon="prise_en_charge"', false)
            ->assertDontSee('data-canon="mairie"', false)
            ->assertDontSee('data-canon="especes"', false)
            ->assertDontSee('data-canon="wave"', false);
        $this->postJson(route('esbtp.paiements.store'), $this->versement(10000))->assertForbidden();
        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_options_financeurs_caisse_bornees_et_reservees_au_mode_autorise(): void
    {
        $url = route('esbtp.paiements.financeurs.options');
        $catalogue = app(\App\Services\OrganismesFinanceursService::class);
        $actif = $catalogue->creer(['nom' => 'ONG recherche caisse', 'code' => 'ong_recherche_caisse']);
        $archive = $catalogue->creer(['nom' => 'ONG recherche archive', 'code' => 'ong_recherche_archive']);
        $catalogue->definirActif($archive->id, false);
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.prise_en_charge']);
        $this->actingAs($agent)->getJson($url.'?q=ONG%20recherche&selected='.$archive->id)->assertOk()
            ->assertJsonCount(1, 'results')->assertJsonPath('results.0.id', (string) $actif->id);
        $this->get(route('esbtp.paiements.create'))->assertOk()
            ->assertSee('data-financeur-picker', false)
            ->assertSee('data-canon="prise_en_charge"', false);
        $mobile = User::factory()->create();
        $mobile->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.mobile_money']);
        $this->actingAs($mobile)->getJson($url)->assertForbidden();
        $this->get(route('esbtp.paiements.create'))->assertOk()->assertDontSee('data-financeur-picker', false);
    }

    public function test_prise_en_charge_exige_un_organisme_actif_et_reste_en_attente(): void
    {
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.prise_en_charge']);
        $catalogue = app(\App\Services\OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG caisse', 'code' => 'ong_caisse']);
        $autre = $catalogue->creer(['nom' => 'Fondation caisse', 'code' => 'fondation_caisse']);
        $this->actingAs($agent);
        $url = route('esbtp.paiements.store');
        $payload = array_replace($this->versement(10000), [
            'mode_paiement' => 'prise_en_charge', 'organisme_financeur_id' => $ong->id,
        ]);
        $this->postJson($url, array_replace($payload, ['organisme_financeur_id' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('organisme_financeur_id');
        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, $payload)->assertOk();
        $this->postJson($url, array_replace($payload, ['organisme_financeur_id' => $autre->id]))->assertOk();
        $this->assertSame(2, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
        $this->assertDatabaseHas('esbtp_paiements', [
            'inscription_id' => $this->inscription->id, 'organisme_financeur_id' => $ong->id,
            'organisme_financeur_libelle' => 'ONG caisse', 'status' => 'en_attente', 'validateur_id' => null,
        ]);
        $catalogue->definirActif($ong->id, false);
        $this->postJson($url, array_replace($payload, ['montant' => 11000]))
            ->assertUnprocessable()->assertJsonValidationErrors('organisme_financeur_id');
        $mobile = User::factory()->create();
        $mobile->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.mobile_money']);
        $this->actingAs($mobile)->postJson($url, $payload)->assertForbidden();
    }

    public function test_le_store_verrouille_inscription_avant_doublon_et_libere_la_transaction(): void
    {
        $niveau = DB::transactionLevel();
        $queries = [];
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        $url = route('esbtp.paiements.store');
        $payload = $this->versement(255000);
        $premier = $this->postJson($url, $payload)->assertOk();
        $this->assertSame($niveau, DB::transactionLevel());

        if (DB::getDriverName() === 'mysql') {
            $verrou = collect($queries)->search(fn ($sql) => str_contains($sql, 'esbtp_inscriptions') && str_contains($sql, 'for update'));
            $doublon = collect($queries)->search(fn ($sql) => str_contains($sql, 'esbtp_paiements') && str_contains($sql, 'created_at') && str_contains($sql, 'created_by'));
            $this->assertNotFalse($verrou);
            $this->assertNotFalse($doublon);
            $this->assertLessThan($doublon, $verrou);
        }

        $this->postJson($url, $payload)->assertOk()
            ->assertJsonPath('paiement.id', $premier->json('paiement.id'));
        $this->assertSame($niveau, DB::transactionLevel());

        $autre = User::factory()->create();
        $autre->givePermissionTo(['admin.access', 'paiements.create', 'module.caisse.access']);
        $this->actingAs($autre)->postJson($url, $payload)->assertUnprocessable();
        $this->assertSame($niveau, DB::transactionLevel());
        $this->assertSame(1, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_reprise_du_guichet_apres_perte_de_reponse_quand_le_solde_est_epuise(): void
    {
        $url = route('esbtp.paiements.store');
        $saisie = $this->versement(250000) + ['submission_token' => (string) Str::uuid()];
        $premier = $this->postJson($url, $saisie)->assertOk()->assertJsonPath('replayed', false);
        $id = $premier->json('paiement.id');
        $this->travel(2)->minutes();

        $this->postJson($url, $saisie)->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('paiement_id', $id)
            ->assertJsonPath('paiement.numero_recu', $premier->json('paiement.numero_recu'));
        $this->post($url, $saisie)->assertRedirect(route('esbtp.paiements.show', $id));
        $this->assertSame(1, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_le_guichet_ne_contourne_pas_une_reservation_avec_une_cle_absente_ou_aleatoire(): void
    {
        $url = route('esbtp.paiements.store');
        $cle = $this->postJson(route('esbtp.inscriptions.versements.reserver', $this->inscription))
            ->assertOk()->assertJsonPath('state', 'created')->json('submission_token');
        $this->postJson($url, $this->versement(50000))->assertConflict();
        $this->postJson($url, $this->versement(50000) + ['submission_token' => (string) Str::uuid()])->assertConflict();
        $this->assertSame(0, $this->inscription->paiements()->count());
        $initial = $this->postJson($url, $this->versement(50000) + ['submission_token' => $cle])->assertOk();
        $this->getJson(route('esbtp.inscriptions.versements.etat', $this->inscription))->assertOk()
            ->assertJsonPath('state', 'recorded')->assertJsonPath('numero_recu', $initial->json('numero_recu'));
        $this->assertSame(1, $this->inscription->paiements()->count());
    }

    public function test_le_guichet_refuse_une_reference_mal_formee(): void
    {
        $this->postJson(route('esbtp.paiements.store'), $this->versement(25000) + ['submission_token' => 'erreur'])
            ->assertStatus(422)->assertJsonValidationErrors('submission_token');
    }

    public function test_deux_versements_explicites_identiques_dans_la_meme_seconde_ont_chacun_un_recu(): void
    {
        $url = route('esbtp.paiements.store');
        $saisie = $this->versement(50000);
        $premier = $this->postJson($url, $saisie + ['submission_token' => (string) Str::uuid()])->assertOk();
        $second = $this->postJson($url, $saisie + ['submission_token' => (string) Str::uuid()])->assertOk();
        $this->assertNotSame($premier->json('paiement.numero_recu'), $second->json('paiement.numero_recu'));
        $this->assertSame(2, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_le_guichet_refuse_la_reutilisation_d_une_cle_avec_un_autre_montant_ou_apres_rejet(): void
    {
        $url = route('esbtp.paiements.store');
        $saisie = $this->versement(50000) + ['submission_token' => (string) Str::uuid()];
        $id = $this->postJson($url, $saisie)->assertOk()->json('paiement.id');
        $this->postJson($url, ['montant' => 60000] + $saisie)->assertStatus(409);
        ESBTPPaiement::findOrFail($id)->update(['status' => 'rejeté']);
        $this->postJson($url, $saisie)->assertStatus(409);
        $this->assertSame(1, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_un_versement_rejete_ne_masque_pas_un_nouveau_reglement(): void
    {
        $url = route('esbtp.paiements.store');
        $payload = $this->versement(10000);
        $id = $this->postJson($url, $payload)->assertOk()->json('paiement.id');
        ESBTPPaiement::findOrFail($id)->update(['status' => 'rejeté']);
        $second = $this->postJson($url, $payload)->assertOk()->json('paiement.id');
        $this->assertNotSame($id, $second);
        $this->assertSame(2, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_correction_reglement_valide_rattache_et_efface_financeur_sans_changer_montant(): void
    {
        Permission::findOrCreate('paiements.correct_mode', 'web');
        $this->caissier->givePermissionTo('paiements.correct_mode');
        $catalogue = app(\App\Services\OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG rectification', 'code' => 'ong_rectification']);
        $id = $this->postJson(route('esbtp.paiements.store'), $this->versement(10000))->assertOk()->json('paiement.id');
        $p = ESBTPPaiement::findOrFail($id);
        $p->update(['status' => 'validé', 'validateur_id' => $this->caissier->id]);
        $recu = $p->numero_recu;
        $url = route('esbtp.paiements.mode-reglement.update', $p);
        $payload = ['mode_paiement' => 'prise_en_charge', 'organisme_financeur_id' => $ong->id, 'motif' => 'Rectification du règlement initial'];

        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'paiements.correct_mode']);
        $this->actingAs($agent)->patchJson($url, $payload)->assertForbidden();
        $this->actingAs($this->caissier)->patchJson($url, $payload)->assertOk();
        $p->refresh();
        $this->assertSame('ONG rectification', $p->organisme_financeur_libelle);
        $this->assertSame(10000.0, $p->montant);
        $this->assertSame('validé', $p->status);
        $this->assertSame($recu, $p->numero_recu);
        $catalogue->modifier($ong->id, ['nom' => 'ONG renommée']);
        $catalogue->definirActif($ong->id, false);
        $this->patchJson($url, $payload)->assertOk();
        $this->assertSame('ONG rectification', $p->fresh()->organisme_financeur_libelle);
        $this->patchJson($url, ['mode_paiement' => 'Wave', 'motif' => 'Rectification vers mode Wave'])->assertOk();
        $this->assertNull($p->fresh()->organisme_financeur_id);
        $this->assertNull($p->fresh()->organisme_financeur_libelle);
        $this->patchJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('organisme_financeur_id');
        $this->assertSame('Wave', $p->fresh()->mode_paiement);
    }

    public function test_correction_reglement_refuse_changement_financeur_si_avoir_existe(): void
    {
        Permission::findOrCreate('paiements.correct_mode', 'web');
        $this->caissier->givePermissionTo('paiements.correct_mode');
        $ong = app(\App\Services\OrganismesFinanceursService::class)->creer(['nom' => 'ONG avec avoir', 'code' => 'ong_avec_avoir']);
        $id = $this->postJson(route('esbtp.paiements.store'), array_replace($this->versement(10000), [
            'mode_paiement' => 'prise_en_charge', 'organisme_financeur_id' => $ong->id,
        ]))->assertOk()->json('paiement.id');
        $p = ESBTPPaiement::findOrFail($id);
        $p->update(['status' => 'validé', 'validateur_id' => $this->caissier->id]);
        $avoir = app(\App\Services\AvoirService::class)->issue($p, 1000, 'credit', 'Avoir déjà émis', $this->caissier->id);
        $this->patchJson(route('esbtp.paiements.mode-reglement.update', $p), [
            'mode_paiement' => 'Wave', 'motif' => 'Correction du mode initial',
        ])->assertUnprocessable()->assertJsonPath('success', false);
        $this->assertSame($ong->id, (int) $p->fresh()->organisme_financeur_id);
        $this->assertSame($ong->id, (int) $avoir->fresh()->organisme_financeur_id);
    }

    public function test_un_ancien_mode_mairie_se_corrige_meme_avec_un_avoir(): void
    {
        Permission::findOrCreate('paiements.correct_mode', 'web');
        $this->caissier->givePermissionTo('paiements.correct_mode');
        $id = $this->postJson(route('esbtp.paiements.store'), array_replace($this->versement(10000), ['mode_paiement' => 'mairie']))
            ->assertOk()->json('paiement.id');
        $p = ESBTPPaiement::findOrFail($id);
        $p->update(['status' => 'validé', 'validateur_id' => $this->caissier->id]);
        app(\App\Services\AvoirService::class)->issue($p, 1000, 'credit', 'Avoir déjà émis', $this->caissier->id);
        $this->patchJson(route('esbtp.paiements.mode-reglement.update', $p), [
            'mode_paiement' => 'Wave', 'motif' => 'Erreur de saisie au guichet',
        ])->assertOk();
        $this->assertSame('Wave', $p->fresh()->mode_paiement);
    }

    public function test_inscription_et_frais_optionnel_rattachent_l_organisme(): void
    {
        foreach (['inscriptions.edit', 'inscriptions.validate'] as $nom) {
            Permission::findOrCreate($nom, 'web');
        }
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'inscriptions.edit', 'paiements.create.prise_en_charge']);
        $ong = app(\App\Services\OrganismesFinanceursService::class)->creer(['nom' => 'ONG inscription', 'code' => 'ong_inscription']);
        $this->actingAs($agent);

        $souscription = \App\Models\ESBTPFraisSubscription::where('inscription_id', $this->inscription->id)->firstOrFail();
        $url = route('esbtp.inscriptions.valider-avec-paiement', $this->inscription);
        $payload = [
            'montant' => 10000, 'fee_category_id' => $souscription->frais_category_id,
            'mode_paiement' => 'prise_en_charge', 'date_paiement' => now()->toDateString(),
        ];
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('organisme_financeur_id');
        $this->postJson($url, $payload + ['organisme_financeur_id' => $ong->id])->assertOk();
        $this->postJson($url, $payload + ['organisme_financeur_id' => $ong->id])->assertOk();
        $versements = ESBTPPaiement::where('inscription_id', $this->inscription->id)->get();
        $this->assertCount(1, $versements, 'Le double envoi ne crée pas un second versement.');
        $this->assertSame('Prise en charge – ONG inscription', $versements->first()->libelleModeDocument());
        $this->assertSame('en_attente', $versements->first()->status);

        $frais = ESBTPFraisCategory::factory()->optionnelle()->create();
        $url = route('esbtp.inscriptions.subscribe-optional-fee', $this->inscription);
        $payload = [
            'frais_category_id' => $frais->id, 'amount' => 25000, 'create_and_pay' => 1,
            'mode_paiement' => 'prise_en_charge', 'organisme_financeur_id' => $ong->id,
        ];
        $this->postJson($url, $payload)->assertRedirect();
        $this->postJson($url, $payload)->assertRedirect()->assertSessionHas('error');
        $this->assertSame([$ong->id], ESBTPPaiement::where('frais_category_id', $frais->id)->pluck('organisme_financeur_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_un_rejet_tardif_n_ecrase_pas_une_validation(): void
    {
        $id = $this->postJson(route('esbtp.paiements.store'), $this->versement(10000))->assertOk()->json('paiement.id');
        $perime = ESBTPPaiement::findOrFail($id);
        ESBTPPaiement::whereKey($id)->update(['status' => 'validé']);

        try {
            app(\App\Domain\Comptabilite\Paiements\Actions\RejeterPaiement::class)->execute($perime, $this->caissier, 'Rejet parti d’une page périmée');
            $this->fail('Le rejet doit être refusé.');
        } catch (\DomainException $e) {
            $this->assertSame('validé', $perime->fresh()->status);
        }
    }

    public function test_correction_generique_est_protegee_et_efface_le_financeur_si_mode_change(): void
    {
        foreach (['paiements.edit', 'paiements.manage'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->caissier->givePermissionTo(['paiements.edit', 'paiements.manage']);
        $catalogue = app(\App\Services\OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG correction', 'code' => 'ong_correction']);
        $payload = array_replace($this->versement(10000), ['mode_paiement' => 'wave']);
        $this->postJson(route('esbtp.paiements.store'), $payload)->assertOk();
        $p = ESBTPPaiement::where('inscription_id', $this->inscription->id)->firstOrFail();
        $url = route('esbtp.paiements.update', $p);
        $generique = array_replace($payload, ['mode_paiement' => 'prise_en_charge', 'organisme_financeur_id' => $ong->id]);
        $this->putJson($url, $generique)->assertRedirect();
        $this->assertSame($ong->id, (int) $p->fresh()->organisme_financeur_id);
        $catalogue->modifier($ong->id, ['nom' => 'Nom modifié']);
        $catalogue->definirActif($ong->id, false);
        $this->putJson($url, $generique)->assertRedirect();
        $this->assertSame('ONG correction', $p->fresh()->organisme_financeur_libelle);
        $this->putJson($url, $payload)->assertRedirect();
        $p->refresh();
        $this->assertNull($p->organisme_financeur_id);
        $this->assertNull($p->organisme_financeur_libelle);
        $this->assertSame('wave', $p->mode_paiement);
        $this->assertSame('en_attente', $p->status);
    }

    public function test_agent_collectivites_enregistre_les_deux_modes_sans_auto_validation(): void
    {
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'module.caisse.access', 'paiements.create.prise_en_charge']);
        $this->actingAs($agent);

        foreach (['mairie' => 10000, 'conseil_regional' => 20000] as $mode => $montant) {
            $payload = array_replace($this->versement($montant), ['mode_paiement' => $mode, 'reference_paiement' => 'PEC-'.$mode]);
            $this->postJson(route('esbtp.paiements.store'), $payload)
                ->assertOk()->assertJsonPath('success', true);
            $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)
                ->where('montant', $montant)->firstOrFail();
            $this->assertSame($mode, \App\Enums\ModePaiement::fromLegacy($paiement->mode_paiement)?->value);
            $this->assertSame('en_attente', $paiement->status);
            $this->assertNull($paiement->validateur_id);
        }
        $this->postJson(route('esbtp.paiements.store'), array_replace($this->versement(30000), ['mode_paiement' => 'wave']))
            ->assertForbidden();
        $this->assertSame(2, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_souscription_optionnelle_controle_le_mode_avant_toute_ecriture(): void
    {
        Permission::findOrCreate('inscriptions.edit', 'web');
        $agent = User::factory()->create();
        $agent->givePermissionTo(['admin.access', 'inscriptions.edit', 'paiements.create.prise_en_charge']);
        $this->actingAs($agent);
        $frais = ESBTPFraisCategory::factory()->optionnelle()->create();
        $url = route('esbtp.inscriptions.subscribe-optional-fee', $this->inscription);
        $payload = ['frais_category_id' => $frais->id, 'amount' => 25000, 'create_and_pay' => 1];
        $this->postJson($url, $payload + ['mode_paiement' => 'wave'])->assertForbidden();
        $this->assertDatabaseMissing('esbtp_frais_subscriptions', [
            'inscription_id' => $this->inscription->id, 'frais_category_id' => $frais->id,
        ]);
        $this->assertDatabaseMissing('esbtp_paiements', [
            'inscription_id' => $this->inscription->id, 'frais_category_id' => $frais->id,
        ]);
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('mode_paiement');

        $this->post($url, $payload + ['mode_paiement' => 'conseil_regional'])
            ->assertRedirect(route('esbtp.inscriptions.show', $this->inscription));
        $this->assertDatabaseHas('esbtp_frais_subscriptions', [
            'inscription_id' => $this->inscription->id, 'frais_category_id' => $frais->id,
        ]);
        $this->assertDatabaseHas('esbtp_paiements', [
            'inscription_id' => $this->inscription->id, 'frais_category_id' => $frais->id,
            'mode_paiement' => 'conseil_regional', 'status' => 'en_attente', 'validateur_id' => null,
        ]);
    }

    public function test_le_droit_hors_especes_ouvre_l_ecran_sans_les_especes(): void
    {
        $comptable = User::factory()->create();
        Permission::findOrCreate('module.comptabilite.access', 'web');
        Permission::findOrCreate('comptabilite.access', 'web');
        $comptable->givePermissionTo(['admin.access', 'module.comptabilite.access', 'comptabilite.access', 'paiements.create.non_cash']);

        $reponse = $this->actingAs($comptable)->get(route('esbtp.paiements.create'))
            ->assertOk()
            // L'entrée du menu hors de la section Caisse.
            ->assertSee('<div class="menu-text">Encaisser</div>', false);
        $modes = $reponse->viewData('allowedPaymentModes');
        $this->assertContains('wave', $modes);
        $this->assertContains('cheque', $modes);
        $this->assertContains('virement', $modes);
        $this->assertNotContains('especes', $modes);

        $this->actingAs($comptable)->postJson(route('esbtp.paiements.store'), $this->versement(10000))
            ->assertForbidden();
        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_l_apercu_de_ventilation_conserve_le_contrat_json_sans_ecriture(): void
    {
        $payload = [
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->scolarite->id,
            'montant' => 255000,
        ];

        $this->postJson(route('esbtp.paiements.repartition.apercu'), $payload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('reste.'.$this->scolarite->id, 150000)
            ->assertJsonPath('allocations.0.montant', 155000)
            ->assertJsonPath('allocations.1.montant', 100000);

        $this->postJson(route('esbtp.paiements.repartition.apercu'), $payload + [
            'repartition' => [$this->scolarite->id => 20000],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('reste.'.$this->scolarite->id, 150000)
            ->assertJsonStructure(['message']);

        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_l_enregistrement_repond_en_json_avec_de_quoi_aller_au_recu(): void
    {
        $reponse = $this->postJson(route('esbtp.paiements.store'), $this->versement(255000));

        $reponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('paiement.montant', 255000);

        $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)->firstOrFail();

        $reponse->assertJsonPath('paiement.id', $paiement->id)
            ->assertJsonPath('paiement.numero_recu', $paiement->numero_recu)
            ->assertJsonPath('paiement.url_show', route('esbtp.paiements.show', $paiement->id))
            ->assertJsonPath('paiement.url_recu', route('esbtp.paiements.recu', $paiement->id));
    }

    public function test_une_repartition_sur_plusieurs_frais_passe_par_le_meme_store(): void
    {
        // Deux frais choisis sur mobile : l'ecran PROPOSE la ventilation, le
        // serveur la verifie et l'ecrit.
        $reponse = $this->postJson(route('esbtp.paiements.store'), $this->versement(250000) + [
            'repartition' => [
                (string) $this->scolarite->id => 150000,
                (string) $this->tenue->id => 100000,
            ],
        ]);

        $reponse->assertOk()->assertJsonPath('success', true);

        $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)->firstOrFail();
        $net = ESBTPPaiement::netPaidByCategory($this->inscription->id, true);

        $this->assertSame(250000.0, (float) $paiement->montant);
        $this->assertSame(100000.0, (float) $net[$this->tenue->id]);
    }

    public function test_un_refus_metier_vaut_422_json_avec_le_champ_en_cause(): void
    {
        $this->postJson(route('esbtp.paiements.store'), $this->versement(255000))->assertOk();

        // Tout est deja couvert : un second versement n'eteint aucune dette.
        $reponse = $this->postJson(route('esbtp.paiements.store'), $this->versement(50000));

        $reponse->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['message', 'errors' => ['montant']]);

        $this->assertSame(1, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_un_montant_a_zero_est_refuse_en_json(): void
    {
        $reponse = $this->postJson(route('esbtp.paiements.store'), $this->versement(0));

        $reponse->assertStatus(422)->assertJsonValidationErrors(['montant']);
        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_la_date_mobile_envoyee_est_la_date_choisie_et_non_plus_la_date_figee_du_chargement(): void
    {
        $this->get(route('esbtp.paiements.create'))
            ->assertOk()
            ->assertSee("date_paiement: this.datePaiement || this.cfg.date", false);
    }

    public function test_une_date_future_est_refusee_cote_serveur(): void
    {
        $payload = $this->versement(10000);
        $payload['date_paiement'] = now()->addDay()->toDateString();

        $this->postJson(route('esbtp.paiements.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date_paiement']);

        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_un_paiement_non_especes_peut_etre_antidate_si_la_periode_est_ouverte(): void
    {
        $payload = $this->versement(10000);
        $payload['date_paiement'] = now()->subDay()->toDateString();
        $payload['mode_paiement'] = 'Wave';
        $this->postJson(route('esbtp.paiements.store'), $payload)->assertJsonValidationErrors('date_paiement');
        Permission::findOrCreate('paiements.antidater', 'web');
        $this->caissier->givePermissionTo('paiements.antidater');
        $payload['motif_date'] = 'Versement Wave sur justificatif';

        $this->postJson(route('esbtp.paiements.store'), $payload)
            ->assertOk()
            ->assertJsonPath('success', true);

        $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)->firstOrFail();
        $this->assertSame(now()->subDay()->toDateString(), $paiement->date_paiement->toDateString());
    }

    public function test_un_paiement_antidate_dans_une_periode_verrouillee_est_refuse(): void
    {
        SettingsHelper::setOrCreate(
            'comptabilite.period_locked_until',
            now()->toDateString(),
            'comptabilite',
            'date'
        );
        Cache::flush();

        $payload = $this->versement(10000);
        $payload['date_paiement'] = now()->subDay()->toDateString();
        $payload['mode_paiement'] = 'Wave';

        $this->postJson(route('esbtp.paiements.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date_paiement']);

        $this->assertSame(0, ESBTPPaiement::where('inscription_id', $this->inscription->id)->count());
    }

    public function test_un_paiement_especes_antidate_exige_une_caisse_de_cette_date_encore_ouverte(): void
    {
        $date = now()->subDay()->toDateString();

        $payload = $this->versement(10000);
        Permission::findOrCreate('paiements.antidater', 'web');
        $this->caissier->givePermissionTo('paiements.antidater');
        $payload['motif_date'] = 'Versement espèces sur justificatif';
        $payload['date_paiement'] = $date;

        $this->postJson(route('esbtp.paiements.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['date_paiement']);

        ESBTPCashSession::query()->create([
            'cashier_user_id' => $this->caissier->id,
            'business_date' => $date,
            'status' => CashSessionStatus::OPEN,
            'opened_at' => now()->subDay(),
        ]);

        $this->postJson(route('esbtp.paiements.store'), $payload)
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_le_formulaire_de_bureau_garde_sa_redirection(): void
    {
        $reponse = $this->post(route('esbtp.paiements.store'), $this->versement(80000));

        $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)->firstOrFail();

        $reponse->assertRedirect(route('esbtp.paiements.show', $paiement->id));
    }

    // ------------------------------------------------------------------

    /**
     * Exactement les champs que l'ecran mobile envoie (cf. charge() dans
     * _encaisser-mobile.blade.php) : les memes que le formulaire de bureau.
     *
     * @return array<string, mixed>
     */
    public function test_une_inscription_terminee_accepte_le_reglement_de_sa_dette_sans_reinscription(): void
    {
        $this->inscription->update(['status' => 'terminée']);
        $avant = ESBTPInscription::count();

        $reponse = $this->postJson(route('esbtp.paiements.store'), $this->versement(20000));

        $reponse->assertOk()->assertJsonPath('success', true);
        $this->assertSame($avant, ESBTPInscription::count());
        $this->assertDatabaseHas('esbtp_paiements', [
            'inscription_id' => $this->inscription->id,
            'etudiant_id' => $this->inscription->etudiant_id,
            'montant' => 20000,
        ]);
    }

    public function test_le_serveur_refuse_le_reglement_direct_sur_inscription_annulee(): void
    {
        $this->inscription->update(['status' => 'annulée']);
        $avant = ESBTPPaiement::count();

        $this->postJson(route('esbtp.paiements.store'), $this->versement(20000))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['inscription_id']);

        $this->assertSame($avant, ESBTPPaiement::count());
    }

    public function test_paiement_ancien_ne_reencaisse_pas_la_part_deja_reportee(): void
    {
        $destination = ESBTPInscription::factory()->create([
            'etudiant_id' => $this->inscription->etudiant_id,
        ]);
        $sub = ESBTPFraisSubscription::where('inscription_id', $this->inscription->id)
            ->where('frais_category_id', $this->scolarite->id)->firstOrFail();
        \App\Models\ESBTPReliquatDetail::create([
            'inscription_source_id' => $this->inscription->id,
            'inscription_destination_id' => $destination->id,
            'frais_subscription_id' => $sub->id,
            'montant_attendu' => 150000,
            'montant_paye' => 0,
            'montant_reliquat' => 150000,
            'montant_regle' => 0,
            'statut' => 'actif',
            'date_creation' => now(),
            'created_by' => $this->caissier->id,
        ]);

        $avant = ESBTPPaiement::count();
        // La dette directe restante est la tenue (100 000), pas la scolarité
        // reportée (150 000). Au-delà du restant : refus serveur.
        $this->postJson(route('esbtp.paiements.store'), $this->versement(110000))
            ->assertStatus(422)->assertJsonValidationErrors(['montant']);
        $this->assertSame($avant, ESBTPPaiement::count());

        // L'agent peut toujours payer les frais réellement non reportés.
        $this->postJson(route('esbtp.paiements.store'), $this->versement(40000))
            ->assertOk()->assertJsonPath('success', true);
        $paiement = ESBTPPaiement::where('inscription_id', $this->inscription->id)
            ->orderByDesc('id')->firstOrFail();
        $this->assertSame($this->tenue->id, (int) $paiement->allocations->first()->frais_category_id);
    }

    private function versement(int $montant): array
    {
        return [
            'etudiant_id' => $this->inscription->etudiant_id,
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->scolarite->id,
            'montant' => $montant,
            'date_paiement' => now()->toDateString(),
            'mode_paiement' => 'Espèces',
            'reference_paiement' => null,
            'tranche' => null,
            'commentaire' => null,
            'confirmed_unusual_amount' => '1',
        ];
    }

    private function doit(ESBTPFraisCategory $categorie, float $montant): void
    {
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $categorie->id,
            'amount' => $montant,
            'created_by' => $this->caissier->id,
        ]);
    }
}
