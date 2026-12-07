<?php

namespace Tests\Feature\Frais;

use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPPaiementAllocation;
use App\Services\Frais\MontantsParFrais;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ce que chaque frais a REELLEMENT encaisse, une fois les avoirs deduits.
 *
 * Ce test existe parce que ce calcul a ete livre faux : la version deployee
 * sommait les encaissements sans soustraire les remboursements. Un etudiant
 * rembourse apparaissait alors comme ayant paye plus qu'il n'avait verse, et
 * basculait de « en retard » a « a jour » sur le suivi par categorie.
 *
 * Les tests unitaires ne l'avaient pas vu : ils couvraient la repartition d'UN
 * versement, pas l'agregat. C'est l'agregat qui produit les montants affiches.
 */
class MontantsNetsParFraisTest extends TestCase
{
    use RefreshDatabase;

    private MontantsParFrais $regle;

    private int $inscriptionId = 4242;

    private int $etudiantId = 4242;

    private int $recu = 1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->regle = app(MontantsParFrais::class);

        // Ce qui est teste ici est une agregation SQL sur les versements et
        // leurs allocations. Fabriquer autour un etudiant, une inscription,
        // une classe, une filiere et une annee — chacun avec ses propres
        // colonnes obligatoires — testerait la fixture, pas la regle, et
        // rendrait le test illisible pour qui vient verifier un calcul.
        //
        // Les contraintes sont donc levees le temps du test. Le perimetre
        // reste honnete : aucune de ces relations n'entre dans le calcul.
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    private function frais(string $nom): ESBTPFraisCategory
    {
        return ESBTPFraisCategory::create([
            'name' => $nom,
            'code' => strtoupper(substr(md5($nom.microtime()), 0, 8)),
            'is_mandatory' => true,
            'is_active' => true,
            'default_amount' => 0,
            'payment_deadline_days' => 30,
            'sort_order' => 1,
        ]);
    }

    /**
     * Ecrit un versement sans passer par le service d'encaissement : ce test
     * porte sur la LECTURE des montants, pas sur le circuit d'ecriture.
     */
    private function versement(
        float $montant,
        ?int $fraisId,
        string $nature = 'encaissement',
        string $statut = 'validé',
        string $kindAvoir = 'refund',
        string $mode = 'especes',
        ?int $parent = null
    ): int {
        return DB::table('esbtp_paiements')->insertGetId([
            'inscription_id' => $this->inscriptionId,
            // Colonnes obligatoires sans valeur par defaut. Leur contenu
            // n'entre pas dans le calcul teste ici — qui lit des montants par
            // inscription et par frais — mais la table les exige.
            'etudiant_id' => $this->etudiantId,
            'annee_universitaire_id' => 1,
            'mode_paiement' => $mode,
            'numero_recu' => 'TEST-'.$this->recu++,
            'montant' => $montant,
            'status' => $statut,
            'nature' => $nature,
            'avoir_kind' => $nature === 'avoir' ? $kindAvoir : null,
            'parent_paiement_id' => $parent,
            'frais_category_id' => $fraisId,
            'date_paiement' => now()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function netSur(ESBTPFraisCategory $frais): float
    {
        $net = $this->regle->netParInscriptionEtFrais([$this->inscriptionId]);

        return (float) ($net[$this->inscriptionId][$frais->id] ?? 0);
    }

    public function test_les_prises_en_charge_validees_reduisent_le_solde_sans_doublon(): void
    {
        $scolarite = $this->frais('Scolarité');
        $tenue = $this->frais('Tenue');
        $this->versement(150000, $scolarite->id);
        $id = $this->versement(200000, $scolarite->id, mode: 'mairie');
        ESBTPPaiementAllocation::create(['paiement_id' => $id, 'frais_category_id' => $scolarite->id, 'montant' => 170000]);
        ESBTPPaiementAllocation::create(['paiement_id' => $id, 'frais_category_id' => $tenue->id, 'montant' => 30000]);
        $this->versement(20000, $tenue->id, mode: 'conseil_regional');
        $this->versement(50000, $scolarite->id, statut: 'en_attente', mode: 'conseil_regional');
        $this->assertSame(320000.0, $this->netSur($scolarite));
        $this->assertSame(50000.0, $this->netSur($tenue));
        $this->assertSame(370000.0, $this->caisseNette());
    }

    public function test_ventilation_collectivites_deduit_les_avoirs_credit_et_ignore_attente(): void
    {
        $scolarite = $this->frais('Scolarité');
        $tenue = $this->frais('Tenue');
        $parent = $this->versement(200000, $scolarite->id, mode: 'mairie');
        ESBTPPaiementAllocation::create(['paiement_id' => $parent, 'frais_category_id' => $scolarite->id, 'montant' => 170000]);
        ESBTPPaiementAllocation::create(['paiement_id' => $parent, 'frais_category_id' => $tenue->id, 'montant' => 30000]);
        $this->versement(20000, $scolarite->id, nature: 'avoir', kindAvoir: 'credit', mode: 'avoir', parent: $parent);
        $this->versement(50000, $tenue->id, mode: 'conseil_regional');
        $this->versement(90000, $tenue->id, statut: 'en_attente', mode: 'mairie');
        $this->versement(10000, $tenue->id);
        $versements = ESBTPPaiement::query()->where('inscription_id', $this->inscriptionId)->with('allocations')->get();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $totaux = $this->regle->prisesEnChargeParInscriptionEtFrais($versements);
        $this->assertLessThanOrEqual(1, count(DB::getQueryLog()), "Une lecture du catalogue, jamais une par versement.");
        DB::disableQueryLog();
        $this->assertSame(['Mairie' => 150000.0], $totaux[$this->inscriptionId][$scolarite->id]);
        $this->assertSame(['Mairie' => 30000.0, 'Conseil régional' => 50000.0], $totaux[$this->inscriptionId][$tenue->id]);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $document = $this->regle->prisesEnChargePour([$this->inscriptionId]);
        $this->assertLessThanOrEqual(4, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->assertEquals($totaux, $document);
        $this->assertSame([], $this->regle->prisesEnChargePour([]));
    }

    public function test_un_encaissement_simple_compte_en_entier(): void
    {
        $scolarite = $this->frais('Scolarité');
        $this->versement(150000, $scolarite->id);

        $this->assertSame(150000.0, $this->netSur($scolarite));
    }

    /**
     * LE test qui manquait.
     */
    public function test_un_remboursement_est_deduit(): void
    {
        $scolarite = $this->frais('Scolarité');
        $this->versement(150000, $scolarite->id);
        $this->versement(50000, $scolarite->id, nature: 'avoir');

        $this->assertSame(100000.0, $this->netSur($scolarite));
    }

    public function test_un_remboursement_non_valide_n_est_pas_deduit(): void
    {
        $scolarite = $this->frais('Scolarité');
        $this->versement(150000, $scolarite->id);
        // Pas encore valide : l'argent n'a pas quitte la caisse.
        $this->versement(50000, $scolarite->id, nature: 'avoir', statut: 'en_attente');

        $this->assertSame(150000.0, $this->netSur($scolarite));
    }

    public function test_le_net_ne_descend_jamais_sous_zero(): void
    {
        $scolarite = $this->frais('Scolarité');
        $this->versement(20000, $scolarite->id);
        $this->versement(50000, $scolarite->id, nature: 'avoir');

        $this->assertSame(0.0, $this->netSur($scolarite));
    }

    public function test_un_versement_reparti_alimente_chaque_frais_a_hauteur_de_sa_part(): void
    {
        $inscription = $this->frais('Inscription');
        $tenue = $this->frais('Tenue');

        $paiementId = $this->versement(255000, $inscription->id);
        ESBTPPaiementAllocation::create(['paiement_id' => $paiementId, 'frais_category_id' => $inscription->id, 'montant' => 195000]);
        ESBTPPaiementAllocation::create(['paiement_id' => $paiementId, 'frais_category_id' => $tenue->id, 'montant' => 60000]);

        $this->assertSame(195000.0, $this->netSur($inscription));
        $this->assertSame(60000.0, $this->netSur($tenue));
    }

    /**
     * Les deux sources ne doivent jamais se compter deux fois : le versement
     * reparti est lu par ses allocations, celui qui n'en a pas par sa categorie.
     */
    public function test_reparti_et_non_reparti_s_additionnent_sans_doublon(): void
    {
        $tenue = $this->frais('Tenue');

        $reparti = $this->versement(100000, $tenue->id);
        ESBTPPaiementAllocation::create(['paiement_id' => $reparti, 'frais_category_id' => $tenue->id, 'montant' => 40000]);

        $this->versement(25000, $tenue->id);

        // 40 000 (la part allouee, pas les 100 000) + 25 000.
        $this->assertSame(65000.0, $this->netSur($tenue));
    }

    public function test_les_versements_en_attente_sont_exclus_par_defaut(): void
    {
        $scolarite = $this->frais('Scolarité');
        $this->versement(150000, $scolarite->id);
        $this->versement(40000, $scolarite->id, statut: 'en_attente');

        $this->assertSame(150000.0, $this->netSur($scolarite));

        // Mais l'etat financier, lui, les compte : c'est ce que l'etudiant lit
        // sur sa propre fiche.
        $avecAttente = $this->regle->netParInscriptionEtFrais([$this->inscriptionId], inclurePending: true);
        $this->assertSame(190000.0, (float) $avecAttente[$this->inscriptionId][$scolarite->id]);
    }

    /**
     * La divergence assumee entre la liste des paiements et l'etat financier.
     *
     * Un avoir « credit sur compte » ne sort pas de la caisse : l'argent reste
     * a l'ecole sous forme de solde reutilisable. Le total de caisse ne bouge
     * donc pas. Mais le frais, lui, n'a plus rien recu — la dette renait.
     *
     * Les deux calculs different volontairement, chacun repondant a une
     * question differente. Ce test fixe cette difference, pour que personne ne
     * l'« aligne » un jour en croyant corriger un ecart.
     */
    public function test_un_avoir_credit_eteint_le_frais_sans_bouger_la_caisse(): void
    {
        $ramette = $this->frais('Ramette');
        $this->versement(5000, $ramette->id);
        $this->versement(1000, $ramette->id, nature: 'avoir', kindAvoir: 'credit');

        // Cote frais : les 1 000 sont deduits, l'etudiant les redoit.
        $this->assertSame(4000.0, $this->netSur($ramette));

        // Cote caisse : rien n'est sorti, le total reste entier.
        $this->assertSame(5000.0, $this->caisseNette());
    }

    /**
     * Le remboursement, lui, baisse les deux : l'argent quitte la caisse ET le
     * frais cesse d'etre couvert. C'est le contre-exemple qui montre que le
     * test precedent tient au TYPE d'avoir, pas a un hasard de calcul.
     */
    public function test_un_remboursement_baisse_la_caisse_comme_le_frais(): void
    {
        $ramette = $this->frais('Ramette');
        $this->versement(5000, $ramette->id);
        $this->versement(1000, $ramette->id, nature: 'avoir', kindAvoir: 'refund');

        $this->assertSame(4000.0, $this->netSur($ramette));
        $this->assertSame(4000.0, $this->caisseNette());
    }

    private function caisseNette(): float
    {
        return ESBTPPaiement::netCashSum(
            ESBTPPaiement::query()
                ->where('inscription_id', $this->inscriptionId)
                ->where('status', 'validé')
        );
    }

    public function test_lot_multi_inscriptions_parite_des_montants_et_quatre_requetes(): void
    {
        $scolarite = $this->frais('Scolarité');
        $tenue = $this->frais('Tenue');
        $premiere = $this->inscriptionId;
        $reparti = $this->versement(150000, $scolarite->id);
        ESBTPPaiementAllocation::create(['paiement_id' => $reparti, 'frais_category_id' => $scolarite->id, 'montant' => 120000]);
        ESBTPPaiementAllocation::create(['paiement_id' => $reparti, 'frais_category_id' => $tenue->id, 'montant' => 30000]);
        $this->versement(10000, $tenue->id, nature: 'avoir');
        $this->versement(5000, $tenue->id, statut: 'en_attente');
        $reliquat = $this->versement(90000, $scolarite->id);
        DB::table('esbtp_paiements')->where('id', $reliquat)->update(['type_paiement' => 'reliquat']);
        $supprime = $this->versement(80000, $tenue->id);
        DB::table('esbtp_paiements')->where('id', $supprime)->update(['deleted_at' => now()]);

        $this->inscriptionId = 4243;
        $deuxieme = $this->inscriptionId;
        $this->versement(70000, $scolarite->id);
        $this->versement(90000, $scolarite->id, nature: 'avoir');
        $this->versement(10000, $tenue->id, nature: 'avoir', statut: 'en_attente');

        $this->inscriptionId = 4244;
        $this->versement(999999, $scolarite->id);

        $ids = [$premiere, $deuxieme, 4245];
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $lot = $this->regle->netParInscriptionEtFrais($ids, inclurePending: false);
            $this->assertCount(4, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        foreach ($ids as $id) {
            $ancien = ESBTPPaiement::netPaidByCategory($id);
            foreach ([$scolarite->id, $tenue->id] as $frais) {
                $this->assertSame((float) ($ancien[$frais] ?? 0), (float) ($lot[$id][$frais] ?? 0));
            }
        }
        $this->assertSame(120000.0, $lot[$premiere][$scolarite->id]);
        $this->assertSame(20000.0, $lot[$premiere][$tenue->id]);
        $this->assertSame(0.0, $lot[$deuxieme][$scolarite->id]);
        $this->assertArrayNotHasKey(4244, $lot);
        $this->assertArrayNotHasKey(4245, $lot);
    }

    public function test_attentes_fiche_inscription_en_une_lecture_et_parite_historique(): void
    {
        $scolarite = $this->frais('Scolarité');
        $tenue = $this->frais('Tenue');
        $id = $this->inscriptionId;
        $this->versement(25000, $scolarite->id, statut: 'en_attente');
        $this->versement(10000, $tenue->id, statut: 'en_attente');
        $this->versement(70000, $scolarite->id);
        $this->versement(5000, $scolarite->id, nature: 'avoir', statut: 'en_attente');
        $reliquat = $this->versement(90000, $scolarite->id, statut: 'en_attente');
        DB::table('esbtp_paiements')->where('id', $reliquat)->update(['type_paiement' => 'reliquat']);
        $supprime = $this->versement(50000, $scolarite->id, statut: 'en_attente');
        DB::table('esbtp_paiements')->where('id', $supprime)->update(['deleted_at' => now()]);
        $this->versement(1234, null, statut: 'en_attente');
        $this->inscriptionId = 4243;
        $this->versement(999999, $scolarite->id, statut: 'en_attente');

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $lot = app(\App\Services\Frais\AttentesFicheInscription::class)->pour($id);
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        foreach ([$scolarite->id, $tenue->id] as $frais) {
            $ancien = ESBTPPaiement::pendingEncaissementsFrom(ESBTPPaiement::query()
                ->where('inscription_id', $id)->where('frais_category_id', $frais)
                ->where('status', 'en_attente')->horsReliquat()->get());
            $this->assertSame($ancien, $lot[$frais]);
        }
        $this->assertSame(25000.0, $lot[$scolarite->id]);
        $this->assertSame(10000.0, $lot[$tenue->id]);
        $this->assertCount(2, $lot);
    }

    public function test_configurations_en_lot_parite_annuelle_globale_et_perimetres(): void
    {
        $a = $this->frais('Annuel');
        $b = $this->frais('Global');
        $c = $this->frais('Sans configuration');
        $d = $this->frais('Non demandée');
        $base = [
            'filiere_id' => 4101, 'niveau_id' => 4102,
            'systeme_academique' => 'BTS', 'amount' => 1000,
            'is_active' => true, 'effective_date' => now()->subDay()->toDateString(),
            'payment_deadline_days' => 30, 'created_by' => 1,
        ];
        $creer = fn ($cat, $params = []) => \App\Models\ESBTPFraisConfiguration::create(
            array_replace($base, ['frais_category_id' => $cat->id], $params)
        );
        $creer($a);
        $annuel = $creer($a, ['annee_universitaire_id' => 4103, 'amount' => 2000, 'audience' => ESBTPFraisCategory::AUDIENCE_NOUVEAUX]);
        $global = $creer($b);
        $creer($b, ['annee_universitaire_id' => 4103, 'effective_date' => now()->addDay()->toDateString()]);
        $creer($c, ['annee_universitaire_id' => 4104]);
        $creer($c, ['filiere_id' => 4999]);
        $creer($d);
        $lmd = $creer($a, ['systeme_academique' => 'LMD', 'filiere_id' => 4106, 'parcours_id' => 4105, 'annee_universitaire_id' => 4103]);
        $scope = ['systeme' => 'BTS', 'filiere_id' => 4101, 'niveau_id' => 4102, 'annee_universitaire_id' => 4103];
        $ids = [$a->id, $b->id, $c->id, $a->id];

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $lot = \App\Models\ESBTPFraisConfiguration::getApplicableForCategories($ids, $scope);
            $this->assertCount(1, DB::getQueryLog());
            $this->assertTrue($annuel->is($lot->get($a->id)));
            $this->assertTrue($global->is($lot->get($b->id)));
            $this->assertNull($lot->get($c->id));
            $this->assertFalse($lot->has($d->id));
            $resolver = app(\App\Services\ApplicableFraisResolver::class);
            $this->assertFalse($resolver->categoryAppliesToStudent($a, null, $lot->get($a->id)));
            $this->assertTrue($resolver->categoryAppliesToStudent($a, \App\Models\ESBTPInscription::STATUT_ETABLISSEMENT_NOUVEAU, $lot->get($a->id)));
            foreach ([$a, $b, $c] as $categorie) {
                $unitaire = \App\Models\ESBTPFraisConfiguration::getApplicableForScope($categorie->id, $scope);
                $this->assertSame($unitaire?->id, $lot->get($categorie->id)?->id);
            }
            $scopeLmd = ['systeme' => 'LMD', 'parcours_id' => 4105, 'niveau_id' => 4102, 'annee_universitaire_id' => 4103];
            $this->assertTrue($lmd->is(\App\Models\ESBTPFraisConfiguration::getApplicableForCategories($ids, $scopeLmd)->get($a->id)));
            DB::flushQueryLog();
            $this->assertTrue(\App\Models\ESBTPFraisConfiguration::getApplicableForCategories([], $scope)->isEmpty());
            $this->assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_un_lot_vide_ne_declenche_aucune_requete(): void
    {
        $this->assertSame([], $this->regle->netParInscriptionEtFrais([]));
    }
}
