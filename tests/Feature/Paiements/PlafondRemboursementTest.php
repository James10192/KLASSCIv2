<?php

namespace Tests\Feature\Paiements;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPReliquatDetail;
use App\Models\User;
use App\Services\Frais\RembourserTropPercu;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class PlafondRemboursementTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;
    private ESBTPInscription $fiche;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        SettingsHelper::setOrCreate('comptabilite.period_locked_until', '', 'comptabilite', 'string');
        $droits = ['admin.access', RembourserTropPercu::DROIT, 'inscriptions.view', 'finances.etudiants.voir', 'paiements.avoir', 'paiements.view'];
        foreach ($droits as $droit) {
            Permission::findOrCreate($droit, 'web');
        }
        $this->agent = User::factory()->create();
        $this->agent->givePermissionTo($droits);
        $this->actingAs($this->agent);
        $this->fiche = ESBTPInscription::factory()->create(['created_by' => $this->agent->id]);
    }

    private function frais(ESBTPInscription $fiche, int $du): ESBTPFraisSubscription
    {
        return ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $fiche->id, 'frais_category_id' => ESBTPFraisCategory::factory()->create()->id,
            'amount' => $du, 'is_active' => true, 'created_by' => $this->agent->id,
        ]);
    }

    private function versement(int $frais, int $montant, string $statut = 'validé'): ESBTPPaiement
    {
        return ESBTPPaiement::create([
            'inscription_id' => $this->fiche->id, 'etudiant_id' => $this->fiche->etudiant_id,
            'annee_universitaire_id' => $this->fiche->annee_universitaire_id,
            'frais_category_id' => $frais, 'montant' => $montant, 'mode_paiement' => 'espèces',
            'status' => $statut, 'nature' => 'encaissement', 'type_paiement' => 'inscription',
            'date_paiement' => today(), 'numero_recu' => uniqid('REC-'), 'created_by' => $this->agent->id,
        ]);
    }

    private function autreAnnee(int $du): ESBTPFraisSubscription
    {
        $autre = ESBTPInscription::factory()->create(['etudiant_id' => $this->fiche->etudiant_id]);

        return $this->frais($autre, $du);
    }

    private function reporter(ESBTPFraisSubscription $source, int $destination, int $montant, int $paye = 0): ESBTPReliquatDetail
    {
        return ESBTPReliquatDetail::create([
            'inscription_source_id' => $source->inscription_id, 'inscription_destination_id' => $destination,
            'frais_subscription_id' => $source->id, 'montant_attendu' => $source->amount, 'montant_paye' => 0,
            'montant_reliquat' => $montant, 'montant_regle' => $paye, 'date_creation' => now(),
            'statut' => $paye ? 'partiellement_regle' : 'actif', 'created_by' => $this->agent->id,
        ]);
    }

    /**
     * Cas 2025-2026 reconstitués en milliers de FCFA, sans identités ni références réelles.
     * Dû [inscription, scolarité] : null = absent, négatif = désactivé, 0 = gratuit.
     * Reçus validés : positif = inscription, négatif = scolarité, paire = versement ventilé.
     * Puis dettes directes des autres années, reliquat ouvert et maximum attendu.
     */
    public static function dossiers(): iterable
    {
        yield 'Abidjan 2455' => [[150, 525], [150, -500, [475, 25]], 0, 0, 475];
        yield 'Abidjan 2601' => [[150, 350], [-500], 0, 0, 0];
        yield 'Abidjan 2700' => [[150, 0], [150, 80], 0, 0, 80];
        yield 'Abidjan 2747' => [[150, 525], [150, 150], 0, 0, 0];
        yield 'Abidjan 2758' => [[150, 75], [-200, -100, 100, -100], 500, 50, 0];
        yield 'Abidjan 3060' => [[-150, 0], [85], 100, 0, 0];
        yield 'Abidjan 3094' => [[150, null], [-150], 0, 0, 0];
        yield 'Abidjan 3341' => [[150, 525], [100, 100, -300], 0, 0, 0];
        yield 'Abidjan 3367' => [[150, 350], [200, -300], 300, 0, 0];
        yield 'Abidjan 3384' => [[150, 525], [275, -100, -150, -150], 590, 0, 0];
        yield 'Abidjan 3490' => [[150, 300], [150, -120, -50, -270, -35], 0, 0, 175];
        yield 'Abidjan 3589' => [[150, 350], [50, 150, -50, -50, -50, -50, -50, -50], 0, 0, 0];
        yield 'Abidjan 3893' => [[150, 56], [544, -20, -35, -1], 550, 394, 0];
        yield 'Abidjan 3986' => [[150, 0], [-50, -50, -15, 150], 35, 0, 0];
        yield 'Abidjan 4195' => [[150, 0], [100, 100], 0, 0, 50];
        yield 'Abidjan 4284' => [[150, 850], [150, 950], 0, 0, 100];
        yield 'Abidjan 4314' => [[150, 300], [300, -200, -100], 0, 0, 150];
        yield 'Abidjan 4315' => [[150, 850], [500], 0, 0, 0];
        yield 'Abidjan 4322' => [[150, 525], [150, -350, -450], 0, 0, 275];
        yield 'Abidjan 4338' => [[150, 500], [350, -300, -200], 0, 0, 200];
        yield 'Abidjan 4426' => [[150, 525], [250, -270], 0, 0, 0];
        yield 'Abidjan 4428' => [[150, 850], [250, -200], 0, 0, 0];
        yield 'Abidjan 4554' => [[150, 1000], [500, -400, -100], 0, 0, 0];
        yield 'Abidjan 4637' => [[-150, null], [40], 100, 0, 0];
        yield 'Abidjan 4685' => [[150, 1000], [500, -650], 0, 0, 0];
        yield 'Abidjan 5280' => [[-150, null], [50, 100], 200, 0, 0];
        yield 'Yakro 3033' => [[-150, null], [50], 150, 0, 0];
        yield 'Yakro 3116' => [[null, null], [150], 0, 0, 0];
    }

    #[DataProvider('dossiers')]
    public function test_plafond_des_dossiers(array $dus, array $recus, int $autres, int $report, int $plafond): void
    {
        $categories = [];
        $lignes = [];
        foreach ($dus as $k => $du) {
            $souscription = $du === null ? null : $this->frais($this->fiche, abs($du) * 1000);
            if ($du < 0) {
                $souscription->update(['is_active' => false]);
            }
            $lignes[$k] = $souscription;
            $categories[$k] = $souscription?->frais_category_id ?? ESBTPFraisCategory::factory()->create()->id;
        }
        $parts = [[], []];
        foreach ($recus as $r) {
            $montants = is_array($r) ? $r : [max(0, $r), max(0, -$r)];
            $categorie = is_array($r) || $r > 0 ? $categories[0] : $categories[1];
            $piece = $this->versement($categorie, array_sum($montants) * 1000);
            foreach ($montants as $k => $montant) {
                if (! $montant) {
                    continue;
                }
                $parts[$k][$piece->id] = $montant;
                if (is_array($r)) {
                    $piece->allocations()->create(['frais_category_id' => $categories[$k], 'montant' => $montant * 1000]);
                }
            }
        }
        $source = array_sum($parts[0]) > max(0, $dus[0]) ? 0 : 1;
        if ($autres) {
            $autre = $this->autreAnnee($autres * 1000);
            if ($report) {
                // Sur 3893, le report de scolarité précède la révision du tarif.
                $this->reporter($lignes[1 - $source], $autre->inscription_id, $report * 1000);
            }
        }
        $resultat = $this->getJson(route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $categories[$source]]))
            ->assertOk()->assertJsonPath('plafond', $plafond * 1000);
        $attendus = $plafond ? array_map(fn ($part) => min($part, $plafond) * 1000, $parts[$source]) : [];
        self::assertEquals($attendus, collect($resultat->json('recus'))->pluck('maximum', 'id')->all());
        // Un autre reçu du dossier peut porter sur un frais soldé (3986).
        foreach (ESBTPPaiement::where('inscription_id', $this->fiche->id)->encaissements()->get() as $recu) {
            $this->getJson(route('esbtp.paiements.avoir.plafond', $recu))
                ->assertOk()->assertJsonPath('maximum', $attendus[$recu->id] ?? 0);
        }
        $recu = ESBTPPaiement::findOrFail(array_key_last($parts[$source]));
        $this->postJson(route('esbtp.inscriptions.remboursements.store', $this->fiche),
            $this->remise($recu, $plafond * 1000 + 1))
            ->assertUnprocessable()->assertJsonValidationErrors('montant');
        self::assertFalse($recu->childAvoirs()->exists());
    }

    private function remise(ESBTPPaiement $paiement, int $montant): array
    {
        return [
            'paiement_id' => $paiement->id, 'frais_id' => $paiement->frais_category_id,
            'montant' => $montant, 'motif' => 'Régularisation du trop-perçu',
            'date_paiement' => today()->toDateString(), 'mode_paiement' => 'especes',
            'beneficiaire' => 'Bénéficiaire test', 'reference' => uniqid('REM-'), 'remise_confirmee' => '1',
        ];
    }

    public function test_3986_le_recu_du_frais_solde_ne_peut_pas_prelever_sur_un_tarif_a_zero(): void
    {
        $inscription = $this->frais($this->fiche, 150000)->frais_category_id;
        $scolarite = $this->frais($this->fiche, 0)->frais_category_id;
        $this->autreAnnee(35000);
        $recu = $this->versement($inscription, 150000);
        $this->versement($scolarite, 115000);
        $this->getJson(route('esbtp.paiements.avoir.plafond', $recu))
            ->assertOk()->assertJsonPath('maximum', 0);
        $this->postJson(route('esbtp.paiements.avoir.store', $recu), [
            'montant' => 1, 'avoir_kind' => 'refund', 'motif' => 'Contrôle du frais soldé',
        ])->assertForbidden();
        self::assertFalse($recu->childAvoirs()->exists());
    }

    public function test_4284_deux_cheques_plafond_partage_et_rejet_des_contournements(): void
    {
        $frais = $this->frais($this->fiche, 150000)->frais_category_id;
        $this->frais($this->fiche, 850000);
        $a = $this->versement($frais, 150000);
        $b = $this->versement($frais, 950000);
        $a->update(['mode_paiement' => 'cheque']);
        $b->update(['mode_paiement' => 'cheque']);
        $choix = route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $frais]);
        $emission = route('esbtp.inscriptions.remboursements.store', $this->fiche);
        $this->getJson($choix)->assertOk()->assertJsonPath('excedent_frais', 950000)
            ->assertJsonPath('plafond', 100000)->assertJsonCount(2, 'recus')
            ->assertJsonPath('recus.0.maximum', 100000)->assertJsonPath('recus.1.maximum', 100000);
        $plafondRecu = route('esbtp.paiements.avoir.plafond', $b);
        $this->getJson($plafondRecu)->assertOk()->assertExactJson(['maximum' => 100000]);
        $this->get(route('esbtp.paiements.show', $b))->assertOk()->assertSee('plafond-remboursement');
        $this->get(route('esbtp.inscriptions.show', $this->fiche))->assertOk()
            ->assertSee('data-remboursement=', false)->assertSee('Maximum remboursable');
        $this->postJson($emission, $this->remise($b, 100001))->assertUnprocessable()->assertJsonValidationErrors('montant');
        $this->postJson(route('esbtp.paiements.avoir.store', $b), [
            'montant' => 950000, 'avoir_kind' => 'refund', 'motif' => 'Sortie supérieure au crédit du dossier',
        ])->assertForbidden();
        self::assertFalse($b->childAvoirs()->exists());
        $this->postJson($emission, $this->remise($b, 60000))->assertCreated()->assertJsonPath('reste', 40000);
        $this->getJson($choix)->assertOk()->assertJsonPath('plafond', 40000)
            ->assertJsonPath('recus.0.maximum', 40000)->assertJsonPath('recus.1.maximum', 40000);
        foreach ([$a, $b] as $piece) {
            $this->getJson(route('esbtp.paiements.avoir.plafond', $piece))->assertOk()->assertJsonPath('maximum', 40000);
        }
        $this->postJson($emission, $this->remise($a, 40001))->assertUnprocessable();
        $this->postJson($emission, $this->remise($a, 40000))->assertCreated()->assertJsonPath('reste', 0);
        $this->getJson($choix)->assertOk()->assertJsonCount(0, 'recus');
        $this->postJson($emission, $this->remise($b, 1))->assertUnprocessable();
        foreach ([$a, $b] as $piece) {
            $this->getJson(route('esbtp.paiements.avoir.plafond', $piece))->assertOk()->assertJsonPath('maximum', 0);
        }
        $this->get(route('esbtp.inscriptions.show', $this->fiche))->assertOk()
            ->assertDontSee('data-remboursement=', false)->assertSee('Aucun montant remboursable');
        self::assertSame(1000000.0, ESBTPPaiement::netPaidForInscription($this->fiche->id));
        self::assertSame(950000, (int) $b->fresh()->montant);
        $calcul = $b->childAvoirs()->sole()->metadata['decharge']['calcul'];
        self::assertEquals(950000, $calcul['excedent_frais']);
        self::assertEquals(100000, $calcul['plafond']);
    }

    public function test_un_reliquat_partiellement_regle_est_reserve_une_fois_et_relu_apres_ouverture(): void
    {
        $source = $this->autreAnnee(130000);
        $report = $this->reporter($source, $this->fiche->id, 100000, 75000);
        $frais = $this->frais($this->fiche, 150000)->frais_category_id;
        $recu = $this->versement($frais, 250000);
        $this->versement($frais, 70000, 'en_attente');
        $choix = route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $frais]);
        $this->getJson($choix)->assertOk()->assertJsonPath('plafond', 45000)
            ->assertJsonPath('autres_annees', 30000)->assertJsonPath('reliquats', 25000)
            ->assertJsonCount(1, 'recus');
        $report->update(['montant_regle' => 15000]);
        $this->postJson(route('esbtp.inscriptions.remboursements.store', $this->fiche),
            $this->remise($recu, 45000))->assertUnprocessable()->assertJsonValidationErrors('montant');
        self::assertFalse($recu->childAvoirs()->exists());
        $this->getJson($choix)->assertOk()->assertJsonPath('plafond', 0);
        $this->get(route('esbtp.inscriptions.show', $this->fiche))->assertOk()
            ->assertDontSee('data-remboursement=', false);
    }

    public function test_le_plafond_par_frais_reste_applicable_une_fois_le_report_solde(): void
    {
        $frais = $this->frais($this->fiche, 150000)->frais_category_id;
        $this->versement($frais, 160000);
        $this->versement($this->frais($this->fiche, 100000)->frais_category_id, 140000);
        $source = $this->autreAnnee(50000);
        $r = $this->reporter($source, $this->fiche->id, 50000);
        $choix = route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $frais]);
        $this->getJson($choix)->assertOk()->assertJsonPath('plafond', 0);
        $r->update(['montant_regle' => 50000, 'statut' => 'totalement_regle']);
        $this->getJson($choix)->assertOk()->assertJsonPath('plafond', 10000)
            ->assertJsonPath('recus.0.maximum', 10000)->assertJsonPath('reliquats', 0);
    }

    public function test_2455_un_recu_deja_reparti_ne_libere_pas_la_scolarite_soldee(): void
    {
        $inscription = $this->frais($this->fiche, 150000)->frais_category_id;
        $scolarite = $this->frais($this->fiche, 525000)->frais_category_id;
        $this->versement($inscription, 150000);
        $premier = $this->versement($inscription, 500000);
        $premier->allocations()->create(['frais_category_id' => $scolarite, 'montant' => 500000]);
        $second = $this->versement($inscription, 500000);
        foreach ([$scolarite => 25000, $inscription => 475000] as $id => $part) {
            $second->allocations()->create(['frais_category_id' => $id, 'montant' => $part]);
        }
        $url = route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $inscription]);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'recus')
            ->assertJsonPath('recus.0.id', $second->id)->assertJsonPath('recus.0.maximum', 475000)
            ->assertJsonPath('recus.1.maximum', 150000);
        $this->postJson(route('esbtp.inscriptions.remboursements.store', $this->fiche),
            $this->remise($premier, 10000))->assertNotFound();
        self::assertFalse($premier->childAvoirs()->exists());
    }

    public function test_un_credit_sur_une_autre_annee_ne_peut_pas_etre_retire_sur_ce_recu(): void
    {
        $frais = $this->frais($this->fiche, 150000)->frais_category_id;
        $this->versement($frais, 200000);
        $autre = $this->autreAnnee(100000);
        $paiement = $this->versement($autre->frais_category_id, 400000);
        $paiement->update([
            'inscription_id' => $autre->inscription_id,
            'annee_universitaire_id' => $autre->inscription->annee_universitaire_id,
        ]);
        $this->getJson(route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $frais]))
            ->assertOk()->assertJsonPath('plafond', 50000);
    }

    public function test_un_versement_en_attente_ne_libere_aucun_credit_et_la_consultation_reste_protegee(): void
    {
        $frais = $this->frais($this->fiche, 150000)->frais_category_id;
        $parent = $this->versement($frais, 180000);
        $this->frais($this->fiche, 40000);
        $this->versement($frais, 90000, 'en_attente');
        $this->getJson(route('esbtp.inscriptions.remboursements.choix', [$this->fiche, $frais]))
            ->assertOk()->assertJsonPath('plafond', 0)->assertJsonPath('excedent_frais', 30000);
        $this->getJson(route('esbtp.paiements.avoir.plafond', $parent))->assertOk()->assertJsonPath('maximum', 0);
        $this->agent->revokePermissionTo('paiements.avoir');
        $this->getJson(route('esbtp.paiements.avoir.plafond', $parent))->assertForbidden();
    }
}
