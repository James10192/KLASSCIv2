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

final class RenduJuryTest extends TestCase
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
            INSERT INTO users(id,name) VALUES(1,'Direction de démonstration'),(2,'Enseignant de démonstration');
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
        $this->actingAs($this->compte(1, ['lmd.jury.preside', 'lmd.bulletins.view', 'lmd.bulletins.export.bulk', 'lmd.departements.view', 'lmd.departements.all']));
    }

    private function compte(int $id, array $droits): User
    {
        $user = User::findOrFail($id);
        foreach (array_merge(['module.lmd.access', 'admin.access', 'lmd.jury.view'], $droits) as $droit) {
            $user->givePermissionTo(Permission::findOrCreate($droit, 'web'));
        }

        return $user;
    }

    public function test_registre(): void
    {
        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        $avant = false;
        $views = __DIR__.'/jury-rendu/views';
        view()->getFinder()->prependLocation($views);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        DB::update("UPDATE esbtp_annee_universitaires SET start_date='2026-09-01', end_date='2027-07-31' WHERE id=1");
        DB::update("UPDATE esbtp_annee_universitaires SET start_date='2025-09-01', end_date='2026-07-31' WHERE id=2");
        DB::update("UPDATE esbtp_classes SET name='L1 Mines · année précédente' WHERE id=13");
        DB::update("UPDATE esbtp_classes SET name='L1 Travaux publics' WHERE id=12");
        DB::update("UPDATE esbtp_lmd_jurys SET libelle='Délibération du semestre 1', semestre=1, date_jury='2027-02-15'");
        DB::update("UPDATE esbtp_lmd_jurys SET libelle='Délibération annuelle', semestre=2, date_jury='2027-06-20', status='en_cours' WHERE id=2");
        DB::update("UPDATE esbtp_lmd_sessions SET libelle='Session ' || semestre, date_debut='2027-02-10'");
        DB::table('lmd_departements')->where('id',10)->update(['nom'=>'Géosciences']);
        DB::table('lmd_departements')->where('id',20)->update(['nom'=>'Infrastructures']);
        $request = Request::create(route('esbtp.lmd.jurys.index'), 'GET', ['annee_universitaire_id'=>1]);
        $request->setUserResolver(fn () => auth()->user());
        $this->app->instance('request', $request);
        $view = app(ESBTPLMDJuryController::class)->index($request);
        $data = $view->getData();
        self::assertEqualsCanonicalizing($avant ? [11,12,13] : [11,12], $data['classes']->modelKeys());
        self::assertSame(2, $data['kpis']['total']);
        $html = $view->render();
        if (!$avant) {
            self::assertStringContainsString('Géosciences', $html);
            $html = preg_replace_callback('~<script src="[^"]*js/jurys-index.js[^"]*"></script>~', fn () => '<script>'.file_get_contents(public_path('js/jurys-index.js')).'</script>', $html);
        }
        self::assertStringContainsString('Délibération annuelle', $html);
        self::assertStringContainsString('L1 Mines', $html);
        self::assertStringContainsString('L1 Travaux publics', $html);
        self::assertSame($avant, str_contains($html, 'année précédente'));
        file_put_contents(__DIR__.'/rendus-finances/jurys.html', $html);
        $request = Request::create(route('esbtp.lmd.jurys.index'), 'GET', ['annee_universitaire_id' => 2]);
        $request->setUserResolver(fn () => auth()->user());
        $this->app->instance('request', $request);
        $autre = app(ESBTPLMDJuryController::class)->index($request);
        self::assertEquals(2, $autre->getData()['annee']->id);
        file_put_contents(__DIR__.'/rendus-finances/registre.html', $autre->render());
    }
}
