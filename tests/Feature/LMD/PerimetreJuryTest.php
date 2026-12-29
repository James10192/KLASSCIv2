<?php

namespace Tests\Feature\LMD;

use App\Http\Controllers\ESBTPLMDJuryController;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class PerimetreJuryTest extends TestCase
{
    private const JURY = [
        'annee_universitaire_id' => 1, 'departement_id' => 10, 'parcours_id' => 1,
        'classe_id' => 11, 'libelle' => 'Délibération fictive', 'semestre' => 1,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'jury_test',
            'database.connections.jury_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'cache.default' => 'array',
            'audit.drivers.database.connection' => 'jury_test',
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        ]);
        $this->withoutMiddleware([CheckInstalled::class, PaywallMiddleware::class, UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER DEFAULT 1,deleted_at TEXT);
            CREATE TABLE esbtp_annee_universitaires(id INTEGER PRIMARY KEY,name TEXT,is_current INTEGER,libelle TEXT,start_date TEXT,end_date TEXT,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_domaines(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_mentions(id INTEGER PRIMARY KEY,name TEXT,domaine_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_parcours(id INTEGER PRIMARY KEY,name TEXT,mention_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,annee_universitaire_id INTEGER,systeme_academique TEXT,parcours_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,parcours_id INTEGER,status TEXT,libelle TEXT,semestre INTEGER,date_jury TEXT,created_by INTEGER,created_at TEXT,updated_at TEXT,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_jury_membres(id INTEGER PRIMARY KEY,jury_id INTEGER,user_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_sessions(id INTEGER PRIMARY KEY,libelle TEXT,date_debut TEXT,annee_universitaire_id INTEGER,parcours_id INTEGER,semestre INTEGER,deleted_at TEXT);
            INSERT INTO esbtp_lmd_sessions(id,annee_universitaire_id,parcours_id,semestre) VALUES(21,1,1,1),(22,2,1,1),(23,1,2,1),(24,1,1,2);
            INSERT INTO users(id,name) VALUES(1,'Camille'),(2,'Sam');
            INSERT INTO esbtp_annee_universitaires(id,name,is_current) VALUES(1,'2026-2027',1),(2,'2025-2026',0);
            INSERT INTO esbtp_lmd_domaines VALUES(1,'Sciences',NULL);
            INSERT INTO esbtp_lmd_mentions VALUES(1,'Génie civil',1,NULL);
            INSERT INTO esbtp_lmd_parcours VALUES(1,'Mines',1,NULL),(2,'Travaux publics',1,NULL);
            INSERT INTO esbtp_classes VALUES(11,'L1 Mines',1,'LMD',1,NULL),(12,'L1 TP',1,'LMD',2,NULL),(13,'L1 Mines',2,'LMD',1,NULL),(14,'BTS',1,'BTS',1,NULL);
            INSERT INTO esbtp_lmd_jurys(id,classe_id,annee_universitaire_id,parcours_id,status) VALUES(1,11,1,1,'preparation'),(2,12,1,NULL,'preparation'),(3,13,2,1,'preparation');
            SQL);
        require_once database_path('migrations/2025_07_09_012200_create_audits_table.php');
        (new \CreateAuditsTable)->up();
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        (require database_path('migrations/2026_12_28_163000_create_lmd_departements.php'))->up();
        DB::table('lmd_departement_annees')->insert(['annee' => 1, 'actif' => true]);
        foreach ([10 => 1, 20 => 2] as $id => $parcours) {
            DB::table('lmd_departements')->insert([
                'id' => $id, 'annee' => 1, 'nom' => "Département $id", 'code' => "D$id", 'archive' => false,
                'regles' => json_encode([['type' => 'parcours', 'id' => $parcours, 'exclure' => false]]),
            ]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->compte(1, ['lmd.jury.preside', 'lmd.departements.view', 'lmd.departements.all']));
    }

    private function compte(int $id, array $droits): User
    {
        $user = User::findOrFail($id);
        foreach (array_merge(['module.lmd.access', 'admin.access', 'lmd.jury.view'], $droits) as $droit) {
            $user->givePermissionTo(Permission::findOrCreate($droit, 'web'));
        }

        return $user;
    }

    public function test_annee_et_departement_filtrent_les_jurys_et_les_compteurs(): void
    {
        foreach ([
            [[], [1, 2]],
            [['annee_universitaire_id' => 2], [3]],
            [['annee_universitaire_id' => 1, 'departement_id' => 10], [1]],
            [['annee_universitaire_id' => 1, 'departement_id' => 20, 'parcours_id' => 2], [2]],
        ] as [$filtres, $ids]) {
            $request = Request::create(route('esbtp.lmd.jurys.index'), 'GET', $filtres);
            $request->setUserResolver(fn () => auth()->user());
            $data = app(ESBTPLMDJuryController::class)->index($request)->getData();
            self::assertEqualsCanonicalizing($ids, $data['jurys']->getCollection()->modelKeys());
            self::assertSame(count($ids), $data['kpis']['total']);
            $ancienne = ($filtres['annee_universitaire_id'] ?? 1) === 2;
            self::assertEqualsCanonicalizing($ancienne ? [13] : [11, 12], $data['classes']->modelKeys());
            self::assertEqualsCanonicalizing($ancienne ? [22] : [21, 23, 24], $data['sessions']->modelKeys());
        }
    }

    public function test_la_creation_refuse_les_combinaisons_incoherentes_sans_ecriture(): void
    {
        foreach ([
            ['classe_id' => null],
            ['classe_id' => 13],
            ['classe_id' => 14],
            ['parcours_id' => 2],
            ['departement_id' => 20],
            ['session_id' => 22],
            ['session_id' => 23],
            ['session_id' => 24],
        ] as $remplacement) {
            $this->postJson(route('esbtp.lmd.jurys.store'), $remplacement + self::JURY)
                ->assertUnprocessable()->assertJsonValidationErrors(array_keys($remplacement));
            $this->assertDatabaseCount('esbtp_lmd_jurys', 3);
        }
    }

    public function test_creation_ajax_renvoie_le_jury_prepare(): void
    {
        $response = $this->postJson(route('esbtp.lmd.jurys.store'), self::JURY)->assertCreated();
        $this->assertDatabaseCount('esbtp_lmd_jurys', 4);
        $response->assertJsonPath('redirect', route('esbtp.lmd.jurys.show', DB::table('esbtp_lmd_jurys')->max('id')));
    }

    public function test_une_classe_du_bon_perimetre_peut_etre_preparee(): void
    {
        $this->post(route('esbtp.lmd.jurys.store'), self::JURY)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('esbtp_lmd_jurys', [
            'classe_id' => 11, 'annee_universitaire_id' => 1, 'parcours_id' => 1,
            'libelle' => self::JURY['libelle'], 'status' => 'preparation',
        ]);
    }

    public function test_un_president_sans_acces_au_departement_ne_peut_pas_forcer_son_identifiant(): void
    {
        $this->actingAs($this->compte(2, ['lmd.jury.preside', 'lmd.departements.view']));
        $this->getJson(route('esbtp.lmd.jurys.index', ['departement_id' => 10]))->assertForbidden();
        $this->postJson(route('esbtp.lmd.jurys.store'), self::JURY)
            ->assertUnprocessable()->assertJsonValidationErrors(['departement_id']);
        $this->assertDatabaseCount('esbtp_lmd_jurys', 3);
    }

    public function test_la_consultation_seule_ne_permet_pas_la_creation(): void
    {
        $this->actingAs($this->compte(2, []));
        $this->postJson(route('esbtp.lmd.jurys.store'), self::JURY)->assertForbidden();
        $this->assertDatabaseCount('esbtp_lmd_jurys', 3);
    }

    public function test_passage_des_departements_aux_jurys_selon_le_perimetre(): void
    {
        $request = Request::create(route('departements.etat'), 'GET', ['annee' => 1]);
        $request->setUserResolver(fn () => auth()->user());
        $controller = app(\App\Http\Controllers\DepartementsLmdController::class);
        $etat = $controller->etat($request);
        self::assertSame([10, 20], array_keys($etat['preparations']));
        self::assertSame(route('esbtp.lmd.jurys.index', [
            'annee_universitaire_id' => 1, 'departement_id' => 10, 'nouveau' => 1,
        ]), $etat['preparations'][10]);
        $this->actingAs($this->compte(2, ['lmd.departements.view', 'lmd.departements.all']));
        self::assertSame([], $controller->etat($request)['preparations']);
    }

    public function test_attente_cible_les_classes_sans_jury_de_l_annee_et_du_perimetre(): void
    {
        $controller = app(\App\Http\Controllers\HarmonisationController::class);
        $methode = new \ReflectionMethod($controller, 'classesSansJury');
        $user = $this->compte(1, ['lmd.harmonisation.view']);
        self::assertNull($methode->invoke($controller, $user));
        DB::table('esbtp_lmd_jurys')->where('id', 1)->delete();
        $attente = $methode->invoke($controller, $user);
        self::assertSame([10], $attente['groupes']->keys()->all());
        self::assertSame([11], $attente['groupes'][10]->modelKeys());
        $html = view('esbtp.lmd.harmonisation.attente', $attente + ['jurys' => []])->render();
        self::assertStringContainsString('1 classe en attente de jury', $html);
        self::assertStringContainsString('classe_id=11', $html);
        $limite = $this->compte(2, ['lmd.harmonisation.view', 'lmd.departements.view']);
        self::assertNull($methode->invoke($controller, $limite));
        DB::table('lmd_departement_responsables')->insert(['departement_id' => 10, 'user_id' => 2, 'usages' => json_encode(['jurys'])]);
        $attente = $methode->invoke($controller, $limite);
        self::assertFalse($attente['preparer']);
        self::assertSame([11], $attente['groupes'][10]->modelKeys());
        $html = view('esbtp.lmd.harmonisation.attente', $attente + ['jurys' => []])->render();
        self::assertStringNotContainsString('Préparer un jury', $html);
    }
}
