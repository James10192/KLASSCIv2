<?php

namespace Tests\Feature\Bts;

use App\Domain\Notes\PeriodeResultatSql;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prototype DDL isolé : jamais de modification de la vraie table de résultats. */
class ResultatsIndexPeriodePrototypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_virtuel_normalise_les_alias_sans_bloquer_les_historiques(): void
    {
        $configuration = config('database.connections.'.config('database.default'));
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', $configuration['driver']);
        self::assertSame('klassci_testing', $configuration['database']);
        $table = 'test_resultats_periode_'.bin2hex(random_bytes(8));
        $nomA = 'resultats_periode_a';
        $nomB = 'resultats_periode_b';
        config(['database.connections.'.$nomA => $configuration, 'database.connections.'.$nomB => $configuration]);
        $a = DB::connection($nomA);
        $b = DB::connection($nomB);

        try {
            $a->statement("CREATE TABLE `{$table}` LIKE esbtp_resultats");
            $a->statement("ALTER TABLE `{$table}`
                ADD COLUMN periode_metier_active VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin
                    GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND archived_at IS NULL THEN (".PeriodeResultatSql::expression().") ELSE NULL END) VIRTUAL,
                ADD UNIQUE INDEX esbtp_resultats_unique_periode (etudiant_id, classe_id, matiere_id, annee_universitaire_id, periode_metier_active)");
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');

            $cle = ['etudiant_id' => 1, 'classe_id' => 1, 'matiere_id' => 1,
                'annee_universitaire_id' => 1, 'periode' => 'semestre1', 'moyenne' => 0, 'coefficient' => 2];
            $alias = array_replace($cle, ['periode' => 'S-01']);
            $a->beginTransaction();
            $a->table($table)->insert($cle);
            $this->assertSql(1205, fn () => $b->table($table)->insert($alias));
            $a->commit();
            $this->assertSql(1062, fn () => $b->table($table)->insert($alias));
            self::assertSame('semestre1', $b->table($table)->value('periode_metier_active'));
            $archive = $b->table($table)->insertGetId($alias + ['archived_at' => now()]);
            $supprime = $b->table($table)->insertGetId($alias + ['deleted_at' => now()]);
            $this->assertSql(1062, fn () => $b->table($table)->where('id', $archive)->update(['archived_at' => null]));
            $this->assertSql(1062, fn () => $b->table($table)->where('id', $supprime)->update(['deleted_at' => null]));
            $b->table($table)->insert(array_replace($cle, ['periode' => 'semestre2']));
            $b->table($table)->insert(array_replace($cle, ['periode' => 'année']));
            $this->assertSql(1062, fn () => $b->table($table)->insert(array_replace($cle, ['periode' => 'annual'])));
            $b->table($table)->insert(array_replace($cle, ['periode' => 'hors-cursus']));
            self::assertNull($b->table($table)->where('periode', 'hors-cursus')->value('periode_metier_active'));
            self::assertSame(6, $b->table($table)->count());
            self::assertEquals(0, $b->table($table)->where('periode', 'semestre1')->value('moyenne'));

            $b->table($table)->where('periode', 'semestre1')->update(['archived_at' => now()]);
            $b->table($table)->where('id', $archive)->update(['archived_at' => null]);
            self::assertSame('semestre1', $b->table($table)->where('id', $archive)->value('periode_metier_active'));
        } finally {
            if ($a->transactionLevel() > 0) {
                $a->rollBack();
            }
            try {
                $a->statement("DROP TABLE IF EXISTS `{$table}`");
            } finally {
                DB::purge($nomA);
                DB::purge($nomB);
            }
        }
    }

    private function assertSql(int $code, callable $action): void
    {
        try {
            $action();
            self::fail('Échec SQL attendu : '.$code);
        } catch (QueryException $exception) {
            self::assertSame($code, (int) ($exception->errorInfo[1] ?? 0));
            if ($code === 1062) {
                self::assertStringContainsString('esbtp_resultats_unique_periode', $exception->getMessage());
            }
        }
    }
}
