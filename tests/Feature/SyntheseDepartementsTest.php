<?php

namespace Tests\Feature;

use App\Domain\Exports\Reports\SyntheseDepartementsReport;
use App\Services\LMD\SyntheseDepartements;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class SyntheseDepartementsTest extends TestCase
{
    private object $acteur;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'synthese_test', 'database.connections.synthese_test' => ['driver' => 'sqlite', 'database' => ':memory:'], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        foreach (['2026_12_28_163000_create_lmd_departements', '2026_12_28_155443_create_lmd_harmonisations_tables'] as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        DB::statement("CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY, libelle TEXT, classe_id INTEGER, annee_universitaire_id INTEGER DEFAULT 1, semestre INTEGER, parcours_id INTEGER, status TEXT DEFAULT 'en_cours', deleted_at TEXT, pv_genere_at TEXT)");
        DB::statement('CREATE TABLE esbtp_lmd_bulletins(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,semestre INTEGER,etudiant_id INTEGER,parcours_id INTEGER,deleted_at TEXT)');
        DB::statement("CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,systeme_academique TEXT DEFAULT 'LMD',annee_universitaire_id INTEGER DEFAULT 1,parcours_id INTEGER,deleted_at TEXT)");
        DB::statement('CREATE TABLE esbtp_annee_universitaires(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT)');
        DB::statement("INSERT INTO esbtp_annee_universitaires VALUES(1,'2026',NULL)");
        DB::statement("INSERT INTO esbtp_classes(id,name) VALUES(1,'A'),(2,'B')");
        DB::statement("INSERT INTO esbtp_lmd_jurys(id,classe_id,libelle,semestre) VALUES(1,1,'S1',1),(2,1,'Année',NULL),(3,2,'S1',1)");
        DB::statement('INSERT INTO esbtp_lmd_bulletins VALUES(1,1,1,1,11,NULL,NULL),(2,1,1,2,11,NULL,NULL),(3,1,1,2,12,NULL,NULL),(4,2,1,1,13,NULL,NULL)');
        DB::table('lmd_departement_annees')->insert(['annee' => 1, 'actif' => 1]);
        foreach ([1, 2] as $id) {
            DB::table('lmd_departements')->insert(['id' => $id, 'annee' => 1, 'code' => 'D'.$id, 'nom' => 'Département '.$id, 'regles' => '[]', 'archive' => 0]);
        }
        foreach ([1 => 1, 2 => 1, 3 => 2] as $jury => $id) {
            DB::table('lmd_departement_jurys')->insert(['jury_id' => $jury, 'departement_id' => $id, 'nom' => 'Département '.$id, 'created_at' => now()]);
        }
        DB::table('lmd_departement_responsables')->insert(['departement_id' => 1, 'user_id' => 5, 'usages' => '["jurys","statistiques"]']);
        DB::table('lmd_harmonisation_seances')->insert([['jury_id' => 1, 'regles' => '{"max_etudiant":2}'], ['jury_id' => 2, 'regles' => '{"mapping":{"td":["devoir"]}}']]);
        $this->acteur = new class
        {
            public $id = 5;

            public $is_active = true;

            public function can($droit)
            {
                return $droit !== 'lmd.departements.all';
            }
        };
    }

    public function test_perimetre_filtrage_et_comptage_unique(): void
    {
        $service = app(SyntheseDepartements::class);
        $bilan = $service->lire($this->acteur, []);
        self::assertSame(2, $bilan['etudiants']);
        self::assertSame(1, $bilan['classes']);
        self::assertCount(2, $bilan['rows'][0]['jurys']);
        self::assertSame([1 => 'Département 1'], $bilan['choix']['departement']);
        self::assertSame(0, $service->lire($this->acteur, ['departement' => 2])['etudiants']);
        $export = (new SyntheseDepartementsReport($bilan))->excelExport()->collection();
        self::assertSame(['Département 1', 1, 2, 2, 0, '0%'], $export[2]);
        DB::table('lmd_departement_responsables')->delete();
        self::assertEmpty($service->lire($this->acteur, [])['rows']);
    }

    public function test_diffusion_preserve_les_correspondances_et_refuse_un_apercu_perime(): void
    {
        $service = app(SyntheseDepartements::class);
        $preview = $service->diffuser($this->acteur, 1, [2], null);
        $this->assertDatabaseCount('lmd_harmonisation_journal', 0);
        $service->diffuser($this->acteur, 1, [2], $preview['signature']);
        $regles = json_decode(DB::table('lmd_harmonisation_seances')->where('jury_id', 2)->value('regles'), true);
        self::assertSame(2, $regles['max_etudiant']);
        self::assertSame(['devoir'], $regles['mapping']['td']);
        $this->assertDatabaseCount('lmd_harmonisation_journal', 1);
        $this->expectException(HttpException::class);
        $service->diffuser($this->acteur, 1, [2], $preview['signature']);
    }
}
