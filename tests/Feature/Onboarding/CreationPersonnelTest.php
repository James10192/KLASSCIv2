<?php

namespace Tests\Feature\Onboarding;

use App\Domain\Assistant\Actions\ContexteDEchange;
use App\Domain\Assistant\Actions\ExecutionDesPropositions;
use App\Domain\Assistant\Outils\CatalogueOutils;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\ChatbotActionLog;
use App\Models\ChatbotConversation;
use App\Models\ESBTPTeacher;
use App\Models\User;
use App\Services\Master\AbonnementDeLInstance;
use App\Services\Personnel\CreationPersonnel;
use App\Services\SchoolOnboarding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CreationPersonnelTest extends TestCase
{
    private User $acteur;
    private array $fiche = ['fonction' => 'secretaire', 'nom' => 'Aya Koné', 'email' => 'aya@example.test'];
    private int $limite = 10;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'app.url' => 'https://ecole.example.test', 'app.tenant_code' => 'ecole-test',
            'cache.default' => 'array', 'mail.default' => 'array', 'mail.from.address' => 'contact@example.test',
            'assistant.actions.actives' => true, 'audit.enabled' => false,
        ]);
        DB::purge('sqlite');
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, ContractExpiryMiddleware::class,
            PaywallMiddleware::class, UpdateLastLogin::class]);
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('username')->unique();
            $t->string('email')->unique();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('password');
            $t->boolean('is_active')->default(true);
            $t->boolean('must_change_password')->default(false);
            $t->integer('created_by')->nullable();
            foreach (['password_changed_at', 'first_login_at', 'email_verified_at'] as $colonne) {
                $t->timestamp($colonne)->nullable();
            }
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->string('value');
            $t->string('type')->default('string');
            $t->boolean('is_active')->default(true);
        });
        DB::table('settings')->insert(['key' => 'school_name', 'value' => 'Institut du Sud']);
        Schema::create('chatbot_actions_log', function (Blueprint $t) {
            $t->id();
            foreach (['conversation_id', 'user_id', 'approved_by', 'action_type', 'model_id', 'model_type', 'status', 'expires_at',
                'idempotency_key', 'action_data', 'approved_at', 'error_message', 'rejected_at'] as $colonne) {
                $t->text($colonne)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('esbtp_etudiants', function (Blueprint $t) {
            $t->id();
            $t->integer('user_id');
            $t->timestamps();
        });
        Schema::create('esbtp_teachers', function (Blueprint $t) {
            $t->id();
            foreach (['user_id', 'matricule', 'employee_id', 'specialization', 'status', 'regime', 'teaching_hours_due',
                'date_debut_activite', 'created_by'] as $colonne) {
                $t->string($colonne);
            }
            $t->timestamps();
        });
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        foreach (['2019_12_14_000001_create_personal_access_tokens_table', '2026_12_28_131355_create_invitations_personnel_table',
            '2026_12_28_131400_create_school_onboarding_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        foreach (['superAdmin', ...CreationPersonnel::FONCTIONS] as $role) {
            Role::findOrCreate($role, 'web');
        }
        $this->acteur = User::create(['name' => 'Responsable', 'username' => 'responsable', 'email' => 'admin@example.test',
            'password' => 'fictif-945', 'is_active' => true, 'must_change_password' => false]);
        $this->acteur->assignRole('superAdmin');
        $this->actingAs($this->acteur);
        app(SchoolOnboarding::class)->start($this->acteur);
        $this->mock(AbonnementDeLInstance::class)->shouldReceive('etat')->andReturnUsing(fn () => [
            'master_configure' => true, 'master_joignable' => true,
            'abonnement' => ['expire' => false], 'paywall_actif' => true, 'statut' => ['is_blocked' => false],
            'statut_tenant' => 'active',
            'usages' => ['staff' => ['max' => $this->limite, 'actuel' => 0, 'illimite' => false]],
        ]);
        $conversation = new ChatbotConversation(['user_id' => $this->acteur->id]);
        $conversation->id = 7;
        app(ContexteDEchange::class)->conversation = $conversation;
    }

    private function demander(array $args): array
    {
        return app(CatalogueOutils::class)->executer('proposer_creation_personnel', $args, $this->acteur);
    }

    private function confirmer(array $carte): array
    {
        return app(ExecutionDesPropositions::class)->valider(ChatbotActionLog::findOrFail($carte['id']), $this->acteur, $carte['jeton']);
    }

    private function dernierJeton(): string
    {
        $message = Mail::mailer('array')->getSymfonyTransport()->messages()->last();
        self::assertNotNull($message);
        $corps = $message->getOriginalMessage()->getHtmlBody();
        self::assertMatchesRegularExpression('~onboarding/personnel/activation#([a-zA-Z0-9]{64})~', $corps);
        preg_match('~activation#([a-zA-Z0-9]{64})~', $corps, $captures);

        return $captures[1];
    }

    private function activer(string $jeton)
    {
        $secret = 'Projet-9876';
        return $this->post(route('onboarding.personnel.activer'), [
            'invitation' => $jeton, 'password' => $secret, 'password_confirmation' => $secret,
        ]);
    }

    public function test_nanan_exige_le_clic_et_ne_recoit_jamais_le_lien(): void
    {
        $proposition = $this->demander($this->fiche);
        self::assertArrayHasKey('widget', $proposition, json_encode($proposition));
        $carte = $proposition['widget'];
        self::assertSame('creation_personnel', $carte['action']);
        self::assertSame(['Établissement', 'Institut du Sud'], $carte['lignes'][0]);
        self::assertSame(1, User::count());
        $recu = $this->confirmer($carte);
        self::assertSame('executee', $recu['statut'], json_encode($recu));
        self::assertSame('traitee', $this->confirmer($carte)['statut']);
        $user = User::whereEmail($this->fiche['email'])->firstOrFail();
        self::assertFalse($user->is_active);
        self::assertTrue($user->hasRole('secretaire'));
        $jeton = $this->dernierJeton();
        $trace = json_encode([$proposition, $recu, ChatbotActionLog::first()]);
        self::assertStringNotContainsString($jeton, $trace);
        self::assertStringNotContainsString('password', $trace);
        $this->activer($jeton)->assertOk()->assertSee('Votre compte est activé');
        self::assertTrue($user->refresh()->is_active);
        self::assertTrue(Hash::check('Projet-9876', $user->password));
        self::assertFalse($user->must_change_password);
        $this->activer($jeton)->assertStatus(422);
        self::assertFalse(app(SchoolOnboarding::class)->pending($user));
    }

    public function test_le_formulaire_reprend_la_demande_incomplete_et_refuse_un_doublon(): void
    {
        $resultat = $this->demander(['fonction' => 'secretaire', 'nom' => $this->fiche['nom']]);
        self::assertArrayHasKey('manques', $resultat);
        $this->view('onboarding.personnel', ['errors' => new ViewErrorBag])
            ->assertSee('Aya Koné')->assertSee('Créer le compte')->assertDontSee('superAdmin');
        $this->post(route('onboarding.personnel.creer'), $this->fiche)->assertRedirect()->assertSessionHas('success');
        $this->post(route('onboarding.personnel.creer'), $this->fiche)->assertSessionHasErrors('email');
        self::assertArrayHasKey('manques', $this->demander($this->fiche));
        self::assertSame(2, User::count());
        self::assertSame(1, DB::table('invitations_personnel')->count());
    }

    public function test_les_roles_exclus_ou_inactifs_sont_refuses_sur_les_deux_voies(): void
    {
        foreach (['superAdmin', 'administrateurInstance', 'serviceTechnique', 'etudiant', 'responsableScolarite', 'agentInscription'] as $role) {
            $fiche = ['fonction' => $role] + $this->fiche;
            self::assertArrayNotHasKey('widget', $this->demander($fiche));
            $this->postJson(route('onboarding.personnel.creer'), $fiche)->assertForbidden();
        }
        self::assertArrayNotHasKey('widget', $this->demander($this->fiche + ['permissions' => ['*']]));
        self::assertSame(1, User::count());
    }

    public function test_une_confirmation_apres_perte_du_droit_ou_fin_du_parcours_ne_cree_rien(): void
    {
        $carte = $this->demander($this->fiche)['widget'];
        config(['permissions.role_management.superAdmin' => ['enseignant']]);
        self::assertSame('perimee', $this->confirmer($carte)['statut']);
        $this->postJson(route('onboarding.personnel.creer'), $this->fiche)->assertForbidden();
        DB::table('school_onboarding')->update(['completed_at' => now()]);
        self::assertArrayNotHasKey('widget', $this->demander($this->fiche));
        self::assertSame(1, User::count());
    }

    public function test_un_envoi_en_echec_est_renvoye_sans_recreer_le_compte_et_remplace_le_lien(): void
    {
        config(['mail.default' => 'log']);
        $this->post(route('onboarding.personnel.creer'), $this->fiche)->assertSessionHas('warning');
        $id = DB::table('invitations_personnel')->value('id');
        $renvoi = route('onboarding.personnel.renvoyer', $id);
        config(['mail.default' => 'array']);
        $this->post($renvoi)->assertSessionHas('success');
        $ancien = $this->dernierJeton();
        $this->post($renvoi)->assertSessionHas('success');
        self::assertSame(2, User::count());
        $this->activer($ancien)->assertStatus(422);
        $this->travel(25)->hours();
        $this->activer($this->dernierJeton())->assertStatus(422);
    }

    public function test_la_fiche_enseignant_et_le_compte_sont_actives_ensemble(): void
    {
        $fiche = ['fonction' => 'enseignant'] + $this->fiche;
        $this->post(route('onboarding.personnel.creer'), $fiche)->assertSessionHasErrors(['telephone', 'specialite', 'regime']);
        $this->post(route('onboarding.personnel.creer'), $fiche + [
            'telephone' => '0700000000', 'specialite' => 'Français', 'regime' => 'permanent',
        ])->assertSessionHas('success');
        $prof = ESBTPTeacher::firstOrFail();
        self::assertSame('inactive', $prof->status);
        self::assertSame('Français', $prof->specialization);
        $this->activer($this->dernierJeton())->assertOk();
        self::assertSame('active', $prof->refresh()->status);
    }

    public function test_la_derniere_place_est_reservee_meme_avant_activation(): void
    {
        $this->limite = 1;
        $carte = $this->demander(['email' => 'autre@example.test'] + $this->fiche)['widget'];
        $this->post(route('onboarding.personnel.creer'), $this->fiche)->assertSessionHas('success');
        self::assertSame('perimee', $this->confirmer($carte)['statut']);
        $this->post(route('onboarding.personnel.creer'), ['email' => 'autre@example.test'] + $this->fiche)->assertSessionHasErrors('fonction');
        self::assertSame(2, User::count());
    }
}
