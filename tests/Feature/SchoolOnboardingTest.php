<?php

namespace Tests\Feature;

use App\Http\Middleware\FirstSchoolVisit;
use App\Models\User;
use App\Services\AcademicDisplay;
use App\Services\SchoolOnboarding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\AcademicDisplaySchema;
use Tests\TestCase;

class SchoolOnboardingTest extends TestCase
{
    use AcademicDisplaySchema;

    private SchoolOnboarding $setup;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        (require database_path('migrations/2026_12_28_131400_create_school_onboarding_table.php'))->up();
        $this->setup = new SchoolOnboarding;
    }

    private function owner(int $id = 1, bool $admin = true): User
    {
        $user = \Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes(['id' => $id]);
        $user->shouldReceive('hasRole')->with('superAdmin')->andReturn($admin);

        return $user;
    }

    public function test_dedicated_screen_renders_the_three_choices_and_the_assistant(): void
    {
        $this->setup->start($this->owner());
        $data = ['errors' => new \Illuminate\Support\ViewErrorBag, 'state' => $this->setup->state(), 'classe' => null, 'year' => null, 'branches' => []];
        $this->view('onboarding.index', $data + ['step' => 'mode', 'mode' => null])
            ->assertSee('BTS et LMD')->assertSee('ast-integrated')->assertDontSee('ast-launcher')->assertSee('onboarding/mode');
        $this->view('onboarding.index', $data + ['step' => 'academique', 'mode' => 'lmd'])
            ->assertSee('Mention')->assertDontSee('name="filiere"', false);
        $this->view('onboarding.index', $data + ['step' => 'academique', 'mode' => 'bts'])
            ->assertSee('Filière')->assertDontSee('name="mention"', false);
    }

    public function test_first_enrolment_rejects_missing_or_ambiguous_fees_but_allows_an_annual_override(): void
    {
        self::assertFalse($this->setup->feesReady(collect()));
        self::assertFalse($this->setup->feesReady(collect([['bareme_error' => 'Montant absent']])));
        Schema::create('esbtp_frais_configurations', function (Blueprint $t) {
            $t->id();
            $t->softDeletes();
            $t->integer('frais_category_id')->default(1);
            $t->integer('filiere_id')->default(1);
            $t->integer('niveau_id')->default(1);
            $t->string('systeme_academique')->default('BTS');
            $t->boolean('is_active')->default(true);
            $t->date('effective_date')->default('2020-01-01');
            $t->date('expiry_date')->nullable();
            $t->integer('annee_universitaire_id')->nullable();
        });
        $fees = collect([[
            'scope' => ['annee_universitaire_id' => 2, 'filiere_id' => 1, 'niveau_id' => 1],
            'category' => (object) ['id' => 1],
            'configuration' => (object) ['annee_universitaire_id' => 2],
            'bareme_error' => null,
        ]]);
        $table = DB::table('esbtp_frais_configurations');
        $table->insert([['annee_universitaire_id' => null], ['annee_universitaire_id' => 2]]);
        self::assertTrue($this->setup->feesReady($fees));
        $table->insert(['annee_universitaire_id' => 2]);
        self::assertFalse($this->setup->feesReady($fees));
    }

    public function test_legacy_installation_before_migration_keeps_access(): void
    {
        Schema::drop('school_onboarding');
        self::assertFalse($this->setup->pending($this->owner()));
    }

    public function test_existing_school_and_other_accounts_keep_their_destination(): void
    {
        $user = $this->owner();
        $request = Request::create('/dashboard');
        $request->setUserResolver(fn () => $user);
        $visit = new FirstSchoolVisit;
        $next = fn () => response('dashboard');
        self::assertSame('dashboard', $visit->handle($request, $next)->getContent());
        $this->setup->start($user);
        $this->setup->start($this->owner(2));
        self::assertFalse($this->setup->pending($this->owner(2)));
        self::assertFalse($this->setup->pending($this->owner(1, false)));
        self::assertSame(route('onboarding.index'), $visit->handle($request, $next)->getTargetUrl());
        $request->headers->set('Sec-Fetch-Mode', 'cors');
        self::assertSame('dashboard', $visit->handle($request, $next)->getContent());
    }

    public function test_completion_requires_a_live_class_and_applies_display_once(): void
    {
        foreach (['esbtp_annee_universitaires', 'esbtp_classes', 'esbtp_filieres', 'esbtp_niveau_etudes'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->softDeletes();
                $t->boolean('is_active')->default(true);
                $t->boolean('is_current')->default(true);
                $t->integer('places_totales')->default(25);
                $t->integer('niveau_etude_id')->default(1);
                $t->integer('filiere_id')->default(1);
            });
            DB::table($table)->insert(['id' => 1]);
        }
        $this->createAcademicDisplaySchema();
        $owner = $this->owner();
        $this->setup->start($owner);
        $this->setup->remember(['mode' => 'bts', 'classe_id' => 1, 'academic_draft' => '{}']);
        DB::table('esbtp_classes')->update(['systeme_academique' => 'LMD']);
        try {
            $this->setup->finish($owner);
            self::fail('Classe hors système');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('classe', $e->errors());
        }
        self::assertTrue($this->setup->pending($owner));
        $this->setup->remember(['mode' => 'mixte']);
        $owner->shouldReceive('can')->andReturn(false);
        $this->actingAs($owner);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $request = Request::create('/onboarding?step=bilan');
        $request->setUserResolver(fn () => $owner);
        $response = app(\App\Http\Controllers\SchoolOnboardingController::class)->index($request, $this->setup);
        self::assertStringContainsString('Accéder à mon tableau de bord', $response->getContent());
        self::assertStringContainsString('À compléter', $response->getContent());
        $this->setup->finish($owner);
        self::assertFalse($this->setup->pending($owner));
        self::assertNull($this->setup->state()->academic_draft);
        self::assertSame('mixte', app(AcademicDisplay::class)->mode());
    }
}
