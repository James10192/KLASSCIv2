<?php

namespace Tests\Feature\Bts;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ResultatsConcurrenceSqlTest extends TestCase
{
    use RefreshDatabase;

    public function test_deux_connexions_innodb_ne_peuvent_pas_creer_la_meme_cle_active(): void
    {
        // Le schéma de production est copié, sans ses données ni ses FK.
        // Les connexions distinctes ne partagent pas la transaction de fixture.
        $source = config('database.default');
        $configuration = config('database.connections.'.$source);
        self::assertSame('mysql', $configuration['driver']);
        self::assertTrue(app()->environment('testing'));
        self::assertSame('klassci_testing', $configuration['database'], 'Réserver ce test à la base CI dédiée.');

        $table = 'test_resultats_concurrence_'.bin2hex(random_bytes(8));
        $nomA = 'resultats_concurrence_a';
        $nomB = 'resultats_concurrence_b';
        config([
            'database.connections.'.$nomA => $configuration,
            'database.connections.'.$nomB => $configuration,
        ]);
        $a = DB::connection($nomA);
        $b = DB::connection($nomB);

        try {
            self::assertNotSame($a->getPdo(), $b->getPdo());
            $a->statement("CREATE TABLE `{$table}` LIKE esbtp_resultats");
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');

            $cle = [
                'etudiant_id' => 1, 'classe_id' => 1, 'matiere_id' => 1,
                'annee_universitaire_id' => 1, 'periode' => 'semestre1',
                'moyenne' => 0, 'coefficient' => 2,
            ];

            $a->beginTransaction();
            $a->table($table)->insert($cle);

            // Le second writer tente la même insertion pendant que le
            // premier détient la clé : pas de simple simulation en mémoire.
            $this->assertErreurSql(1205, fn () => $b->table($table)->insert($cle));
            $a->commit();

            $this->assertErreurSql(1062, fn () => $b->table($table)->insert($cle));
            self::assertSame(1, $b->table($table)->count());
            self::assertEquals(0, (float) $b->table($table)->value('moyenne'));

            // Une autre clé dont le premier writer annule la transaction
            // doit rester disponible, et non devenir un faux doublon.
            $autre = array_replace($cle, ['periode' => 'semestre2']);
            $a->beginTransaction();
            $a->table($table)->insert($autre);
            $this->assertErreurSql(1205, fn () => $b->table($table)->insert($autre));
            $a->rollBack();
            $b->table($table)->insert($autre);
            self::assertSame(2, $b->table($table)->count());
        } finally {
            if ($a->transactionLevel() > 0) {
                $a->rollBack();
            }
            if ($b->transactionLevel() > 0) {
                $b->rollBack();
            }
            try {
                $a->statement("DROP TABLE IF EXISTS `{$table}`");
            } finally {
                DB::purge($nomA);
                DB::purge($nomB);
            }
        }
    }

    private function assertErreurSql(int $code, callable $action): void
    {
        try {
            $action();
            self::fail('Échec SQL attendu : '.$code);
        } catch (QueryException $exception) {
            self::assertSame($code, (int) ($exception->errorInfo[1] ?? 0));
            if ($code === 1062) {
                self::assertMatchesRegularExpression('/esbtp_resultats_unique_(active|periode)/', $exception->getMessage());
            }
        }
    }
}
