<?php

namespace Tests\Unit\Services;

use App\Services\Attendance\PresencesFicheEtudiant;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PresencesFicheEtudiantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite', [
            'driver' => 'sqlite', 'database' => ':memory:',
            'prefix' => '', 'foreign_key_constraints' => false,
        ]);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        DB::reconnect('sqlite');
        Schema::create('esbtp_attendances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seance_cours_id');
            $table->unsignedBigInteger('etudiant_id');
            $table->unsignedBigInteger('annee_universitaire_id');
            $table->string('call_type');
            $table->string('statut');
            $table->softDeletes();
        });
        Schema::create('esbtp_attendance_manual_hours', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('etudiant_id');
            $table->unsignedBigInteger('annee_universitaire_id');
            $table->unsignedBigInteger('matiere_id')->nullable();
            $table->string('periode');
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    public function test_les_annees_et_etudiants_restent_isoles_avec_appels_definitifs(): void
    {
        foreach ([
            [1, 10, 1, 'start', 'absent', null],
            [1, 10, 1, 'merged', 'present', null],
            [2, 10, 1, 'start', 'retard', null],
            [3, 11, 1, 'merged', 'excuse', null],
            [4, 11, 1, 'merged', 'absent', null],
            [5, 11, 1, 'merged', 'absent', '2026-01-01'],
            [6, 12, 1, 'merged', 'absent', null],
            [7, 10, 2, 'merged', 'absent', null],
        ] as [$seance, $annee, $etu, $type, $statut, $deleted]) {
            DB::table('esbtp_attendances')->insert([
                'seance_cours_id' => $seance, 'annee_universitaire_id' => $annee,
                'etudiant_id' => $etu, 'call_type' => $type, 'statut' => $statut, 'deleted_at' => $deleted,
            ]);
        }
        foreach ([[1, 10, null], [1, 11, null], [2, 10, null], [1, 12, null], [1, 10, '2026-01-01']] as [$etu, $annee, $deleted]) {
            DB::table('esbtp_attendance_manual_hours')->insert([
                'etudiant_id' => $etu, 'annee_universitaire_id' => $annee,
                'matiere_id' => null, 'periode' => 'semestre1', 'deleted_at' => $deleted,
            ]);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $resultat = (new PresencesFicheEtudiant)->pour(1, [10, 11, 10, 13, null]);
        $this->assertCount(2, DB::getQueryLog());
        $this->assertCount(2, $resultat['seances']);
        $this->assertSame(2, (int) $resultat['seances'][10]->total);
        $this->assertSame(1, (int) $resultat['seances'][10]->nb_presences);
        $this->assertSame(1, (int) $resultat['seances'][10]->nb_retards);
        $this->assertSame(0, (int) $resultat['seances'][10]->nb_absences);
        $this->assertSame(1, (int) $resultat['seances'][11]->nb_absences);
        $this->assertSame(1, (int) $resultat['seances'][11]->nb_absences_just);
        $this->assertFalse($resultat['seances']->has(13));
        $this->assertCount(1, $resultat['manuelles'][10]);
        $this->assertCount(1, $resultat['manuelles'][11]);
        $this->assertFalse($resultat['manuelles']->has(12));
        DB::flushQueryLog();
        $vide = (new PresencesFicheEtudiant)->pour(1, []);
        $this->assertTrue($vide['seances']->isEmpty());
        $this->assertTrue($vide['manuelles']->isEmpty());
        $this->assertCount(0, DB::getQueryLog());
    }
}
