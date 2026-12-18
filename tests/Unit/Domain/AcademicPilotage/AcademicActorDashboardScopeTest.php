<?php

namespace Tests\Unit\Domain\AcademicPilotage;

use App\Domain\AcademicPilotage\Services\AcademicActorScopeService;
use Illuminate\Support\Facades\DB;

class AcademicActorDashboardScopeTest extends AcademicPilotageDatabaseTestCase
{
    public function test_teacher_links_open_the_assigned_class_in_the_selected_year_and_system(): void
    {
        $render = static fn ($classes) => view('esbtp.notes.partials.affectations-saisie', [
            'affectationsSaisie' => collect($classes),
            'anneeSelectionneeId' => 20,
            'anneeAcademique' => '2025-2026',
        ])->render();
        $this->assertSame('', trim($render([])));
        $html = $render([
            (object) ['id' => 10, 'name' => 'Classe A', 'systeme_academique' => 'BTS'],
            (object) ['id' => 11, 'name' => 'Classe B', 'systeme_academique' => 'LMD'],
        ]);
        $this->assertStringContainsString('2025-2026', $html);
        foreach ([10 => 'BTS', 11 => 'LMD'] as $class => $system) {
            $this->assertStringContainsString(e(route('esbtp.pilotage-academique.fiches', [
                'year_id' => 20, 'class_id' => $class, 'system' => $system,
            ])).'#sheets', $html);
        }
    }

    public function test_grade_entry_without_sessions_is_scoped_by_actor_year_responsibility_and_system(): void
    {
        $service = new AcademicActorScopeService;
        $actor = $this->actor(60);
        foreach ([
            [60, 10, 20, 'grade_entry', true, 'BTS'],
            [60, 11, 20, 'grade_entry', true, 'LMD'],
            [61, 12, 20, 'grade_entry', true, 'BTS'],
            [60, 13, 21, 'grade_entry', true, 'BTS'],
            [60, 14, 20, 'grade_control', true, 'BTS'],
            [60, 15, 20, 'grade_entry', false, 'BTS'],
        ] as [$user, $class, $year, $responsibility, $active, $system]) {
            DB::table('esbtp_academic_actor_assignments')->insert([
                'user_id' => $user, 'classe_id' => $class, 'annee_universitaire_id' => $year,
                'responsibility' => $responsibility, 'is_active' => $active,
            ]);
            $this->createGradeSheet(['classe_id' => $class, 'academic_system' => $system]);
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $sheets = DB::table('esbtp_grade_sheets')->where('annee_universitaire_id', 20)
            ->whereIn('classe_id', $service->gradeEntryClasses($actor, 20));
        $this->assertSame([10], (clone $sheets)->where('academic_system', 'BTS')->pluck('classe_id')->all());
        $this->assertSame([11], (clone $sheets)->where('academic_system', 'LMD')->pluck('classe_id')->all());
        $this->assertCount(2, DB::getQueryLog());
        DB::disableQueryLog();
        DB::table('esbtp_academic_actor_assignments')->where('user_id', 60)->update(['is_active' => false]);
        $this->assertFalse($sheets->exists());
    }

    public function test_it_combines_explicit_and_observed_academic_activity(): void
    {
        $user = $this->actor(60);
        DB::table('esbtp_academic_actor_assignments')->insert([
            'user_id' => 60, 'classe_id' => 10, 'annee_universitaire_id' => 20,
            'responsibility' => 'grade_entry', 'is_active' => true,
        ]);
        $this->createGradeSheet(['classe_id' => 11, 'annee_universitaire_id' => 20, 'entered_by' => 60]);
        DB::table('esbtp_evaluations')->insert([
            'id' => 30, 'classe_id' => 12, 'annee_universitaire_id' => 20, 'enseignant_id' => 60,
        ]);
        DB::table('esbtp_notes')->insert([
            'evaluation_id' => 30, 'etudiant_id' => 90, 'created_by' => null, 'updated_by' => 60,
            'is_absent' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $scope = (new AcademicActorScopeService)->dashboardScope($user, 20);

        $this->assertFalse($scope->global);
        $this->assertSame([10, 11, 12], $scope->classIds->sort()->values()->all());
        $this->assertContains('assignment', $scope->sources);
        $this->assertContains('grade_sheet_activity', $scope->sources);
        $this->assertContains('evaluation_activity', $scope->sources);
        $this->assertContains('grade_entry_activity', $scope->sources);
    }

    public function test_it_recognizes_a_class_from_a_course_session(): void
    {
        $user = $this->actor(60);
        DB::table('esbtp_teachers')->insert(['id' => 70, 'user_id' => 60]);
        DB::table('esbtp_emploi_temps')->insert(['id' => 80, 'annee_universitaire_id' => 20]);
        DB::table('esbtp_seance_cours')->insert([
            'emploi_temps_id' => 80, 'classe_id' => 13, 'teacher_id' => 70,
        ]);

        $scope = (new AcademicActorScopeService)->dashboardScope($user, 20);

        $this->assertSame([13], $scope->classIds->all());
        $this->assertContains('teaching_activity', $scope->sources);
    }
}
