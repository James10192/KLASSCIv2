<?php

namespace Tests\Feature\Bts;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\AvecResultatsLegacy;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class ResultatsContrainteActiveTest extends TestCase
{
    use AvecResultatsLegacy, MonteUneClasseBts, RefreshDatabase;

    public function test_la_contrainte_refuse_les_doublons_et_les_restaurations_en_conflit(): void
    {
        $this->monterLaClasse();
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $cle = [
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1', 'moyenne' => 0, 'coefficient' => 2,
        ];
        $active = DB::table('esbtp_resultats')->insertGetId($cle);
        $archive = DB::table('esbtp_resultats')->insertGetId($cle + ['archived_at' => now()]);
        $supprime = DB::table('esbtp_resultats')->insertGetId($cle + ['deleted_at' => now()]);
        DB::table('esbtp_resultats')->insert(array_replace($cle, ['periode' => 'semestre2']));

        $this->assertDoublonRefuse(fn () => DB::table('esbtp_resultats')->insert($cle));
        $this->assertDoublonRefuse(fn () => DB::table('esbtp_resultats')->where('id', $archive)->update(['archived_at' => null]));
        $this->assertDoublonRefuse(fn () => DB::table('esbtp_resultats')->where('id', $supprime)->update(['deleted_at' => null]));
        self::assertSame(4, DB::table('esbtp_resultats')->where('etudiant_id', $etudiant->id)->count());
        self::assertEquals(0, (float) DB::table('esbtp_resultats')->where('id', $active)->value('moyenne'));

        DB::table('esbtp_resultats')->where('id', $active)->update(['archived_at' => now()]);
        DB::table('esbtp_resultats')->where('id', $supprime)->update(['deleted_at' => null]);
        self::assertSame(1, DB::table('esbtp_resultats')->where('etudiant_id', $etudiant->id)
            ->where('periode', 'semestre1')->whereNull('archived_at')->whereNull('deleted_at')->count());
    }

    public function test_la_migration_refuse_un_schema_legacy_contenant_des_doublons_sans_mutation(): void
    {
        $this->avecResultatsLegacy(function (): void {
            $cle = ['etudiant_id' => 1, 'classe_id' => 1, 'matiere_id' => 1, 'annee_universitaire_id' => 1, 'periode' => 'semestre1'];
            DB::table('esbtp_resultats')->insert($cle + ['moyenne' => 0]);
            DB::table('esbtp_resultats')->insert($cle + ['moyenne' => 15]);
            $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
            $migration = require database_path('migrations/2026_12_09_152731_enforce_unique_active_esbtp_resultats.php');
            try {
                $migration->up();
                self::fail('La migration devait refuser les doublons.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('Résultats actifs en double', $exception->getMessage());
            }
            self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        }, false);
    }

    public function test_la_migration_inter_alias_refuse_les_conflits_legacy_sans_mutation(): void
    {
        $this->avecResultatsLegacy(function (): void {
            $cle = ['etudiant_id' => 1, 'classe_id' => 1, 'matiere_id' => 1, 'annee_universitaire_id' => 1,
                'periode' => 'semestre1', 'moyenne' => 0];
            DB::table('esbtp_resultats')->insert($cle);
            DB::table('esbtp_resultats')->insert(array_replace($cle, ['periode' => 'S-01', 'moyenne' => 15]));
            $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
            $migration = require database_path('migrations/2026_12_10_013406_enforce_unique_normalized_active_esbtp_resultats.php');
            try {
                $migration->up();
                self::fail('La migration devait refuser le conflit inter-alias.');
            } catch (\RuntimeException $exception) {
                self::assertStringContainsString('Périodes actives en conflit', $exception->getMessage());
            }
            self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        }, false);
    }

    public function test_projection_sans_perte_puis_rattrapage_apres_resolution(): void
    {
        // ALTER TABLE peut valider implicitement la transaction de RefreshDatabase.
        $initiale = DB::getDefaultConnection();
        config(['database.connections.report_test' => config('database.connections.'.$initiale)]);
        DB::setDefaultConnection('report_test');
        try {
            $this->avecResultatsLegacy(function (): void {
                $cle = ['etudiant_id' => 1, 'classe_id' => 1, 'matiere_id' => 1,
                    'annee_universitaire_id' => 1, 'periode' => 'S-01'];
                DB::table('esbtp_resultats')->insert($cle + ['moyenne' => 0]);
                $id = DB::table('esbtp_resultats')->insertGetId($cle + ['moyenne' => 15]);
                $migration = require database_path('migrations/2026_12_10_013406_enforce_unique_normalized_active_esbtp_resultats.php');
                $migration->preparerLecture();
                $migration->preparerLecture();
                $notes = DB::table('esbtp_resultats')->where('periode_metier_active', 'semestre1');
                self::assertEquals([0, 15], $notes->orderBy('id')->pluck('moyenne')->all());
                try {
                    $migration->up();
                    self::fail('Conflit non détecté');
                } catch (\RuntimeException $e) {
                    self::assertStringContainsString('Périodes actives en conflit', $e->getMessage());
                }
                DB::table('esbtp_resultats')->where('id', $id)->update(['archived_at' => now()]);
                $migration->up();
                self::assertSame(2, DB::table('esbtp_resultats')->count());
                $this->assertDoublonRefuse(fn () => DB::table('esbtp_resultats')->insert($cle));
            }, false);
        } finally {
            DB::setDefaultConnection($initiale);
            DB::purge('report_test');
        }
    }

    private function assertDoublonRefuse(callable $action): void
    {
        try {
            $action();
            self::fail('La contrainte unique active devait refuser cette écriture.');
        } catch (QueryException $exception) {
            self::assertSame(1062, (int) ($exception->errorInfo[1] ?? 0));
            self::assertMatchesRegularExpression('/esbtp_resultats_unique_(active|periode)/', $exception->getMessage());
        }
    }
}
