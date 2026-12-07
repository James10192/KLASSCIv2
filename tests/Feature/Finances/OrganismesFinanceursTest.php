<?php

namespace Tests\Feature\Finances;

use App\Models\ESBTPInscription;
use App\Models\ESBTPOrganismeFinanceur;
use App\Models\ESBTPPaiement;
use App\Services\OrganismesFinanceursService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrganismesFinanceursTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reprise_idempotente_preserve_ecritures_et_catalogue(): void
    {
        $inscription = ESBTPInscription::factory()->create();
        $service = new OrganismesFinanceursService();
        $mairie = $service->modifier(ESBTPOrganismeFinanceur::where('code', 'mairie')->value('id'), ['nom' => 'Mairie déjà configurée']);
        $service->definirActif($mairie->id, false);
        $m = ESBTPPaiement::factory()->pour($inscription)->create(['mode_paiement' => 'Prise en charge – Mairie']);
        $c = ESBTPPaiement::factory()->pour($inscription)->enAttente()->create(['mode_paiement' => 'Conseil régional']);
        $cash = ESBTPPaiement::factory()->pour($inscription)->create(['mode_paiement' => 'Mairie de Cocody']);
        $avoir = ESBTPPaiement::factory()->pour($inscription)->create(['mode_paiement' => 'mairie', 'nature' => 'avoir', 'parent_paiement_id' => $m->id, 'avoir_kind' => 'credit']);
        DB::table('esbtp_paiements')->where('id', $m->id)->update(['deleted_at' => now()]);
        $ids = [$m->id, $c->id, $cash->id, $avoir->id];
        $snapshot = fn () => DB::table('esbtp_paiements')->whereIn('id', $ids)->orderBy('id')
            ->get(['id', 'montant', 'status', 'numero_recu', 'mode_paiement', 'updated_at', 'deleted_at'])->toArray();
        $avant = $snapshot();
        $migration = require database_path('migrations/2026_12_07_103650_rattacher_organismes_financeurs_historiques.php');
        $migration->up();
        $migration->up();

        $this->assertEquals($avant, $snapshot());
        $rattachements = DB::table('esbtp_paiements')->whereIn('id', $ids)->pluck('organisme_financeur_id', 'id');
        $this->assertEquals($mairie->id, $rattachements[$m->id]);
        $this->assertEquals(ESBTPOrganismeFinanceur::where('code', 'conseil_regional')->value('id'), $rattachements[$c->id]);
        $this->assertNotNull($rattachements[$c->id]);
        $this->assertNull($rattachements[$cash->id]);
        $this->assertNull($rattachements[$avoir->id]);
        $this->assertSame('Mairie déjà configurée', $mairie->fresh()->nom);
        $this->assertFalse($mairie->fresh()->is_active);
        $this->assertSame(1, ESBTPOrganismeFinanceur::where('code', 'mairie')->count());
    }

    public function test_catalogue_archivage_et_lecture_groupee(): void
    {
        $service = new OrganismesFinanceursService();
        $ong = $service->creer(['code' => 'ong_test', 'nom' => 'ONG test']);
        $autre = $service->creer(['code' => 'ong_autre', 'nom' => 'ONG autre']);
        $service->modifier($ong->id, ['nom' => 'ONG mise à jour']);
        $this->assertSame($ong->id, $service->organismeActifPourEcriture($ong->id)->id);
        $service->definirActif($ong->id, false);
        $this->assertArrayNotHasKey($ong->id, $service->optionsActives('ONG')->all());
        $this->assertArrayHasKey($autre->id, $service->optionsActives('ONG')->all());
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $noms = $service->nomsPour([$ong->id, $autre->id, $ong->id]);
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame('ONG mise à jour', $noms[$ong->id]);
        $this->assertCount(2, $noms);
        $this->assertFalse($ong->fresh()->is_active);
        $this->expectException(ValidationException::class);
        $service->organismeActifPourEcriture($ong->id);
    }
}
