<?php

namespace Tests\Feature\Paiements;

use App\Domain\Comptabilite\Reliquats\Services\LireReliquatsCaisse;
use App\Domain\Students\StudentCountService;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPReliquatDetail;
use App\Models\User;
use App\Http\Controllers\Comptabilite\EtatFinancierController;
use App\Services\Frais\EtatFinancierParFrais;
use ReflectionMethod;
use App\Services\PaymentFilterService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

class PerimetreAnneeDettePaiementsTest extends TestCase
{
    use DatabaseTransactions;

    private ESBTPInscription $ancienneInscription;
    private ESBTPInscription $inscriptionCourante;
    private ESBTPAnneeUniversitaire $anneeCourante;

    protected function setUp(): void
    {
        parent::setUp();

        // Une seule année officielle courante pour des assertions déterministes.
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $anneeAncienne = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2024-2025', 'is_current' => false,
        ]);
        $this->anneeCourante = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2026-2027', 'is_current' => true,
        ]);
        $this->ancienneInscription = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $anneeAncienne->id,
        ]);
        $this->inscriptionCourante = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $this->anneeCourante->id,
        ]);
    }

    public function test_lecture_export_bornee_preserve_lignes_totaux_et_ownership(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $factory = ESBTPPaiement::factory()->pour($this->inscriptionCourante);
        $first = $factory->create(['created_by' => $owner->id, 'montant' => 15000]);
        $second = $factory->create(['created_by' => $owner->id, 'montant' => 5000, 'status' => 'en_attente']);
        $factory->create(['created_by' => $other->id]);
        $deleted = $factory->create(['created_by' => $owner->id]);
        \Illuminate\Support\Facades\DB::table('esbtp_paiements')->where('id', $deleted->id)
            ->update(['deleted_at' => now()]);

        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = $owner->id;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $service = app(\App\Services\PaiementExportService::class);
        $filters = ['portee' => 'annee', 'etudiant_id' => $this->inscriptionCourante->etudiant_id];
        $historique = $service->buildQuery($filters, $user)->get();
        $lignes = $service->lirePourExport($filters, $user, 2);
        $this->assertSame([$second->id, $first->id], $lignes->modelKeys());
        $this->assertSame($historique->modelKeys(), $lignes->modelKeys());
        $this->assertSame(ESBTPPaiement::netCashFrom($historique), ESBTPPaiement::netCashFrom($lignes));
        $this->assertSame(20000.0, ESBTPPaiement::netCashFrom($lignes));
        $this->assertFalse($lignes->first()->relationLoaded('createdBy'));
        $this->assertFalse($lignes->first()->inscription->relationLoaded('filiere'));
        $this->assertSame($historique->first()->inscription->classe?->name, $lignes->first()->inscription->classe?->name);
        $this->assertArrayNotHasKey('metadata', $lignes->first()->getAttributes());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Affinez les filtres');
        $service->lirePourExport($filters, $user, 1);
    }

    public function test_export_pdf_simple_borne_la_lecture_et_ne_charge_pas_les_relations_si_refuse(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $factory = ESBTPPaiement::factory()->pour($this->inscriptionCourante);
        $first = $factory->create(['created_by' => $owner->id, 'montant' => 15000, 'status' => 'validé']);
        $second = $factory->create(['created_by' => $owner->id, 'montant' => 5000, 'status' => 'validé']);
        $factory->create(['created_by' => $other->id, 'status' => 'validé']);
        $factory->create(['created_by' => $owner->id, 'status' => 'en_attente']);
        $deleted = $factory->create(['created_by' => $owner->id, 'status' => 'validé']);
        \Illuminate\Support\Facades\DB::table('esbtp_paiements')->where('id', $deleted->id)->update(['deleted_at' => now()]);

        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = $owner->id;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $req = Request::create('/esbtp/paiements/export/pdf', 'GET', [
            'status' => 'validé', 'search' => $this->inscriptionCourante->etudiant->matricule,
        ]);
        $req->setUserResolver(fn () => $user);
        $service = app(PaymentFilterService::class);
        $matcher = app(\App\Services\FuzzyNameMatcher::class);
        $historique = $service->getAllFilteredPaiements($req, $matcher);
        $borne = $service->getAllFilteredPaiements($req, $matcher, 2);

        $this->assertSame([$second->id, $first->id], $borne->modelKeys());
        $this->assertSame($historique->toArray(), $borne->toArray());
        $this->assertSame(ESBTPPaiement::netCashFrom($historique), ESBTPPaiement::netCashFrom($borne));

        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            try {
                $service->getAllFilteredPaiements($req, $matcher, 1);
                $this->fail('Le plafond PDF devait refuser la sélection.');
            } catch (\App\Exceptions\ExportPdfTropVolumineuxException $e) {
                $this->assertStringContainsString('(2, maximum 1)', $e->getMessage());
            }

            $requetes = $db->getQueryLog();
            // Une lecture bornée de deux lignes et le comptage du message.
            // Aucune relation hydratée sur le chemin rejeté.
            $this->assertCount(2, $requetes);
            $this->assertStringContainsString('limit 2', strtolower($requetes[0]['query']));
            $this->assertStringContainsString('count(', strtolower($requetes[1]['query']));
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }

        $req->query->set('search', 'introuvable-xyz');
        $this->assertTrue($service->getAllFilteredPaiements($req, $matcher, 2)->isEmpty());
    }

    public function test_export_kpi_garde_les_statistiques_et_ne_charge_pas_la_liste(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $factory = ESBTPPaiement::factory()->pour($this->inscriptionCourante);
        $factory->create(['created_by' => $owner->id, 'montant' => 15000, 'status' => 'validé']);
        $factory->create(['created_by' => $owner->id, 'montant' => 5000, 'status' => 'en_attente']);
        $factory->create(['created_by' => $other->id, 'montant' => 90000, 'status' => 'validé']);
        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = $owner->id;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $service = app(PaymentFilterService::class);
        $matcher = app(\App\Services\FuzzyNameMatcher::class);
        $keys = ['total', 'valides', 'en_attente', 'rejetes', 'montant_total',
            'montant_valide', 'montant_en_attente', 'montant_rejete', 'montant_credit_avoir', 'recovery_rate'];
        foreach (['', $this->inscriptionCourante->etudiant->matricule, 'introuvable-xyz'] as $search) {
            $req = Request::create('/esbtp/paiements', 'GET', ['portee' => 'annee', 'search' => $search]);
            $req->setUserResolver(fn () => $user);
            $db = \Illuminate\Support\Facades\DB::connection();
            $db->flushQueryLog();
            $db->enableQueryLog();
            try {
                $avant = $service->preparePaiementListing($req, $matcher, [], microtime(true), 'test');
                $nbAvant = count($db->getQueryLog());
                $db->flushQueryLog();
                $apres = $service->statistiquesPourExport($req);
                $nbApres = count($db->getQueryLog());
            } finally {
                $db->disableQueryLog();
                $db->flushQueryLog();
            }
            $this->assertSame(array_intersect_key($avant['stats'], array_flip($keys)), $apres);
            $this->assertLessThan($nbAvant, $nbApres);
            $this->assertArrayNotHasKey('academic_total', $apres);
            if ($search === '') {
                $this->assertSame(2, $apres['total']);
                $this->assertEquals(20000, $apres['montant_total']);
            }
        }
    }

    public function test_point_de_controle_reunit_count_et_max_sans_changer_le_perimetre(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $factory = ESBTPPaiement::factory()->pour($this->inscriptionCourante);
        $factory->create(['created_by' => $owner->id]);
        $factory->create(['created_by' => $other->id]);
        $deleted = $factory->create(['created_by' => $owner->id]);
        \Illuminate\Support\Facades\DB::table('esbtp_paiements')->where('id', $deleted->id)->update(['deleted_at' => now()]);
        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = $owner->id;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $service = app(PaymentFilterService::class);
        foreach ([[], ['date_debut' => '2099-01-01']] as $filters) {
            $req = Request::create('/esbtp/paiements/check-updates', 'GET', $filters);
            $req->setUserResolver(fn () => $user);
            $query = $service->baseFilteredQuery($req)->reorder();
            $attendu = [
                'count' => (clone $query)->count(),
                'last_updated_at' => optional(\Carbon\Carbon::make((clone $query)->max('updated_at')))->toIso8601String(),
            ];
            $db = \Illuminate\Support\Facades\DB::connection();
            $db->flushQueryLog();
            $db->enableQueryLog();
            try {
                $this->assertSame($attendu, $service->pointDeControle($req));
                $this->assertCount(1, $db->getQueryLog());
            } finally {
                $db->disableQueryLog();
                $db->flushQueryLog();
            }
        }
    }

    public function test_compteurs_paiements_groupes_preservent_les_filtres_et_suppressions_logiques(): void
    {
        $ids = [];
        foreach (['validé', 'validé', 'en_attente', 'rejeté', 'validé'] as $statut) {
            $ids[] = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->create(['status' => $statut])->id;
        }
        // Suppression logique sans déclencher les opérations métier du modèle.
        \Illuminate\Support\Facades\DB::table('esbtp_paiements')->where('id', end($ids))
            ->update(['deleted_at' => now()]);
        $service = app(PaymentFilterService::class);
        foreach ([null, 'validé', 'en_attente', 'rejeté'] as $filtre) {
            $query = $service->baseFilteredQuery(Request::create('/esbtp/paiements', 'GET', ['status' => $filtre]))
                ->whereIn('esbtp_paiements.id', $ids);
            $attendu = [
                'total' => (clone $query)->count(),
                'valides' => (clone $query)->where('status', 'validé')->count(),
                'en_attente' => (clone $query)->where('status', 'en_attente')->count(),
                'rejetes' => (clone $query)->where('status', 'rejeté')->count(),
            ];
            $db = \Illuminate\Support\Facades\DB::connection();
            $db->flushQueryLog();
            $db->enableQueryLog();
            try {
                $this->assertSame($attendu, $service->compteurs($query));
                $this->assertCount(1, $db->getQueryLog());
            } finally {
                $db->disableQueryLog();
                $db->flushQueryLog();
            }
            $this->assertSame($attendu['total'], $query->count());
        }
        $this->assertSame(['total' => 0, 'valides' => 0, 'en_attente' => 0, 'rejetes' => 0],
            $service->compteurs(ESBTPPaiement::query()->whereRaw('1 = 0')));
    }

    public function test_bornes_dates_directes_ont_la_meme_semantique_que_where_date(): void
    {
        $ids = [];
        foreach (['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'] as $date) {
            $ids[] = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->create(['date_paiement' => $date])->id;
        }
        $service = app(PaymentFilterService::class);
        foreach ([['2026-11-01', '2026-11-30'], [null, '2026-11-30'], ['2026-11-01', null], ['2026-11-30', '2026-11-30']] as [$debut, $fin]) {
            $historique = ESBTPPaiement::query()->whereIn('id', $ids);
            if ($debut) $historique->whereDate('date_paiement', '>=', $debut);
            if ($fin) $historique->whereDate('date_paiement', '<=', $fin);
            $filtres = ['date_debut' => $debut, 'date_fin' => $fin];
            $liste = $service->baseFilteredQuery(Request::create('/esbtp/paiements', 'GET', $filtres))->whereIn('esbtp_paiements.id', $ids);
            $export = app(\App\Services\PaiementExportService::class)->buildQuery($filtres)->whereIn('esbtp_paiements.id', $ids);
            $this->assertStringNotContainsString('date(', strtolower($liste->toSql()));
            $this->assertStringNotContainsString('date(', strtolower($export->toSql()));
            $this->assertEqualsCanonicalizing($historique->pluck('id')->all(), $liste->pluck('id')->all());
            $this->assertEqualsCanonicalizing($historique->pluck('id')->all(), $export->pluck('id')->all());
        }
    }

    public function test_endpoint_mysql_exige_les_deux_abilities_et_valide_la_fenetre(): void
    {
        // Cette base de test ne contient pas d'administrateur d'installation.
        // Garder le middleware Sanctum et le limiteur actifs.
        $this->withoutMiddleware(\App\Http\Middleware\CheckInstalled::class);
        $user = User::factory()->create();
        $url = '/api/cli/performance/mysql';
        $this->getJson($url)->assertUnauthorized();
        $readToken = $user->createToken('diagnostic-read', ['cli:read'])->plainTextToken;
        $this->getJson($url, ['Authorization' => 'Bearer '.$readToken])->assertForbidden();
        // Utiliser de vrais jetons personnels, pas le token transitoire de Sanctum::actingAs.
        $admin = User::factory()->create();
        $adminToken = $admin->createToken('diagnostic-admin', ['cli:read', 'cli:admin'])->plainTextToken;
        $this->app['auth']->forgetGuards();
        $headers = ['Authorization' => 'Bearer '.$adminToken];
        $this->getJson($url.'?jours=91', $headers)->assertUnprocessable();
        $this->getJson($url.'?jours=7', $headers)->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.tables.esbtp_paiements.presente', true)
            ->assertJsonStructure(['data' => ['instance', 'fenetre', 'plans' => ['liste_historique', 'liste_optimisee', 'export_detaille']]]);
    }

    public function test_diagnostic_mysql_inventorie_les_index_et_explique_sans_select_metier(): void
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Plans MySQL/MariaDB uniquement.');
        }
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $code = \Illuminate\Support\Facades\Artisan::call('performance:mysql', ['--jours' => 7, '--json' => true]);
            $rapport = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
            $sql = collect($db->getQueryLog())->pluck('query');
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame(0, $code);
        $this->assertTrue($rapport['tables']['esbtp_paiements']['presente']);
        $this->assertNotEmpty($rapport['tables']['esbtp_paiements']['index']);
        $this->assertSame(['liste_historique', 'liste_optimisee', 'export_detaille'], array_keys($rapport['plans']));
        $this->assertNotEmpty($rapport['plans']['liste_optimisee']);
        $this->assertCount(3, $sql->filter(fn ($q) => str_starts_with(strtolower($q), 'explain ')));
        $this->assertFalse($sql->contains(fn ($q) => preg_match('/^\s*select\b.*\bfrom\s+[\x60"]?esbtp_paiements\b/is', $q) === 1));
        $this->assertSame(2, \Illuminate\Support\Facades\Artisan::call('performance:mysql', ['--jours' => 91]));
        $this->assertSame(2, \Illuminate\Support\Facades\Artisan::call('performance:mysql', ['--classe' => 1]));

        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $code = \Illuminate\Support\Facades\Artisan::call('performance:mysql', [
                '--jours' => 7, '--annee' => $this->anneeCourante->id,
                '--classe' => $this->inscriptionCourante->classe_id,
                '--etudiant' => $this->inscriptionCourante->etudiant_id,
                '--semestre' => 'semestre2', '--json' => true,
            ]);
            $rapport = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
            $sql = collect($db->getQueryLog())->pluck('query');
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
        $this->assertSame(0, $code);
        $this->assertSame('semestre2', $rapport['contexte_academique']['semestre']);
        $this->assertSame(['liste_historique', 'liste_optimisee', 'export_detaille', 'inscriptions_classe',
            'notes_bts', 'moyennes_bts', 'absences_manuelles_bts', 'presences_bts_fenetre'], array_keys($rapport['plans']));
        $this->assertCount(8, $sql->filter(fn ($q) => str_starts_with(strtolower($q), 'explain ')));
        $this->assertFalse($sql->contains(fn ($q) => preg_match('/^\s*select\b.*\bfrom\s+[\x60"]?esbtp_/is', $q) === 1));
    }

    public function test_annee_de_la_dette_et_date_du_paiement_ne_creent_pas_de_faux_inscrits(): void
    {
        $compte = app(StudentCountService::class);
        $avant = $compte->inscritsDe($this->anneeCourante->id);
        $nbInscriptions = ESBTPInscription::count();

        // Payé AUJOURD'HUI pour une inscription de 2024-2025.
        ESBTPPaiement::factory()->pour($this->ancienneInscription)->create([
            'date_paiement' => now()->toDateString(),
            'montant' => 15000,
        ]);

        $this->assertSame($avant, $compte->inscritsDe($this->anneeCourante->id));
        $this->assertSame($nbInscriptions, ESBTPInscription::count());
    }

    public function test_les_trois_portees_exposent_les_bons_encaissements(): void
    {
        $ancien = ESBTPPaiement::factory()->pour($this->ancienneInscription)->create(['montant' => 10000]);
        $courant = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->create(['montant' => 20000]);
        $reporte = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->reliquat()->create(['montant' => 30000]);
        $ids = [$ancien->id, $courant->id, $reporte->id];

        $comptes = app(PaymentFilterService::class);
        $req = fn (string $portee) => Request::create('/esbtp/paiements', 'GET', ['portee' => $portee]);

        $this->assertSame(3, $comptes->baseFilteredQuery($req('tous'))->whereIn('esbtp_paiements.id', $ids)->count());
        $this->assertSame(1, $comptes->baseFilteredQuery($req('annee'))->whereIn('esbtp_paiements.id', $ids)->count());
        $this->assertSame(2, $comptes->baseFilteredQuery($req('arrieres'))->whereIn('esbtp_paiements.id', $ids)->count());
    }

    public function test_recherche_caisse_conserve_fragments_mots_matricule_email_et_filtres(): void
    {
        $this->withoutMiddleware();
        $i = $this->inscriptionCourante;
        $i->update(['status' => 'active']);
        $compte = User::factory()->create(['name' => 'CompteZeta', 'email' => 'caisse.parite@example.test']);
        $i->etudiant->update(['nom' => 'Kouadio', 'prenoms' => 'Ange Marcel', 'matricule' => 'PERF-012345', 'user_id' => $compte->id]);
        $attendu = [
            'id' => $i->id,
            'etudiant_id' => $i->etudiant_id,
            'matricule' => 'PERF-012345',
            'nom' => 'Kouadio Ange Marcel',
            'filiere' => $i->filiere->name ?? '—',
            'niveau' => $i->niveauEtude->name ?? '—',
            'classe' => $i->classe->name ?? '—',
            'annee' => $i->anneeUniversitaire->name ?? '—',
        ];
        foreach (['uadi', 'Marcel Kouadio', '012345', 'parite@example', 'pteZet'] as $q) {
            $this->getJson(route('esbtp.api.caisse.inscriptions', ['q' => $q]))
                ->assertOk()->assertExactJson(['results' => [$attendu]]);
        }
        $this->getJson(route('esbtp.api.caisse.inscriptions', [
            'q' => 'Kouadio Marcel', 'filiere_id' => $i->filiere_id, 'niveau_id' => $i->niveau_id,
        ]))->assertOk()->assertExactJson(['results' => [$attendu]]);
        $this->getJson(route('esbtp.api.caisse.inscriptions', ['q' => 'Kouadio introuvable-xyz']))
            ->assertOk()->assertExactJson(['results' => []]);
        $this->getJson(route('esbtp.api.caisse.inscriptions', ['q' => 'PERF-012345', 'anciennes' => 1]))
            ->assertOk()->assertExactJson(['results' => []]);
    }

    public function test_rechercher_une_ancienne_inscription_sans_reinscription_courante(): void
    {
        $this->withoutMiddleware();
        $matricule = $this->ancienneInscription->etudiant->matricule;
        $response = $this->getJson(route('esbtp.api.caisse.inscriptions', [
            'q' => $matricule,
            'anciennes' => 1,
        ]));

        $response->assertOk()->assertJsonPath('results.0.id', $this->ancienneInscription->id);
    }

    public function test_inscription_terminee_reste_recherchable_en_caisse_pour_regler_sa_dette(): void
    {
        $this->withoutMiddleware();
        $this->ancienneInscription->update(['status' => 'terminée']);

        $response = $this->getJson(route('esbtp.api.caisse.inscriptions', [
            'q' => $this->ancienneInscription->etudiant->matricule,
            'anciennes' => 1,
        ]));

        $response->assertOk()->assertJsonPath('results.0.id', $this->ancienneInscription->id);
    }

    public function test_inscription_annulee_ne_peut_pas_etre_proposee_comme_dette_encaisser(): void
    {
        $this->withoutMiddleware();
        $this->ancienneInscription->update(['status' => 'annulée']);

        $response = $this->getJson(route('esbtp.api.caisse.inscriptions', [
            'q' => $this->ancienneInscription->etudiant->matricule,
            'anciennes' => 1,
        ]));

        $response->assertOk()->assertJsonPath('results', []);
    }

    public function test_export_detaille_respecte_le_meme_perimetre_que_la_liste(): void
    {
        $ancien = ESBTPPaiement::factory()->pour($this->ancienneInscription)->create(['montant' => 10000]);
        $courant = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->create(['montant' => 20000]);
        $reporte = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->reliquat()->create(['montant' => 30000]);
        $ids = [$ancien->id, $courant->id, $reporte->id];
        $export = app(\App\Services\PaiementExportService::class);

        $this->assertSame(3, $export->buildQuery(['portee' => 'tous'])->whereIn('esbtp_paiements.id', $ids)->count());
        $this->assertSame(1, $export->buildQuery(['portee' => 'annee'])->whereIn('esbtp_paiements.id', $ids)->count());
        $this->assertSame(2, $export->buildQuery(['portee' => 'arrieres'])->whereIn('esbtp_paiements.id', $ids)->count());
        $resumes = $export->buildFiltersSummary(['portee' => 'tous', 'date_debut' => now()->toDateString()]);
        $this->assertSame('Années des inscriptions', $resumes[0]['label']);
        $this->assertSame('Dates de versement', $resumes[1]['label']);
    }

    public function test_encaissement_du_jour_sur_ancienne_inscription_figure_dans_le_journal_toutes_annees(): void
    {
        $aujourdhui = now()->toDateString();
        $ancien = ESBTPPaiement::factory()->pour($this->ancienneInscription)->create([
            'date_paiement' => $aujourdhui,
            'montant' => 25000,
        ]);
        $courantHier = ESBTPPaiement::factory()->pour($this->inscriptionCourante)->create([
            'date_paiement' => now()->subDay()->toDateString(),
            'montant' => 50000,
        ]);
        $ids = [$ancien->id, $courantHier->id];

        $request = Request::create('/esbtp/paiements', 'GET', [
            'portee' => 'tous',
            'date_debut' => $aujourdhui,
            'date_fin' => $aujourdhui,
        ]);

        $journal = app(PaymentFilterService::class)->baseFilteredQuery($request)
            ->whereIn('esbtp_paiements.id', $ids)->pluck('esbtp_paiements.id')->all();
        $export = app(\App\Services\PaiementExportService::class)
            ->buildQuery(['portee' => 'tous', 'date_debut' => $aujourdhui, 'date_fin' => $aujourdhui])
            ->whereIn('esbtp_paiements.id', $ids)->pluck('esbtp_paiements.id')->all();

        $this->assertEqualsCanonicalizing([$ancien->id], $journal);
        $this->assertEqualsCanonicalizing($journal, $export);
    }

    public function test_l_ancienne_dette_non_reportee_est_proposee_sans_inscription_nouvelle(): void
    {
        $categorie = ESBTPFraisCategory::factory()->create();
        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->ancienneInscription->id,
            'frais_category_id' => $categorie->id,
            'amount' => 100000,
        ]);

        $avant = ESBTPInscription::count();
        $situation = app(LireReliquatsCaisse::class)->pour($this->ancienneInscription);
        $ancienneDette = $situation['dettes_non_reportees']->firstWhere('inscription_id', $this->ancienneInscription->id);

        $this->assertNotNull($ancienneDette);
        $this->assertSame(100000.0, $ancienneDette['montant']);
        $this->assertStringContainsString('inscription_id='.$this->ancienneInscription->id, $ancienneDette['url']);
        $this->assertSame(0, $situation['reliquats']->count());
        $this->assertSame($avant, ESBTPInscription::count());
    }

    public function test_etat_cumule_inclut_les_inscriptions_terminees_sans_inclure_les_annulations(): void
    {
        $this->ancienneInscription->update(['status' => 'terminée']);
        $annulee = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $this->ancienneInscription->annee_universitaire_id,
            'status' => 'annulée',
        ]);

        $selection = new ReflectionMethod(EtatFinancierController::class, 'inscriptions');
        $controleur = app(EtatFinancierController::class);
        $toutes = $selection->invoke($controleur, null, '', null);
        $courante = $selection->invoke($controleur, $this->anneeCourante, '', null);

        $this->assertTrue($toutes->contains('id', $this->ancienneInscription->id));
        $this->assertFalse($toutes->contains('id', $annulee->id));
        $this->assertFalse($courante->contains('id', $this->ancienneInscription->id));
    }

    public function test_etat_par_frais_compte_une_creance_reportee_une_seule_fois(): void
    {
        $this->ancienneInscription->update(['status' => 'terminée']);
        $frais = ESBTPFraisCategory::factory()->create();
        $souscription = ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->ancienneInscription->id,
            'frais_category_id' => $frais->id,
            'amount' => 100000,
            'is_active' => true,
        ]);

        ESBTPReliquatDetail::create([
            'inscription_source_id' => $this->ancienneInscription->id,
            'inscription_destination_id' => $this->inscriptionCourante->id,
            'frais_subscription_id' => $souscription->id,
            'montant_attendu' => 100000,
            'montant_paye' => 0,
            'montant_reliquat' => 60000,
            'montant_regle' => 20000,
            'statut' => 'partiellement_regle',
            'date_creation' => now(),
            'created_by' => User::factory()->create()->id,
        ]);

        $sources = ESBTPInscription::query()->whereKey($this->ancienneInscription->id)
            ->with(['etudiant', 'classe', 'anneeUniversitaire'])->get();
        $lignes = app(EtatFinancierParFrais::class)->construire($sources, $frais->id);

        $this->assertCount(2, $lignes);
        $this->assertEquals(100000, $lignes->sum('du'));
        $this->assertEquals(20000, $lignes->sum('paye'));
        $this->assertEquals(80000, $lignes->sum('reste'));
        $this->assertTrue($lignes->contains(fn ($ligne) => str_contains($ligne['frais'], 'reliquat reporté')));
    }

}
