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
