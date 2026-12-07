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

    public function test_mode_generique_sans_rattachement_est_refuse_par_le_modele(): void
    {
        $inscription = ESBTPInscription::factory()->create();
        $p = ESBTPPaiement::factory()->pour($inscription)->enAttente()->make(['mode_paiement' => 'prise_en_charge']);
        $this->expectException(ValidationException::class);
        $p->save();
    }

    public function test_libelle_du_recu_reste_fige_apres_renommage_et_archivage(): void
    {
        $catalogue = app(OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG avant', 'code' => 'ong_recu']);
        $rattachement = app(RattachementPriseEnCharge::class);
        $inscription = ESBTPInscription::factory()->create();
        $p = ESBTPPaiement::factory()->pour($inscription)->enAttente()->make();
        $rattachement->appliquer($p, 'prise_en_charge', $ong->id);
        $p->save();
        $catalogue->modifier($ong->id, ['nom' => 'ONG après']);
        $catalogue->definirActif($ong->id, false);
        $p->refresh();
        $this->assertSame('Prise en charge – ONG avant', $p->libelleModeDocument());
        $rows = \App\Exports\PaiementDetailleExport::instantane(
            app(\App\Services\PaiementExportService::class)->lirePourExport(['etudiant_id' => $inscription->etudiant_id], null, 10),
            true
        );
        $this->assertSame('Prise en charge – ONG avant', $rows->first()['mode']);
        $this->assertFalse($p->isFillable('organisme_financeur_id'));
        $this->assertFalse($p->isFillable('organisme_financeur_libelle'));
        $rattachement->appliquer($p, 'prise_en_charge', $ong->id);
        $this->assertFalse($p->isDirty('organisme_financeur_libelle'));
        $this->assertSame('ONG avant', $p->organisme_financeur_libelle);
        $rattachement->appliquer($p, 'wave', null);
        $this->assertNull($p->organisme_financeur_libelle);
        $this->assertSame('wave', $p->libelleModeDocument());
        $ancien = new ESBTPPaiement(['mode_paiement' => 'mairie']);
        $this->assertSame('Prise en charge – Mairie', $ancien->libelleModeDocument());
        $incomplet = new ESBTPPaiement(['mode_paiement' => 'prise_en_charge']);
        $this->assertSame('Prise en charge – organisme non renseigné', $incomplet->libelleModeDocument());
    }

    public function test_reliquats_nets_et_reserves_restent_distincts_des_frais_courants(): void
    {
        $catalogue = app(OrganismesFinanceursService::class);
        $ong = $catalogue->creer(['nom' => 'ONG dette', 'code' => 'ong_dette']);
        $source = ESBTPInscription::factory()->create();
        $destination = ESBTPInscription::factory()->create([
            'etudiant_id' => $source->etudiant_id,
            'annee_universitaire_id' => \App\Models\ESBTPAnneeUniversitaire::factory()->create()->id,
        ]);
        $frais = ESBTPFraisCategory::factory()->create();
        $sub = \App\Models\ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $source->id, 'frais_category_id' => $frais->id, 'amount' => 100000,
        ]);
        $dette = \App\Models\ESBTPReliquatDetail::create([
            'inscription_source_id' => $source->id, 'inscription_destination_id' => $destination->id,
            'frais_subscription_id' => $sub->id, 'montant_attendu' => 100000,
            'montant_paye' => 0, 'montant_reliquat' => 100000, 'montant_regle' => 0,
            'statut' => 'actif', 'date_creation' => now(), 'created_by' => \App\Models\User::factory()->create()->id,
        ]);
        $factory = ESBTPPaiement::factory()->pour($destination)->surCategorie($frais->id)->reliquat()
            ->state(['reliquat_detail_id' => $dette->id]);
        $parent = $factory->montant(40000)->make();
        app(RattachementPriseEnCharge::class)->appliquer($parent, 'prise_en_charge', $ong->id);
        $parent->save();
        $factory->montant(15000)->create([
            'mode_paiement' => 'avoir', 'nature' => 'avoir', 'avoir_kind' => 'credit',
            'parent_paiement_id' => $parent->id, 'reliquat_detail_id' => null,
        ]);
        $pending = $factory->enAttente()->montant(10000)->make();
        app(RattachementPriseEnCharge::class)->appliquer($pending, 'prise_en_charge', $ong->id);
        $pending->save();
        $factory->montant(2000)->create(['mode_paiement' => 'mairie']);
        $factory->montant(3000)->create(['mode_paiement' => 'wave']);
        $catalogue->definirActif($ong->id, false);

        $service = app(MontantsParOrganismeFinanceur::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $totaux = $service->pourReliquats([$dette->id]);
            $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
        }
        $this->assertEquals([
            'valides' => [$dette->id => ['organisme:'.$ong->id => 25000, 'historique:mairie' => 2000]],
            'en_attente' => [$dette->id => ['organisme:'.$ong->id => 10000]],
        ], $totaux);
        $this->assertSame(['valides' => [], 'en_attente' => []], $service->pourInscriptions([$destination->id]));
        $this->assertSame(['valides' => [], 'en_attente' => []], $service->pourReliquats([]));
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
