<?php

namespace Tests\Unit\OfficialDocuments;

use App\Domain\OfficialDocuments\Services\LmdTranscriptSnapshotBuilder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TranscriptPublishedJuryTest extends TestCase
{
    public function test_annual_jury_does_not_replace_the_semester_or_invent_a_mention(): void
    {
        config(['database.default' => 'transcript', 'database.connections.transcript' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE esbtp_lmd_jurys (id INTEGER, semestre INTEGER, annee_universitaire_id INTEGER, status TEXT, publie_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_jury_decisions (jury_id INTEGER, etudiant_id INTEGER, bulletin_id INTEGER, decision TEXT, mention TEXT, deleted_at TEXT)');
        foreach (['archive', 'publie', 'clos', 'publie', 'publie', 'publie'] as $i => $status) {
            DB::table('esbtp_lmd_jurys')->insert([
                'id' => $i, 'semestre' => $i === 5 ? 1 : null, 'annee_universitaire_id' => $i === 3 ? 2 : 1,
                'status' => $status, 'publie_at' => '2026-12-2'.$i,
            ]);
            DB::table('esbtp_lmd_jury_decisions')->insert([
                'jury_id' => $i, 'etudiant_id' => $i === 4 ? 7 : 3, 'bulletin_id' => $i === 5 ? 11 : 12,
                'decision' => $i === 1 ? 'admission_rattrapage' : 'admis', 'mention' => $i === 1 ? null : 'bien',
            ]);
        }

        $builder = app(LmdTranscriptSnapshotBuilder::class);
        [$totals, $s1, $s2] = (function () {
            $rows = $this->publishedDecisions(3, 1, [11, 12]);
            $annual = $rows->firstWhere('semestre', '===', null);
            $semester = ['credits_earned' => 0, 'credits_expected' => 30, 'average' => 7];

            return [
                $this->totals([$semester, $semester], $annual),
                $this->semesterDecision((object) ['id' => 11, 'semestre' => 1], $rows),
                $this->semesterDecision((object) ['id' => 12, 'semestre' => 2, 'decision_deliberation' => 'admission_rattrapage'], $rows),
            ];
        })->call($builder);

        self::assertSame('Admis au rattrapage', $totals['decision']);
        self::assertNull($totals['mention']);
        self::assertSame('Admis', $s1);
        self::assertNull($s2);
    }
}
