<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPInscription;
use App\Services\Inscriptions\FiltresListeInscriptions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CompteursInscriptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite_compteurs', 'database.connections.sqlite_compteurs' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_inscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('status')->nullable();
            $table->string('workflow_step')->nullable();
            $table->unsignedInteger('annee_universitaire_id');
            $table->softDeletes();
        });
    }

    public function test_compteurs_identiques_aux_predicats_historiques_en_un_seul_select(): void
    {
        foreach ([
            ['active', 'etudiant_cree', 1, null],
            ['active', 'prospect', 1, null],
            ['active', 'documents_complets', 1, null],
            ['active', 'en_validation', 1, null],
            ['active', null, 1, null],
            ['active', 'autre', 1, null],
            ['en_attente', null, 1, null],
            ['annulée', null, 1, null],
            ['terminée', null, 1, null],
            [null, null, 1, null],
            ['active', 'etudiant_cree', 2, null],
            ['active', 'etudiant_cree', 1, '2026-11-01 10:00:00'],
        ] as [$status, $workflow, $annee, $supprime]) {
            DB::table('esbtp_inscriptions')->insert([
                'status' => $status, 'workflow_step' => $workflow,
                'annee_universitaire_id' => $annee, 'deleted_at' => $supprime,
            ]);
        }

        $query = ESBTPInscription::query()->where('annee_universitaire_id', 1);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $stats = app(FiltresListeInscriptions::class)->compteurs($query);
            $requetes = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(1, $requetes);
        $this->assertSame([
            'total' => 10, 'actives' => 1, 'en_attente' => 1,
            'non_validees' => 5, 'annulees' => 1, 'terminees' => 1,
        ], $stats);
        // Le service ne modifie pas le builder fourni.
        $this->assertSame(10, $query->count());
    }

    public function test_dashboard_secretaire_conserve_les_deux_perimetres_en_un_select(): void
    {
        foreach ([
            ['active', 'prospect', 1, null],
            ['active', 'documents_complets', 1, null],
            ['active', 'en_validation', 1, null],
            ['active', null, 1, null],
            ['active', 'etudiant_cree', 1, null],
            ['en_attente', null, 1, null],
            ['pending', 'prospect', 1, null],
            ['pending', 'etudiant_cree', 1, null],
            ['annulée', 'prospect', 1, null],
            ['active', 'prospect', 2, null],
            ['active', 'prospect', 1, '2026-11-01 10:00:00'],
        ] as [$status, $workflow, $annee, $supprime]) {
            DB::table('esbtp_inscriptions')->insert([
                'status' => $status, 'workflow_step' => $workflow,
                'annee_universitaire_id' => $annee, 'deleted_at' => $supprime,
            ]);
        }

        $service = app(\App\Services\Dashboard\InscriptionsEnAttente::class);
        foreach ([1 => [
            'pendingInscriptionsCount' => 7,
            'pendingCurrentYearInscriptionsCount' => 6,
            'pendingCurrentYearInscriptionsByStep' => ['prospect' => 2, 'documents_complets' => 1, 'en_validation' => 1],
        ], 3 => [
            'pendingInscriptionsCount' => 0,
            'pendingCurrentYearInscriptionsCount' => 0,
            'pendingCurrentYearInscriptionsByStep' => ['prospect' => 0, 'documents_complets' => 0, 'en_validation' => 0],
        ], 0 => [
            'pendingInscriptionsCount' => 8,
            'pendingCurrentYearInscriptionsCount' => 0,
            'pendingCurrentYearInscriptionsByStep' => [],
        ]] as $annee => $attendu) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $obtenu = $service->pourSecretaire($annee ?: null);
                $requetes = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $this->assertSame($attendu, $obtenu);
            $this->assertCount(1, $requetes);
        }
    }

    public function test_portee_vide_renvoie_six_zeros_entiers(): void
    {
        $this->assertSame([
            'total' => 0, 'actives' => 0, 'en_attente' => 0,
            'non_validees' => 0, 'annulees' => 0, 'terminees' => 0,
        ], app(FiltresListeInscriptions::class)->compteurs(ESBTPInscription::query()));
    }
}
