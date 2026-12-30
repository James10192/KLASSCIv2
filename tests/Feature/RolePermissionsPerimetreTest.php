<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\ESBTPCustomRoleController;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\User;
use App\Services\PermissionRegistry;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class RolePermissionsPerimetreTest extends TestCase
{
    private User $actor;

    private Role $role;

    private User $member;

    private User $candidate;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'roles_edit_test',
            'database.connections.roles_edit_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'cache.default' => 'array',
            'permissions.role_management.gestion_locale' => ['profil_cible'],
        ]);
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class,
            UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        DB::statement('CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, email TEXT, is_active INTEGER DEFAULT 1, deleted_at TEXT)');
        DB::statement('CREATE TABLE settings(id INTEGER PRIMARY KEY, key TEXT, value TEXT, type TEXT, is_active INTEGER, [group] TEXT, updated_by INTEGER, updated_at TEXT, created_at TEXT)');
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        foreach (['is_custom INTEGER DEFAULT 0', 'label_fr TEXT', 'icon TEXT', 'mobile_profile TEXT'] as $column) {
            DB::statement('ALTER TABLE roles ADD COLUMN '.$column);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Gestion limitée'],
            ['id' => 2, 'name' => 'Compte affecté'],
            ['id' => 3, 'name' => 'Compte libre'],
        ]);
        foreach (['personnel.manage', 'lmd.harmonisation.view', 'lmd.departements.view', 'lmd.harmonisation.validate', 'historique.libelle'] as $name) {
            Permission::findOrCreate($name, 'web');
        }
        $gestion = Role::findOrCreate('gestion_locale', 'web');
        $gestion->givePermissionTo(['personnel.manage', 'lmd.harmonisation.view']);
        $this->actor = User::findOrFail(1);
        $this->actor->assignRole($gestion);
        $this->actor->givePermissionTo('lmd.departements.view');
        $this->role = Role::findOrCreate('profil_local', 'web');
        $this->role->forceFill(['is_custom' => true, 'label_fr' => 'Jury'])->save();
        $this->role->givePermissionTo(['lmd.harmonisation.view', 'lmd.harmonisation.validate']);
        $this->member = User::findOrFail(2);
        $this->member->assignRole($this->role, Role::findOrCreate('profil_cible', 'web'));
        $this->candidate = User::findOrFail(3);
        $this->candidate->assignRole(Role::findOrCreate('profil_cible', 'web'));
        $this->actingAs($this->actor);
    }

    public static function editions(): array
    {
        return ['personnalisé' => [false], 'standard' => [true]];
    }

    #[DataProvider('editions')]
    public function test_seules_les_cases_modifiables_sont_remplacees(bool $standard): void
    {
        $role = $standard ? Role::findOrCreate(ESBTPCustomRoleController::EDITABLE_STANDARD_ROLES[0], 'web') : $this->role;
        $role->givePermissionTo(['lmd.harmonisation.view', 'lmd.harmonisation.validate', 'historique.libelle']);
        $url = route('esbtp.custom-roles.'.($standard ? 'standard.' : '').'update', $role->name);
        $this->putJson($url, ['label_fr' => 'Lecture', 'permissions' => ['lmd.departements.view']])->assertOk()->assertJsonPath('success', true);
        self::assertEqualsCanonicalizing(['lmd.departements.view', 'lmd.harmonisation.validate', 'historique.libelle'], $role->fresh()->permissions->pluck('name')->all());
        $this->putJson($url, ['label_fr' => 'Vide'])->assertOk();
        self::assertEqualsCanonicalizing(['lmd.harmonisation.validate', 'historique.libelle'], $role->fresh()->permissions->pluck('name')->all());
        $this->putJson($url, ['label_fr' => 'Refusé', 'permissions' => ['lmd.harmonisation.validate']])->assertForbidden();
        self::assertSame('Vide', $role->fresh()->label_fr);
        self::assertEqualsCanonicalizing(['lmd.harmonisation.validate', 'historique.libelle'], $role->fresh()->permissions->pluck('name')->all());
    }

    #[DataProvider('editions')]
    public function test_administrer_les_habilitations_de_caisse_sans_les_exercer(bool $standard): void
    {
        $droits = PermissionRegistry::CAISSE_EXPLICITE;
        foreach ($droits as $nom) {
            Permission::findOrCreate($nom, 'web');
        }
        $role = $standard ? Role::findOrCreate('comptable', 'web') : $this->role;
        $base = 'esbtp.custom-roles.'.($standard ? 'standard.' : '');
        $url = route($base.'update', $role->name);
        $payload = ['label_fr' => 'Recette', 'permissions' => $droits];
        $this->putJson($url, $payload)->assertForbidden();

        $admin = $this->actor->fresh();
        $admin->assignRole(Role::findOrCreate('superAdmin', 'web'));
        $this->actingAs($admin);
        $dialogue = $this->get(route($base.'edit', $role->name))->assertOk();
        $dialogue->assertSee('Cochez les actions que ce rôle pourra effectuer');
        foreach ($droits as $nom) {
            $dialogue->assertSee('value="'.$nom.'"', false);
            self::assertFalse($admin->can($nom));
        }

        $this->putJson($url, $payload)->assertOk()->assertJsonPath('success', true);
        if ($standard) {
            $this->candidate->assignRole($role);
        } else {
            $this->postJson(route('esbtp.custom-roles.assign-users', $role->name),
                ['user_ids' => [$this->member->id, $this->candidate->id]]
            )->assertOk()->assertJsonPath('attached', 1);
        }
        foreach ($droits as $nom) {
            self::assertTrue($this->candidate->fresh()->can($nom));
            self::assertFalse($admin->fresh()->can($nom));
        }
        $this->putJson($url, ['label_fr' => 'Recette', 'permissions' => []])->assertOk();
        foreach ($droits as $nom) {
            self::assertFalse($this->candidate->fresh()->can($nom));
        }
    }

    public function test_dependance_invisible_conservee_mais_non_accordable(): void
    {
        Permission::findOrCreate('personnel.view', 'web');
        $url = route('esbtp.custom-roles.update', $this->role->name);
        $payload = ['label_fr' => 'Gestion', 'permissions' => ['personnel.manage']];
        $this->putJson($url, $payload)->assertForbidden();
        $this->role->givePermissionTo('personnel.view');
        $this->putJson($url, $payload)->assertOk();
        self::assertTrue($this->member->fresh()->can('personnel.view'));
        $payload['permissions'][] = 'personnel.view';
        $this->putJson($url, $payload)->assertForbidden();
    }

    public function test_affectation_refusee_sans_retirer_les_membres_existants(): void
    {
        $url = route('esbtp.custom-roles.assign-users', $this->role->name);
        $this->postJson($url, ['user_ids' => [$this->member->id]])->assertOk()->assertJsonPath('attached', 0);
        $this->postJson($url, ['user_ids' => [$this->candidate->id]])->assertForbidden()->assertDontSee('lmd.harmonisation.validate');
        self::assertTrue($this->member->fresh()->can('lmd.harmonisation.validate'));
        self::assertFalse($this->candidate->fresh()->hasRole($this->role));
        $this->actor->givePermissionTo('lmd.harmonisation.validate');
        $this->actingAs($this->actor->fresh())->postJson($url, ['user_ids' => [$this->member->id, $this->candidate->id]])
            ->assertOk()->assertJsonPath('attached', 1);
        self::assertTrue($this->candidate->fresh()->can('lmd.harmonisation.validate'));
    }

    public function test_une_matrice_vide_ne_permet_pas_de_rattacher_un_compte_hors_perimetre(): void
    {
        config(['permissions.role_management.gestion_locale' => []]);
        $this->role->revokePermissionTo('lmd.harmonisation.validate');
        $this->postJson(route('esbtp.custom-roles.assign-users', $this->role->name), ['user_ids' => [$this->candidate->id]])->assertForbidden();
        self::assertTrue($this->member->fresh()->hasRole($this->role));
        self::assertFalse($this->candidate->fresh()->hasRole($this->role));
    }

    public function test_retraits_seuls_refuses_si_le_role_transmet_des_droits_invisibles(): void
    {
        $url = route('esbtp.custom-roles.assign-users', $this->role->name);
        $detach = route('esbtp.custom-roles.detach-user', [$this->role->name, $this->member->id]);
        $this->postJson($url, [])->assertForbidden();
        $this->deleteJson($detach)->assertForbidden();
        self::assertTrue($this->member->fresh()->hasRole($this->role));
        $this->role->revokePermissionTo('lmd.harmonisation.validate');
        $this->deleteJson($detach)->assertOk();
        self::assertFalse($this->member->fresh()->hasRole($this->role));
    }

    public function test_inactif_absent_du_selecteur_preserve_dans_les_deux_parcours(): void
    {
        $this->role->revokePermissionTo('lmd.harmonisation.validate');
        DB::table('users')->where('id', $this->member->id)->update(['is_active' => false]);
        $this->candidate->assignRole($this->role);
        $this->get(route('esbtp.custom-roles.assign-users.form', $this->role->name))
            ->assertOk()->assertDontSee('Compte affecté')->assertSee('Compte libre')
            ->assertViewHas('currentUserIds', [$this->candidate->id]);
        $url = route('esbtp.custom-roles.assign-users', $this->role->name);
        $this->postJson($url, ['user_ids' => [$this->member->id]])->assertForbidden();
        self::assertTrue($this->candidate->fresh()->hasRole($this->role));
        $this->postJson($url, [])->assertOk()->assertJsonPath('detached', 1);
        $this->deleteJson(route('esbtp.custom-roles.detach-user', [$this->role->name, $this->member->id]))->assertForbidden();
        self::assertTrue($this->member->fresh()->hasRole($this->role));
        self::assertFalse($this->candidate->fresh()->hasRole($this->role));
    }

    public function test_un_second_role_protege_exclut_le_compte_du_perimetre(): void
    {
        $this->role->revokePermissionTo('lmd.harmonisation.validate');
        $this->member->assignRole(Role::findOrCreate('autre_perimetre', 'web'));
        $this->postJson(route('esbtp.custom-roles.assign-users', $this->role->name), [])->assertOk()->assertJsonPath('detached', 0);
        $this->deleteJson(route('esbtp.custom-roles.detach-user', [$this->role->name, $this->member->id]))->assertForbidden();
        self::assertTrue($this->member->fresh()->hasRole($this->role));
    }
}
