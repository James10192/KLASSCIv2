<?php

namespace Tests\Feature\Notes;

use App\Http\Controllers\API\CLI\CLIMoyennesController;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPResultat;
use App\Models\ESBTPUniteEnseignement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\AvecResultatsLegacy;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

/**
 * POST /api/cli/resultats/moyennes : la saisie de moyennes a distance, pour
 * traiter une reclamation d'eleve sans l'ecran « Modifier les moyennes ».
 */
class SaisieDeMoyennesCliTest extends TestCase
{
    use AvecResultatsLegacy;
    use MonteUneClasseBts;
    use RefreshDatabase;

    private ESBTPEtudiant $eleve;

    private ESBTPMatiere $anglais;

    private ESBTPMatiere $physique;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLaClasse();
        $this->anglais = $this->matiereConfiguree();
        $this->physique = $this->matiereConfiguree();
        $this->eleve = $this->etudiantInscrit();
    }

    /** @test */
    public function la_route_existe_dans_le_groupe_cli(): void
    {
        $this->assertTrue(Route::has('api.cli.resultats.moyennes'));
    }

    /** @test */
    public function sans_dry_run_explicite_rien_n_est_ecrit(): void
    {
        $reponse = $this->appeler(['moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]]);

        $this->assertSame(200, $reponse->getStatusCode());
        $data = $reponse->getData(true)['data'];
        $this->assertTrue($data['dry_run']);
        $this->assertSame('creee', $data['lignes'][0]['action']);
        $this->assertSame(0, ESBTPResultat::count());
    }

    /** @test */
    public function l_ecriture_cree_modifie_retire_et_laisse_l_inchange(): void
    {
        $this->resultat($this->physique, 0);
        $fixe = $this->matiereConfiguree();
        $this->resultat($fixe, 12);
        $retiree = $this->matiereConfiguree();
        $this->resultat($retiree, 0);

        $data = $this->appeler(['dry_run' => false, 'moyennes' => [
            ['matiere_id' => $this->anglais->id, 'moyenne' => 15],
            ['matiere_id' => $this->physique->id, 'moyenne' => 10.16],
            ['matiere_id' => $fixe->id, 'moyenne' => 12],
            ['matiere_id' => $retiree->id, 'moyenne' => null],
        ]])->getData(true)['data'];

        $this->assertSame(['creee', 'modifiee', 'inchangee', 'retiree'], array_column($data['lignes'], 'action'));
        $this->assertSame(15.0, $this->moyenne($this->anglais));
        $this->assertSame(10.16, $this->moyenne($this->physique));
        $this->assertSame(12.0, $this->moyenne($fixe));
        $this->assertNull($this->moyenne($retiree));
        // Retrait doux : la ligne d'avant peut revenir, l'audit garde la trace.
        $this->assertSame(1, ESBTPResultat::onlyTrashed()->where('matiere_id', $retiree->id)->count());
        // Coefficient de la combinaison configuree, pas un 1 par defaut.
        $this->assertSame(2.0, (float) ESBTPResultat::where('matiere_id', $this->anglais->id)->value('coefficient'));
    }

    public function test_trace_metier_cli_atomique_et_distincte_des_audits_generiques(): void
    {
        $traces = fn () => DB::table('audits')->where('event', 'bts_saisie_manuelle')->orderBy('id')->get();
        $this->appeler(['moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 0]]]);
        $this->assertCount(0, $traces());
        $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 0]]]);
        $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 0]]]);
        $this->assertCount(1, $traces());
        $trace = $traces()->first();
        $avant = json_decode($trace->old_values, true, 512, JSON_THROW_ON_ERROR);
        $apres = json_decode($trace->new_values, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, (int) $trace->user_id);
        $this->assertSame(ESBTPResultat::class, $trace->auditable_type);
        $this->assertSame((int) ESBTPResultat::where('matiere_id', $this->anglais->id)->value('id'), (int) $trace->auditable_id);
        $this->assertNull($avant['moyenne']);
        $this->assertSame(0, $apres['moyenne']);
        $this->assertSame('cli', $apres['canal']);
        $this->assertSame('creee', $apres['action']);
        $this->assertSame((int) $this->eleve->id, $apres['etudiant_id']);
        $this->assertSame(hash('sha256', 'Réclamation de l’élève validée par la direction des études'), $apres['motif_sha256']);
        $this->assertArrayNotHasKey('motif', $apres);

        // Un rollback englobant annule ensemble la moyenne et sa trace.
        DB::beginTransaction();
        try {
            $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 13]]]);
            $this->assertCount(2, $traces());
            $this->assertSame(13.0, $this->moyenne($this->anglais));
        } finally {
            DB::rollBack();
        }
        $this->assertCount(1, $traces());
        $this->assertSame(0.0, $this->moyenne($this->anglais));

        $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => null]]]);
        $this->assertCount(2, $traces());
        $retrait = json_decode($traces()->last()->new_values, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('retiree', $retrait['action']);
        $this->assertNull($retrait['moyenne']);
        $this->assertNull($this->moyenne($this->anglais));
    }

    public function test_recalcul_de_meme_valeur_supplante_la_trace_manuelle_sans_certifier_la_provenance(): void
    {
        $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]])->getData(true);
        $resultat = ESBTPResultat::where('matiere_id', $this->anglais->id)->firstOrFail();
        $dossier = ['etudiant_id' => $this->eleve->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
            'lignes' => [(object) ['matiere_id' => $this->anglais->id, 'statut' => 'note', 'moyenne' => 15, 'coefficient' => 2]]];
        $lire = fn () => DB::transaction(fn () => app(\App\Services\Reinscription\BtsRetainedResultEvidence::class)->lire($dossier));
        $initial = $lire();
        self::assertTrue($initial['concordance']);
        self::assertSame(1, $initial['diagnostic_traces']['candidates_manuelles']);
        self::assertFalse($initial['provenance_verifiee']);

        $job = new \App\Jobs\RecomputeStudentResultatJob($this->eleve->id, $this->classe->id,
            $this->anglais->id, $this->annee->id, 'semestre1');
        $recalculer = fn () => $job->handle(app(\App\Services\NoteCalculationService::class));
        self::assertFalse($recalculer(), 'Sans notes, aucune nouvelle provenance.');
        self::assertSame(1, $lire()['diagnostic_traces']['candidates_manuelles']);

        $ancienMute = \App\Observers\ESBTPNoteObserver::$muted;
        \App\Observers\ESBTPNoteObserver::$muted = true;
        try {
            $this->noter($this->eleve, $this->evaluationDe($this->anglais), 15);
        } finally {
            \App\Observers\ESBTPNoteObserver::$muted = $ancienMute;
        }
        DB::beginTransaction();
        try {
            self::assertTrue($recalculer());
            self::assertSame(1, $lire()['diagnostic_traces']['derniers_recalculs']);
            self::assertSame(0, $lire()['diagnostic_traces']['candidates_manuelles']);
        } finally {
            DB::rollBack();
        }
        self::assertSame(1, $lire()['diagnostic_traces']['candidates_manuelles']);
        self::assertTrue($recalculer());
        self::assertSame(15.0, (float) $resultat->fresh()->moyenne);
        $audit = $lire();
        self::assertSame(1, $audit['diagnostic_traces']['derniers_recalculs']);
        self::assertSame(0, $audit['diagnostic_traces']['candidates_manuelles']);
        self::assertFalse($audit['diagnostic_traces']['couverture_writers_complete']);
        self::assertFalse($audit['provenance_verifiee']);
        $trace = DB::table('audits')->where('auditable_id', $resultat->id)
            ->where('auditable_type', ESBTPResultat::class)->where('event', 'bts_recalcul_resultat')->latest('id')->first();
        self::assertNotNull($trace);
        self::assertNull($trace->user_id);
        self::assertSame(15, json_decode($trace->old_values, true, 512, JSON_THROW_ON_ERROR)['moyenne']);
        self::assertSame(15, json_decode($trace->new_values, true, 512, JSON_THROW_ON_ERROR)['moyenne']);
    }

    /** @test */
    public function sans_motif_la_demande_est_refusee(): void
    {
        $this->expectException(ValidationException::class);
        $this->appeler(['motif' => 'court', 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]]);
    }

    /** @test */
    public function un_eleve_non_inscrit_dans_la_classe_est_refuse(): void
    {
        $autre = ESBTPEtudiant::factory()->create();

        $reponse = $this->appeler(['etudiant_id' => $autre->id, 'dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]]);

        $this->assertSame(422, $reponse->getStatusCode());
        $this->assertSame(0, ESBTPResultat::count());
    }

    /** @test */
    public function un_jeton_en_lecture_seule_ne_peut_pas_ecrire(): void
    {
        $reponse = $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]], ['cli:read']);

        $this->assertSame(403, $reponse->getStatusCode());
        $this->assertSame(0, ESBTPResultat::count());
    }

    /** @test */
    public function une_ecue_est_refusee_avant_toute_ecriture_meme_en_simulation(): void
    {
        $this->resultat($this->physique, 0);
        $ue = ESBTPUniteEnseignement::create(['name' => 'UE Ouvrages', 'code' => 'UE-TPGC641', 'credit' => 6, 'semestre' => 1, 'is_active' => true]);
        $ecue = ESBTPMatiere::factory()->create(['code' => 'TPGC641', 'unite_enseignement_id' => $ue->id]);

        $reponse = $this->appeler(['dry_run' => false, 'moyennes' => [
            ['matiere_id' => $this->physique->id, 'moyenne' => 14],
            ['matiere_id' => $ecue->id, 'moyenne' => 12],
        ]]);

        $this->assertSame(422, $reponse->getStatusCode());
        // Refus avant toute ecriture : la ligne valide n'a pas ete ecrite non plus.
        $this->assertSame(0.0, $this->moyenne($this->physique));
        $this->assertSame(422, $this->appeler(['moyennes' => [['matiere_id' => $ecue->id, 'moyenne' => 12]]])->getStatusCode());
    }

    /** @test */
    public function deux_moyennes_vivantes_sur_la_meme_matiere_bloquent_la_saisie(): void
    {
        $this->avecResultatsLegacy(function (): void {
            $base = ['etudiant_id' => $this->eleve->id, 'classe_id' => $this->classe->id,
                'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $this->anglais->id,
                'periode' => 'semestre1', 'coefficient' => 2];
            DB::table('esbtp_resultats')->insert($base + ['moyenne' => 4]);
            DB::table('esbtp_resultats')->insert($base + ['moyenne' => 6]);
            $reponse = $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]]);
            $this->assertSame(422, $reponse->getStatusCode());
            $this->assertStringContainsString('dédoublonner', json_encode($reponse->getData(true), JSON_UNESCAPED_UNICODE));
            $this->assertSame([4.0, 6.0], ESBTPResultat::where('matiere_id', $this->anglais->id)->orderBy('id')->pluck('moyenne')->map(fn ($m) => (float) $m)->all());
        });
    }

    public function test_alias_actif_refuse_en_simulation_et_ecriture_sans_creer_de_doublon(): void
    {
        $this->resultat($this->anglais, 0);
        DB::table('esbtp_resultats')->where('matiere_id', $this->anglais->id)->update(['periode' => '1']);
        $avant = DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();

        foreach ([true, false] as $dryRun) {
            $r = $this->appeler(['dry_run' => $dryRun, 'moyennes' => [
                ['matiere_id' => $this->physique->id, 'moyenne' => 14],
                ['matiere_id' => $this->anglais->id, 'moyenne' => 12],
            ]]);
            $this->assertSame(422, $r->getStatusCode());
            $this->assertStringContainsString('non canonique', json_encode($r->getData(true), JSON_UNESCAPED_UNICODE));
            $this->assertEquals($avant, DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        }
    }

    public function test_coefficient_manquant_refuse_en_simulation_et_en_ecriture_sans_mutation(): void
    {
        $this->resultat($this->anglais, 0);
        $sansCoefficient = ESBTPMatiere::factory()->create(['unite_enseignement_id' => null]);
        foreach ([true, false] as $dryRun) {
            $r = $this->appeler(['dry_run' => $dryRun, 'moyennes' => [
                ['matiere_id' => $this->anglais->id, 'moyenne' => 14],
                ['matiere_id' => $sansCoefficient->id, 'moyenne' => 12],
            ]]);
            $this->assertSame(422, $r->getStatusCode());
            $this->assertSame(0.0, $this->moyenne($this->anglais));
            $this->assertNull($this->moyenne($sansCoefficient));
        }
    }

    public function test_etat_perime_refuse_et_lecture_groupee_des_resultats(): void
    {
        $this->resultat($this->anglais, 0);
        $this->resultat($this->physique, 9);
        $service = app(\App\Domain\Notes\SaisieDeMoyennes::class);
        $lignes = [['matiere_id' => $this->anglais->id, 'moyenne' => 15],
            ['matiere_id' => $this->physique->id, 'moyenne' => 12]];
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $avant = $service->appliquer($this->eleve->id, $this->classe, $this->annee->id, 'semestre1', $lignes, true, 1);
            $lectures = collect(DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'select') && str_contains($q['query'], 'esbtp_resultats'));
            $this->assertCount(1, $lectures);
        } finally {
            DB::disableQueryLog();
        }
        ESBTPResultat::where('matiere_id', $this->anglais->id)->update(['moyenne' => 8]);
        try {
            $service->appliquer($this->eleve->id, $this->classe, $this->annee->id, 'semestre1', $lignes, false, 1, $avant['lignes']);
            $this->fail('État périmé accepté.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('changé', $exception->getMessage());
        }
        $this->assertSame(8.0, $this->moyenne($this->anglais));
        $this->assertSame(9.0, $this->moyenne($this->physique));
    }

    /** @test */
    public function le_second_semestre_s_ecrit_sur_sa_propre_periode(): void
    {
        $this->resultat($this->anglais, 9);

        $this->appeler(['dry_run' => false, 'periode' => 'semestre2', 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 13]]]);

        $this->assertSame(9.0, (float) ESBTPResultat::where('matiere_id', $this->anglais->id)->where('periode', 'semestre1')->value('moyenne'));
        $this->assertSame(13.0, (float) ESBTPResultat::where('matiere_id', $this->anglais->id)->where('periode', 'semestre2')->value('moyenne'));
    }

    /** @test */
    public function une_classe_lmd_est_refusee(): void
    {
        $this->classe->update(['systeme_academique' => 'LMD']);

        $reponse = $this->appeler(['moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]]);

        $this->assertSame(422, $reponse->getStatusCode());
    }

    /** @test */
    public function une_moyenne_retiree_peut_etre_saisie_de_nouveau(): void
    {
        $this->resultat($this->anglais, 0);
        $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => null]]]);

        $data = $this->appeler(['dry_run' => false, 'moyennes' => [['matiere_id' => $this->anglais->id, 'moyenne' => 15]]])->getData(true)['data'];

        $this->assertSame('creee', $data['lignes'][0]['action']);
        $this->assertSame(15.0, $this->moyenne($this->anglais));
        $this->assertSame(1, ESBTPResultat::onlyTrashed()->where('matiere_id', $this->anglais->id)->count());
    }

    /**
     * @param  array<string,mixed>  $surcharge
     * @param  array<int,string>  $droits
     */
    private function appeler(array $surcharge, array $droits = ['cli:admin']): JsonResponse
    {
        $charge = $surcharge + [
            'etudiant_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->annee->id,
            'motif' => 'Réclamation de l’élève validée par la direction des études',
        ];
        $requete = Request::create('/', 'POST', $charge);
        $requete->setUserResolver(fn () => new class($droits) extends User
        {
            /** @var array<int,string> */
            private array $droits;

            /** @param array<int,string> $droits */
            public function __construct(array $droits = [])
            {
                parent::__construct();
                $this->droits = $droits;
                $this->setRawAttributes(['id' => 1]);
            }

            public function tokenCan(string $ability): bool
            {
                return in_array($ability, $this->droits, true);
            }
        });

        return app(CLIMoyennesController::class)->enregistrer($requete, app(\App\Domain\Notes\SaisieDeMoyennes::class));
    }

    private function resultat(ESBTPMatiere $matiere, float $moyenne): void
    {
        ESBTPResultat::create([
            'etudiant_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->annee->id,
            'moyenne' => $moyenne,
            'coefficient' => 2,
        ]);
    }

    private function moyenne(ESBTPMatiere $matiere): ?float
    {
        $v = ESBTPResultat::where('etudiant_id', $this->eleve->id)->where('matiere_id', $matiere->id)->value('moyenne');

        return $v === null ? null : (float) $v;
    }
}
