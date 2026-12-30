<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\ESBTPLMDJury;
use App\Models\User;
use App\Services\LMD\Departements;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class RenduCohortesTest extends TestCase
{
    private User $agent;

    private User $gestion;

    private array $payload;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'dep_test', 'database.connections.dep_test' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->withoutMiddleware([CheckInstalled::class, PaywallMiddleware::class, UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        DB::statement('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER DEFAULT 1,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_annee_universitaires(id INTEGER PRIMARY KEY,name TEXT,is_current INTEGER,start_date TEXT,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_domaines(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_mentions(id INTEGER PRIMARY KEY,name TEXT,domaine_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_parcours(id INTEGER PRIMARY KEY,name TEXT,mention_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,annee_universitaire_id INTEGER,systeme_academique TEXT,parcours_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,status TEXT,deleted_at TEXT)');
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        (require database_path('migrations/2026_12_28_163000_create_lmd_departements.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::statement("INSERT INTO users(id,name) VALUES(1,'Camille'),(2,'Alex')");
        DB::statement("INSERT INTO esbtp_annee_universitaires VALUES(1,'2026',1,NULL,NULL),(2,'2027',0,NULL,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_domaines VALUES(1,'Sciences',NULL)");
        DB::statement("INSERT INTO esbtp_lmd_mentions VALUES(1,'Info',1,NULL),(2,'Maths',1,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_parcours VALUES(1,'IA',1,NULL),(2,'Logiciel',1,NULL),(3,'Analyse',2,NULL)");
        DB::statement("INSERT INTO esbtp_classes VALUES(1,'IA L1',1,'LMD',1,NULL),(2,'Logiciel L1',1,'LMD',2,NULL),(3,'Analyse L2',1,'LMD',3,NULL),(4,'Autre',1,'LMD',NULL,NULL),(5,'BTS',1,'BTS',3,NULL),(6,'Futur',2,'LMD',3,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_jurys VALUES(1,1,1,'en_cours',NULL),(2,2,1,'preparation',NULL)");
        $this->gestion = User::findOrFail(1);
        $this->agent = User::findOrFail(2);
        foreach (['module.lmd.access', 'lmd.departements.view', 'lmd.departements.manage', 'lmd.departements.assign'] as $i => $nom) {
            $p = Permission::findOrCreate($nom, 'web');
            $this->gestion->givePermissionTo($p);
            if ($i < 2) {
                $this->agent->givePermissionTo($p);
            }
        }
        $this->actingAs($this->gestion);
        $this->url = route('departements.enregistrer');
        $this->payload = ['actif' => true, 'annee' => 1, 'version' => 0, 'departements' => [
            ['nom' => 'Scientifique', 'code' => 'S', 'archive' => false, 'origine' => null, 'regles' => [['type' => 'domaine', 'id' => 1, 'exclure' => false], ['type' => 'parcours', 'id' => 1, 'exclure' => false]], 'responsables' => [['id' => 2, 'usages' => ['jurys', 'pedagogie']]]],
            ['nom' => 'Numérique', 'code' => 'N', 'archive' => false, 'origine' => null, 'regles' => [['type' => 'mention', 'id' => 1, 'exclure' => false]], 'responsables' => []],
        ]];
    }


    public function test_vue_de_gestion(): void
    {
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertAuthenticatedAs($this->gestion);
        DB::statement('CREATE TABLE esbtp_inscriptions(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,etudiant_id INTEGER,status TEXT,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_etudiants(id INTEGER PRIMARY KEY,deleted_at TEXT)');
        DB::statement("UPDATE esbtp_annee_universitaires SET name=CASE WHEN id=1 THEN '2026-2027' ELSE '2025-2026' END");
        foreach ([['Licence 2 Marketing', 22], ['Licence 3 Gestion', 14]] as $i => [$nom, $effectif]) {
            DB::table('esbtp_classes')->insert([
                'id' => 100 + $i, 'name' => $nom, 'systeme_academique' => 'LMD',
                'parcours_id' => 1 + $i, 'annee_universitaire_id' => 2,
            ]);
            foreach (range(1, $effectif) as $n) {
                $id = 100 * $i + $n;
                DB::table('esbtp_etudiants')->insert(['id' => $id]);
                DB::table('esbtp_inscriptions')->insert([
                    'etudiant_id' => $id, 'classe_id' => 100 + $i,
                    'annee_universitaire_id' => 1, 'status' => 'active',
                ]);
            }
        }
        DB::table('esbtp_lmd_parcours')->where('id',1)->update(['name' => 'Marketing']);
        DB::table('esbtp_lmd_parcours')->where('id',2)->update(['name' => 'Gestion']);
        view()->getFinder()->prependLocation(__DIR__.'/jury-rendu/views');
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $request = \Illuminate\Http\Request::create(route('departements.index'), 'GET', ['annee'=>1]);
        $request->setUserResolver(fn () => auth()->user());
        $this->app->instance('request', $request);
        $view = app(\App\Http\Controllers\DepartementsLmdController::class)->index($request);
        $etat = $view->getData()['etat'];
        self::assertTrue($etat['droits']['manage']);
        self::assertSame(getenv('VERSION') === 'avant' ? 0 : 36, $etat['diagnostic']['total'] ?? 0);
        $html = $view->render();
        self::assertStringContainsString('Départements académiques', $html);
        self::assertGreaterThan(10000, file_put_contents(__DIR__.'/rendus-finances/departements.html', $html));
    }
}
