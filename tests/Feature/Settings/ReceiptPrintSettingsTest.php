<?php

namespace Tests\Feature\Settings;

use App\Helpers\InstallationHelper;
use App\Models\Setting;
use App\Models\User;
use App\Support\ReceiptPrintSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class ReceiptPrintSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_bornes_et_enregistrement_du_profil(): void
    {
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');
        InstallationHelper::flushCachedStatus();
        foreach (['admin.access', 'system.manage', 'settings.pdf.manage'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        $user->givePermissionTo(['admin.access', 'system.manage']);
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), [])->assertForbidden();
        $this->actingAs($user)->putJson(route('esbtp.settings.update'), ['setting_receipt_print_font_student' => 14])->assertStatus(422);
        $user->givePermissionTo('settings.pdf.manage');
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), ['setting_receipt_print_signature_space' => 14])->assertUnprocessable();
        $this->assertDatabaseMissing('settings', ['key' => 'receipt_print_signature_space']);

        $values = ReceiptPrintSettings::minimumLisible(ReceiptPrintSettings::defaults());
        $payload = [];
        foreach ($values as $key => $value) {
            $payload['setting_receipt_print_'.$key] = $value;
        }
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-preview'), $payload)
            ->assertOk()->assertHeader('X-Receipt-Pages', '1')->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseMissing('settings', ['key' => 'receipt_print_font_student']);
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), $payload)->assertOk()->assertJsonPath('pages', 1);
        $this->assertSame((float) $values['font_student'], app(ReceiptPrintSettings::class)->read()['font_student']);
        $this->assertDatabaseHas('settings', ['key' => 'receipt_print_font_student', 'value' => (string) $values['font_student']]);
    }
}
