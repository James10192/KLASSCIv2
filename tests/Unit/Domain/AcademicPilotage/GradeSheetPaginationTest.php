<?php

namespace Tests\Unit\Domain\AcademicPilotage;

use App\Http\Controllers\AcademicPilotage\AcademicPilotageController;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GradeSheetPaginationTest extends TestCase
{
    public function test_page_two_preserves_filters_and_does_not_skip_sheets_after_validation(): void
    {
        config(['database.default' => 'sheet_test', 'database.connections.sheet_test' => [
            'driver' => 'sqlite', 'database' => ':memory:',
        ]]);
        DB::statement('CREATE TABLE esbtp_grade_sheets (id INTEGER PRIMARY KEY, annee_universitaire_id INTEGER,
            classe_id INTEGER, semester TEXT, academic_system TEXT, updated_at TEXT, deleted_at TEXT)');
        $table = DB::table('esbtp_grade_sheets');
        $row = ['annee_universitaire_id' => 1, 'classe_id' => 108, 'semester' => 'semestre1', 'academic_system' => 'LMD'];
        $table->insert(array_fill(0, 17, $row));
        foreach (['annee_universitaire_id' => 2, 'classe_id' => 109, 'semester' => 'semestre2', 'academic_system' => 'BTS'] as $key => $value) {
            $table->insert([$key => $value] + $row);
        }

        $controller = app(AcademicPilotageController::class);
        $page = (function ($number, $classes) {
            $query = $this->scopeClasses($this->sheetQuery(1, 'semestre1', 'LMD', 108), collect($classes));

            return $this->paginateSheets($query, 10, $number);
        })->bindTo($controller, AcademicPilotageController::class);

        DB::enableQueryLog();
        $first = $page(1, [108]);
        $this->assertCount(1, DB::getQueryLog());
        $this->assertTrue($first->hasMorePages());
        $this->assertSame(range(17, 8), $first->pluck('id')->all());
        $table->where('id', 3)->update(['updated_at' => now()]);
        $second = $page(2, [108]);
        $this->assertFalse($second->hasMorePages());
        $this->assertSame(range(7, 1), $second->pluck('id')->all());
        $this->assertCount(0, $page(1, [109]));
    }
}
