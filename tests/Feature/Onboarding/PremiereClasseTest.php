<?php

namespace Tests\Feature\Onboarding;

use App\Domain\Assistant\Actions\Classes\AjouterClassesLmd;
use App\Http\Controllers\Onboarding\AcademiqueController;
use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPClasse as Classe;
use App\Models\ESBTPFiliere as Filiere;
use App\Models\ESBTPLMDMention as Mention;
use App\Models\ESBTPLMDParcours as Parcours;
use App\Models\ESBTPNiveauEtude as Niveau;
use App\Models\User;
use App\Services\Chatbot\ChatbotSetupGuideService;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\SchoolOnboarding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PremiereClasseTest extends TestCase
{
    private SchoolOnboarding $setup;
    private AcademiqueController $controller;
    private User $user;
    private array $refus = [];

    private const ANNEE = ['annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01'];
    private const BTS = ['branche' => 'bts', 'filiere' => 'Bâtiment', 'code_filiere' => 'BAT', 'niveau' => '1A',
        'classe' => 'Bâtiment 1A', 'code_classe' => 'BAT-1A', 'places' => 25];
    private const LMD = ['branche' => 'lmd', 'domaine' => 'Sciences', 'code_domaine' => 'ST',
        'mention' => 'Informatique', 'code_mention' => 'INFO', 'niveau' => 'LMD-L1',
        'classe' => 'Informatique L1', 'code_classe' => 'INFO-L1', 'places' => 30];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'session.driver' => 'array']);
        DB::purge('sqlite');
        config(['audit.drivers.database.connection' => 'sqlite']);
        require_once database_path('migrations/2025_07_09_012200_create_audits_table.php');
        (new \CreateAuditsTable)->up();
        (require database_path('migrations/2026_12_28_131400_create_school_onboarding_table.php'))->up();
        foreach (['annee_universitaires', 'filieres', 'niveau_etudes', 'classes', 'lmd_domaines', 'lmd_mentions',
            'lmd_parcours', 'matieres', 'matiere_niveau'] as $table) {
            Schema::create('esbtp_'.$table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->timestamps();
                $t->softDeletes();
                $t->boolean('is_active')->default(true);
                $t->boolean('is_current')->default(false);
                $t->string('code')->nullable($table !== 'niveau_etudes')->unique();
                foreach (['name', 'libelle', 'type', 'systeme_academique', 'description', 'start_date', 'end_date'] as $col) {
                    $t->string($col)->nullable();
                }
                foreach (['filiere_id', 'niveau_etude_id', 'domaine_id', 'mention_id', 'parcours_id', 'annee_universitaire_id',
                    'lmd_mention_id', 'lmd_parcours_id', 'places_totales', 'created_by', 'updated_by', 'year', 'credits_licence',
                    'credits_master', 'matiere_id'] as $col) {
                    $t->integer($col)->nullable();
                }
            });
        }
        $this->app->instance(LmdAcademicRuleProfile::class, new LmdAcademicRuleProfile(fn () => null));
        $this->user = \Mockery::mock(User::class)->makePartial();
        $this->user->setRawAttributes(['id' => 1]);
        $this->user->shouldReceive('hasRole')->with('superAdmin')->andReturn(true);
        $this->user->shouldReceive('can')->andReturnUsing(fn ($p) => ! in_array($p, $this->refus, true));
        $this->actingAs($this->user);
        $this->setup = app(SchoolOnboarding::class);
        $this->setup->start($this->user);
        $this->setup->remember(['mode' => 'mixte']);
        $this->controller = app(AcademiqueController::class);
    }

    private function requete(array $data): Request
    {
        $request = Request::create('/onboarding/academique/apercu', 'POST', $data);
        $request->setLaravelSession($this->app['session.store']);
        $request->setUserResolver(fn () => $this->user);

        return $request;
    }

    private function apercu(array $data): string
    {
        $request = $this->requete($data);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');
        $response = $this->controller->apercu($request);
        $this->assertStringContainsString('Confirmer et continuer', $response->getContent());
        $this->assertStringContainsString($data['classe'], $response->getContent());

        return session('onboarding.academique.ticket');
    }

    private function confirmer(string $ticket): void
    {
        $response = $this->controller->confirmer($this->requete(['ticket' => $ticket, 'places' => 999]));
        $this->assertSame(route('onboarding.index', ['step' => 'inscription', 'classe' => $this->setup->state()->classe_id]), $response->getTargetUrl());
    }

    public function test_apercu_sans_ecriture_metier_et_double_confirmation_bts(): void
    {
        $this->setup->remember(['mode' => 'bts']);
        $this->controller->brouillon($this->requete(['branche' => 'bts', 'filiere' => 'Bâtiment', 'eleve' => 'à ignorer']));
        $state = $this->setup->state();
        $this->assertSame(['branche' => 'bts', 'filiere' => 'Bâtiment'], json_decode($state->academic_draft, true));
        $html = view('onboarding.academique', ['mode' => 'bts', 'state' => $state])->render();
        $this->assertStringContainsString('value="Bâtiment"', $html);
        $this->assertStringNotContainsString('name="mention"', $html);
        $ticket = $this->apercu(self::ANNEE + self::BTS);
        $this->assertSame(0, Annee::count());
        $this->assertSame(0, Classe::count());
        $this->confirmer($ticket);
        $this->assertTrue(Annee::sole()->is_current);
        $this->assertSame(25, Classe::sole()->places_totales);
        $this->assertSame('BTS', Classe::sole()->systeme_academique);
        $this->assertNull($this->setup->state()->academic_draft);
        $this->controller->confirmer($this->requete(['ticket' => $ticket]));
        $this->confirmer($this->apercu(self::BTS));
        $this->assertSame(1, Classe::count());
        $this->assertSame(1, Niveau::count());
        $this->assertSame(1, Filiere::count());
    }

    public function test_le_brouillon_survit_a_la_deconnexion_mais_pas_la_session(): void
    {
        $request = $this->requete(['branche' => 'bts', 'annee' => '2026-2027', 'quitter' => 1]);
        $request->session()->put('temoin', 'session initiale');
        $this->user->shouldReceive('getRememberToken')->andReturn(null);
        $response = $this->controller->brouillon($request);
        $this->assertSame(url('/'), $response->getTargetUrl());
        $this->assertGuest();
        $this->assertFalse($request->session()->has('temoin'));
        $this->assertNotEmpty($request->session()->token());
        $this->assertSame(['branche' => 'bts', 'annee' => '2026-2027'], json_decode($this->setup->state()->academic_draft, true));
    }

    public function test_mixte_annee_commune_et_classes_lmd_avec_ou_sans_parcours(): void
    {
        $this->confirmer($this->apercu(self::ANNEE + self::BTS));
        $this->confirmer($this->apercu(self::LMD));
        $this->assertSame(0, Parcours::count());
        $commune = Classe::where('systeme_academique', 'LMD')->sole();
        $this->assertNull($commune->parcours_id);
        $this->assertSame(Mention::sole()->id, $commune->filiere->lmd_mention_id);
        $this->confirmer($this->apercu([
            'specialisation' => '1', 'parcours' => 'Génie logiciel', 'code_parcours' => 'GL',
            'classe' => 'Génie logiciel M1', 'code_classe' => 'GL-M1', 'niveau' => 'LMD-M1',
        ] + self::LMD));
        $master = Classe::where('code', 'GL-M1')->sole();
        $this->assertSame(4, (int) $master->niveau->year);
        $this->assertSame(Parcours::sole()->id, $master->parcours_id);
        $this->assertSame('mixte', $this->setup->mode());
        $this->assertSame(1, Annee::count());
        $this->assertSame(1, Mention::count());
        $this->assertSame(1, Filiere::horsMiroirLmd()->count());
    }

    public function test_refus_des_droits_retires_avant_confirmation(): void
    {
        $ticket = $this->apercu(self::ANNEE + self::LMD);
        $this->refus = ['lmd.structure.manage'];
        try {
            $this->confirmer($ticket);
            $this->fail('Droit retiré');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertSame(0, Annee::count());
        $this->assertSame(0, Classe::count());
    }

    public function test_une_autre_branche_ne_peut_pas_etre_soumise(): void
    {
        $this->setup->remember(['mode' => 'bts']);
        $this->expectException(HttpException::class);
        $this->apercu(self::ANNEE + self::LMD);
    }

    public function test_une_modification_entre_apercu_et_confirmation_est_detectee(): void
    {
        $ticket = $this->apercu(self::ANNEE + self::BTS);
        Filiere::create(['name' => 'Bâtiment', 'code' => 'BAT', 'is_active' => true]);
        $response = $this->controller->confirmer($this->requete(['ticket' => $ticket]));
        $this->assertSame(route('onboarding.index', ['step' => 'academique']), $response->getTargetUrl());
        $this->assertSame(0, Classe::count());
        $this->assertSame(0, Annee::count());
    }

    public function test_une_mention_ne_change_pas_de_domaine(): void
    {
        $this->confirmer($this->apercu(self::ANNEE + self::LMD));
        $this->expectException(ValidationException::class);
        $this->apercu(['domaine' => 'Droit', 'code_domaine' => 'DR'] + self::LMD);
    }

    public function test_nanan_sur_base_vide_propose_une_mention_sans_specialisation(): void
    {
        Annee::create(['name' => '2026-2027', 'is_current' => true]);
        $action = app(AjouterClassesLmd::class);
        $proposition = $action->preparer([
            'cible' => 'INFO', 'type_cible' => 'mention', 'places' => 22, 'niveaux' => ['L1'],
            'structure' => ['domaine' => ['name' => 'Sciences', 'code' => 'ST'], 'mention' => ['name' => 'Informatique', 'code' => 'INFO']],
        ], $this->user);
        $this->assertSame([], $proposition->manques);
        $this->assertSame(0, Mention::count());
        $action->executer($proposition, $this->user);
        $this->assertSame(0, Parcours::count());
        $this->assertSame('LMD', Classe::sole()->systeme_academique);
        $this->assertSame(Mention::sole()->id, Classe::sole()->filiere->lmd_mention_id);
    }

    public function test_guide_sans_disponibilites_ni_ancienne_table_et_sans_emploi_du_temps(): void
    {
        foreach (['teachers', 'teacher_availabilities', 'planifications_academiques', 'emploi_temps', 'frais_categories',
            'frais_options', 'frais_configurations', 'inscriptions', 'paiements', 'evaluations', 'notes', 'attendances', 'bulletins'] as $table) {
            Schema::create('esbtp_'.$table, function (Blueprint $t) {
                $t->id();
                $t->integer('annee_universitaire_id')->nullable();
                $t->integer('frais_category_id')->nullable();
                $t->integer('inscription_id')->nullable();
                $t->string('status')->nullable();
                $t->boolean('is_mandatory')->default(false);
                $t->timestamp('archived_at')->nullable();
                $t->softDeletes();
            });
        }
        $guide = app(ChatbotSetupGuideService::class);
        $pre = $guide->getStepContext($this->user, 'financier', 'inscriptions');
        $this->assertContains('classes', $pre['missing_prerequisite_ids']);
        $this->assertSame('blocked', $pre['step']['status']);
        $this->confirmer($this->apercu(self::ANNEE + self::BTS));
        DB::table('esbtp_classes')->update(['annee_universitaire_id' => 99]);
        DB::enableQueryLog();
        $post = $guide->getStepContext($this->user, 'financier', 'inscriptions');
        $this->assertLessThanOrEqual(20, count(DB::getQueryLog()));
        $this->assertSame([], $post['missing_prerequisite_ids']);
        $this->assertSame('next', $post['step']['status']);
    }
}
