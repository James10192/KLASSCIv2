<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPClasse;
use App\Models\ESBTPEmploiTemps;
use App\Services\Dashboard\IndicateursEmploiTemps;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class IndicateursEmploiTempsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite_indicateurs_edt', 'database.connections.sqlite_indicateurs_edt' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_emploi_temps', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('classe_id')->nullable();
            $table->unsignedInteger('annee_universitaire_id');
            $table->dateTime('date_debut')->nullable();
            $table->dateTime('date_fin')->nullable();
            $table->boolean('is_active');
            $table->softDeletes();
        });
        Schema::create('esbtp_classes', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active');
            $table->softDeletes();
        });
    }

    public function test_les_compteurs_et_classes_sans_edt_restent_identiques_en_deux_selects(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        try {
            foreach ([1, 2, 3, 4, 5, 6] as $id) {
                DB::table('esbtp_classes')->insert(['id' => $id, 'is_active' => $id !== 5, 'deleted_at' => $id === 6 ? now() : null]);
            }
            foreach ([
                [1, 1, '2026-12-01 08:00:00', '2026-12-01 17:00:00', true, null],
                [1, 1, '2026-11-01', '2026-11-30', true, null],
                [2, 1, '2026-11-01', '2026-12-30', false, null],
                [2, 1, '2026-12-02', '2026-12-30', true, null],
                [2, 1, '2026-11-01', null, true, null],
                [3, 2, '2026-11-01', '2026-12-30', true, null],
                [4, 1, '2026-11-01', '2026-12-30', true, now()],
                [null, 2, '2026-11-01', '2026-12-30', true, null],
            ] as [$classe, $annee, $debut, $fin, $actif, $supprime]) {
                DB::table('esbtp_emploi_temps')->insert([
                    'classe_id' => $classe, 'annee_universitaire_id' => $annee,
                    'date_debut' => $debut, 'date_fin' => $fin, 'is_active' => $actif, 'deleted_at' => $supprime,
                ]);
            }

            foreach ([1, 2, 3, null] as $annee) {
                $attendu = $this->ancienCalcul($annee);
                DB::flushQueryLog();
                DB::enableQueryLog();
                try {
                    $obtenu = app(IndicateursEmploiTemps::class)->pour($annee);
                    $requetes = DB::getQueryLog();
                } finally {
                    DB::disableQueryLog();
                    DB::flushQueryLog();
                }

                $this->assertSame($attendu, $obtenu);
                $this->assertCount(2, $requetes);
                if ($annee === 1) {
                    $this->assertSame(['totalEmploiTemps' => 5, 'activeEmploiTemps' => 1, 'expiredEmploiTemps' => 1, 'classesWithoutTimetable' => 2], $obtenu);
                }
            }
        } finally {
            $this->travelBack();
        }
    }

    private function ancienCalcul(?int $annee): array
    {
        $query = ESBTPEmploiTemps::query()->when($annee !== null, fn ($q) => $q->where('annee_universitaire_id', $annee));
        return [
            'totalEmploiTemps' => (clone $query)->count(),
            'activeEmploiTemps' => (clone $query)->where('is_active', true)->whereDate('date_debut', '<=', today())->whereDate('date_fin', '>=', today())->count(),
            'expiredEmploiTemps' => (clone $query)->whereDate('date_fin', '<', today())->count(),
            'classesWithoutTimetable' => ESBTPClasse::where('is_active', true)->whereNotIn('id', (clone $query)->pluck('classe_id')->unique())->count(),
        ];
    }
}
