<?php

namespace Tests\Feature\Onboarding;

use App\Domain\Diplomes\ModeleDiplome;
use App\Services\AcademicDisplay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\AcademicDisplaySchema;
use Tests\TestCase;

class AcademicDisplayTest extends TestCase
{
    use AcademicDisplaySchema;

    private AcademicDisplay $display;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $this->createAcademicDisplaySchema();
        $this->display = app(AcademicDisplay::class);
        DB::table('esbtp_classes')->insert([['id' => 1, 'systeme_academique' => 'BTS'], ['id' => 2, 'systeme_academique' => 'LMD']]);
        DB::table('esbtp_niveau_etudes')->insert([['id' => 1, 'type' => 'BTS'], ['id' => 2, 'type' => 'Licence']]);
    }

    public function test_preview_can_be_cancelled_and_cannot_be_replayed(): void
    {
        $user = new \App\Models\User;
        $user->id = 9;
        \Illuminate\Support\Facades\Gate::shouldReceive('authorize')->twice()->with('system.manage');
        $controller = app(\App\Http\Controllers\AcademicDisplayController::class);
        $request = \Illuminate\Http\Request::create('/apercu', 'POST', ['mode' => 'bts']);
        $request->headers->set('Accept', 'application/json');
        $request->setLaravelSession(app('session.store'));
        $request->setUserResolver(fn () => $user);
        $html = $controller->preview($request)->getData()->html;
        self::assertStringContainsString('Appliquer « BTS seul »', $html);
        self::assertSame('actuel', $this->display->mode());
        $token = $request->session()->get('academic-display.preview.token');
        self::assertNotEmpty($token);
        $controller->cancel($request);
        $request->merge(['token' => $token]);
        self::assertStringContainsString('expiré', $controller->confirm($request)->getData()->html);
        self::assertSame('actuel', $this->display->mode());
    }

    public function test_configuration_requires_system_management(): void
    {
        foreach (['index', 'preview', 'cancel', 'confirm'] as $action) {
            $route = app('router')->getRoutes()->getByName('esbtp.settings.academic-display.'.$action);
            self::assertContains('permission:system.manage', $route->middleware());
        }
    }

    public function test_existing_school_keeps_current_mode_and_one_read_per_request(): void
    {
        DB::enableQueryLog();
        foreach (range(1, 6) as $i) {
            $this->assertSame('actuel', app(AcademicDisplay::class)->mode());
            $this->assertTrue($this->display->allows('BTS') && $this->display->allows('lmd'));
        }
        $this->assertCount(1, DB::getQueryLog());
        $this->assertSame([], $this->display->preview('bts'));
        $this->assertCount(2, DB::getQueryLog());
        $this->assertSame(0, DB::table('academic_display_preferences')->count());
    }

    public function test_jury_opened_after_preview_blocks_confirmation_but_closed_archives_do_not(): void
    {
        $this->assertSame([], $this->display->preview('bts'));
        DB::table('esbtp_lmd_jurys')->insert(['status' => 'en_cours']);
        $this->assertBlocked('bts', 'jurys');
        $this->assertSame('actuel', $this->display->mode());
        DB::table('esbtp_lmd_jurys')->update(['status' => 'clos']);
        $this->display->setMode('bts', 0);
        $this->assertSame('bts', $this->display->mode());
        $this->assertSame('actuel', $this->display->state()['previous']);
        $this->assertSame([1], $this->display->limitClasses(DB::table('esbtp_classes'))->pluck('id')->all());
        $this->assertSame(2, DB::table('esbtp_classes')->count());
        $this->assertSame('clos', DB::table('esbtp_lmd_jurys')->value('status'));
    }

    public function test_previous_mode_rechecks_operations_and_stale_previews_never_replace_a_new_choice(): void
    {
        $this->display->setMode('lmd');
        $this->display->setMode('mixte');
        $this->assertSame('lmd', $this->display->state()['previous']);
        DB::table('esbtp_grade_sheets')->insert(['status' => 'in_entry', 'academic_system' => 'BTS']);
        $this->assertBlocked($this->display->state()['previous'], 'fiches de notes');
        DB::table('esbtp_grade_sheets')->update(['status' => 'validated']);
        $this->display->setMode('lmd', 2);
        $this->assertBlocked('actuel', 'aperçu', 2);
        $this->assertSame('lmd', $this->display->mode());
        $this->assertSame([2], $this->display->limitLevels(DB::table('esbtp_niveau_etudes'))->pluck('id')->all());
        $this->display->setMode('actuel');
        $this->assertSame('actuel', $this->display->mode());
    }

    public function test_pending_without_class_active_year_and_payments_are_distinct_from_archives(): void
    {
        DB::table('esbtp_annee_universitaires')->insert(['end_date' => today()->addDay()]);
        DB::table('esbtp_inscriptions')->insert(['niveau_id' => 2, 'status' => 'en_attente', 'annee_universitaire_id' => 1]);
        $this->assertBlocked('bts', 'inscriptions en attente');
        DB::table('esbtp_inscriptions')->update(['classe_id' => 2, 'status' => 'active']);
        $this->assertBlocked('bts', 'actives');
        DB::table('esbtp_annee_universitaires')->update(['end_date' => today()->subDay()]);
        DB::table('esbtp_paiements')->insert(['inscription_id' => 1, 'status' => 'en_attente']);
        $this->assertBlocked('bts', 'versements');
        DB::table('esbtp_paiements')->update(['status' => 'validé']);
        $this->display->setMode('bts');
        $this->assertSame('validé', DB::table('esbtp_paiements')->value('status'));
        $this->assertSame('active', DB::table('esbtp_inscriptions')->value('status'));
    }

    public function test_only_open_operations_in_hidden_system_are_reported(): void
    {
        DB::table('esbtp_candidatures')->insert(['niveau_id' => 1, 'statut' => 'acceptee']);
        DB::table('esbtp_reinscription_demandes')->insert(['classe_souhaitee_id' => 1, 'statut' => 'en_attente']);
        DB::table('esbtp_evaluations')->insert(['classe_id' => 1, 'status' => 'completed', 'notes_published' => false]);
        DB::table('esbtp_lmd_jurys')->insert(['status' => 'preparation', 'deleted_at' => now()]);
        DB::table('diplome_dossiers')->insert(['instance' => 'autre', 'statut' => 'correction']);
        $this->assertCount(3, $this->display->preview('lmd'));
        $this->assertSame([], $this->display->preview('bts'));
        DB::table('diplome_dossiers')->insert(['instance' => ModeleDiplome::instance(), 'statut' => 'correction']);
        $this->assertBlocked('bts', 'diplôme');
    }

    public function test_invalid_or_unavailable_storage_does_not_hide_either_system(): void
    {
        DB::table('academic_display_preferences')->insert(['id' => 1, 'mode' => '???']);
        $this->assertSame('actuel', $this->display->mode());
        $this->assertNotNull($this->display->state()['warning']);
        Schema::drop('esbtp_lmd_jurys');
        $this->assertBlocked('bts', 'indisponible');
        $this->assertSame('???', DB::table('academic_display_preferences')->value('mode'));
    }

    private function assertBlocked(string $mode, string $message, ?int $revision = null): void
    {
        try {
            $this->display->setMode($mode, $revision);
            $this->fail('Le changement aurait dû être bloqué.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' ', $e->errors()['mode']));
        }
    }
}
