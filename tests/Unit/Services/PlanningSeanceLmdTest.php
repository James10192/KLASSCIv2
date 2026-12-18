<?php

namespace Tests\Unit\Services;

use App\Models\ESBTPClasse;
use App\Models\ESBTPEmploiTemps;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPUniteEnseignement;
use App\Services\LMD\MatiereTreeBuilder;
use App\Services\LMDBulletinService;
use App\Services\VolumeBudgetService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanningSeanceLmdTest extends TestCase
{
    public function test_exam_picker_keeps_selected_year_and_homework_subtype(): void
    {
        config(['database.default' => 'picker_test', 'database.connections.picker_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ], 'audit.enabled' => false]);
        DB::statement('CREATE TABLE esbtp_annee_universitaires (id INTEGER, is_current INTEGER, deleted_at TEXT)');
        DB::statement('INSERT INTO esbtp_annee_universitaires VALUES (20,1,NULL),(21,0,NULL)');
        DB::statement('CREATE TABLE esbtp_classes (id INTEGER, systeme_academique TEXT, deleted_at TEXT)');
        DB::statement("INSERT INTO esbtp_classes VALUES (1,'LMD',NULL),(2,'BTS',NULL)");
        DB::statement('CREATE TABLE esbtp_emploi_temps (id INTEGER, classe_id INTEGER, annee_universitaire_id INTEGER,
            is_current INTEGER, is_active INTEGER, date_debut TEXT, deleted_at TEXT)');
        DB::statement('INSERT INTO esbtp_emploi_temps VALUES
            (1,1,20,1,1,NULL,NULL),(2,1,21,0,1,NULL,NULL),(3,2,21,0,1,NULL,NULL),(4,1,21,0,0,NULL,NULL)');
        $request = \Illuminate\Http\Request::create('/', 'GET', ['annee_universitaire_id' => 21, 'type_seance' => 'EXAMEN']);
        $view = app(\App\Http\Controllers\ESBTPSeanceCoursController::class)->create($request);
        $this->assertSame(21, $view['annee']->id);
        $this->assertSame([2], $view['emploisTemps']->pluck('id')->all());
        $this->assertSame(['annee_universitaire_id' => 21, 'type' => 'homework', 'type_seance' => 'EXAMEN'], $view['contexte']);
    }

    public function test_l3_respects_maquette_year_active_plans_and_hours(): void
    {
        config(['database.default' => 'seance_test', 'database.connections.seance_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ], 'audit.enabled' => false]);
        DB::statement('CREATE TABLE esbtp_planifications_academiques (id INTEGER, annee_universitaire_id INTEGER,
            filiere_id INTEGER, niveau_etude_id INTEGER, semestre INTEGER, matiere_id INTEGER,
            is_active INTEGER, volume_horaire_total INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_teachers (id INTEGER, user_id INTEGER)');
        DB::statement('CREATE TABLE esbtp_planification_teachers (teacher_id INTEGER, planification_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('INSERT INTO esbtp_planifications_academiques VALUES
            (1, 21, 2, 3, 5, 11, 1, 10, NULL), (2, 20, 2, 3, 5, 11, 1, 40, NULL),
            (3, 21, 2, 3, 5, 11, 0, 80, NULL), (4, 21, 2, 3, 6, 11, 1, 70, NULL),
            (5, 21, 2, 3, 5, 13, 1, 30, NULL), (6, 21, 2, 3, 5, 14, 1, 4, NULL)');

        $classe = new class extends ESBTPClasse {
            public function getSemestresLMD(): array
            {
                return [5, 6];
            }
        };
        $classe->setRawAttributes(['niveau_etude_id' => 3, 'filiere_id' => 2, 'parcours_id' => 4]);
        $classe->setRelation('parcours', null);
        $planning = new ESBTPEmploiTemps;
        $planning->setRawAttributes(['annee_universitaire_id' => 21, 'semestre' => 'Semestre 1']);
        $planning->setRelation('classe', $classe);
        $ue = $this->createMock(ESBTPUniteEnseignement::class);
        $ue->expects($this->once())->method('getEcuesEffectifs')->with(4)
            ->willReturn(collect([11, 12, 14])->map(fn ($id) => (new ESBTPMatiere)->forceFill(['id' => $id])));
        $bulletin = $this->createMock(LMDBulletinService::class);
        $bulletin->expects($this->once())->method('getUEsForSemestre')->with($classe, 5)->willReturn(collect([$ue]));
        $this->app->instance(LMDBulletinService::class, $bulletin);
        $volumes = $this->createMock(VolumeBudgetService::class);
        $volumes->expects($this->once())->method('forClasse')->with($classe, 3, 5, 21)
            ->willReturn([11 => ['cm' => ['realise' => 3]], 14 => ['td' => ['realise' => 4]]]);
        $this->app->instance(VolumeBudgetService::class, $volumes);

        DB::enableQueryLog();
        $result = (new MatiereTreeBuilder)->buildForSession($planning);
        $this->assertCount(2, DB::getQueryLog());
        $rows = $result['matieres_planifiees']->keyBy('matiere.id');
        $this->assertSame([11, 12, 14], $rows->keys()->all());
        $this->assertSame(7.0, $rows[11]['heures_restantes']);
        $this->assertNull($rows[12]['planification_id']);
        $this->assertSame(0.0, $rows[14]['heures_restantes']);
        $this->assertSame(4.0, $rows[14]['volume_horaire_total']);
    }
}