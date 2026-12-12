<?php

namespace Tests\Feature\Bts;

use App\Models\ESBTPBulletin;
use App\Models\ESBTPResultat;
use App\Services\BulletinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\Feature\Bts\Concerns\SeedsConfiguredBulletin;
use Tests\TestCase;

/**
 * Une moyenne supprimee ne condamne pas l'etudiant.
 *
 * La cle unique d'esbtp_resultats ignorait `deleted_at` : la ligne supprimee
 * occupait toujours la cle, et quand une note revenait sur la matiere, la
 * generation tentait un INSERT sur le meme quintuple -- `Duplicate entry`,
 * 500 definitif, sans issue depuis l'interface. Ce test rejoue exactement ce
 * scenario : suppression, retour de la note, generation.
 */
class PersistResultatsCleUniqueTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase, SeedsConfiguredBulletin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLaClasse();
    }

    public function test_la_generation_survit_au_retour_d_une_note_apres_suppression(): void
    {
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        $etudiant = $this->etudiantInscrit();
        \App\Models\ESBTPNote::withoutEvents(fn () => $this->noter($etudiant, $evaluation, 13));

        $this->seedConfiguredBulletin(
            (int) $etudiant->id,
            (int) $this->classe->id,
            (int) $this->annee->id,
            'semestre1',
            [(int) $matiere->id],
        );

        $service = app(BulletinService::class);

        // 1. Premiere generation : la ligne esbtp_resultats existe.
        $service->genererDonneesBulletin((int) $etudiant->id, (int) $this->classe->id, (int) $this->annee->id, 'semestre1');
        $ligne = ESBTPResultat::where('etudiant_id', $etudiant->id)->where('matiere_id', $matiere->id)->firstOrFail();

        $traces = fn () => \Illuminate\Support\Facades\DB::table('audits')
            ->where('auditable_type', ESBTPResultat::class)->where('auditable_id', $ligne->id)
            ->where('event', 'bts_mutation_resultat')->orderBy('id')->get();
        self::assertCount(1, $traces());
        self::assertSame('creee', json_decode($traces()->first()->new_values, true, 512, JSON_THROW_ON_ERROR)['action']);
        $service->genererDonneesBulletinPreview($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1');
        $service->genererDonneesBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1');
        self::assertCount(1, $traces(), 'Prévisualisation et reprise inchangée sans trace de mutation.');

        // 2. Suppression (le geste du panneau d'avertissement).
        $ligne->delete();

        // 3. La note est toujours la : la generation suivante doit REVIVRE la
        //    ligne, pas percuter la cle unique.
        $service->genererDonneesBulletin((int) $etudiant->id, (int) $this->classe->id, (int) $this->annee->id, 'semestre1');

        $this->assertDatabaseHas('esbtp_resultats', [
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1',
            'deleted_at' => null,
        ]);
        self::assertCount(2, $traces());
        $restauration = json_decode($traces()->last()->new_values, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('restauree', $restauration['action']);
        self::assertSame('generation_bulletin', $restauration['canal']);
        self::assertSame(13, $restauration['moyenne']);
        $dossier = ['etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
            'lignes' => [(object) ['matiere_id' => $matiere->id, 'statut' => 'note',
                'moyenne' => 13, 'coefficient' => (float) $ligne->coefficient]]];
        $audit = \Illuminate\Support\Facades\DB::transaction(fn () => app(\App\Services\Reinscription\BtsRetainedResultEvidence::class)->lire($dossier));
        self::assertTrue($audit['concordance']);
        self::assertSame(1, $audit['diagnostic_traces']['dernieres_mutations']);
        self::assertSame(0, $audit['diagnostic_traces']['candidates_manuelles']);
        self::assertSame(1, $audit['diagnostic_traces']['non_concluantes']);
        self::assertFalse($audit['provenance_verifiee']);
        $this->assertSame(1, ESBTPResultat::withTrashed()
            ->where('etudiant_id', $etudiant->id)
            ->where('matiere_id', $matiere->id)
            ->count(), 'Une seule ligne, revivee : jamais deux quintuples identiques vivants.');
    }

    public function test_la_generation_officielle_refuse_un_alias_actif_sans_mutation(): void
    {
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        $etudiant = $this->etudiantInscrit();
        \App\Models\ESBTPNote::withoutEvents(fn () => $this->noter($etudiant, $evaluation, 13));
        $this->seedConfiguredBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1', [$matiere->id]);
        $cle = ['etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id];
        \Illuminate\Support\Facades\DB::table('esbtp_resultats')->insert($cle + ['periode' => '1', 'moyenne' => 0, 'coefficient' => 2]);
        $avant = \Illuminate\Support\Facades\DB::table('esbtp_resultats')->where($cle)->get()->toArray();
        try {
            app(BulletinService::class)->genererDonneesBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1');
            self::fail('Une moyenne non canonique ne doit pas être remplacée.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertStringContainsString('non canonique', $exception->getMessage());
        }
        self::assertEquals($avant, \Illuminate\Support\Facades\DB::table('esbtp_resultats')->where($cle)->get()->toArray());
    }

    public function test_la_generation_prefere_la_ligne_active_et_ne_recrit_pas_les_archives(): void
    {
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        $etudiant = $this->etudiantInscrit();
        $this->noter($etudiant, $evaluation, 13);
        $this->seedConfiguredBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1', [$matiere->id]);
        $cle = [
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id, 'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
        ];
        $service = app(BulletinService::class);
        $service->genererDonneesBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1');
        $active = ESBTPResultat::where($cle)->firstOrFail();
        $archiveId = \Illuminate\Support\Facades\DB::table('esbtp_resultats')->insertGetId($cle + [
            'moyenne' => 3, 'coefficient' => 2, 'archived_at' => now(),
        ]);
        $service->genererDonneesBulletin($etudiant->id, $this->classe->id, $this->annee->id, 'semestre1');
        self::assertSame($active->id, ESBTPResultat::where($cle)->firstOrFail()->id);
        self::assertEquals(3, (float) ESBTPResultat::withoutGlobalScope('not_archived')->findOrFail($archiveId)->moyenne);
    }

}
