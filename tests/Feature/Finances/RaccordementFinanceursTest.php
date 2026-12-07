<?php

namespace Tests\Feature\Finances;

use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPPaiementAllocation;
use App\Services\Finances\MontantsParOrganismeFinanceur;
use App\Services\Finances\RattachementPriseEnCharge;
use App\Services\OrganismesFinanceursService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RaccordementFinanceursTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rattachement_explicite_et_archivage(): void
    {
        $catalogue = app(OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG test', 'code' => 'ong_raccord']);
        $rattachement = app(RattachementPriseEnCharge::class);
        $paiement = new ESBTPPaiement(['status' => 'en_attente']);
        $rattachement->appliquer($paiement, 'prise_en_charge', $ong->id);
        $this->assertSame($ong->id, $paiement->organisme_financeur_id);
        $this->assertSame('en_attente', $paiement->status);
        $rattachement->appliquer($paiement, 'wave', null);
        $this->assertNull($paiement->organisme_financeur_id);

        foreach ([null, $ong->id] as $id) {
            if ($id !== null) {
                $catalogue->definirActif($id, false);
            }
            try {
                $rattachement->appliquer($paiement, 'prise_en_charge', $id);
                $this->fail('Financeur absent ou archivé accepté.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('organisme_financeur_id', $e->errors());
            }
        }

        $this->expectException(ValidationException::class);
        $rattachement->appliquer($paiement, 'wave', $ong->id);
    }

    public function test_projection_nette_et_attente_sans_double_compte(): void
    {
        $catalogue = app(OrganismesFinanceursService::class);
        $mairie = $catalogue->creer(['nom' => 'Mairie', 'code' => 'mairie']);
        $ong = $catalogue->creer(['nom' => 'ONG', 'code' => 'ong_projection']);
        $inscription = ESBTPInscription::factory()->create();
        $frais = ESBTPFraisCategory::factory()->create();
        $tenue = ESBTPFraisCategory::factory()->create();

        $parent = ESBTPPaiement::factory()->pour($inscription)->surCategorie($frais->id)->montant(200000)->create(['mode_paiement' => 'mairie']);
        ESBTPPaiementAllocation::create(['paiement_id' => $parent->id, 'frais_category_id' => $frais->id, 'montant' => 170000]);
        ESBTPPaiementAllocation::create(['paiement_id' => $parent->id, 'frais_category_id' => $tenue->id, 'montant' => 30000]);
        ESBTPPaiement::factory()->pour($inscription)->surCategorie($frais->id)->montant(20000)->create(['mode_paiement' => 'avoir', 'nature' => 'avoir', 'avoir_kind' => 'credit', 'parent_paiement_id' => $parent->id]);
        $p = ESBTPPaiement::factory()->pour($inscription)->surCategorie($tenue->id)->montant(50000)->make();
        app(RattachementPriseEnCharge::class)->appliquer($p, 'prise_en_charge', $ong->id);
        $p->save();
        $pending = ESBTPPaiement::factory()->pour($inscription)->surCategorie($tenue->id)->montant(10000)->enAttente()->make();
        app(RattachementPriseEnCharge::class)->appliquer($pending, 'prise_en_charge', $ong->id);
        $pending->save();
        ESBTPPaiement::factory()->pour($inscription)->surCategorie($frais->id)->reliquat()->montant(40000)->create(['mode_paiement' => 'mairie']);
        $catalogue->definirActif($ong->id, false);

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $totaux = app(MontantsParOrganismeFinanceur::class)->pourInscriptions([$inscription->id]);
            $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
        }

        $this->assertEquals([
            'valides' => [$inscription->id => [
                $frais->id => ['organisme:'.$mairie->id => 150000],
                $tenue->id => ['organisme:'.$mairie->id => 30000, 'organisme:'.$ong->id => 50000],
            ]],
            'en_attente' => [$inscription->id => [$tenue->id => ['organisme:'.$ong->id => 10000]]],
        ], $totaux);
    }
}
