<?php

namespace Tests\Feature\Reports;

use App\Services\AcademicPilotageReportService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class RapportAcademiqueAnnuelTest extends TestCase
{
    public function test_seul_l_apercu_qui_genere_le_pdf_consomme_le_quota(): void
    {
        $routes = app('router')->getRoutes();
        foreach (['trimestre', 'semestre'] as $periode) {
            $route = $routes->getByName("esbtp.rapports.$periode.pdf-preview");
            $this->assertContains('permission:reports.academic.trimestre', $route->middleware());
            $this->assertSame($periode === 'semestre', in_array('throttle:60,1', $route->middleware(), true));
        }
    }

    public function test_les_anciens_liens_conservent_le_semestre_et_l_annee(): void
    {
        $this->withoutMiddleware();
        foreach (['', '/pdf', '/pdf/preview'] as $suffix) {
            $this->get('/esbtp/rapports/trimestre'.$suffix.'?annee=2&periode=semestre2')
                ->assertRedirect('/esbtp/rapports/semestre'.$suffix.'?annee=2&periode=semestre2');
        }
    }

    public function test_les_217_actifs_donnent_214_valides_sur_la_page_et_le_pdf(): void
    {
        $rows = [];
        for ($i = 1; $i <= 216; $i++) {
            $rows[] = [
                'etudiant_id' => 200 + $i, 'annee_universitaire_id' => 1, 'classe_id' => 11,
                'status' => 'active', 'workflow_step' => $i <= 213 ? 'etudiant_cree' : 'valide',
            ];
        }
        DB::table('esbtp_inscriptions')->insert($rows);
        $report = app(AcademicPilotageReportService::class)->build('annuel', 1, false) + ['avec_solde' => false];
        $this->assertSame(217, $report['actifs']);
        $this->assertSame(214, $report['inscrits_valides']);
        $this->assertSame(214, $report['etudiants_distincts']);
        $this->assertSame(214, array_sum(array_column($report['detail'], 'inscriptions')));
        $params = ['report' => $report, 'kind' => 'annuel', 'title' => 'Rapport annuel pédagogique'];
        foreach (['rapprochement', 'academique-pdf'] as $vue) {
            $html = view('esbtp.rapports.'.$vue, $params)->render();
            $this->assertStringContainsString('217 dossiers actifs − 3 non finalisés = 214 inscriptions validées', $html);
            $this->assertStringNotContainsString('solde restant', $html);
        }
        $this->assertStringStartsWith('%PDF', \Barryvdh\DomPDF\Facade\Pdf::loadView('esbtp.rapports.academique-pdf', $params)->output());
        $source = file_get_contents(view()->getFinder()->find('esbtp.rapports.academique'));
        $this->assertNotEmpty(token_get_all(app('blade.compiler')->compileString($source), TOKEN_PARSE));
    }

    public function test_les_deux_bilans_conservent_les_droits_et_exportent_les_deux_formats_pdf(): void
    {
        $this->withoutMiddleware();
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->shouldReceive('can')->andReturnUsing(fn ($permission) => in_array($permission, [
            'reports.academic.annuel', 'reports.academic.rentree',
        ], true));
        $user->setRelation("roles", new \Illuminate\Database\Eloquent\Collection());
        $this->actingAs($user);
        foreach (['annuel', 'rentree'] as $kind) {
            $report = app(AcademicPilotageReportService::class)->build($kind, 2, false) + ['avec_solde' => false];
            $data = compact('kind', 'report') + ['title' => 'Rapport'];
            foreach (['bilan-classes', 'academique-pdf'] as $view) {
                $html = view('esbtp.rapports.'.$view, $data)->render();
                $this->assertStringContainsString('Classe 10', $html);
                $this->assertStringNotContainsString('solde restant', $html);
                $this->assertSame($kind === 'annuel', str_contains($html, 'Évaluations avec saisie'));
            }
            foreach (['preview' => 'inline', '' => 'attachment'] as $suffix => $mode) {
                $url = '/esbtp/rapports/'.$kind.'/pdf'.($suffix ? '/'.$suffix : '').'?annee=2';
                $response = $this->get($url);
                $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
                $this->assertStringStartsWith($mode, $response->headers->get('Content-Disposition'));
                $this->assertStringStartsWith('%PDF', $response->getContent());
            }
        }
    }

    private const COMPTEURS = [
        'inscrits_valides', 'actifs', 'non_finalises', 'etudiants_distincts', 'classes',
        'enseignants', 'edt_manquants', 'notes_manquantes', 'etudiants_non_soldes', 'evaluations',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'rapport_annuel',
            'database.connections.rapport_annuel' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'audit.enabled' => false,
        ]);
        $this->travelTo(now()->setDate(2026, 12, 18)->startOfDay()->addHours(12));

        DB::unprepared(<<<'SQL'
            CREATE TABLE esbtp_annee_universitaires (
                id INTEGER PRIMARY KEY, name TEXT, start_date TEXT, end_date TEXT, is_current INTEGER,
                is_active INTEGER DEFAULT 1, deleted_at TEXT
            );
            INSERT INTO esbtp_annee_universitaires (id,name,start_date,end_date,is_current) VALUES
                (1,'2025-2026','2025-09-01','2026-07-31',1),
                (2,'2026-2027','2026-09-01','2027-07-31',0);
            CREATE TABLE esbtp_classes (
                id INTEGER PRIMARY KEY, annee_universitaire_id INTEGER, is_active INTEGER DEFAULT 1, deleted_at TEXT, name TEXT
            );
            INSERT INTO esbtp_classes (id,annee_universitaire_id) VALUES (10,1),(11,1),(12,1);
            UPDATE esbtp_classes SET name = 'Classe ' || id;
            CREATE TABLE esbtp_inscriptions (
                id INTEGER PRIMARY KEY, annee_universitaire_id INTEGER, etudiant_id INTEGER,
                classe_id INTEGER, status TEXT, workflow_step TEXT, deleted_at TEXT
            );
            INSERT INTO esbtp_inscriptions VALUES
                (1,2,101,10,'active','etudiant_cree',NULL),
                (2,2,101,11,'active','etudiant_cree',NULL),
                (3,2,102,10,'active','etudiant_cree',NULL),
                (4,2,103,11,'active','etudiant_cree',NULL),
                (5,2,104,12,'active','en_validation',NULL),
                (6,2,105,12,'active',NULL,NULL),
                (7,2,106,12,'en_attente','prospect',NULL),
                (8,2,107,12,'active','etudiant_cree','2026-10-10'),
                (9,1,108,11,'active','etudiant_cree',NULL);
            CREATE TABLE esbtp_emploi_temps (
                id INTEGER PRIMARY KEY, classe_id INTEGER, annee_universitaire_id INTEGER,
                is_active INTEGER DEFAULT 1, deleted_at TEXT
            );
            INSERT INTO esbtp_emploi_temps VALUES (1,10,2,1,NULL),(2,11,1,1,NULL),(3,11,2,1,'2026-11-01');
            CREATE TABLE esbtp_seance_cours (
                id INTEGER PRIMARY KEY, emploi_temps_id INTEGER, classe_id INTEGER, teacher_id INTEGER, annee_universitaire_id INTEGER,
                deleted_at TEXT, is_active INTEGER DEFAULT 1, type TEXT DEFAULT 'course'
            );
            INSERT INTO esbtp_seance_cours (id,emploi_temps_id,classe_id,teacher_id,deleted_at) VALUES
                (1,1,10,30,NULL),(2,1,10,30,NULL),(3,1,10,NULL,NULL),(4,2,11,31,NULL),
                (5,3,11,32,NULL),(6,1,10,33,'2026-11-01');
            CREATE TABLE esbtp_evaluations (
                id INTEGER PRIMARY KEY, annee_universitaire_id INTEGER, classe_id INTEGER,
                date_evaluation TEXT, status TEXT, deleted_at TEXT
            );
            INSERT INTO esbtp_evaluations VALUES
                (1,2,10,'2026-12-17','completed',NULL),
                (2,2,10,'2026-12-17','completed',NULL),
                (3,2,10,'2026-12-17','completed',NULL),
                (4,2,10,'2026-12-17','draft',NULL),
                (5,2,10,'2026-12-17','cancelled',NULL),
                (6,2,10,'2026-12-18 00:00:00','scheduled',NULL),
                (7,2,10,'2026-12-19','scheduled',NULL),
                (8,2,10,'2026-12-17','completed','2026-12-17'),
                (9,1,11,'2026-03-01','completed',NULL);
            CREATE TABLE esbtp_notes (id INTEGER PRIMARY KEY, evaluation_id INTEGER, deleted_at TEXT, archived_at TEXT);
            INSERT INTO esbtp_notes VALUES (1,2,NULL,NULL),(2,3,'2026-12-17',NULL),(3,3,NULL,'2026-12-17');
            ALTER TABLE esbtp_evaluations ADD COLUMN bareme REAL DEFAULT 20;
            ALTER TABLE esbtp_evaluations ADD COLUMN matiere_id INTEGER DEFAULT 1;
            CREATE TABLE esbtp_matieres (id INTEGER PRIMARY KEY, name TEXT);
            INSERT INTO esbtp_matieres VALUES (1,'Maths');
            ALTER TABLE esbtp_notes ADD COLUMN note REAL DEFAULT 10;
            ALTER TABLE esbtp_notes ADD COLUMN is_absent INTEGER DEFAULT 0;
            CREATE TABLE esbtp_frais_subscriptions (
                id INTEGER PRIMARY KEY, inscription_id INTEGER, frais_category_id INTEGER,
                amount INTEGER, is_active INTEGER, deleted_at TEXT, satisfied_in_kind INTEGER DEFAULT 0
            );
            INSERT INTO esbtp_frais_subscriptions (inscription_id,frais_category_id,amount,is_active) VALUES
                (1,1,60,1),(1,1,40,1),(2,1,5,1),(3,1,100,1),(4,1,100,1),(4,2,10,0),
                (5,1,100,1),(6,1,100,1),(7,1,100,1),(8,1,100,1),(9,1,100,1);
            INSERT INTO esbtp_frais_subscriptions (inscription_id,frais_category_id,amount,is_active,satisfied_in_kind)
                VALUES (4,3,120,1,1);
            CREATE TABLE esbtp_paiements (
                id INTEGER PRIMARY KEY, inscription_id INTEGER, frais_category_id INTEGER,
                montant INTEGER, status TEXT, nature TEXT, deleted_at TEXT, type_paiement TEXT
            );
            CREATE TABLE esbtp_paiement_allocations (paiement_id INTEGER, frais_category_id INTEGER, montant INTEGER);
            INSERT INTO esbtp_paiement_allocations VALUES (6,1,100);
            INSERT INTO esbtp_paiements (id,inscription_id,frais_category_id,montant,status,nature,deleted_at) VALUES
                (1,1,1,80,'valide','encaissement',NULL),
                (2,3,1,100,'validé','encaissement',NULL),
                (3,3,1,10,'valide','avoir',NULL),
                (4,3,1,10,'en_attente','encaissement',NULL),
                (5,3,1,10,'valide','encaissement','2026-12-17'),
                (6,4,99,100,'valide','encaissement',NULL);
            SQL);
    }

    public function test_les_inscriptions_et_les_personnes_ont_des_unites_distinctes_par_annee(): void
    {
        $service = app(AcademicPilotageReportService::class);
        $rapport = $service->build('annuel', 2);
        foreach ([
            'annee_id' => 2, 'inscrits_valides' => 4, 'actifs' => 6, 'non_finalises' => 2,
            'etudiants_distincts' => 3, 'classes' => 2, 'enseignants' => 1,
            'edt_manquants' => 1, 'notes_manquantes' => 2, 'etudiants_non_soldes' => 2,
        ] as $cle => $valeur) {
            $this->assertSame($valeur, $rapport[$cle], $cle);
        }

        $this->assertSame(3, $rapport['evaluations']);
        $this->assertSame([
            ['classe' => 'Classe 10', 'inscriptions' => 2, 'evaluations' => 3, 'vides' => 2],
            ['classe' => 'Classe 11', 'inscriptions' => 2, 'evaluations' => 0, 'vides' => 0],
        ], array_map(static fn ($ligne) => array_intersect_key($ligne, array_flip([
            'classe', 'inscriptions', 'evaluations', 'vides',
        ])), $rapport['detail']));

        $precedent = $service->build('annuel', 1);
        $this->assertSame(1, $precedent['annee_id']);
        $this->assertSame(1, $precedent['inscrits_valides']);
        $this->assertSame(0, $precedent['edt_manquants']);
        $this->assertSame(1, $precedent['notes_manquantes']);
        $this->assertSame(1, $precedent['etudiants_non_soldes']);
    }

    public function test_plannings_et_enseignants_distinguent_classes_et_personnes(): void
    {
        $service = app(AcademicPilotageReportService::class);
        foreach (['rentree', 'annuel'] as $kind) {
            $rapport = $service->build($kind, 2, false);
            $this->assertSame([true, false], array_column($rapport['detail'], 'planning'));
            $this->assertSame([1, 0], array_column($rapport['detail'], 'enseignants'));
            $this->assertSame([2, 2], array_column($rapport['detail'], 'inscriptions'));
        }
        DB::statement('INSERT INTO esbtp_emploi_temps VALUES (4,11,2,1,NULL)');
        DB::statement('INSERT INTO esbtp_seance_cours (emploi_temps_id,classe_id,teacher_id) VALUES (4,11,30),(4,11,31)');
        $rapport = $service->build('rentree', 2, false);
        $this->assertSame([1, 2], array_column($rapport['detail'], 'enseignants'));
        $this->assertSame(2, $rapport['enseignants']);
        $this->assertSame(0, $rapport['edt_manquants']);
    }

    public function test_annuel_normalise_les_notes_et_conserve_les_classes_sans_evaluation(): void
    {
        DB::statement('UPDATE esbtp_evaluations SET bareme = 10 WHERE id = 2');
        DB::statement('INSERT INTO esbtp_notes (evaluation_id, note, is_absent) VALUES (1,4,0),(1,0,1),(2,12,0)');
        $rapport = app(AcademicPilotageReportService::class)->build('annuel', 2, false);
        $this->assertSame(2, $rapport['stats']['notes']);
        $this->assertSame(1, $rapport['stats']['absences']);
        $this->assertSame(1, $rapport['stats']['hors_bareme']);
        $this->assertSame(12.0, $rapport['stats']['moyenne']);
        $this->assertSame([12.0, null], array_column($rapport['detail'], 'moyenne'));
        $this->assertSame([2, 0], array_column($rapport['detail'], 'notes'));
    }

    public function test_une_souscription_fractionnee_ne_deduit_le_paiement_qu_une_fois(): void
    {
        $service = app(AcademicPilotageReportService::class);
        DB::table('esbtp_frais_subscriptions')->where('inscription_id', 2)->update(['is_active' => false]);
        $this->assertSame(2, $service->build('annuel', 2)['etudiants_non_soldes']);
        DB::table('esbtp_paiements')->where('id', 1)->update(['montant' => 100]);
        $this->assertSame(1, $service->build('annuel', 2)['etudiants_non_soldes']);
        DB::table('esbtp_paiements')->where('id', 3)->update(['deleted_at' => '2026-12-18']);
        $this->assertSame(0, $service->build('annuel', 2)['etudiants_non_soldes']);
    }

    public function test_sans_consultation_des_soldes_aucune_requete_financiere(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rapport = app(AcademicPilotageReportService::class)->build('annuel', 2, false);
        $this->assertNull($rapport['etudiants_non_soldes']);
        $this->assertSame(4, $rapport['inscrits_valides']);
        $sql = implode(' ', array_column(DB::getQueryLog(), 'query'));
        $this->assertStringNotContainsString('esbtp_paiements', $sql);
        $this->assertStringNotContainsString('esbtp_frais_subscriptions', $sql);
        DB::disableQueryLog();
    }

    public function test_un_incident_financier_ne_produit_pas_un_faux_zero(): void
    {
        DB::statement('DROP TABLE esbtp_paiements');
        $rapport = app(AcademicPilotageReportService::class)->build('annuel', 2);
        $this->assertNull($rapport['etudiants_non_soldes']);
        $this->assertSame(4, $rapport['inscrits_valides']);
    }

    public function test_sans_annee_ne_pas_cumuler_les_exercices(): void
    {
        DB::table('esbtp_annee_universitaires')->update(['is_current' => false]);
        $rapport = app(AcademicPilotageReportService::class)->build('annuel');
        foreach (['annee', 'annee_id', ...self::COMPTEURS] as $cle) {
            $this->assertArrayHasKey($cle, $rapport);
            $this->assertNull($rapport[$cle], $cle);
        }
    }

    public function test_le_nombre_de_requetes_reste_borne_quand_les_effectifs_augmentent(): void
    {
        $service = app(AcademicPilotageReportService::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $service->build('annuel', 2);
        $initial = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(12, $initial);
        DB::table('esbtp_inscriptions')->insert(array_map(fn ($id) => [
            'annee_universitaire_id' => 2, 'etudiant_id' => $id, 'classe_id' => 10,
            'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ], range(200, 249)));
        DB::flushQueryLog();
        $rapport = $service->build('annuel', 2);
        $this->assertSame(54, $rapport['inscrits_valides']);
        $this->assertLessThanOrEqual($initial, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_semestre_isole_les_evaluations_bts_et_lmd_sans_changer_les_effectifs_annuels(): void
    {
        DB::statement('ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT');
        DB::statement("UPDATE esbtp_evaluations SET periode = CASE id WHEN 1 THEN '1' WHEN 2 THEN 'semestre2' ELSE 'S5' END");
        $service = app(AcademicPilotageReportService::class);
        $s1 = $service->build('trimestre', 2, false);
        $this->assertSame('semestre1', $s1['periode']);
        $this->assertSame(['semestre1', 'semestre2', 'semestre5'], array_keys($s1['periodes']));
        $this->assertSame(1, $s1['evaluations']);
        $this->assertSame(1, $s1['notes_manquantes']);

        $s2 = $service->build('trimestre', 2, false, 'semestre2');
        $this->assertSame(1, $s2['evaluations']);
        $this->assertSame(0, $s2['notes_manquantes']);
        $this->assertSame(1, $s2['stats']['partielles']);
        $this->assertNull($s1['stats']['moyenne']);
        $this->assertSame(4, $s2['inscrits_valides']);
        $this->assertNull($s2['etudiants_non_soldes']);

        $s5 = $service->build('trimestre', 2, false, 'semestre5');
        $this->assertSame('Semestre 5', $s5['periode_label']);
        $this->assertSame(1, $s5['evaluations']);
        $this->assertSame(1, $s5['notes_manquantes']);
        $this->assertCount(1, $s5['detail']);
        $this->assertSame(1, $s5['detail'][0]['vides']);
        $this->assertSame(3, $service->build('annuel', 2, false)['evaluations']);
        $this->assertSame(3, $service->build('rentree', 2, false)['evaluations']);
    }

    public function test_repartition_sur_vingt_exclut_absences_archives_et_notes_hors_bareme(): void
    {
        DB::statement("ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT DEFAULT 'semestre1'");
        DB::statement('UPDATE esbtp_evaluations SET bareme = 10 WHERE id = 2');
        DB::statement('INSERT INTO esbtp_notes (evaluation_id, note, is_absent) VALUES
            (2,0,0),(2,4,0),(2,5,0),(2,7,0),(2,11,0),(2,0,1),(4,12,0),(6,16,0)');
        $report = app(AcademicPilotageReportService::class)->build('trimestre', 2, false);
        $stats = $report['stats'];
        $page = view('esbtp.rapports.suivi-semestre', compact('report'))->render();
        $this->assertStringContainsString('3 notes sur 5 atteignent 10/20 ou plus (60,0 %)', $page);
        $this->assertStringContainsString('data-rp-mode', $page);
        $this->assertStringContainsString('Avec saisie', $page);
        $this->assertSame(5, $stats['notes']);
        $this->assertSame(10.4, $stats['moyenne']);
        $this->assertSame([1, 1, 1, 2], $stats['tranches']);
        $this->assertSame(1, $stats['absences']);
        $this->assertSame(1, $stats['hors_bareme']);
        $this->assertSame('Maths', $report['matieres'][0]['matiere']);
        foreach ($stats as $key => $value) {
            $this->assertSame($value, $report['detail'][0][$key]);
            $this->assertSame($value, $report['matieres'][0][$key]);
        }
    }

    public function test_les_seuils_sur_bareme_decimal_restent_dans_la_bonne_tranche(): void
    {
        DB::statement("ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT DEFAULT 'semestre1'");
        DB::statement('UPDATE esbtp_evaluations SET bareme = 5.20 WHERE id = 2');
        DB::statement('UPDATE esbtp_notes SET note = 3.64 WHERE evaluation_id = 2');
        DB::statement('INSERT INTO esbtp_notes (evaluation_id, note, is_absent) VALUES
            (2,2.08,0),(2,2.60,0),(2,3.63,0)');
        $stats = app(AcademicPilotageReportService::class)->build('trimestre', 2, false)['stats'];

        $this->assertSame([0, 1, 2, 1], $stats['tranches']);
        $this->assertSame(11.49, $stats['moyenne']);
    }

    public function test_choix_vide_et_variantes_de_semestre_sans_requete_par_classe(): void
    {
        DB::statement('ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT');
        DB::statement("UPDATE esbtp_evaluations SET periode = CASE id WHEN 1 THEN 'annuel' WHEN 2 THEN 'inconnu' ELSE 'Semestre 5' END");
        $service = app(AcademicPilotageReportService::class);
        $vide = $service->build('trimestre', 2, false, 'semestre6');
        $this->assertSame('semestre6', $vide['periode']);
        $this->assertSame('Semestre 6', $vide['periodes']['semestre6']);
        $this->assertSame(0, $vide['evaluations']);
        $this->assertSame([], $vide['detail']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $defaut = $service->build('trimestre', 2, false);
        $budget = count(DB::getQueryLog());
        $this->assertLessThanOrEqual(8, $budget);
        $this->assertSame('semestre5', $defaut['periode']);
        DB::table('esbtp_evaluations')->insert(array_map(fn ($i) => [
            'annee_universitaire_id' => 2, 'classe_id' => $i, 'date_evaluation' => '2026-12-17',
            'status' => 'completed', 'periode' => $i % 2 ? 'semester5' : 's5',
        ], range(11, 60)));
        DB::flushQueryLog();
        $rapport = $service->build('trimestre', 2, false, 'semestre5');
        $this->assertLessThanOrEqual($budget, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->assertSame(51, $rapport['evaluations']);
        $this->assertSame(51, array_sum(array_column($rapport['detail'], 'vides')));
    }

    public function test_le_pdf_precise_le_semestre_et_isole_le_bilan_annuel(): void
    {
        DB::statement('ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT');
        DB::statement("UPDATE esbtp_evaluations SET periode = CASE id WHEN 1 THEN 'S5' ELSE 'semestre2' END");
        $service = app(AcademicPilotageReportService::class);
        foreach (['semestre5' => 'Semestre 5', 'semestre6' => 'Semestre 6'] as $periode => $label) {
            $data = [
                'report' => $service->build('trimestre', 2, false, $periode) + ['avec_solde' => false],
                'title' => 'Rapport de fin de semestre',
                'kind' => 'trimestre',
            ];
            $html = view('esbtp.rapports.academique-pdf', $data)->render();
            $this->assertStringContainsString($label, $html);
            $this->assertStringContainsString('Bilan annuel', $html);
            $this->assertStringNotContainsString('solde restant', $html);
            $this->assertSame($periode === 'semestre6', str_contains($html, 'Aucune évaluation passée'));
            $this->assertStringStartsWith('%PDF', \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output());
        }
    }

    public function test_le_pdf_repete_la_classe_sur_les_longues_listes_de_matieres(): void
    {
        DB::statement('ALTER TABLE esbtp_evaluations ADD COLUMN periode TEXT');
        DB::statement("UPDATE esbtp_evaluations SET periode = 'semestre1'");
        $report = app(AcademicPilotageReportService::class)->build('trimestre', 2, false, 'semestre1');
        $report['avec_solde'] = false;
        $modele = $report['matieres'][0];
        $report['matieres'] = array_map(static fn ($n) => [
            'matiere' => 'Discipline de démonstration '.$n,
            'vides' => 0,
            'partielles' => 0,
        ] + $modele, range(1, 23));
        $html = view('esbtp.rapports.academique-pdf', [
            'report' => $report, 'kind' => 'trimestre', 'title' => 'Rapport de fin de semestre',
        ])->render();

        $this->assertSame(23, substr_count($html, 'Discipline de démonstration '));
        $this->assertSame(2, substr_count($html, e($modele['classe']).' (suite)'));
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html);
        $pdf->render();
        $this->assertGreaterThan(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
    }
}
