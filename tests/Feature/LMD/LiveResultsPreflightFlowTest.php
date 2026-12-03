<?php

namespace Tests\Feature\LMD;

use App\Domain\AcademicPilotage\Contracts\AcademicSystemMetricsProvider;
use App\Domain\AcademicPilotage\DTO\AcademicMetricSet;
use App\Domain\AcademicPilotage\DTO\AcademicMetricValue;
use App\Domain\AcademicPilotage\DTO\StudentMetricContext;
use App\Models\ESBTPEvaluation;
use App\Services\LMD\LmdBulletinProjectionService;
use App\Services\LMDBulletinService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LiveResultsPreflightFlowTest extends TestCase
{
    private string $sandboxDatabase = 'klassci_lmd_flow_test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->useMysqlSandboxDatabase();
        config()->set('audit.enabled', false);
        $this->createMinimalSchema();
        $this->seedLmdDataset();
        $this->bindIncompleteReadinessProvider();
        $this->withoutMiddleware();
    }

    protected function tearDown(): void
    {
        DB::purge('mysql');
        $this->dropMysqlSandboxDatabase();

        parent::tearDown();
    }

    public function test_live_results_are_computed_from_notes_without_creating_bulletins(): void
    {
        $results = app(LmdBulletinProjectionService::class)
            ->calculerProjectionsClasse(40, 10, 1);

        $studentWithNote = $results->first(fn (array $result): bool => (int) $result['etudiant']->id === 100);
        $studentWithoutNote = $results->first(fn (array $result): bool => (int) $result['etudiant']->id === 101);

        $this->assertCount(2, $results);
        $this->assertNotNull($studentWithNote);
        $this->assertFalse($studentWithNote['has_bulletin']);
        $this->assertSame(13.5, (float) $studentWithNote['moyenne_generale']);
        $this->assertSame('complete', $studentWithNote['status']);

        $this->assertNotNull($studentWithoutNote);
        $this->assertNull($studentWithoutNote['moyenne_generale']);
        $this->assertSame('incomplete', $studentWithoutNote['status']);
        $this->assertSame(1, $studentWithoutNote['missing_ecues']);

        $this->assertSame(0, DB::table('esbtp_lmd_bulletins')->count());
    }

    public function test_statistiques_live_conservent_la_parite_sans_requete_enseignants(): void
    {
        $service = app(LmdBulletinProjectionService::class);
        $champs = array_flip(['moyenne_generale', 'credits_totaux', 'credits_capitalises', 'status', 'has_bulletin']);
        $complets = $service->calculerProjectionsClasse(40, 10, 1);
        $attendus = $complets->map(fn ($ligne) => array_intersect_key($ligne, $champs))->values()->all();

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $statistiques = $service->calculerProjectionsClasse(40, 10, 1, pourStatistiques: true);
            $sql = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        // Le rang n'est pas nécessaire au tableau de bord ; comparer sans ordre.
        $this->assertEqualsCanonicalizing($attendus, $statistiques->all());
        $this->assertCount(2, $statistiques);
        $this->assertFalse($sql->contains(fn ($q) => str_contains(strtolower($q), 'select distinct')
            && str_contains(strtolower($q), 'enseignant_id')));
        $this->assertSame([], $service->calculerProjectionsClasse(40, 999, 1, pourStatistiques: true)->all());
        $this->assertSame(0, DB::table('esbtp_lmd_bulletins')->count());
    }

    public function test_projections_multi_classes_conservent_la_parite_et_groupent_les_cohortes(): void
    {
        $classe = (array) DB::table('esbtp_classes')->where('id', 40)->first();
        DB::table('esbtp_classes')->insert(array_merge($classe, ['id' => 41, 'name' => 'L1 GC B', 'code' => 'L1-GC-B']));
        DB::table('esbtp_classes')->insert(array_merge($classe, ['id' => 42, 'name' => 'L1 GC C', 'code' => 'L1-GC-C']));
        $inscription = (array) DB::table('esbtp_inscriptions')->where('id', 200)->first();
        DB::table('esbtp_inscriptions')->insert(array_merge($inscription, ['id' => 204, 'classe_id' => 41]));
        DB::table('esbtp_inscriptions')->insert(array_merge($inscription, ['id' => 205, 'classe_id' => 42, 'deleted_at' => now()]));
        $service = app(LmdBulletinProjectionService::class);
        $semestres = [40 => 1, 41 => 1, 42 => 1];
        $attendus = [];
        foreach ($semestres as $id => $semestre) {
            $attendus[$id] = $service->calculerProjectionsClasse($id, 10, $semestre, pourStatistiques: true)->all();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $obtenus = [];
            foreach ($service->projectionsStatistiquesParClasse($semestres, 10) as $id => $projections) {
                $obtenus[$id] = $projections->all();
            }
            $sql = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame($attendus, $obtenus);
        $this->assertCount(2, $obtenus[40]);
        $this->assertCount(1, $obtenus[41]);
        $this->assertNull($obtenus[41][0]['moyenne_generale']);
        $this->assertSame([], $obtenus[42]);
        $cohortes = $sql->filter(fn ($q) => str_contains(strtolower($q), 'esbtp_inscriptions')
            && str_contains(strtolower($q), 'workflow_step'));
        $this->assertCount(1, $cohortes);
        // Deux classes non vides, même filière, niveau, parcours et semestre :
        // une seule lecture de la maquette. La troisième est vide.
        $this->assertCount(1, $sql->filter(fn ($q) => preg_match('/from \x60esbtp_unites_enseignement\x60/i', $q)));

        // Changer le semestre doit isoler la maquette, y compris lorsqu'elle
        // est vide. Les notes ne doivent jamais être partagées entre classes.
        $different = [40 => 1, 41 => 2];
        $separes = [];
        foreach ($different as $id => $semestre) {
            $separes[$id] = $service->calculerProjectionsClasse($id, 10, $semestre, pourStatistiques: true)->all();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $resultats = [];
            foreach ($service->projectionsStatistiquesParClasse($different, 10) as $id => $projections) {
                $resultats[$id] = $projections->all();
            }
            $sqlDifferent = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame($separes, $resultats);
        $this->assertCount(2, $sqlDifferent->filter(fn ($q) => preg_match('/from \x60esbtp_unites_enseignement\x60/i', $q)));
        // Une nouvelle lecture doit voir une maquette modifiée.
        DB::table('esbtp_unites_enseignement')->where('id', 50)->update(['credit' => 7]);
        $apres = iterator_to_array($service->projectionsStatistiquesParClasse([40 => 1], 10));
        $this->assertSame(7, $apres[40]->first()['credits_totaux']);
        $this->assertSame([], iterator_to_array($service->projectionsStatistiquesParClasse([], 10)));
    }

    public function test_statistiques_lisent_les_notes_finales_sans_hydrater_les_details_de_bulletin(): void
    {
        $now = now();
        DB::table('esbtp_lmd_bulletins')->insert([
            ['id' => 90, 'etudiant_id' => 100, 'classe_id' => 40, 'annee_universitaire_id' => 10, 'semestre' => 1],
            ['id' => 91, 'etudiant_id' => 101, 'classe_id' => 40, 'annee_universitaire_id' => 10, 'semestre' => 1],
            ['id' => 92, 'etudiant_id' => 100, 'classe_id' => 40, 'annee_universitaire_id' => 11, 'semestre' => 1],
        ]);
        DB::table('esbtp_lmd_resultats_ues')->insert([
            ['id' => 93, 'bulletin_id' => 90, 'unite_enseignement_id' => 50, 'deleted_at' => null],
            ['id' => 94, 'bulletin_id' => 91, 'unite_enseignement_id' => 50, 'deleted_at' => null],
            ['id' => 95, 'bulletin_id' => 90, 'unite_enseignement_id' => 50, 'deleted_at' => $now],
            ['id' => 96, 'bulletin_id' => 92, 'unite_enseignement_id' => 50, 'deleted_at' => null],
        ]);
        DB::table('esbtp_lmd_resultats_ecues')->insert([
            ['id' => 97, 'bulletin_id' => 90, 'resultat_ue_id' => 93, 'matiere_id' => 60, 'note_finale' => 0, 'deleted_at' => null],
            ['id' => 98, 'bulletin_id' => 91, 'resultat_ue_id' => 94, 'matiere_id' => 60, 'note_finale' => null, 'deleted_at' => null],
            ['id' => 99, 'bulletin_id' => 90, 'resultat_ue_id' => 95, 'matiere_id' => 60, 'note_finale' => 19, 'deleted_at' => null],
            ['id' => 100, 'bulletin_id' => 90, 'resultat_ue_id' => 93, 'matiere_id' => 60, 'note_finale' => 18, 'deleted_at' => $now],
            ['id' => 101, 'bulletin_id' => 92, 'resultat_ue_id' => 96, 'matiere_id' => 60, 'note_finale' => 17, 'deleted_at' => null],
        ]);

        $service = app(LmdBulletinProjectionService::class);
        $executer = function (bool $statistiques) use ($service): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $resultats = $service->calculerProjectionsClasse(40, 10, 1, pourStatistiques: $statistiques);

                return [$resultats, collect(DB::getQueryLog())->pluck('query')];
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        };
        [$complets, $sqlComplet] = $executer(false);
        [$statistiques, $sqlStat] = $executer(true);
        $champs = array_flip(['moyenne_generale', 'credits_totaux', 'credits_capitalises', 'status', 'has_bulletin']);
        $this->assertEqualsCanonicalizing($complets->map(fn ($ligne) => array_intersect_key($ligne, $champs))->all(), $statistiques->all());
        $this->assertSame(0.0, $statistiques[0]['moyenne_generale']);
        $this->assertNull($statistiques[1]['moyenne_generale']);
        $this->assertSame([true, true], $statistiques->pluck('has_bulletin')->all());

        foreach (['esbtp_unites_enseignement', 'esbtp_matieres'] as $table) {
            $lecture = fn ($q) => preg_match('/from \x60'.preg_quote($table, '/').'\x60/i', $q);
            $this->assertSame($sqlComplet->filter($lecture)->count() - 1, $sqlStat->filter($lecture)->count(), $table);
        }
        // La note finale est relue, sans cache des bulletins.
        DB::table('esbtp_lmd_resultats_ecues')->where('id', 97)->update(['note_finale' => 15]);
        $this->assertSame(15.0, $service->calculerProjectionsClasse(40, 10, 1, pourStatistiques: true)[0]['moyenne_generale']);
    }

    public function test_generation_cohort_is_scoped_to_active_created_students_in_selected_year(): void
    {
        $ids = app(LMDBulletinService::class)
            ->studentIdsForGenerationCohort(40, 10)
            ->all();

        $this->assertSame([100, 101], $ids);
    }

    public function test_un_etudiant_ou_une_inscription_a_la_corbeille_sort_de_la_cohorte(): void
    {
        DB::table('esbtp_etudiants')->where('id', 101)->update(['deleted_at' => now()]);
        $this->assertSame([100], app(LMDBulletinService::class)->studentIdsForGenerationCohort(40, 10)->all());

        DB::table('esbtp_etudiants')->where('id', 101)->update(['deleted_at' => null]);
        DB::table('esbtp_inscriptions')->where('id', 201)->update(['deleted_at' => now()]);
        $this->assertSame([100], app(LMDBulletinService::class)->studentIdsForGenerationCohort(40, 10)->all());
    }

    public function test_le_precontrole_groupe_conserve_les_decisions_et_ne_compte_les_notes_qu_une_fois(): void
    {
        $service = app(\App\Domain\AcademicPilotage\Services\BulletinGenerationReadinessService::class);
        $attendus = [];
        foreach ([100, 101] as $id) {
            $attendus[$id] = $service->inspect('LMD', $id, 40, 10, 'semestre1')->toArray();
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $groupes = iterator_to_array($service->inspectCohort('LMD', [100, 101], 40, 10, 'semestre1'));
            $sql = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertSame($attendus, array_map(fn ($r) => $r->toArray(), $groupes));
        $this->assertSame(1, $groupes[100]->evidence['notes_count']);
        $this->assertSame(0, $groupes[101]->evidence['notes_count']);
        $comptages = $sql->filter(fn ($q) => preg_match('/from \x60esbtp_notes\x60/i', $q) && stripos($q, 'count(') !== false);
        $this->assertCount(1, $comptages);
        $this->assertStringContainsString('group by', strtolower($comptages->first()));
        $this->assertSame([], iterator_to_array($service->inspectCohort('LMD', [], 40, 10, 'semestre1')));
    }

    public function test_lmd_preflight_returns_actionable_blocking_json(): void
    {
        // L'école exige des fiches validées : l'ancien blocage s'applique.
        $this->poserReglageFiches('1');

        $response = $this->postJson(route('esbtp.lmd.bulletins.preflight'), [
            'mode' => 'classe',
            'classe_id' => 40,
            'annee_universitaire_id' => 10,
            'semestre' => 1,
        ]);

        $response->assertOk();
        $response->assertJson([
            'ok' => true,
            'ready' => false,
            'can_generate' => false,
            'students_count' => 2,
            'ready_count' => 0,
            'blocked_count' => 2,
        ]);
        $response->assertJsonPath('blocking_errors.0.issues.0.code', 'missing_grade_entries');
        $response->assertJsonPath('blocking_errors.0.student_name', 'Kouassi Awa · LMD100');
        $response->assertJsonPath('blocking_errors.0.student_matricule', 'LMD100');
        $this->assertStringContainsString('Aucun des 2 bulletins', $response->json('message'));
        $this->assertStringContainsString(
            '1 note(s) validée(s) sur 2 attendue(s)',
            $response->json('blocking_errors.0.issues.0.message')
        );
        // Une cause = un groupe, pas une ligne par étudiant.
        $response->assertJsonPath('groupes.0.code', 'missing_grade_entries');
        $response->assertJsonPath('groupes.0.count', 2);
        $response->assertJsonPath('exige_fiches_validees', true);
        $this->assertStringContainsString(
            'pilotage-academique',
            (string) $response->json('blocking_errors.0.issues.0.action_url')
        );
    }

    public function test_by_default_unvalidated_sheets_only_warn_and_missing_notes_still_block(): void
    {
        $response = $this->postJson(route('esbtp.lmd.bulletins.preflight'), [
            'mode' => 'classe',
            'classe_id' => 40,
            'annee_universitaire_id' => 10,
            'semestre' => 1,
        ]);

        $response->assertOk();
        // 100 a une note : prêt, avec un avertissement sur les fiches.
        // 101 n'en a aucune : rien à calculer, toujours bloqué.
        $response->assertJson([
            'ready_count' => 1,
            'blocked_count' => 1,
            'warning_count' => 1,
            'exige_fiches_validees' => false,
        ]);
        $response->assertJsonPath('blocking_errors.0.student_name', 'Yao Marc · LMD101');
        $response->assertJsonPath('blocking_errors.0.issues.0.code', 'no_grade_data');

        $groupes = collect($response->json('groupes'))->keyBy('code');
        $this->assertSame('blocking', $groupes['no_grade_data']['severity']);
        $this->assertSame(['Yao Marc · LMD101'], array_column($groupes['no_grade_data']['etudiants'], 'nom'));
        $this->assertSame('warning', $groupes['missing_grade_entries']['severity']);
        // Le blocage passe avant l'avertissement.
        $this->assertSame('no_grade_data', $response->json('groupes.0.code'));
    }

    private function poserReglageFiches(string $valeur): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => \App\Domain\AcademicPilotage\Services\LmdBulletinPreparationService::REGLAGE_EXIGER_FICHES],
            ['value' => $valeur, 'type' => 'boolean', 'group' => 'lmd', 'is_active' => true],
        );
        \Illuminate\Support\Facades\Cache::flush();
    }

    private function useMysqlSandboxDatabase(): void
    {
        config()->set('database.default', 'mysql');
        config()->set('academic_pilotage.student_health.weights', [
            'academic_performance' => 50,
            'assessment_completion' => 50,
        ]);
        config()->set('academic_pilotage.student_health.minimum_coverage_pct', 0);

        $serverConfig = config('database.connections.mysql');
        $serverConfig['database'] = null;
        config()->set('database.connections.mysql_server', $serverConfig);

        $database = str_replace('`', '``', $this->sandboxDatabase);
        DB::connection('mysql_server')->statement("DROP DATABASE IF EXISTS `{$database}`");
        DB::connection('mysql_server')->statement("CREATE DATABASE `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        DB::disconnect('mysql_server');

        config()->set('database.connections.mysql.database', $this->sandboxDatabase);
        DB::purge('mysql');
        DB::reconnect('mysql');
    }

    private function dropMysqlSandboxDatabase(): void
    {
        $serverConfig = config('database.connections.mysql');
        $serverConfig['database'] = null;
        config()->set('database.connections.mysql_server', $serverConfig);

        $database = str_replace('`', '``', $this->sandboxDatabase);
        DB::connection('mysql_server')->statement("DROP DATABASE IF EXISTS `{$database}`");
        DB::disconnect('mysql_server');
    }

    private function createMinimalSchema(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->string('group')->default('general');
            $table->text('description')->nullable();
            $table->boolean('is_required')->default(false);
            $table->text('default_value')->nullable();
            $table->json('validation_rules')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('requires_restart')->default(false);
            $table->string('category')->nullable();
            $table->integer('sort_order')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('esbtp_annee_universitaires', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_niveau_etudes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('type')->nullable();
            $table->unsignedTinyInteger('year')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_filieres', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_classes', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->unsignedBigInteger('filiere_id')->nullable();
            $table->unsignedBigInteger('niveau_etude_id')->nullable();
            $table->unsignedBigInteger('annee_universitaire_id')->nullable();
            $table->string('systeme_academique')->default('BTS');
            $table->unsignedBigInteger('parcours_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_etudiants', function (Blueprint $table): void {
            $table->id();
            $table->string('matricule')->nullable();
            $table->string('nom')->nullable();
            $table->string('prenoms')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_inscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('etudiant_id');
            $table->unsignedBigInteger('classe_id');
            $table->unsignedBigInteger('annee_universitaire_id');
            $table->string('status')->default('active');
            $table->string('workflow_step')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_lmd_parcours', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_unites_enseignement', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedTinyInteger('credit')->default(0);
            $table->unsignedTinyInteger('semestre')->default(1);
            // Migration 2026_09_10 : sert au tri de repli des UE d'une classe.
            $table->unsignedSmallInteger('ordre')->nullable();
            $table->unsignedBigInteger('filiere_id')->nullable();
            $table->unsignedBigInteger('niveau_id')->nullable();
            $table->unsignedBigInteger('parcours_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_matieres', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->float('coefficient')->default(1);
            $table->float('coefficient_ecue')->nullable();
            $table->unsignedTinyInteger('credit_ecue')->default(0);
            $table->unsignedBigInteger('unite_enseignement_id')->nullable();
            $table->unsignedInteger('ordre_bulletin')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_ue_matiere', function (Blueprint $table): void {
            $table->unsignedBigInteger('unite_enseignement_id');
            $table->unsignedBigInteger('matiere_id');
            $table->float('coefficient_ecue')->default(1);
            $table->unsignedTinyInteger('credit_ecue')->default(0);
            $table->unsignedInteger('ordre_bulletin')->default(1);
            // 0 = composition commune, sinon le parcours auquel la ligne est reservee.
            $table->unsignedBigInteger('parcours_id')->default(0);
            $table->timestamps();
        });

        Schema::create('esbtp_evaluations', function (Blueprint $table): void {
            $table->id();
            $table->string('titre')->nullable();
            $table->unsignedBigInteger('matiere_id');
            $table->unsignedBigInteger('classe_id');
            $table->string('periode')->nullable();
            $table->unsignedBigInteger('annee_universitaire_id');
            $table->string('status')->default(ESBTPEvaluation::STATUS_DRAFT);
            $table->float('coefficient')->default(1);
            $table->float('bareme')->default(20);
            $table->unsignedBigInteger('enseignant_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_notes', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('evaluation_id');
            $table->unsignedBigInteger('etudiant_id');
            $table->unsignedBigInteger('matiere_id');
            $table->unsignedBigInteger('classe_id');
            $table->unsignedTinyInteger('semestre')->nullable();
            $table->float('note')->nullable();
            $table->boolean('is_absent')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->timestamp('archived_at')->nullable();
        });

        Schema::create('esbtp_lmd_bulletins', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('etudiant_id');
            $table->unsignedBigInteger('classe_id');
            $table->unsignedBigInteger('annee_universitaire_id');
            $table->unsignedTinyInteger('semestre');
            $table->float('moyenne_generale')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_lmd_resultats_ues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bulletin_id')->nullable();
            $table->unsignedBigInteger('unite_enseignement_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('esbtp_lmd_resultats_ecues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bulletin_id')->nullable();
            $table->unsignedBigInteger('resultat_ue_id')->nullable();
            $table->unsignedBigInteger('matiere_id')->nullable();
            $table->decimal('note_finale', 5, 2)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    private function seedLmdDataset(): void
    {
        $now = now();

        DB::table('esbtp_annee_universitaires')->insert([
            ['id' => 10, 'name' => '2025-2026', 'start_date' => '2025-09-01', 'end_date' => '2026-07-31', 'is_current' => true, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 11, 'name' => '2024-2025', 'start_date' => '2024-09-01', 'end_date' => '2025-07-31', 'is_current' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('esbtp_niveau_etudes')->insert(['id' => 20, 'name' => 'Licence 1', 'code' => 'L1', 'type' => 'Licence', 'year' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_filieres')->insert(['id' => 30, 'name' => 'Genie Civil', 'code' => 'GC', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_classes')->insert(['id' => 40, 'name' => 'L1 GC A', 'code' => 'L1-GC-A', 'filiere_id' => 30, 'niveau_etude_id' => 20, 'annee_universitaire_id' => 10, 'systeme_academique' => 'LMD', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);

        DB::table('esbtp_etudiants')->insert([
            ['id' => 100, 'matricule' => 'LMD100', 'nom' => 'Kouassi', 'prenoms' => 'Awa', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 101, 'matricule' => 'LMD101', 'nom' => 'Yao', 'prenoms' => 'Marc', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 102, 'matricule' => 'LMD102', 'nom' => 'Old', 'prenoms' => 'Year', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 103, 'matricule' => 'LMD103', 'nom' => 'Draft', 'prenoms' => 'Workflow', 'created_at' => $now, 'updated_at' => $now],
        ]);
        DB::table('esbtp_inscriptions')->insert([
            ['id' => 200, 'etudiant_id' => 100, 'classe_id' => 40, 'annee_universitaire_id' => 10, 'status' => 'active', 'workflow_step' => 'etudiant_cree', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 201, 'etudiant_id' => 101, 'classe_id' => 40, 'annee_universitaire_id' => 10, 'status' => 'active', 'workflow_step' => 'etudiant_cree', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 202, 'etudiant_id' => 102, 'classe_id' => 40, 'annee_universitaire_id' => 11, 'status' => 'active', 'workflow_step' => 'etudiant_cree', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 203, 'etudiant_id' => 103, 'classe_id' => 40, 'annee_universitaire_id' => 10, 'status' => 'active', 'workflow_step' => 'dossier_en_cours', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('esbtp_unites_enseignement')->insert(['id' => 50, 'name' => 'Mathematiques', 'code' => 'UE-MATH', 'credit' => 5, 'semestre' => 1, 'filiere_id' => 30, 'niveau_id' => 20, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_matieres')->insert(['id' => 60, 'name' => 'Algebre', 'code' => 'ALG', 'coefficient' => 1, 'coefficient_ecue' => 1, 'credit_ecue' => 5, 'unite_enseignement_id' => 50, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_ue_matiere')->insert(['unite_enseignement_id' => 50, 'matiere_id' => 60, 'coefficient_ecue' => 1, 'credit_ecue' => 5, 'ordre_bulletin' => 1, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_evaluations')->insert(['id' => 70, 'titre' => 'CC Algebre', 'matiere_id' => 60, 'classe_id' => 40, 'periode' => 'semestre1', 'annee_universitaire_id' => 10, 'status' => ESBTPEvaluation::STATUS_COMPLETED, 'coefficient' => 1, 'bareme' => 20, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('esbtp_notes')->insert(['id' => 80, 'evaluation_id' => 70, 'etudiant_id' => 100, 'matiere_id' => 60, 'classe_id' => 40, 'semestre' => 1, 'note' => 13.5, 'is_absent' => false, 'created_at' => $now, 'updated_at' => $now]);
    }

    private function bindIncompleteReadinessProvider(): void
    {
        $this->app->bind(AcademicSystemMetricsProvider::class, fn (): AcademicSystemMetricsProvider => new class implements AcademicSystemMetricsProvider {
            public function metricsFor(StudentMetricContext $context): AcademicMetricSet
            {
                return new AcademicMetricSet([
                    new AcademicMetricValue(
                        key: 'academic_performance',
                        value: 70.0,
                        confidencePct: 100,
                        evidence: [
                            'sample_count' => 1,
                            'state' => 'semester_complete',
                            'notes_count' => 1,
                            'subjects_count' => 1,
                            'coefficients_missing' => false,
                            'attendance_adjustment' => 0.0,
                            'configured_credits' => 5,
                            'expected_credits' => 30,
                            'observed_credits' => 5,
                            'published' => false,
                        ],
                        coveragePct: 100,
                    ),
                    new AcademicMetricValue(
                        key: 'assessment_completion',
                        value: 50.0,
                        confidencePct: 100,
                        evidence: [
                            'sample_count' => 2,
                            'configured_sheets' => 2,
                            'applicable_entries' => 2,
                            'resolved_entries' => 1,
                            'missing_entries' => 1,
                        ],
                        coveragePct: 100,
                        numerator: 1,
                        denominator: 2,
                    ),
                ]);
            }
        });
    }
}
