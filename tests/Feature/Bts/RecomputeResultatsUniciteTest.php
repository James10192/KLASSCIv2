<?php

namespace Tests\Feature\Bts;

use App\Jobs\RecomputeStudentResultatJob;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use App\Services\NoteCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Bts\Concerns\AvecResultatsLegacy;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class RecomputeResultatsUniciteTest extends TestCase
{
    use AvecResultatsLegacy, MonteUneClasseBts, RefreshDatabase;

    public function test_le_recalcul_reutilise_la_ligne_et_preserve_le_zero_et_le_coefficient(): void
    {
        $this->monterLaClasse();
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        ESBTPNote::withoutEvents(fn () => $this->noter($etudiant, $evaluation, 0));
        $cle = [
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
        ];
        $ligne = ESBTPResultat::create($cle + ['moyenne' => 12, 'coefficient' => 3]);
        $job = new RecomputeStudentResultatJob($etudiant->id, $this->classe->id, $matiere->id, $this->annee->id, 'semestre1', 'manual');

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertTrue($job->handle(app(NoteCalculationService::class)));
            $lectures = collect(DB::getQueryLog())->filter(fn ($q) =>
                preg_match('/^select\\b/i', $q['query']) && preg_match('/\\bfrom\\s+[`"]?esbtp_resultats[`"]?\\b/i', $q['query']));
            self::assertCount(1, $lectures);
            self::assertStringContainsString('periode_metier_active', $lectures->first()['query']);
            self::assertStringNotContainsString('CASE', strtoupper($lectures->first()['query']));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        self::assertSame(1, ESBTPResultat::where($cle)->count());
        self::assertEquals(0, (float) $ligne->refresh()->moyenne);
        self::assertEquals(3, (float) $ligne->coefficient);
        $this->assertDatabaseHas('esbtp_resultats_recompute_log', $cle + ['moyenne_avant' => 12, 'moyenne_apres' => 0]);
    }

    public function test_le_recalcul_refuse_un_alias_actif_sans_creer_de_ligne(): void
    {
        $this->monterLaClasse();
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        ESBTPNote::withoutEvents(fn () => $this->noter($etudiant, $evaluation, 15));
        $cle = ['etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id];
        DB::table('esbtp_resultats')->insert($cle + ['periode' => '1', 'moyenne' => 0, 'coefficient' => 2]);
        $avant = DB::table('esbtp_resultats')->where($cle)->get()->toArray();

        self::assertFalse((new RecomputeStudentResultatJob($etudiant->id, $this->classe->id, $matiere->id, $this->annee->id, 'semestre1', 'manual'))
            ->handle(app(NoteCalculationService::class)));
        $couple = $cle + ['periode' => 'semestre1'];
        $diagnostic = \App\Domain\Notes\PerimetreDeRecalcul::diagnostic($couple);
        self::assertSame('echec', $diagnostic['statut']);
        self::assertNull($diagnostic['avant']);
        $bilan = (new \App\Domain\Notes\PerimetreDeRecalcul())->recalculer(collect([$couple]), 'manual');
        self::assertSame(0, $bilan['recalcules']);
        self::assertSame(1, $bilan['echecs']);

        self::assertEquals($avant, DB::table('esbtp_resultats')->where($cle)->get()->toArray());
        self::assertSame(0, DB::table('esbtp_resultats_recompute_log')->where($cle)->count());
    }

    public function test_le_recalcul_refuse_de_choisir_parmi_les_doublons_actifs(): void
    {
        $this->monterLaClasse();
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        ESBTPNote::withoutEvents(fn () => $this->noter($etudiant, $evaluation, 15));
        $cle = [
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
        ];
        $this->avecResultatsLegacy(function () use ($cle, $etudiant, $matiere): void {
            DB::table('esbtp_resultats')->insert($cle + ['moyenne' => 0, 'coefficient' => 2]);
            DB::table('esbtp_resultats')->insert($cle + ['moyenne' => 13, 'coefficient' => 3]);
            $avant = DB::table('esbtp_resultats')->where($cle)->orderBy('id')->get()->toArray();
            $alertes = [];
            Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$alertes): void {
                if ($event->level === 'warning' && str_contains($event->message, 'doublons actifs')) {
                    $alertes[] = $event->context;
                }
            });

            (new RecomputeStudentResultatJob($etudiant->id, $this->classe->id, $matiere->id, $this->annee->id, 'semestre1', 'manual'))
                ->handle(app(NoteCalculationService::class));

            self::assertEquals($avant, DB::table('esbtp_resultats')->where($cle)->orderBy('id')->get()->toArray());
            self::assertSame(0, DB::table('esbtp_resultats_recompute_log')->where($cle)->count());
            self::assertCount(1, $alertes);
            self::assertSame($etudiant->id, $alertes[0]['etudiant_id']);
        });
    }
}
