<?php

namespace Tests\Feature\Paiements;

use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Models\User;
use App\Services\ExtensionsDeRole;
use App\Services\Frais\RembourserTropPercu;
use App\Services\PermissionRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HabiliterRegistreCaisseTest extends TestCase
{
    use DatabaseTransactions;

    public function test_aucun_passe_droit_financier_implicite_et_droit_individuel_revocable(): void
    {
        $agent = User::factory()->create();
        $agent->assignRole(Role::findOrCreate('superAdmin'));
        $registry = app(PermissionRegistry::class);
        foreach (PermissionRegistry::CAISSE_EXPLICITE as $permission) {
            Permission::findOrCreate($permission, 'web');
            $this->assertNotContains($permission, $registry->defaultPermissionsFor('superAdmin'));
            $this->assertFalse($agent->can($permission));
            $agent->givePermissionTo($permission);
            $this->assertTrue($agent->can($permission));
            $agent->revokePermissionTo($permission);
            $this->assertFalse($agent->can($permission));
        }
    }

    public function test_attribution_locale_avec_confirmation_et_conservation_des_autres_droits(): void
    {
        $guichet = Role::findOrCreate('caissier', 'web');
        $compta = Role::findOrCreate('comptable', 'web');
        $autre = Role::findOrCreate('secretaire', 'web');
        $droits = [RembourserTropPercu::DROIT, DateOperationCaisse::ANTIDATER, DateOperationCaisse::CLOTURE];
        foreach (['usat', 'islg'] as $tenant) {
            $avant = $guichet->permissions()->pluck('name')->all();
            config(['app.tenant_code' => $tenant]);
            $commande = 'caisse:habiliter --instance='.$tenant;
            $this->artisan('caisse:habiliter --instance=presentation --appliquer')->assertFailed();
            $this->artisan($commande)->assertSuccessful();
            $this->assertEqualsCanonicalizing($avant, $guichet->permissions()->pluck('name')->all());
            $this->artisan($commande.' --appliquer')->assertSuccessful();
            $this->artisan($commande.' --appliquer')->assertSuccessful();
            $this->assertEqualsCanonicalizing(array_unique([...$avant, $droits[0]]), $guichet->permissions()->pluck('name')->all());
            $this->assertEmpty(array_diff($droits, $compta->permissions()->pluck('name')->all()));
            $this->assertEmpty(array_intersect($droits, $autre->permissions()->pluck('name')->all()));
            $this->assertEmpty(array_diff($droits, app(ExtensionsDeRole::class)->pour('comptable')));
        }
    }
}
