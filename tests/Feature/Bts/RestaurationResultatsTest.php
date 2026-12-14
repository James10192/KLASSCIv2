<?php

namespace Tests\Feature\Bts;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPInscription;
use App\Services\ClassStudentService;
use App\Services\ESBTPInscriptionService;
use App\Services\InscriptionWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class RestaurationResultatsTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    private function dossier(): array
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true]);
        $eleve = $this->etudiantInscrit();
        $destination = ESBTPClasse::factory()->create([
            'filiere_id' => $this->filiere->id, 'niveau_etude_id' => $this->niveau->id,
            'annee_universitaire_id' => $this->annee->id,
        ]);
        $inscription = ESBTPInscription::where('etudiant_id', $eleve->id)->firstOrFail();
        $base = ['etudiant_id' => $eleve->id, 'classe_id' => $destination->id,
            'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $this->matiereConfiguree()->id,
            'periode' => 'semestre1', 'coefficient' => 2, 'moyenne' => 0, 'archived_at' => now()];

        return [$eleve, $destination, $inscription, $base];
    }

    public function test_retour_restaure_zero_sans_toucher_autre_annee_ni_soft_delete(): void
    {
        [$eleve, $destination, $inscription, $base] = $this->dossier();
        $id = DB::table('esbtp_resultats')->insertGetId($base);
        $autre = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        $historique = DB::table('esbtp_resultats')->insertGetId(array_replace($base, ['annee_universitaire_id' => $autre->id]));
        $supprime = DB::table('esbtp_resultats')->insertGetId($base + ['deleted_at' => now()]);
        $r = app(ClassStudentService::class)->addStudents($destination, [$eleve->id]);
        self::assertSame(1, $r['added']);
        self::assertEquals($destination->id, $inscription->fresh()->classe_id);
        $ligne = DB::table('esbtp_resultats')->find($id);
        self::assertNull($ligne->archived_at);
        self::assertEquals(0, $ligne->moyenne);
        self::assertEquals(2, $ligne->coefficient);
        self::assertNotNull(DB::table('esbtp_resultats')->find($historique)->archived_at);
        self::assertNotNull(DB::table('esbtp_resultats')->find($supprime)->archived_at);
        $traces = DB::table('audits')->where('event', 'bts_mutation_resultat')->get();
        self::assertCount(1, $traces);
        self::assertSame($id, (int) $traces->first()->auditable_id);
        $apres = json_decode($traces->first()->new_values, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('restauration_classe', $apres['canal']);
        self::assertSame('restauree', $apres['action']);
        self::assertSame(0, $apres['moyenne']);
        self::assertSame(2, $apres['coefficient']);
    }

    public function test_alias_et_archives_ambigues_bloquent_le_retour_sans_mutation(): void
    {
        [$eleve, $destination, $inscription, $base] = $this->dossier();
        DB::table('esbtp_resultats')->insert($base);
        DB::table('esbtp_resultats')->insert(array_replace($base, ['periode' => '1', 'moyenne' => 13, 'archived_at' => null]));
        $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
        $r = app(ClassStudentService::class)->addStudents($destination, [$eleve->id]);
        self::assertSame(0, $r['added']);
        self::assertStringContainsString('conflit', $r['errors'][0]);
        self::assertEquals($this->classe->id, $inscription->fresh()->classe_id);
        self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());

        DB::table('esbtp_resultats')->where('periode', '1')->update(['archived_at' => now(), 'periode' => 'semestre1']);
        $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
        $r = app(ClassStudentService::class)->addStudents($destination, [$eleve->id]);
        self::assertSame(0, $r['added']);
        self::assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        self::assertSame(0, DB::table('audits')->where('event', 'bts_mutation_resultat')->count());
    }

    public function test_archivage_et_restauration_traces_sans_modifier_la_moyenne(): void
    {
        [$eleve, $destination, $inscription, $base] = $this->dossier();
        $source = array_replace($base, ['classe_id' => $this->classe->id, 'archived_at' => null]);
        $id = DB::table('esbtp_resultats')->insertGetId($source);
        $autreAnnee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        $autre = DB::table('esbtp_resultats')->insertGetId(array_replace($source, ['annee_universitaire_id' => $autreAnnee->id]));
        $supprime = DB::table('esbtp_resultats')->insertGetId($source + ['deleted_at' => now()]);
        $traces = fn () => DB::table('audits')->where('event', 'bts_mutation_resultat')->orderBy('id')->get();
        $service = app(\App\Domain\Notes\RestaurationResultats::class);
        DB::beginTransaction();
        try {
            \App\Models\ESBTPEtudiant::whereKey($eleve->id)->lockForUpdate()->firstOrFail();
            self::assertSame(1, $service->archiver($eleve->id, $this->classe->id, $this->annee->id, now()));
            self::assertSame(0, $service->archiver($eleve->id, $this->classe->id, $this->annee->id, now()));
            self::assertCount(1, $traces());
            self::assertNotNull(DB::table('esbtp_resultats')->find($id)->archived_at);
        } finally {
            DB::rollBack();
        }
        self::assertCount(0, $traces());
        self::assertNull(DB::table('esbtp_resultats')->find($id)->archived_at);

        $workflow = \Mockery::mock(InscriptionWorkflowService::class);
        $workflow->shouldReceive('checkClassAvailability')->once()->andReturn(['available' => true]);
        $r = app(ESBTPInscriptionService::class)->changerClasse($inscription, $destination->id, null, $workflow);
        self::assertTrue($r['success']);
        self::assertNotNull(DB::table('esbtp_resultats')->find($id)->archived_at);
        self::assertNull(DB::table('esbtp_resultats')->find($autre)->archived_at);
        self::assertNull(DB::table('esbtp_resultats')->find($supprime)->archived_at);
        self::assertCount(1, $traces());
        $trace = $traces()->first();
        self::assertSame($id, (int) $trace->auditable_id);
        $avant = json_decode($trace->old_values, true, 512, JSON_THROW_ON_ERROR);
        $apres = json_decode($trace->new_values, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('archivee', $apres['action']);
        self::assertSame('archivage_classe', $apres['canal']);
        self::assertSame(0, $avant['moyenne']);
        self::assertSame(0, $apres['moyenne']);
        self::assertSame(2, $apres['coefficient']);

        $retour = app(ClassStudentService::class)->addStudents($this->classe, [$eleve->id]);
        self::assertSame(1, $retour['added']);
        self::assertCount(2, $traces());
        self::assertSame('restauree', json_decode($traces()->last()->new_values, true, 512, JSON_THROW_ON_ERROR)['action']);
        self::assertNull(DB::table('esbtp_resultats')->find($id)->archived_at);
        self::assertEquals(0, DB::table('esbtp_resultats')->find($id)->moyenne);
    }

    public function test_changement_rapide_refuse_avant_archivage_de_la_classe_quittee(): void
    {
        [$eleve, $destination, $inscription, $base] = $this->dossier();
        DB::table('esbtp_resultats')->insert($base);
        DB::table('esbtp_resultats')->insert(array_replace($base, ['moyenne' => 14, 'archived_at' => null]));
        $source = DB::table('esbtp_resultats')->insertGetId(array_replace($base, ['classe_id' => $this->classe->id, 'archived_at' => null]));
        $workflow = \Mockery::mock(InscriptionWorkflowService::class);
        $workflow->shouldReceive('checkClassAvailability')->once()->andReturn(['available' => true]);
        try {
            app(ESBTPInscriptionService::class)->changerClasse($inscription, $destination->id, null, $workflow);
            self::fail('Conflit accepté.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('conflit', $exception->getMessage());
        }
        self::assertNull(DB::table('esbtp_resultats')->find($source)->archived_at);
        self::assertEquals($this->classe->id, $inscription->fresh()->classe_id);
    }
}
