<?php

namespace Tests\Feature\API\CLI;

use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPNote;
use App\Models\ESBTPPlanificationAcademique;
use App\Models\User;
use App\Services\LMD\LMDImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La regularisation lit la maquette comme la classe la voit.
 *
 * Sur ESBTP Abidjan, toutes les ECUE sont rattachees a leur UE par la cle
 * etrangere, sans ligne dans esbtp_ue_matiere. L'endpoint ne regardait que ce
 * pivot : il refusait chaque note avec « ne figure pas dans la maquette ».
 */
class RegularisationNotesLmdTest extends TestCase
{
    use RefreshDatabase;

    private ESBTPAnneeUniversitaire $annee;

    private ESBTPClasse $classe;

    private ESBTPEtudiant $eleve;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckInstalled::class,
            EnsureInstalled::class,
            PaywallMiddleware::class,
        ]);

        $this->annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        app(LMDImportService::class)->import($this->maquette('TIR', 'ANUM', 2));
        app(LMDImportService::class)->import($this->maquette('BU', 'BUNUM', 2));

        $tir = ESBTPLMDParcours::where('code', 'TIR')->firstOrFail();
        $this->classe = ESBTPClasse::factory()->create([
            // Le systeme se deduit du niveau : celui que l'import a cree.
            'niveau_etude_id' => ESBTPNiveauEtude::where('year', 1)->where('type', 'Licence')->value('id'),
            'parcours_id' => $tir->id,
            'filiere_id' => $tir->filiere_id,
        ]);
        $this->eleve = ESBTPEtudiant::factory()->create();
        ESBTPInscription::factory()->create([
            'etudiant_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'status' => 'active',
            'workflow_step' => 'etudiant_cree',
        ]);

        $this->assertSame('LMD', $this->classe->fresh()->systeme_academique);

        Sanctum::actingAs(User::factory()->create(), ['cli:admin']);
    }

    private function maquette(string $code, string $codeEcue, int $semestre): array
    {
        return [
            'domaine' => ['name' => 'Sciences et Technologies', 'code' => 'ST'],
            'mention' => ['name' => 'Genie Civil', 'code' => 'GC'],
            'parcours' => ['name' => 'Parcours '.$code, 'code' => $code, 'credits_licence' => 180],
            'filiere' => ['name' => 'Filiere '.$code, 'code' => 'F'.$code],
            'niveaux' => [['name' => 'Licence 1', 'year' => 1]],
            'ues' => [[
                'code' => 'UE-'.$code,
                'name' => 'Mathematiques '.$code,
                'credit' => 4,
                'niveau_year' => 1,
                'semestre' => $semestre,
                'ecues' => [['code' => $codeEcue, 'name' => 'Analyse numerique '.$code, 'credit_ecue' => 1]],
            ]],
        ];
    }

    private function poster(string $codeEcue, bool $dryRun = true, array $plus = [])
    {
        return $this->postJson('/api/cli/lmd/evaluations/regulariser-notes', $plus + [
            'etudiant_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre2',
            'date_regularisation' => '2026-06-30',
            'motif' => 'Releve officiel du semestre 2 transmis par l etablissement',
            'dry_run' => $dryRun,
            'notes' => [['matiere_id' => DB::table('esbtp_matieres')->where('code', $codeEcue)->value('id'), 'note' => 14]],
        ]);
    }

    public function test_une_ecue_rattachee_par_la_seule_cle_etrangere_est_acceptee(): void
    {
        DB::table('esbtp_ue_matiere')->delete();

        $this->poster('ANUM')->assertOk()->assertJsonPath('data.dry_run', true);

        $this->poster('ANUM', false)->assertOk();
        $this->assertSame(14.0, (float) ESBTPNote::where('etudiant_id', $this->eleve->id)->value('note'));
        // Le libellé de l'année est lu par la réinscription : il ne doit pas rester vide.
        $this->assertSame($this->annee->name, ESBTPNote::where('etudiant_id', $this->eleve->id)->value('annee_universitaire'));
    }

    public function test_une_ecue_d_un_autre_parcours_reste_refusee(): void
    {
        DB::table('esbtp_ue_matiere')->delete();

        $this->poster('BUNUM')->assertStatus(422)->assertJsonPath('message', 'La matière Analyse numerique BU ne figure pas dans la maquette S2 de cette classe.');
    }

    public function test_un_autre_semestre_reste_refuse(): void
    {
        $this->postJson('/api/cli/lmd/evaluations/regulariser-notes', [
            'etudiant_id' => $this->eleve->id,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
            'date_regularisation' => '2026-06-30',
            'motif' => 'Releve officiel du semestre 2 transmis par l etablissement',
            'notes' => [['matiere_id' => DB::table('esbtp_matieres')->where('code', 'ANUM')->value('id'), 'note' => 14]],
        ])->assertStatus(422)->assertJsonPath('message', 'La matière Analyse numerique TIR ne figure pas dans la maquette S1 de cette classe.');
    }

    public function test_une_ecue_reservee_a_un_autre_parcours_est_refusee(): void
    {
        // L'element de l'unite TIR est reserve, par le pivot, au parcours BU :
        // le bulletin TIR ne le lirait pas, la note ne doit donc pas entrer.
        $bu = ESBTPLMDParcours::where('code', 'BU')->firstOrFail();
        $ecue = DB::table('esbtp_matieres')->where('code', 'ANUM')->value('id');
        DB::table('esbtp_ue_matiere')->where('matiere_id', $ecue)->update(['parcours_id' => $bu->id]);

        $this->poster('ANUM')->assertStatus(422);
    }

    public function test_zero_puis_rejeu_ne_creent_pas_de_doublon(): void
    {
        DB::table('esbtp_ue_matiere')->delete();
        $id = DB::table('esbtp_matieres')->where('code', 'ANUM')->value('id');
        $zero = ['notes' => [['matiere_id' => $id, 'note' => 0]]];
        $verrous = [];
        DB::listen(function ($query) use (&$verrous) {
            if (str_contains(strtolower($query->sql), 'for update')) {
                $verrous[] = $query->sql;
            }
        });
        $this->poster('ANUM', true, $zero)->assertOk();
        $this->assertSame([], $verrous);
        $this->assertSame(0, ESBTPNote::count());
        $this->poster('ANUM', false, $zero)->assertOk();
        if (DB::getDriverName() === 'mysql') {
            $sql = implode(' ', $verrous);
            $this->assertStringContainsString($this->eleve->getTable(), $sql);
            $this->assertStringContainsString($this->classe->getTable(), $sql);
            $this->assertStringContainsString((new \App\Models\ESBTPEvaluation())->getTable(), $sql);
        }
        $this->assertNotNull(ESBTPNote::sole()->note);
        $this->assertSame(0.0, (float) ESBTPNote::sole()->note);
        $this->poster('ANUM', false)->assertOk();
        $this->assertSame(14.0, (float) ESBTPNote::sole()->note);
        $this->assertSame(1, \App\Models\ESBTPEvaluation::count());
    }

    public function test_une_regularisation_restee_en_brouillon_est_terminee_au_passage(): void
    {
        DB::table('esbtp_ue_matiere')->delete();
        $this->poster('ANUM', false)->assertOk();
        \App\Models\ESBTPEvaluation::query()->update(['status' => \App\Models\ESBTPEvaluation::STATUS_DRAFT]);

        $this->poster('ANUM', false)->assertOk();

        $this->assertSame([\App\Models\ESBTPEvaluation::STATUS_COMPLETED], \App\Models\ESBTPEvaluation::pluck('status')->all());
    }

    public function test_un_refus_garde_la_forme_de_reponse_de_la_cli(): void
    {
        $this->poster('BUNUM')->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_une_date_future_est_refusee(): void
    {
        DB::table('esbtp_ue_matiere')->delete();
        $this->postJson('/api/cli/lmd/evaluations/regulariser-notes', [
            'etudiant_id' => $this->eleve->id, 'classe_id' => $this->classe->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre2', 'date_regularisation' => now()->addDays(3)->toDateString(),
            'motif' => 'Releve officiel du semestre 2 transmis par l etablissement',
            'notes' => [['matiere_id' => DB::table('esbtp_matieres')->where('code', 'ANUM')->value('id'), 'note' => 14]],
        ])->assertStatus(422)->assertJsonPath('success', false);
    }

    public function test_une_note_d_examen_seul_est_un_examen_distinct_du_controle_continu(): void
    {
        // Abidjan, session d'avril 2026 : le relevé ne donne que l'examen, le
        // contrôle continu viendra à part. L'évaluation doit le dire.
        DB::table('esbtp_ue_matiere')->delete();

        $this->poster('ANUM', true, ['nature' => 'examen'])
            ->assertOk()
            ->assertJsonPath('data.evaluations_et_notes.0.evaluation', 'Examen SEMESTRE2 — Analyse numerique TIR');
        // L'examen exige un professeur planifié, même si la simulation de note réussit.
        $this->poster('ANUM', false, ['nature' => 'examen'])->assertStatus(422);
        $this->assertSame(0, \App\Models\ESBTPEvaluation::count());
        $role = \Spatie\Permission\Models\Role::findOrCreate('enseignant', 'web');
        $enseignant = User::factory()->create();
        $enseignant->assignRole($role);
        ESBTPPlanificationAcademique::updateOrCreate([
            'annee_universitaire_id' => $this->annee->id,
            'filiere_id' => $this->classe->filiere_id,
            'niveau_etude_id' => $this->classe->niveau_etude_id,
            'matiere_id' => DB::table('esbtp_matieres')->where('code', 'ANUM')->value('id'),
            'semestre' => 2,
        ], [
            'volume_horaire_total' => 30,
            'coefficient' => 1,
            'credits_ects' => 4,
            'enseignant_principal_id' => $enseignant->id,
            'statut' => ESBTPPlanificationAcademique::STATUT_PLANIFIE,
            'is_active' => true,
            'created_by' => auth()->id(),
        ]);
        $this->poster('ANUM', false, ['nature' => 'examen'])->assertOk();

        $evaluation = \App\Models\ESBTPEvaluation::firstOrFail();
        $this->assertSame($enseignant->id, (int) $evaluation->enseignant_id);
        $this->assertSame('examen', $evaluation->type);
        $this->assertSame(\App\Models\ESBTPEvaluation::STATUS_COMPLETED, $evaluation->status);
        $this->assertSame('examen', ESBTPNote::where('etudiant_id', $this->eleve->id)->value('type_evaluation'));

        // La même note sous l'autre nature serait comptée deux fois au bulletin.
        $this->poster('ANUM', true)->assertStatus(422)->assertJsonPath('success', false);
        $this->assertSame(1, \App\Models\ESBTPEvaluation::count());

        // Annulée, comme le refus le conseille, elle ne bloque plus.
        \App\Models\ESBTPEvaluation::query()->update(['status' => \App\Models\ESBTPEvaluation::STATUS_CANCELLED]);
        $this->poster('ANUM', true)->assertOk();
    }

    public function test_une_nature_inconnue_est_refusee(): void
    {
        $this->poster('ANUM', true, ['nature' => 'partiel'])->assertStatus(422);
    }
}
