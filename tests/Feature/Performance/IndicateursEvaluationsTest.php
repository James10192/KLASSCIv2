<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPEvaluation;
use App\Services\Dashboard\IndicateursEvaluations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class IndicateursEvaluationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite_eval_dashboard', 'database.connections.sqlite_eval_dashboard' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_classes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('annee_universitaire_id');
            $table->softDeletes();
        });
        Schema::create('esbtp_evaluations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('classe_id');
            $table->dateTime('date_evaluation')->nullable();
            $table->softDeletes();
        });
        Schema::create('esbtp_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('evaluation_id');
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
        });
    }

    public function test_compteurs_paritaires_en_un_select_avec_notes_archivees_et_supprimees(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->startOfDay());
        try {
            foreach ([[1, 1, null], [2, 2, null], [3, 1, now()]] as [$id, $annee, $supprime]) {
                DB::table('esbtp_classes')->insert(['id' => $id, 'annee_universitaire_id' => $annee, 'deleted_at' => $supprime]);
            }
            foreach ([
                [1, 1, '2026-11-30 23:59:59', null],
                [2, 1, '2026-11-30', null],
                [3, 1, '2026-11-30', null],
                [4, 1, '2026-11-30', null],
                [5, 1, '2026-12-01 00:00:00', null],
                [6, 1, '2026-12-02', null],
                [7, 1, null, null],
                [8, 2, '2026-11-30', null],
                [9, 3, '2026-11-30', null],
                [10, 1, '2026-11-30', now()],
            ] as [$id, $classe, $date, $supprime]) {
                DB::table('esbtp_evaluations')->insert(['id' => $id, 'classe_id' => $classe, 'date_evaluation' => $date, 'deleted_at' => $supprime]);
            }
            foreach ([[2, null, null], [3, now(), null], [4, null, now()]] as [$evaluation, $archive, $supprime]) {
                DB::table('esbtp_notes')->insert(['evaluation_id' => $evaluation, 'archived_at' => $archive, 'deleted_at' => $supprime]);
            }

            $service = app(IndicateursEvaluations::class);
            foreach ([1, 2, 99, null] as $annee) {
                $ancien = ESBTPEvaluation::query()->when($annee !== null, fn ($q) => $q->whereHas('classe', fn ($c) => $c->where('annee_universitaire_id', $annee)));
                $attendu = [
                    'totalExamens' => (clone $ancien)->count(),
                    'evaluationsSansNotesCount' => (clone $ancien)->whereDate('date_evaluation', '<', today())->whereDoesntHave('notes')->count(),
                ];
                $portee = $service->portee($annee);
                DB::flushQueryLog();
                DB::enableQueryLog();
                try {
                    $obtenu = $service->compteurs($portee);
                    $requetes = DB::getQueryLog();
                } finally {
                    DB::disableQueryLog();
                    DB::flushQueryLog();
                }

                $this->assertSame($attendu, $obtenu);
                $this->assertCount(1, $requetes);
                $this->assertSame($attendu['totalExamens'], $portee->count());
                if ($annee === 1) {
                    $this->assertSame(['totalExamens' => 7, 'evaluationsSansNotesCount' => 3], $obtenu);
                }
            }
        } finally {
            $this->travelBack();
        }
    }
}
