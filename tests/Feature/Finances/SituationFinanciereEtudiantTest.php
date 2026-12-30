<?php

namespace Tests\Feature\Finances;

use App\Domain\Comptabilite\Paiements\Actions\ValiderPaiement;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPReliquatDetail;
use App\Models\User;
use App\Services\AvoirService;
use App\Services\Finances\ReportsFicheInscription;
use App\Services\Finances\SituationFinanciereEtudiant;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SituationFinanciereEtudiantTest extends TestCase
{
    use DatabaseTransactions;

    private User $caissier;
    private ESBTPInscription $ancien;
    private ESBTPInscription $nouveau;
    private ESBTPReliquatDetail $report;

    protected function setUp(): void
    {
        parent::setUp();
        $this->caissier = User::factory()->create();
        $this->actingAs($this->caissier);

        $oldYear = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2024-2025',
            'start_date' => now()->subYears(2),
            'end_date' => now()->subYear(),
        ]);
        $newYear = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2025-2026',
            'start_date' => now()->subYear(),
            'end_date' => now(),
        ]);
        $this->ancien = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $oldYear->id,
            'status' => 'active',
        ]);
        $this->nouveau = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $newYear->id,
            'etudiant_id' => $this->ancien->etudiant_id,
            'status' => 'active',
        ]);
        $cat = ESBTPFraisCategory::factory()->create();
        $ancienneDette = ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->ancien->id,
            'frais_category_id' => $cat->id,
            'amount' => 150000,
            'is_active' => true,
        ]);
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->nouveau->id,
            'frais_category_id' => $cat->id,
            'amount' => 300000,
            'is_active' => true,
        ]);
        $this->report = ESBTPReliquatDetail::create([
            'inscription_source_id' => $this->ancien->id,
            'inscription_destination_id' => $this->nouveau->id,
            'frais_subscription_id' => $ancienneDette->id,
            'montant_attendu' => 150000,
            'montant_paye' => 0,
            'montant_reliquat' => 150000,
            'montant_regle' => 0,
            'statut' => 'actif',
            'date_creation' => now(),
            'created_by' => $this->caissier->id,
        ]);
    }

    private function situation(): array
    {
        return app(SituationFinanciereEtudiant::class)->pour(
            $this->ancien->etudiant_id, $this->nouveau->id
        );
    }

    public function test_dette_reportee_comptee_une_seule_fois(): void
    {
        $s = $this->situation();
        $this->assertSame(300000.0, $s['courant']);
        $this->assertSame(150000.0, $s['arrieres']);
        $this->assertSame(450000.0, $s['total']);
        $this->assertSame(0.0, (float) $s['annees']->firstWhere('inscription_id', $this->ancien->id)['non_reporte']);
        $this->assertSame('2024-2025', $s['reliquats']->first()['annee_origine']);
    }

    public function test_les_reports_de_la_fiche_separent_attentes_et_soldes_et_respectent_les_droits(): void
    {
        $this->paiementReliquat(5000);
        $this->paiementReliquat(7000);
        $fiche = app(ReportsFicheInscription::class);
        $entrant = $fiche->pour($this->nouveau, true);
        $this->assertEquals(12000, $entrant['attentesParReliquat'][$this->report->id]);
        $this->assertEquals(150000, $entrant['statistiquesReliquats']['total_reliquats_entrants']);
        $sortant = $fiche->pour($this->ancien, true);
        $this->assertEquals(150000, $sortant['statistiquesReliquats']['total_reliquats_sortants']);
        $masque = $fiche->pour($this->nouveau, false);
        $this->assertNull($masque['situationFinanciereEtudiant']);
        $this->assertEmpty($masque['reliquatsEntrants']);
        $this->assertSame([], $masque['attentesParReliquat']);
        $this->assertEmpty($fiche->pour($this->ancien, false)['reliquatsSortants']);
    }

    public function test_prise_en_charge_validee_appartient_a_son_inscription(): void
    {
        $cat = ESBTPFraisSubscription::where('inscription_id', $this->nouveau->id)->firstOrFail()->frais_category_id;
        ESBTPPaiement::factory()->pour($this->nouveau)->montant(60000)->create([
            'mode_paiement' => 'mairie', 'frais_category_id' => $cat,
        ]);
        ESBTPPaiement::factory()->pour($this->nouveau)->enAttente()->montant(20000)->create([
            'mode_paiement' => 'conseil_regional', 'frais_category_id' => $cat,
        ]);
        $s = $this->situation();
        $ligne = $s['annees']->firstWhere('inscription_id', $this->nouveau->id);
        $this->assertEquals(60000, $ligne['prises_en_charge']['Mairie']);
        $this->assertEquals(0, $ligne['prises_en_charge']['Conseil régional'] ?? 0);
        $this->assertEquals(240000, $s['courant']);
        $this->assertEquals(150000, $s['arrieres']);
    }

    public function test_dernier_report_du_poste_meme_solde_ou_hors_du_lot_prime_sans_double_dette(): void
    {
        $autre = ESBTPInscription::factory()->create([
            'etudiant_id' => $this->nouveau->etudiant_id, 'status' => 'active',
        ]);
        $dernier = $this->report->replicate();
        $dernier->inscription_destination_id = $autre->id;
        $dernier->montant_regle = 50000;
        $dernier->statut = 'partiellement_regle';
        $dernier->save();

        $this->assertSame([], SituationFinanciereEtudiant::reportsRestantsParDestination([]));
        $this->assertSame([$this->nouveau->id => 0.0],
            SituationFinanciereEtudiant::reportsRestantsParDestination([$this->nouveau->id]));
        $ids = [$this->nouveau->id, $autre->id];
        $soldes = SituationFinanciereEtudiant::reportsRestantsParDestination($ids);
        $this->assertSame([$this->nouveau->id => 0.0, $autre->id => 100000.0], $soldes);
        $this->assertSame($this->situation()['arrieres_reportes'], array_sum($soldes));

        $stats = app(\App\Services\PaymentStatsService::class);
        $totaux = $stats->calculateReliquatsStats(collect([$this->nouveau, $autre]));
        $this->assertEquals(100000, collect($totaux)->filter(fn ($v, $cle) => str_ends_with($cle, '_pending'))->sum());
        $this->assertEquals(0, array_sum($stats->calculateReliquatsStats(collect([$this->nouveau]))));

        $dernier->update(['statut' => 'totalement_regle', 'montant_regle' => 150000]);
        $this->assertSame([$this->nouveau->id => 0.0, $autre->id => 0.0],
            SituationFinanciereEtudiant::reportsRestantsParDestination($ids));
    }

    public function test_les_deux_lectures_de_caisse_distinguent_le_net_et_les_versements_reserves(): void
    {
        $this->mock(\App\Services\EnrollmentAmountVisibility::class)
            ->shouldReceive('abortIfHidden')->twice()->with($this->caissier);
        $cat = ESBTPFraisSubscription::where('inscription_id', $this->nouveau->id)->firstOrFail()->frais_category_id;
        ESBTPPaiement::factory()->pour($this->nouveau)->montant(180000)->create(['frais_category_id' => $cat]);
        ESBTPPaiement::factory()->pour($this->nouveau)->enAttente()->montant(10000)->create(['frais_category_id' => $cat]);
        ESBTPPaiement::factory()->pour($this->nouveau)->reliquat()->montant(50000)->create(['frais_category_id' => $cat]);
        $controleur = app(\App\Http\Controllers\ESBTPInscriptionPaiementController::class);
        $unitaire = $controleur->getMontantRestant($this->nouveau, $cat)->getData(true);
        $lot = $controleur->getFraisRestants($this->nouveau)->getData(true)['categories'];
        $this->assertCount(1, $lot);
        foreach ([$unitaire, $lot[0]] as $ligne) {
            $this->assertEquals(300000, $ligne['montant_total']);
            $this->assertEquals(180000, $ligne['montant_valide']);
            $this->assertEquals(10000, $ligne['montant_en_attente']);
            $this->assertEquals(110000, $ligne['montant_restant']);
        }
    }

    public function test_situation_imprimee_separe_les_reports_valides_du_net_annuel(): void
    {
        $versement = $this->paiementReliquat(50000);
        app(ValiderPaiement::class)->execute($versement, $this->caissier);
        $cat = ESBTPFraisSubscription::where('inscription_id', $this->nouveau->id)->firstOrFail()->frais_category_id;
        ESBTPPaiement::factory()->pour($this->nouveau)->montant(260000)->create(['frais_category_id' => $cat]);
        ESBTPPaiement::factory()->pour($this->nouveau)->enAttente()->montant(20000)->create(['frais_category_id' => $cat]);

        $donnees = new \ReflectionMethod(
            \App\Http\Controllers\ESBTPInscriptionPaiementController::class, 'donneesSituationFinanciere'
        );
        [$frais, $reports, $statistiques] = $donnees->invoke(
            app(\App\Http\Controllers\ESBTPInscriptionPaiementController::class), $this->nouveau->fresh()
        );

        $recu = app(\App\Services\Paiements\EtatRecuPaiement::class)->construire(
            $versement->fresh(['inscription', 'allocations'])
        );
        $this->assertSame($statistiques['total_paye'], $recu['totalVerse']);
        $this->assertSame($statistiques['total_dossier'], $recu['reste']);
        $this->assertSame(20000.0, $recu['attenteAnnee']);

        $this->assertCount(1, $frais);
        $this->assertCount(1, $reports);
        $this->assertSame(300000.0, $statistiques['total_attendu']);
        $this->assertSame(260000.0, $statistiques['total_paye']);
        $this->assertSame(40000.0, $statistiques['solde_restant']);
        $this->assertSame(100000.0, $statistiques['autres_annees']);
        $this->assertSame(140000.0, $statistiques['total_dossier']);
        $this->assertEquals(260000, $statistiques['paye_par_frais'][$cat]);

        $commun = [
            'inscription' => $this->nouveau, 'fraisSouscrits' => $frais, 'reliquatsEntrants' => $reports,
            'statistiques' => $statistiques, 'etablissement' => ['nom' => 'École de test'],
            'settings' => [], 'fournituresDeposees' => collect(),
        ];
        foreach (['preview', 'pdf'] as $format) {
            $rendu = view('esbtp.inscriptions.situation-financiere-'.$format, $commun)->render();
            $this->assertStringContainsString('140 000 FCFA', $rendu);
            $this->assertStringContainsString('40 000', $rendu);
            $this->assertStringContainsString('260 000', $rendu);
        }
    }

    public function test_validation_reduit_uniquement_l_ancienne_dette(): void
    {
        $paiement = $this->paiementReliquat(50000);
        app(ValiderPaiement::class)->execute($paiement, $this->caissier);

        $this->assertSame(50000.0, (float) $this->report->fresh()->montant_regle);
        $s = $this->situation();
        $this->assertSame(100000.0, $s['arrieres']);
        $this->assertSame(300000.0, $s['courant']);
        $this->assertSame(400000.0, $s['total']);
    }

    public function test_validation_refuse_un_surencaissement_meme_si_le_paiement_existe(): void
    {
        $this->report->update(['montant_regle' => 140000, 'statut' => 'partiellement_regle']);
        $paiement = $this->paiementReliquat(20000);

        $this->expectException(\DomainException::class);
        try {
            app(ValiderPaiement::class)->execute($paiement, $this->caissier);
        } finally {
            $this->assertSame('en_attente', $paiement->fresh()->status);
            $this->assertSame(140000.0, (float) $this->report->fresh()->montant_regle);
        }
    }

    public function test_avoir_rouvre_le_reliquat_sans_alterer_la_scolarite_courante(): void
    {
        $paiement = $this->paiementReliquat(50000);
        app(ValiderPaiement::class)->execute($paiement, $this->caissier);
        app(AvoirService::class)->issue($paiement->fresh(), 20000, AvoirService::KIND_CREDIT, 'Correction de reliquat test', $this->caissier->id);

        $this->assertSame(30000.0, (float) $this->report->fresh()->montant_regle);
        $s = $this->situation();
        $this->assertSame(120000.0, $s['arrieres']);
        $this->assertSame(300000.0, $s['courant']);
    }

    public function test_avoirs_successifs_ne_depassent_pas_le_paiement_originel(): void
    {
        $paiement = $this->paiementReliquat(50000);
        app(ValiderPaiement::class)->execute($paiement, $this->caissier);
        $avoir = app(AvoirService::class);

        $avoir->issue($paiement->fresh(), 35000, AvoirService::KIND_CREDIT, 'Rectification première tranche', $this->caissier->id);
        $this->assertSame(15000.0, (float) $this->report->fresh()->montant_regle);

        $this->expectException(\App\Exceptions\AvoirForbiddenException::class);
        try {
            $avoir->issue($paiement->fresh(), 20000, AvoirService::KIND_CREDIT, 'Rectification complémentaire', $this->caissier->id);
        } finally {
            $this->assertSame(15000.0, (float) $this->report->fresh()->montant_regle);
        }
    }

    public function test_agregats_groupes_preservent_les_montants_et_ne_croissent_pas_avec_les_annees(): void
    {
        $troisieme = ESBTPInscription::factory()->create([
            'etudiant_id' => $this->ancien->etudiant_id,
            'status' => 'active',
        ]);
        $autreEtudiant = ESBTPInscription::factory()->create();
        $parent = ESBTPPaiement::factory()->pour($this->nouveau)->montant(80000)->create();
        ESBTPPaiement::factory()->pour($this->nouveau)->montant(15000)->create([
            'nature' => 'avoir', 'avoir_kind' => AvoirService::KIND_CREDIT,
            'parent_paiement_id' => $parent->id,
        ]);
        ESBTPPaiement::factory()->pour($this->ancien)->montant(12000)->create(['type_paiement' => null]);
        ESBTPPaiement::factory()->pour($this->nouveau)->enAttente()->montant(9000)->create();
        ESBTPPaiement::factory()->pour($this->nouveau)->reliquat()->montant(50000)->create();
        $supprime = ESBTPPaiement::factory()->pour($this->nouveau)->montant(7000)->create();
        \Illuminate\Support\Facades\DB::table('esbtp_paiements')->where('id', $supprime->id)->update(['deleted_at' => now()]);
        ESBTPPaiement::factory()->pour($autreEtudiant)->montant(99999)->create();

        $ids = [$this->ancien->id, $this->nouveau->id, $troisieme->id];
        $attendus = [];
        foreach ($ids as $id) {
            $attendus[$id] = ESBTPPaiement::netPaidForInscription($id);
        }
        $this->assertSame(12000.0, $attendus[$this->ancien->id]);
        $this->assertSame(65000.0, $attendus[$this->nouveau->id]);
        $this->assertSame(0.0, $attendus[$troisieme->id]);

        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $s = $this->situation();
            $requetes = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }

        $this->assertCount(3, $s['annees']);
        foreach ($s['annees'] as $ligne) {
            $this->assertSame($attendus[$ligne['inscription_id']], $ligne['paye']);
        }

        $agregats = array_filter($requetes, static function (array $q): bool {
            $sql = strtolower($q['query']);
            return str_contains($sql, 'esbtp_paiements') && str_contains($sql, 'sum(');
        });
        $this->assertCount(2, $agregats);
        foreach ($agregats as $q) {
            $this->assertStringContainsString('group by', strtolower($q['query']));
        }
    }

    public function test_garde_de_caisse_lit_le_meme_solde_sans_hydrater_la_fiche_financiere(): void
    {
        $this->report->update(['montant_reliquat' => 100000]);
        ESBTPPaiement::factory()->pour($this->ancien)->montant(12000)->create(['type_paiement' => null]);
        ESBTPPaiement::factory()->pour($this->ancien)->enAttente()->montant(9000)->create();

        $service = app(SituationFinanciereEtudiant::class);
        $situation = $this->situation();
        $attendu = $situation['annees']->firstWhere('inscription_id', $this->ancien->id)['non_reporte'];
        $this->assertSame(38000.0, $attendu);

        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $obtenu = $service->nonReportePourInscription($this->ancien->etudiant_id, $this->ancien->id);
            $sql = collect($db->getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame($attendu, $obtenu);
        $this->assertFalse($sql->contains(fn ($q) => str_contains($q, 'esbtp_annee_universitaires')
            || str_contains($q, 'esbtp_classes') || str_contains($q, 'esbtp_frais_categories')));
        $this->assertSame($situation['courant'], $service->nonReportePourInscription($this->nouveau->etudiant_id, $this->nouveau->id));
        $this->assertSame(0.0, $service->nonReportePourInscription($this->ancien->etudiant_id, 0));
    }

    public function test_soldes_reinscription_groupes_conservent_le_net_et_le_budget_sql(): void
    {
        ESBTPPaiement::factory()->pour($this->ancien)->montant(12000)->create(['type_paiement' => null]);
        $parent = ESBTPPaiement::factory()->pour($this->nouveau)->montant(80000)->create();
        ESBTPPaiement::factory()->pour($this->nouveau)->montant(15000)->create([
            'nature' => 'avoir', 'avoir_kind' => AvoirService::KIND_CREDIT, 'parent_paiement_id' => $parent->id,
        ]);
        ESBTPPaiement::factory()->pour($this->nouveau)->enAttente()->montant(9000)->create();
        ESBTPPaiement::factory()->pour($this->nouveau)->reliquat()->montant(50000)->create();
        $ids = [$this->ancien->id, $this->nouveau->id];
        $attendus = [];
        foreach ($ids as $id) {
            $attendus[$id] = ['du' => \App\Services\Reinscription\SoldeDeReinscription::du($id),
                'paye' => \App\Services\Reinscription\SoldeDeReinscription::paye($id)];
        }
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $obtenus = \App\Services\Reinscription\SoldeDeReinscription::pourInscriptions($ids);
            $sql = $db->getQueryLog();
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame($attendus, $obtenus);
        $this->assertCount(3, $sql);
        $this->assertSame([], \App\Services\Reinscription\SoldeDeReinscription::pourInscriptions([]));
        $etudiant = $this->ancien->etudiant;
        $service = app(\App\Services\Reinscription\SoldesDeLaListe::class);
        $service->appliquer(collect([['etudiant' => $etudiant]]), $this->ancien->annee_universitaire_id);
        $this->assertSame($attendus[$this->ancien->id]['du'] - $attendus[$this->ancien->id]['paye'], $etudiant->solde_restant);
        $service->appliquer(collect([['etudiant' => $etudiant]]), null);
        $this->assertSame(0, $etudiant->solde_restant);
        $this->assertFalse($etudiant->peut_reinscrire);
    }

    public function test_solde_de_liste_ignore_le_dossier_annule_plus_recent(): void
    {
        $annee = $this->ancien->annee_universitaire_id;
        $etudiant = $this->ancien->etudiant;
        ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee,
            'etudiant_id' => $etudiant->id,
            'status' => 'annulée',
            'created_at' => now()->addMinute(),
        ]);
        $sansDossier = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee,
            'status' => 'en_attente',
        ])->etudiant;
        app(\App\Services\Reinscription\SoldesDeLaListe::class)->appliquer(collect([
            ['etudiant' => $etudiant], ['etudiant' => $sansDossier],
        ]), $annee);

        $this->assertTrue($etudiant->solde_disponible);
        $this->assertSame(150000.0, $etudiant->solde_restant);
        $this->assertFalse($etudiant->peut_reinscrire);
        $this->assertFalse($sansDossier->solde_disponible);
        $this->assertFalse($sansDossier->peut_reinscrire);
    }

    public function test_soldes_calcules_pour_le_filtre_ne_sont_pas_relus_pour_la_page(): void
    {
        $etudiant = $this->ancien->etudiant;
        $service = app(\App\Services\Reinscription\SoldesDeLaListe::class);
        $lignes = collect([['etudiant' => $etudiant]]);
        $annee = $this->ancien->annee_universitaire_id;
        $lus = $service->appliquer($lignes, $annee);
        $attendu = $etudiant->solde_restant;
        $this->assertSame(150000.0, $attendu);
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $this->assertSame($lus, $service->appliquer($lignes, $annee, $lus));
            $this->assertSame($attendu, $etudiant->solde_restant);
            $this->assertSame([], $db->getQueryLog());
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }

        // Un nouvel objet (ou une nouvelle requête) n'est pas un cache financier.
        $nouveau = $etudiant->fresh();
        $service->appliquer(collect([['etudiant' => $nouveau]]), $annee, $lus);
        $this->assertSame($attendu, $nouveau->solde_restant);
    }

    public function test_preview_reinscription_groupe_le_controle_des_dossiers_deja_inscrits(): void
    {
        \App\Models\ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        \App\Models\ESBTPAnneeUniversitaire::whereKey($this->nouveau->annee_universitaire_id)
            ->update(['is_current' => true]);
        $autre = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $this->nouveau->annee_universitaire_id,
            'status' => 'active',
        ]);
        $service = app(\App\Services\Reinscription\BulkReinscriptionService::class);
        $ids = [$this->nouveau->etudiant_id, $autre->etudiant_id, $this->nouveau->etudiant_id];
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $preview = $service->preview($ids);
            $sql = collect($db->getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame($ids, array_column($preview['rows'], 'etudiant_id'));
        $this->assertSame(3, $preview['stats']['blocked']['analyse_error']);
        $this->assertSame(0, $preview['stats']['eligible']);
        foreach ($preview['rows'] as $ligne) {
            $this->assertStringContainsString('Déjà inscrit', $ligne['error']);
        }
        $this->assertCount(1, $sql->filter(fn ($q) => str_contains($q, 'select distinct')
            && str_contains($q, 'esbtp_inscriptions') && str_contains($q, 'etudiant_id')));
    }

    public function test_filtre_financier_ignore_le_zero_provisoire_de_l_analyse_academique(): void
    {
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        ESBTPAnneeUniversitaire::whereKey($this->ancien->annee_universitaire_id)
            ->update(['end_date' => '2025-07-31', 'start_date' => '2024-09-01']);
        ESBTPAnneeUniversitaire::whereKey($this->nouveau->annee_universitaire_id)
            ->update(['is_current' => true, 'start_date' => '2025-09-01', 'end_date' => '2026-07-31']);
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        $this->caissier->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web'));
        $this->caissier->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('finances.etudiants.voir', 'web'));
        $this->actingAs($this->caissier->fresh());

        // Le service académique initialise les attributs financiers à zéro.
        // Simuler uniquement sa sortie ; le filtre utilise les vraies dettes.
        $this->mock(\App\Services\ReeinscriptionService::class, function ($mock) {
            $mock->shouldReceive('getEtudiantsParDecision')->twice()->andReturnUsing(function () {
                $etudiant = $this->ancien->etudiant()->firstOrFail();
                $etudiant->solde_restant = 0;
                $etudiant->montant_attendu = 0;
                $etudiant->montant_paye = 0;
                $etudiant->peut_reinscrire = true;

                return ['passages' => [[
                    'etudiant' => $etudiant, 'inscription' => $this->ancien,
                    'classe' => $this->ancien->classe, 'decision' => 'passage',
                    'moyenne_generale' => 14, 'matieres_echouees' => [],
                ]]];
            });
        });
        $this->getJson(route('esbtp.reinscription.load-category', [
            'category' => 'passages', 'statut_paiement' => 'solde',
        ]))->assertOk()->assertJsonPath('total', 0);
        $this->getJson(route('esbtp.reinscription.load-category', [
            'category' => 'passages', 'statut_paiement' => 'impaye',
        ]))->assertOk()->assertJsonPath('total', 1);
    }

    public function test_preview_reutilise_les_suggestions_par_classe_et_decision_sans_cache_persistant(): void
    {
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        ESBTPAnneeUniversitaire::whereKey($this->ancien->annee_universitaire_id)
            ->update(['end_date' => '2025-07-31', 'start_date' => '2024-09-01']);
        ESBTPAnneeUniversitaire::whereKey($this->nouveau->annee_universitaire_id)
            ->update(['is_current' => true, 'start_date' => '2025-09-01', 'end_date' => '2026-07-31']);
        $classe = $this->ancien->classe;
        $ids = [];
        for ($i = 0; $i < 3; $i++) {
            $inscription = ESBTPInscription::factory()->create([
                'annee_universitaire_id' => $this->ancien->annee_universitaire_id,
                'classe_id' => $classe->id, 'status' => 'active',
                'workflow_step' => 'etudiant_cree',
            ]);
            $ids[] = $inscription->etudiant_id;
        }
        $analyse = \Mockery::mock(\App\Services\ReeinscriptionService::class);
        $analyse->shouldReceive('analysesPourPreview')->twice()
            ->andReturnUsing(fn ($inscriptions) => $inscriptions->mapWithKeys(fn ($inscription) => [
                $inscription->id => ['decision' => $inscription->etudiant_id == $ids[2]
                    ? 'redoublement' : 'passage', 'moyenne_generale' => 14, 'moyenne_source' => 'bulletin_annuel', 'moyennes_semestres' => ['moyenne' => 14], 'matieres_echouees' => []],
            ])->all());
        $analyse->shouldNotReceive('calculerSoldeInscription');
        $classes = \Mockery::mock(\App\Services\Reinscription\ClassesDeReinscription::class);
        $classes->shouldReceive('pour')->with(\Mockery::on(fn ($c) => $c->id === $classe->id), 'passage')
            ->twice()->andReturn(collect([$classe]));
        $classes->shouldReceive('pour')->with(\Mockery::on(fn ($c) => $c->id === $classe->id), 'redoublement')
            ->twice()->andReturn(collect());
        $service = new \App\Services\Reinscription\BulkReinscriptionService($analyse, $classes);
        for ($i = 0; $i < 2; $i++) {
            $rows = $service->preview($ids)['rows'];
            $this->assertSame($ids, array_column($rows, 'etudiant_id'));
            $this->assertSame([0.0, 0.0, 0.0], array_column($rows, 'solde_restant'));
            $this->assertSame([$classe->id, $classe->id, null], array_column($rows, 'target_classe_id'));
            $this->assertSame($rows[0]['suggested_classes'], $rows[1]['suggested_classes']);
            $this->assertSame([], $rows[2]['suggested_classes']);
        }
    }

    public function test_soldes_preview_groupes_preservent_absence_de_frais_et_budget(): void
    {
        $sansFrais = ESBTPInscription::factory()->create();
        $montantNul = ESBTPInscription::factory()->create();
        $nature = ESBTPInscription::factory()->create();
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $montantNul->id, 'amount' => 1000,
        ]);
        \Illuminate\Support\Facades\DB::table('esbtp_frais_subscriptions')
            ->where('inscription_id', $montantNul->id)->update(['amount' => 0]);
        ESBTPFraisSubscription::factory()->enNature()->create([
            'inscription_id' => $nature->id, 'amount' => 1000,
        ]);
        foreach ([$sansFrais, $montantNul, $nature] as $inscription) {
            ESBTPPaiement::factory()->pour($inscription)->montant(5000)->create();
        }
        $parent = ESBTPPaiement::factory()->pour($this->ancien)->montant(12000)->create();
        ESBTPPaiement::factory()->pour($this->ancien)->montant(2000)->create([
            'nature' => 'avoir', 'avoir_kind' => AvoirService::KIND_CREDIT, 'parent_paiement_id' => $parent->id,
        ]);
        ESBTPPaiement::factory()->pour($this->ancien)->enAttente()->montant(9000)->create();
        ESBTPPaiement::factory()->pour($this->ancien)->reliquat()->montant(50000)->create();

        $service = app(\App\Services\ReeinscriptionService::class);
        $inscriptions = collect([$this->ancien, $this->nouveau, $sansFrais, $montantNul, $nature]);
        $ids = $inscriptions->pluck('id')->all();
        $attendus = $inscriptions->mapWithKeys(fn ($i) => [$i->id => $service->calculerSoldeInscription($i)])->all();
        $this->assertSame(0.0, $attendus[$sansFrais->id]);
        $this->assertSame(-5000.0, $attendus[$montantNul->id]);
        $this->assertSame(0.0, $attendus[$nature->id]);
        $this->assertSame(140000.0, $attendus[$this->ancien->id]);

        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $obtenus = \App\Services\Reinscription\SoldeDeReinscription::soldesPourPreview([...$ids, $ids[0]]);
            $this->assertSame($attendus, $obtenus);
            $this->assertCount(3, $db->getQueryLog());
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame([], \App\Services\Reinscription\SoldeDeReinscription::soldesPourPreview([]));

        ESBTPPaiement::factory()->pour($this->ancien)->montant(1000)->create();
        $this->assertSame(139000.0, \App\Services\Reinscription\SoldeDeReinscription::soldesPourPreview([$this->ancien->id])[$this->ancien->id]);
        // Le contrat du filtre financier reste distinct du cas historique du preview.
        $this->assertSame(['du' => 0.0, 'paye' => 5000.0], \App\Services\Reinscription\SoldeDeReinscription::pourInscriptions([$sansFrais->id])[$sansFrais->id]);
    }

    private function paiementReliquat(int $montant): ESBTPPaiement
    {
        return ESBTPPaiement::create([
            'inscription_id' => $this->nouveau->id,
            'etudiant_id' => $this->ancien->etudiant_id,
            'annee_universitaire_id' => $this->nouveau->annee_universitaire_id,
            'frais_category_id' => $this->report->fraisSubscription->frais_category_id,
            'type_paiement' => 'reliquat',
            'reliquat_detail_id' => $this->report->id,
            'montant' => $montant,
            'mode_paiement' => 'espèces',
            'date_paiement' => now(),
            'status' => 'en_attente',
            'nature' => 'encaissement',
            'created_by' => $this->caissier->id,
            'numero_recu' => 'REL-TEST-'.uniqid(),
        ]);
    }
}
