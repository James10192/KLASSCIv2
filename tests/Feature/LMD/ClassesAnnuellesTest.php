<?php

namespace Tests\Feature\LMD;

use App\Services\LMD\ClassesAnnuelles;
use App\Services\LMD\Departements;
use App\Services\LMD\PerimetreJury;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ClassesAnnuellesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'classes_test', 'database.connections.classes_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::unprepared(<<<'SQL'
            CREATE TABLE esbtp_lmd_domaines(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_mentions(id INTEGER PRIMARY KEY,name TEXT,domaine_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_lmd_parcours(id INTEGER PRIMARY KEY,name TEXT,mention_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,annee_universitaire_id INTEGER,systeme_academique TEXT,parcours_id INTEGER,deleted_at TEXT);
            CREATE TABLE esbtp_etudiants(id INTEGER PRIMARY KEY,deleted_at TEXT);
            CREATE TABLE esbtp_inscriptions(etudiant_id INTEGER,classe_id INTEGER,annee_universitaire_id INTEGER,status TEXT,deleted_at TEXT);
            INSERT INTO esbtp_lmd_domaines VALUES(1,'Sciences',NULL);
            INSERT INTO esbtp_lmd_mentions VALUES(1,'Génie civil',1,NULL);
            INSERT INTO esbtp_lmd_parcours VALUES(1,'Construction',1,NULL);
            INSERT INTO esbtp_classes VALUES(10,'L1',1,'LMD',1,NULL),(11,'BTS',1,'BTS',1,NULL),(12,'Supprimée',1,'LMD',1,'2025-01-01');
            INSERT INTO esbtp_etudiants VALUES(1,NULL),(2,NULL),(3,'2026-01-01');
            INSERT INTO esbtp_inscriptions VALUES
                (1,10,1,'active',NULL),(1,10,2,'active',NULL),(1,10,2,'active',NULL),
                (1,11,2,'active',NULL),(1,12,2,'active',NULL),
                (2,10,2,'en_attente',NULL),(2,10,2,'active','2026-01-01'),(3,10,2,'active',NULL);
            SQL);
        (require database_path('migrations/2026_12_28_163000_create_lmd_departements.php'))->up();
        foreach ([1 => ['resultats'], 2 => ['pedagogie', 'jurys']] as $annee => $usages) {
            DB::table('lmd_departement_annees')->insert(['annee' => $annee, 'actif' => true]);
            DB::table('lmd_departements')->insert([
                'id' => $annee, 'nom' => "CI $annee", 'annee' => $annee, 'code' => 'CI', 'archive' => false,
                'regles' => json_encode([['type' => 'parcours', 'id' => 1, 'exclure' => false]]),
            ]);
            DB::table('lmd_departement_responsables')->insert(['user_id' => 7, 'departement_id' => $annee, 'usages' => json_encode($usages)]);
        }
    }

    private function responsable(): object
    {
        return new class {
            public int $id = 7;
            public bool $is_active = true;

            public function can(string $permission): bool
            {
                return in_array($permission, ['module.lmd.access', 'lmd.departements.view'], true);
            }
        };
    }

    public function test_une_projection_par_annee_sans_doublon_ni_modification_de_la_classe(): void
    {
        $catalogue = ClassesAnnuelles::catalogue([1, 2, 2, 3]);
        self::assertTrue(ClassesAnnuelles::correspond($catalogue->first(), 2));
        self::assertFalse(ClassesAnnuelles::correspond($catalogue->first(), 3));
        self::assertArrayNotHasKey('effectif_interannuel', $catalogue->last()->toArray());
        self::assertArrayNotHasKey('annee_origine_id', $catalogue->last()->toArray());
        self::assertSame([10, 10], $catalogue->modelKeys());
        self::assertSame([1, 2], $catalogue->pluck('annee_universitaire_id')->all());
        self::assertSame([1, 1], $catalogue->pluck('annee_origine_id')->all());
        self::assertSame([0, 1], $catalogue->pluck('effectif_interannuel')->all());
        self::assertTrue(ClassesAnnuelles::catalogue([2], [11, 12])->isEmpty());
        self::assertSame(1, DB::table('esbtp_classes')->where('id', 10)->value('annee_universitaire_id'));
    }

    public function test_les_usages_de_la_meme_classe_ne_se_cumulent_pas_entre_annees(): void
    {
        $user = $this->responsable();
        $service = new Departements;
        $scope = $service->classesParUsage($user, ['resultats', 'pedagogie', 'statistiques']);
        self::assertSame([1], $scope['resultats']->pluck('annee_universitaire_id')->all());
        self::assertSame([2], $scope['pedagogie']->pluck('annee_universitaire_id')->all());
        self::assertTrue($scope['statistiques']->isEmpty());
        self::assertSame([], $service->idsClasses($user, 'pedagogie'));
        self::assertSame([10], $service->idsClasses($user, 'pedagogie', 2));
        [$classes] = PerimetreJury::catalogue($user, [1, 2]);
        self::assertSame([null, 2], $classes->pluck('departement_id')->all());
    }

    public function test_les_jurys_partagent_la_classe_mais_pas_le_rattachement_et_le_snapshot_reste_prioritaire(): void
    {
        $service = new Departements;
        $jurys = array_map(fn ($id) => (object) ['id' => $id, 'annee_universitaire_id' => $id, 'classe_id' => 10], [1, 2]);
        $carte = $service->carte($jurys);
        self::assertSame([1, 2], array_column($carte, 'id'));
        $service->figerCarte($carte);
        DB::table('lmd_departements')->update(['nom' => 'Nouveau']);
        DB::table('esbtp_inscriptions')->where('annee_universitaire_id', 2)->update(['status' => 'en_attente']);
        self::assertSame(['CI 1', 'CI 2'], array_column($service->carte($jurys), 'nom'));
    }

    public function test_le_dernier_retrait_actif_invalide_un_choix_devenu_obsolete(): void
    {
        $saisie = ['annee_universitaire_id' => 2, 'classe_id' => 10, 'departement_id' => 2, 'parcours_id' => 1];
        self::assertSame(10, PerimetreJury::verifier($saisie, $this->responsable())['classe_id']);
        DB::table('esbtp_inscriptions')->where('annee_universitaire_id', 2)->where('etudiant_id', 1)->update(['status' => 'annulee']);
        $this->expectException(ValidationException::class);
        PerimetreJury::verifier($saisie, $this->responsable());
    }
}
