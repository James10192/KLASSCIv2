<?php

namespace Tests\Feature\LMD;

use App\Http\Controllers\ESBTPLMDPlanningController;
use App\Models\ESBTPClasse;
use App\Services\VolumeBudgetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PlanningAnneeLocaleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'planning_lmd_test', 'database.connections.planning_lmd_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Schema::create('esbtp_annee_universitaires', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_current');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->softDeletes();
        });
        foreach ([1, 2, 3, 4] as $id) {
            DB::table('esbtp_annee_universitaires')->insert([
                'id' => $id, 'is_current' => $id === 1, 'is_active' => $id !== 3,
                'deleted_at' => $id === 4 ? now() : null,
            ]);
        }
    }

    public function test_contexte_de_lecture_et_ecriture_sans_bascule_globale(): void
    {
        $controller = new ESBTPLMDPlanningController;
        $resolve = new \ReflectionMethod($controller, 'anneePlanning');
        foreach (['annee_id', 'annee_universitaire_id'] as $cle) {
            $request = Request::create('/', 'GET', [$cle => 2]);
            $this->assertSame(2, $resolve->invoke($controller, $request)->id);
            $this->assertSame(2, $resolve->invoke($controller, $request, true)->id);
        }
        $this->assertSame(1, $resolve->invoke($controller, Request::create('/'))->id);
        foreach ([['annee_id' => 2, 'annee_universitaire_id' => 1], ['annee_id' => 3], ['annee_id' => 4], ['annee_id' => 9]] as $payload) {
            try {
                $resolve->invoke($controller, Request::create('/', 'POST', $payload), true);
                $this->fail('Contexte invalide accepté');
            } catch (HttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }
        $this->assertSame([1], DB::table('esbtp_annee_universitaires')->where('is_current', true)->pluck('id')->all());
    }

    public function test_volumes_par_classe_et_filiere_excluent_annee_et_niveau_voisins(): void
    {
        DB::connection()->getPdo()->sqliteCreateFunction('TIME_TO_SEC', fn ($time) => ((int) $time) * 3600);
        foreach ([
            'esbtp_lmd_parcours' => ['filiere_id'],
            'esbtp_classes' => ['parcours_id', 'niveau_etude_id'],
            'esbtp_planifications_academiques' => ['filiere_id', 'niveau_etude_id', 'annee_universitaire_id', 'matiere_id', 'semestre', 'volume_horaire_cm', 'volume_horaire_td', 'volume_horaire_tp'],
            'esbtp_seance_cours' => ['classe_id', 'matiere_id', 'annee_universitaire_id', 'type_seance', 'heure_debut', 'heure_fin'],
        ] as $nom => $colonnes) {
            Schema::create($nom, function (Blueprint $table) use ($colonnes) {
                $table->id();
                foreach ($colonnes as $colonne) {
                    $table->integer($colonne)->nullable();
                }
                $table->softDeletes();
            });
        }
        DB::table('esbtp_lmd_parcours')->insert(['id' => 1, 'filiere_id' => 5]);
        foreach ([1, 2] as $niveau) {
            DB::table('esbtp_classes')->insert(['id' => $niveau, 'parcours_id' => 1, 'niveau_etude_id' => $niveau]);
        }
        foreach ([[2, 7, 12], [1, 7, 99], [1, 8, 50]] as [$annee, $matiere, $h]) {
            DB::table('esbtp_planifications_academiques')->insert([
                'filiere_id' => 5, 'niveau_etude_id' => 1, 'semestre' => 2,
                'annee_universitaire_id' => $annee, 'matiere_id' => $matiere, 'volume_horaire_cm' => $h,
            ]);
        }
        foreach ([[1, 1], [2, 1], [1, 2]] as [$classe, $annee]) {
            DB::table('esbtp_seance_cours')->insert([
                'classe_id' => $classe, 'annee_universitaire_id' => $annee, 'matiere_id' => 7,
                'type_seance' => 'CM', 'heure_debut' => 8, 'heure_fin' => 10,
            ]);
        }
        $service = new VolumeBudgetService;
        $classe = ESBTPClasse::query()->withoutEagerLoads()->with('parcours')->findOrFail(1);
        DB::enableQueryLog();
        $budgets = $service->forClasse($classe, 1, 2, 2);
        $this->assertCount(2, DB::getQueryLog());
        $this->assertSame([7], array_keys($budgets));
        $this->assertSame(12.0, $budgets[7]['cm']['planifie']);
        $this->assertSame(2.0, $budgets[7]['cm']['realise']);
        $this->assertSame($budgets, $service->forFiliere(5, 1, 2, 2));
        $this->assertSame([], $service->forFiliere(5, 1, 2, 3));
    }

    public function test_vues_du_planning_compilables(): void
    {
        foreach (['index', '_scripts', '_edit_scripts', '_bulk_scripts', '_listing', '_examens_section'] as $vue) {
            $path = view()->getFinder()->find('esbtp.lmd.planning.'.$vue);
            $this->assertNotEmpty(token_get_all(app('blade.compiler')->compileString(file_get_contents($path)), TOKEN_PARSE));
        }
    }
}
