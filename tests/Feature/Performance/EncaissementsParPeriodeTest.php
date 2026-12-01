<?php

namespace Tests\Feature\Performance;

use App\Domain\Comptabilite\TableauDeBord\EncaissementsParPeriode;
use App\Models\ESBTPPaiement;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class EncaissementsParPeriodeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite_encaissements_periodes', 'database.connections.sqlite_encaissements_periodes' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_paiements', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('inscription_id');
            $table->dateTime('date_paiement')->nullable();
            $table->string('status');
            $table->string('nature')->nullable();
            $table->string('avoir_kind')->nullable();
            $table->decimal('montant', 12, 2);
            $table->softDeletes();
        });
    }

    public function test_les_periodes_et_avoirs_conservent_la_parite_en_un_select(): void
    {
        foreach ([
            [1, '2026-03-31 23:59:59', 'validé', 'encaissement', null, 10000, null],
            [1, '2026-03-31 00:00:00', 'validé', 'avoir', 'refund', 1500, null],
            [1, '2026-03-31', 'validé', 'avoir', 'credit', 2000, null],
            [1, '2026-03-30', 'validé', null, null, 3500, null],
            [1, '2026-03-01', 'validé', 'encaissement', null, 5000, null],
            [1, '2026-02-28 23:59:59', 'validé', 'encaissement', null, 6000, null],
            [1, '2026-02-01', 'validé', 'avoir', 'refund', 700, null],
            [1, '2026-01-31', 'validé', 'encaissement', null, 8000, null],
            [1, '2026-03-31', 'en_attente', 'encaissement', null, 9000, null],
            [1, '2026-03-31', 'validé', 'encaissement', null, 9000, '2026-03-31'],
            [2, '2026-03-31', 'validé', 'encaissement', null, 9000, null],
            [1, '2026-04-01', 'validé', 'encaissement', null, 4000, null],
            [1, null, 'validé', 'encaissement', null, 9000, null],
        ] as [$inscription, $date, $statut, $nature, $avoir, $montant, $supprime]) {
            DB::table('esbtp_paiements')->insert([
                'inscription_id' => $inscription, 'date_paiement' => $date, 'status' => $statut,
                'nature' => $nature, 'avoir_kind' => $avoir, 'montant' => $montant, 'deleted_at' => $supprime,
            ]);
        }

        try {
            foreach (['2026-03-31', '2026-04-01'] as $date) {
                Carbon::setTestNow(Carbon::parse($date));
                foreach ([1, 2, 3] as $id) {
                    $portee = ESBTPPaiement::query()->where('inscription_id', $id);
                    $attendu = $this->ancienCalcul($portee);
                    DB::flushQueryLog();
                    DB::enableQueryLog();
                    try {
                        $obtenu = app(EncaissementsParPeriode::class)->pour($portee);
                        $requetes = DB::getQueryLog();
                    } finally {
                        DB::disableQueryLog();
                        DB::flushQueryLog();
                    }

                    $this->assertSame($attendu, $obtenu);
                    $this->assertCount(1, $requetes);
                    if ($date === '2026-03-31' && $id === 1) {
                        $this->assertSame([
                            'countValidatedToday' => 3, 'totalValidatedToday' => 8500.0,
                            'totalPaidYesterday' => 3500.0, 'totalPaidMonth' => 17000.0,
                            'totalPaidPrevMonthToDate' => 5300.0,
                        ], $obtenu);
                    }
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    private function ancienCalcul($portee): array
    {
        $jour = Carbon::today();
        $hier = Carbon::yesterday();
        $precedent = $jour->copy()->subMonthNoOverflow();
        $net = fn (Carbon $debut, Carbon $fin) => (clone $portee)->where('status', 'validé')
            ->whereDate('date_paiement', '>=', $debut->toDateString())
            ->whereDate('date_paiement', '<=', $fin->toDateString())
            ->selectRaw('COUNT(*) AS cnt, COALESCE(SUM('.ESBTPPaiement::sqlCashCase().'), 0) AS total')->first();
        $aujourdhui = $net($jour, $jour);

        return [
            'countValidatedToday' => (int) $aujourdhui->cnt,
            'totalValidatedToday' => round((float) $aujourdhui->total, 2),
            'totalPaidYesterday' => round((float) $net($hier, $hier)->total, 2),
            'totalPaidMonth' => round((float) $net($jour->copy()->startOfMonth(), $jour)->total, 2),
            'totalPaidPrevMonthToDate' => round((float) $net($precedent->copy()->startOfMonth(), $precedent)->total, 2),
        ];
    }
}
