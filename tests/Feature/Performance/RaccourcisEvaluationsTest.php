<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEvaluation;
use App\Models\User;
use App\Services\EvaluationGradingShortcutService;
use App\Services\EvaluationPublishShortcutService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class RaccourcisEvaluationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite_raccourcis', 'database.connections.sqlite_raccourcis' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_evaluations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('annee_universitaire_id');
            $table->unsignedInteger('enseignant_id');
            $table->unsignedInteger('classe_id')->nullable();
            $table->unsignedInteger('matiere_id')->nullable();
            $table->string('titre')->default('Examen fictif');
            $table->dateTime('date_evaluation')->nullable();
            $table->string('status')->nullable();
            $table->boolean('is_published')->default(false);
            $table->boolean('notes_published')->default(false);
            $table->softDeletes();
        });
        Schema::create('esbtp_notes', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('evaluation_id');
            $table->timestamp('archived_at')->nullable();
            $table->softDeletes();
        });
    }

    public function test_publication_conserve_dates_statuts_et_annee_en_un_select(): void
    {
        $jour = Carbon::parse('2026-12-01 13:30');
        $annee = new ESBTPAnneeUniversitaire;
        $annee->id = 1;
        foreach ([
            [1, 1, null, 'draft', false, null],
            [2, 1, '2026-11-30 23:59:59', 'draft', false, null],
            [3, 1, '2026-12-01 00:00:00', 'scheduled', false, null],
            [4, 1, '2026-12-08 23:59:59', 'scheduled', false, null],
            [5, 1, '2026-12-09 00:00:00', 'draft', false, null],
            [6, 1, '2026-12-01', 'cancelled', false, null],
            [7, 1, '2026-12-01', 'draft', true, null],
            [8, 2, '2026-12-01', 'draft', false, null],
            [9, 1, '2026-12-01', 'draft', false, '2026-12-01'],
            [10, 1, '2026-12-01', null, false, null],
        ] as [$id, $an, $date, $status, $publie, $supprime]) {
            DB::table('esbtp_evaluations')->insert([
                'id' => $id, 'annee_universitaire_id' => $an, 'enseignant_id' => 1,
                'date_evaluation' => $date, 'status' => $status, 'is_published' => $publie, 'deleted_at' => $supprime,
            ]);
        }
        $ancien = ESBTPEvaluation::query()->where('annee_universitaire_id', 1)
            ->where('is_published', false)->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED);
        $attendu = [
            'show' => true, 'total' => (clone $ancien)->count(),
            'undated' => (clone $ancien)->whereNull('date_evaluation')->count(),
            'overdue' => (clone $ancien)->whereDate('date_evaluation', '<', $jour)->count(),
            'upcoming' => (clone $ancien)->whereDate('date_evaluation', '>=', $jour)->count(),
            'soon' => (clone $ancien)->whereBetween('date_evaluation', [$jour->copy()->startOfDay(), $jour->copy()->addDays(7)->endOfDay()])->count(),
        ];
        [$resultat, $requetes] = $this->mesurer(fn () => app(EvaluationPublishShortcutService::class)->getShortcutSummary($annee, $jour));
        $this->assertSame(['show' => true, 'total' => 5, 'undated' => 1, 'overdue' => 1, 'upcoming' => 3, 'soon' => 2], $attendu);
        $this->assertSame($attendu, $resultat);
        $this->assertCount(1, $requetes);
        $annee->id = 99;
        $this->assertSame(['show' => false], app(EvaluationPublishShortcutService::class)->getShortcutSummary($annee, $jour));
        [$sansAnnee, $requetes] = $this->mesurer(fn () => app(EvaluationPublishShortcutService::class)->getShortcutSummary(null, $jour));
        $this->assertSame(['show' => false], $sansAnnee);
        $this->assertCount(0, $requetes);
    }

    public function test_notation_conserve_le_perimetre_et_les_notes_actives(): void
    {
        $jour = Carbon::parse('2026-12-01');
        $annee = new ESBTPAnneeUniversitaire;
        $annee->id = 1;
        foreach ([
            [1, 1, 1, '2026-11-20', 'completed', false, null],
            [2, 1, 1, '2026-11-21', 'completed', false, null],
            [3, 1, 1, '2026-11-22', 'completed', false, null],
            [4, 1, 1, '2026-11-23', 'completed', false, null],
            [5, 1, 2, '2026-11-24', 'completed', false, null],
            [6, 1, 1, '2026-12-01', 'completed', false, null],
            [7, 1, 1, '2026-11-25', 'cancelled', false, null],
            [8, 1, 1, '2026-11-26', 'completed', true, null],
            [9, 2, 1, '2026-11-27', 'completed', false, null],
            [10, 1, 1, '2026-11-28', 'completed', false, '2026-12-01'],
        ] as [$id, $an, $prof, $date, $status, $publie, $supprime]) {
            DB::table('esbtp_evaluations')->insert([
                'id' => $id, 'annee_universitaire_id' => $an, 'enseignant_id' => $prof,
                'date_evaluation' => $date, 'status' => $status, 'is_published' => true,
                'notes_published' => $publie, 'deleted_at' => $supprime,
            ]);
        }
        foreach ([[2, null, null], [3, '2026-11-25', null], [4, null, '2026-11-25']] as [$id, $archive, $supprime]) {
            DB::table('esbtp_notes')->insert(['evaluation_id' => $id, 'archived_at' => $archive, 'deleted_at' => $supprime]);
        }
        foreach ([false, true] as $global) {
            $user = \Mockery::mock(User::class)->makePartial();
            $user->id = 1;
            $user->shouldReceive('can')->andReturnUsing(fn ($permission) => $permission === 'identity.teach' || ($global && $permission === 'admin.access'));
            $ancien = ESBTPEvaluation::query()->where('annee_universitaire_id', 1)
                ->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED)
                ->whereDate('date_evaluation', '<', $jour)->where('is_published', true)
                ->where('notes_published', false)->when(! $global, fn ($q) => $q->where('enseignant_id', 1));
            $attendu = [(clone $ancien)->count(), (clone $ancien)->whereDoesntHave('notes')->count(), (clone $ancien)->whereHas('notes')->count()];
            [$resultat, $requetes] = $this->mesurer(fn () => app(EvaluationGradingShortcutService::class)->getShortcutSummary($annee, $user, $jour));
            $this->assertSame($global ? [5, 4, 1] : [4, 3, 1], $attendu);
            $this->assertSame($attendu, [$resultat['total'], $resultat['missing_notes'], $resultat['notes_unpublished']]);
            $this->assertSame($global ? [1, 2, 3, 4, 5] : [1, 2, 3, 4], array_column($resultat['items'], 'id'));
            $this->assertSame(1, $resultat['items'][1]['notes_count']);
            $comptages = array_filter($requetes, fn ($q) => str_contains(strtolower($q['query']), 'count(*) as total'));
            $this->assertCount(1, $comptages);
            $this->assertCount(2, $requetes);

            [$compact, $lecturesCompactes] = $this->mesurer(fn () => app(EvaluationGradingShortcutService::class)->getShortcutSummary(
                $annee, $user, $jour, avecDetails: false
            ));
            $this->assertSame(array_replace($resultat, ['items' => []]), $compact);
            $this->assertCount(1, $lecturesCompactes);
        }
    }

    private function mesurer(callable $lecture): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            return [$lecture(), DB::getQueryLog()];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}
