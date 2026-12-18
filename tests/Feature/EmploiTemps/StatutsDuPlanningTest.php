<?php

namespace Tests\Feature\EmploiTemps;

use App\Http\Controllers\ESBTPEmploiTempsController;
use App\Models\ESBTPEmploiTemps;
use App\Models\User;
use App\Services\TimetableShortcutService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class StatutsDuPlanningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 18)->setTime(17, 30));
        config(['database.default' => 'edt_statuts', 'database.connections.edt_statuts' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        Schema::create('esbtp_emploi_temps', function (Blueprint $table) {
            $table->id();
            $table->integer('classe_id');
            $table->integer('annee_universitaire_id');
            $table->date('date_debut')->nullable();
            $table->date('date_fin')->nullable();
            $table->boolean('is_active');
            $table->boolean('is_current');
            $table->timestamps();
            $table->softDeletes();
        });
        foreach ([
            [false, true, '2026-12-14', '2026-12-18'],
            [true, false, '2026-12-18', '2026-12-21'],
            [true, true, '2026-12-01', '2026-12-17'],
            [false, false, '2026-12-19', '2026-12-22'],
            [false, false, null, null],
        ] as [$actif, $courant, $debut, $fin]) {
            DB::table('esbtp_emploi_temps')->insert([
                'classe_id' => 1, 'annee_universitaire_id' => 1, 'is_active' => $actif,
                'is_current' => $courant, 'date_debut' => $debut, 'date_fin' => $fin,
            ]);
        }
    }

    public function test_periode_inclusive_et_activation_independantes(): void
    {
        $filtrer = fn ($params) => ESBTPEmploiTemps::filtrerStatuts($params)->orderBy('id')->pluck('id')->all();
        $this->assertSame([2, 3], $filtrer(['is_active' => '1']));
        $this->assertSame([1, 3], $filtrer(['is_current' => '1']));
        $this->assertSame([1], $filtrer(['is_active' => '0', 'period_status' => 'current']));
        $this->assertSame([3], $filtrer(['is_active' => 'true', 'period_status' => 'expired']));
        $this->assertSame([4], $filtrer(['period_status' => 'upcoming']));
        $this->assertSame([1, 2], $filtrer(['period_status' => 'current']));
        $this->assertSame('unknown', ESBTPEmploiTemps::findOrFail(5)->statutPeriode());
        $this->assertFalse(ESBTPEmploiTemps::findOrFail(1)->estEnCours());
        $this->assertTrue(ESBTPEmploiTemps::findOrFail(2)->estEnCours());
        $this->assertFalse(ESBTPEmploiTemps::findOrFail(3)->estEnCours());
    }

    public function test_ajax_ne_presente_pas_une_periode_en_cours_comme_une_activation(): void
    {
        foreach (['esbtp_classes', 'esbtp_annee_universitaires', 'esbtp_seance_cours'] as $nom) {
            Schema::create($nom, function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->integer('emploi_temps_id')->nullable();
                $table->time('heure_debut')->nullable();
                $table->time('heure_fin')->nullable();
                $table->softDeletes();
            });
        }
        DB::table('esbtp_annee_universitaires')->insert(['id' => 1, 'name' => '2026-2027']);
        DB::table('esbtp_classes')->insert(['id' => 1, 'name' => 'Classe témoin']);
        $this->mock(TimetableShortcutService::class)->shouldReceive('getShortcutSummary')->andReturn([]);
        $user = \Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasAnyPermission', 'can', 'hasPermissionTo')->andReturn(false);
        $user->setRelation('roles', collect());
        $user->setRelation('permissions', collect());
        $user->shouldReceive('hasRole', 'hasAnyRole', 'checkPermissionTo')->andReturn(false);
        $this->actingAs($user);
        $request = Request::create('/', 'GET', [
            'annee_universitaire_id' => 1, 'is_active' => '0', 'period_status' => 'current',
        ]);
        $data = (new ESBTPEmploiTempsController)->refresh($request)->getData(true);
        $this->assertSame(1, $data['count']);
        foreach (['html_cards', 'html_compact', 'html_table'] as $cle) {
            $this->assertStringContainsString('data-status="inactive" data-period="current"', $data[$cle]);
            $this->assertStringContainsString('Inactif', $data[$cle]);
            $this->assertStringContainsString('En cours', $data[$cle]);
        }
        $this->assertMatchesRegularExpression('/>Actif<.*?et-chip__count">0</s', $data['html_indicateurs']);
        $this->assertMatchesRegularExpression('/>Inactif<.*?et-chip__count">1</s', $data['html_indicateurs']);
        $this->assertStringContainsString('Aucun emploi du temps actif', $data['html_bulk']);
    }
}
