<?php

namespace Tests\Feature\Paiements;

use App\Exceptions\AvoirForbiddenException;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\AvoirService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Helpers\SettingsHelper;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AvoirPaiementTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private ESBTPInscription $inscription;
    private ESBTPFraisCategory $scolarite;
    private AvoirService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        Permission::findOrCreate('admin.access', 'web');
        Permission::findOrCreate('paiements.avoir', 'web');
        SettingsHelper::setOrCreate('comptabilite.period_locked_until', '', 'comptabilite', 'string');
        Cache::flush();

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['admin.access', 'paiements.avoir']);
        $this->actingAs($this->user);

        $classe = ESBTPClasse::factory()->create();
        $this->inscription = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'annee_universitaire_id' => $classe->annee_universitaire_id,
            'created_by' => $this->user->id,
        ]);

        $this->scolarite = ESBTPFraisCategory::create([
            'name' => 'Scolarité avoir',
            'code' => 'SCOL_AV_' . uniqid(),
            'is_mandatory' => true,
            'is_active' => true,
            'category_type' => 'academic',
            'sort_order' => 1,
            'default_amount' => 100000,
            'payment_deadline_days' => 30,
        ]);

        $this->service = app(AvoirService::class);
    }

    private function paiement(int $montant = 50000): ESBTPPaiement
    {
        return ESBTPPaiement::create([
            'inscription_id' => $this->inscription->id,
            'etudiant_id' => $this->inscription->etudiant_id,
            'annee_universitaire_id' => $this->inscription->annee_universitaire_id,
            'frais_category_id' => $this->scolarite->id,
            'montant' => $montant,
            'mode_paiement' => 'espèces',
            'date_paiement' => now()->toDateString(),
            'status' => 'validé',
            'nature' => 'encaissement',
            'created_by' => $this->user->id,
            'numero_recu' => 'REC-AV-'.uniqid(),
        ]);
    }

    private function preparerTropPercu(): ESBTPPaiement
    {
        foreach (['paiements.rembourser_trop_percu', 'inscriptions.view', 'finances.etudiants.voir', 'paiements.antidater', 'paiements.regulariser_caisse_cloturee'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->user->givePermissionTo(['inscriptions.view', 'finances.etudiants.voir']);
        \App\Models\ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $this->scolarite->id,
            'amount' => 210000, 'created_by' => $this->user->id,
        ]);
        $this->paiement(110000);
        $parent = $this->paiement(170000);
        $tenue = ESBTPFraisCategory::factory()->create();
        foreach ([$this->scolarite->id => 110000, $tenue->id => 60000] as $id => $part) {
            $parent->allocations()->create(['frais_category_id' => $id, 'montant' => $part]);
        }

        return $parent;
    }

    private function demande(ESBTPPaiement $parent): array
    {
        return [
            'paiement_id' => $parent->id, 'frais_id' => $this->scolarite->id,
            'montant' => 10000, 'motif' => 'Tarif rectifié après encaissement',
            'date_paiement' => today()->toDateString(), 'mode_paiement' => 'especes',
            'beneficiaire' => 'Bénéficiaire test', 'reference' => 'RBT-2026-01', 'remise_confirmee' => '1',
        ];
    }

    public function test_decharge_limitee_au_trop_percu_sans_toucher_a_la_tenue(): void
    {
        $parent = $this->preparerTropPercu();
        $url = route('esbtp.inscriptions.remboursements.store', $this->inscription);
        $data = $this->demande($parent);
        $this->postJson($url, $data)->assertForbidden();
        $this->user->givePermissionTo('paiements.rembourser_trop_percu');
        $this->user->revokePermissionTo('paiements.avoir');
        $this->postJson($url, ['montant' => 10001] + $data)->assertUnprocessable();
        $this->postJson($url, ['remise_confirmee' => '0'] + $data)->assertUnprocessable();
        $result = $this->postJson($url, $data)->assertCreated()->assertJsonPath('reste', 0);
        $piece = $parent->childAvoirs()->sole();
        $this->assertSame('refund', $piece->avoir_kind);
        $this->assertSame('Bénéficiaire test', $piece->metadata['decharge']['beneficiaire']);
        $this->assertEquals(210000, ESBTPPaiement::netPaidForInscription($this->inscription->id, $this->scolarite->id));
        $this->assertEquals(270000, ESBTPPaiement::netPaidForInscription($this->inscription->id));
        $this->getJson(route('esbtp.inscriptions.remboursements.choix', [$this->inscription, $this->scolarite]))
            ->assertOk()->assertJsonPath('plafond', 0)->assertJsonCount(0, 'recus');
        $this->assertSame(270000.0, app(\App\Services\Caisse\CashSessionService::class)
            ->aggregat($this->user->id, today()->toDateString())['especes']);
        $this->assertEquals(10000, $piece->allocations()->where('frais_category_id', $this->scolarite->id)->sum('montant'));
        $this->assertSame(1, $piece->allocations()->count());
        $this->postJson($url, $data)->assertUnprocessable();
        $this->assertSame(1, $parent->childAvoirs()->count());
        $this->get($result->json('decharge'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->expectException(\App\Exceptions\RepartitionRefuseeException::class);
        app(\App\Services\Frais\RepartitionDuVersement::class)->remplacer($parent, [
            $parent->allocations->firstWhere('frais_category_id', '!=', $this->scolarite->id)->frais_category_id => 170000,
        ]);
    }

    public function test_droits_de_date_et_cloture_se_cumulent_sans_modifier_le_recu(): void
    {
        $parent = $this->preparerTropPercu();
        $parent->date_paiement = today()->subDays(5);
        $parent->reconciliation_locked_at = now();
        $parent->save();
        $this->user->givePermissionTo('paiements.rembourser_trop_percu');
        $data = ['date_paiement' => today()->subDay()->toDateString(), 'motif_date' => 'Pièce manuelle déjà signée'] + $this->demande($parent);
        $url = route('esbtp.inscriptions.remboursements.store', $this->inscription);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('date_paiement');
        $this->user->givePermissionTo('paiements.antidater');
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('date_paiement');
        $this->user->givePermissionTo('paiements.regulariser_caisse_cloturee');
        $this->postJson($url, ['date_paiement' => today()->addDay()->toDateString()] + $data)->assertUnprocessable();
        $this->postJson($url, ['motif_date' => ''] + $data)->assertUnprocessable();
        $this->postJson($url, $data)->assertCreated();
        $piece = $parent->childAvoirs()->sole();
        self::assertTrue($piece->metadata['decharge']['regularisation']['apres_cloture']);
        self::assertTrue($piece->date_paiement->isYesterday());
        self::assertTrue($piece->created_at->isToday());
        self::assertNotNull($parent->fresh()->reconciliation_locked_at);
        self::assertEquals(170000, $parent->fresh()->montant);
    }

    public function test_bouton_et_choix_des_recus_pour_un_role_retraits_effectifs_et_decharge_protegee(): void
    {
        $source = $this->preparerTropPercu();
        $url = route('esbtp.inscriptions.remboursements.choix', [$this->inscription, $this->scolarite]);
        $this->getJson($url)->assertForbidden();
        $role = \Spatie\Permission\Models\Role::findOrCreate('guichet-remise-test');
        $role->givePermissionTo('paiements.rembourser_trop_percu');
        $this->user->assignRole($role);
        $this->getJson($url)->assertOk()->assertJsonPath('plafond', 10000)
            ->assertJsonCount(2, 'recus');
        Permission::findOrCreate('identity.enrollment_officer', 'web');
        $this->user->givePermissionTo('identity.enrollment_officer');
        $this->get(route('esbtp.inscriptions.show', $this->inscription))->assertOk()->assertSee('Effectuer un remboursement');
        $html = view('esbtp.inscriptions.partials.remboursement', ['inscription' => $this->inscription])->render();
        self::assertStringContainsString('Effectuer un remboursement', $html);
        self::assertStringContainsString('showModal', file_get_contents(public_path('js/paiements/remboursement.js')));
        $piece = $this->postJson(route('esbtp.inscriptions.remboursements.store', $this->inscription),
            $this->demande($source))->assertCreated()->json('decharge');
        $role->revokePermissionTo('paiements.rembourser_trop_percu');
        $this->user->revokePermissionTo('paiements.avoir');
        $this->user->unsetRelation('roles');
        $this->getJson($url)->assertForbidden();
        $this->get($piece)->assertForbidden();
    }

    public function test_une_regul_sur_caisse_fermee_conserve_la_cloture_et_refuse_un_double_partiel(): void
    {
        $source = $this->preparerTropPercu();
        $session = \App\Models\ESBTPCashSession::create([
            'cashier_user_id' => $this->user->id, 'business_date' => today()->toDateString(),
            'status' => \App\Enums\CashSessionStatus::CLOSED, 'opened_at' => now()->subHour(),
            'closed_at' => now(), 'expected_amount' => 280000, 'counted_amount' => 280000,
        ]);
        $this->user->givePermissionTo('paiements.rembourser_trop_percu');
        $data = ['montant' => 4000, 'motif_date' => 'Bordereau retrouvé après clôture'] + $this->demande($source);
        $url = route('esbtp.inscriptions.remboursements.store', $this->inscription);
        $this->postJson($url, $data)->assertJsonValidationErrors('date_paiement');
        $this->user->givePermissionTo('paiements.regulariser_caisse_cloturee');
        $this->postJson($url, $data)->assertCreated()->assertJsonPath('reste', 6000);
        $this->postJson($url, $data)->assertUnprocessable();
        $this->assertEquals(280000, $session->fresh()->expected_amount);
        $this->assertTrue($session->fresh()->isLocked());
        $this->assertSame(276000.0, app(\App\Services\Caisse\CashSessionService::class)
            ->aggregat($this->user->id, today()->toDateString())['especes']);
        $this->postJson($url, ['montant' => 6000, 'reference' => 'SORTIE-02'] + $data)->assertCreated();
        $this->assertCount(2, $source->childAvoirs()->get());
    }

    public function test_la_date_reelle_reste_dans_une_periode_ouverte_meme_avec_le_droit_de_caisse(): void
    {
        $parent = $this->preparerTropPercu();
        $parent->date_paiement = today()->subDays(10);
        $parent->save();
        $this->user->givePermissionTo(['paiements.rembourser_trop_percu', 'paiements.regulariser_caisse_cloturee']);
        $url = route('esbtp.inscriptions.remboursements.store', $this->inscription);
        $data = ['date_paiement' => today()->subDay()->toDateString(), 'motif_date' => 'Régularisation demandée'] + $this->demande($parent);
        $this->postJson($url, $data)->assertJsonValidationErrors('date_paiement');
        $this->user->givePermissionTo('paiements.antidater');
        SettingsHelper::setOrCreate('comptabilite.period_locked_until', today()->toDateString(), 'comptabilite', 'string');
        Cache::flush();
        $this->postJson($url, $data)->assertJsonValidationErrors('date_paiement');
        self::assertFalse($parent->childAvoirs()->exists());
    }

    public function test_correction_limitee_a_la_date_du_versement_en_attente_et_protegee_contre_le_rejeu(): void
    {
        $versement = $this->paiement();
        $url = route('esbtp.paiements.date-reelle', $versement);
        foreach (['paiements.edit', 'paiements.view', 'paiements.antidater', 'paiements.regulariser_caisse_cloturee'] as $droit) {
            Permission::findOrCreate($droit, 'web');
        }
        $this->user->givePermissionTo(['paiements.edit', 'paiements.view']);
        $data = [
            'date_paiement' => today()->subDay()->toDateString(), 'origine' => today()->toDateString(),
            'motif_date' => 'Date de la pièce de caisse signée', 'montant' => 900000,
        ];
        $this->patchJson($url, $data)->assertForbidden();
        $this->user->givePermissionTo(['paiements.antidater', 'paiements.regulariser_caisse_cloturee']);
        $this->patchJson($url, $data)->assertUnprocessable();
        $versement->status = 'en_attente';
        $versement->save();
        $this->patchJson($url, $data)->assertOk();
        $this->patchJson($url, $data)->assertUnprocessable();
        $versement->refresh();
        self::assertEquals(50000, $versement->montant);
        self::assertTrue($versement->date_paiement->isYesterday());
        self::assertSame(today()->toDateString(), $versement->metadata['regularisations'][0]['origine']);
    }

    public function test_credit_avoir_reduces_net_paid(): void
    {
        $parent = $this->paiement(50000);
        $avoir = $this->service->issue($parent, 20000, AvoirService::KIND_CREDIT, 'Trop perçu scolarité', $this->user->id);

        $this->assertTrue($avoir->isAvoir());
        $this->assertSame('credit', $avoir->avoir_kind);
        $this->assertSame(30000.0, (float) ESBTPPaiement::netPaidByCategory($this->inscription->id)[$this->scolarite->id]);
        $this->assertSame(30000.0, ESBTPPaiement::netPaidForInscription($this->inscription->id));
        $this->assertSame(50000.0, ESBTPPaiement::netCashSum(
            ESBTPPaiement::where('inscription_id', $this->inscription->id)->valides()
        ));
        $this->assertSame(30000.0, $parent->fresh()->avoir_disponible);
    }

    public function test_avoirs_generiques_heritent_du_financeur_historique_sans_consulter_le_catalogue(): void
    {
        $catalogue = app(\App\Services\OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG origine', 'code' => 'ong_avoir']);
        $parent = $this->paiement(50000);
        app(\App\Services\Finances\RattachementPriseEnCharge::class)->appliquer($parent, 'prise_en_charge', $ong->id);
        $parent->save();
        $catalogue->modifier($ong->id, ['nom' => 'ONG renommée']);
        $catalogue->definirActif($ong->id, false);
        $credit = $this->service->issue($parent, 10000, AvoirService::KIND_CREDIT, 'Avoir partiel ONG', $this->user->id);
        $refund = $this->service->issue($parent, 5000, AvoirService::KIND_REFUND, 'Remboursement ONG', $this->user->id);
        foreach ([$credit, $refund] as $avoir) {
            $this->assertSame($ong->id, (int) $avoir->organisme_financeur_id);
            $this->assertSame('ONG origine', $avoir->organisme_financeur_libelle);
            $this->assertSame($parent->id, (int) $avoir->parent_paiement_id);
        }
        $this->assertSame('avoir', $credit->mode_paiement);
        $this->assertSame('Avoir – Prise en charge – ONG origine', $credit->libelleModeDocument());
        $this->assertSame('Prise en charge – ONG origine', $refund->libelleModeDocument());
        $this->assertSame(35000.0, ESBTPPaiement::netPaidForInscription($this->inscription->id));
    }

    public function test_cannot_avoir_more_than_available(): void
    {
        $parent = $this->paiement(10000);
        $this->service->issue($parent, 7000, AvoirService::KIND_CREDIT, 'Avoir partiel test', $this->user->id);

        $this->expectException(AvoirForbiddenException::class);
        $this->service->issue($parent->fresh(), 4000, AvoirService::KIND_REFUND, 'Dépasse le reliquat', $this->user->id);
    }

    public function test_cannot_avoir_on_avoir(): void
    {
        $parent = $this->paiement(5000);
        $avoir = $this->service->issue($parent, 5000, AvoirService::KIND_CREDIT, 'Avoir total test xx', $this->user->id);

        $this->expectException(AvoirForbiddenException::class);
        $this->service->issue($avoir, 1000, AvoirService::KIND_CREDIT, 'Avoir sur avoir interdit', $this->user->id);
    }

    public function test_refund_http_requires_permission(): void
    {
        $parent = $this->paiement(8000);
        $agent = User::factory()->create();
        $agent->givePermissionTo('admin.access');

        $this->actingAs($agent)->postJson(route('esbtp.paiements.avoir.store', $parent), [
            'montant' => 8000,
            'avoir_kind' => 'refund',
            'motif' => 'Remboursement sans permission',
        ])->assertForbidden();

        $this->assertDatabaseMissing('esbtp_paiements', [
            'parent_paiement_id' => $parent->id,
            'nature' => 'avoir',
        ]);
    }

    public function test_une_sortie_generique_ne_contourne_pas_la_cloture_du_guichet(): void
    {
        $parent = $this->paiement();
        \App\Models\ESBTPCashSession::create([
            'cashier_user_id' => $this->user->id, 'business_date' => today()->toDateString(),
            'status' => \App\Enums\CashSessionStatus::CLOSED, 'opened_at' => now()->subHour(),
            'closed_at' => now(), 'expected_amount' => 50000, 'counted_amount' => 50000,
        ]);
        $this->postJson(route('esbtp.paiements.avoir.store', $parent), [
            'montant' => 10000, 'avoir_kind' => 'refund', 'motif' => 'Remboursement après clôture',
        ])->assertForbidden();
        $this->assertFalse($parent->childAvoirs()->exists());
        $autre = User::factory()->create();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(\App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse::class)
            ->verifierCorrection($autre, $parent, today()->toDateString(), 'Chèque', 'Correction de la pièce');
    }

    public function test_refund_http_store(): void
    {
        // Conserver SubstituteBindings : le controleur attend le paiement resolu.
        $parent = $this->paiement(8000);

        $response = $this->post(route('esbtp.paiements.avoir.store', $parent), [
            'montant' => 8000,
            'avoir_kind' => 'refund',
            'motif' => 'Remboursement demandé par le parent',
        ]);

        $response->assertRedirect(route('esbtp.paiements.index'));
        $this->assertDatabaseHas('esbtp_paiements', [
            'parent_paiement_id' => $parent->id,
            'nature' => 'avoir',
            'avoir_kind' => 'refund',
            'montant' => 8000,
        ]);
    }
}
