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
        $this->assertDatabaseMissing('settings', ['key' => ReceiptPrintSettings::PROFILE]);

        $values = ReceiptPrintSettings::minimumLisible(ReceiptPrintSettings::defaults());
        $payload = [];
        foreach ($values as $key => $value) {
            $payload['setting_receipt_print_'.$key] = $value;
        }
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-preview'), $payload)
            ->assertOk()->assertHeader('X-Receipt-Pages', '1')->assertHeader('X-Receipt-Adaptation', '0')->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseMissing('settings', ['key' => ReceiptPrintSettings::PROFILE]);
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), $payload)->assertOk()->assertJsonPath('pages', 1)->assertJsonPath('adaptation', 0);
        $this->assertSame((float) $values['font_student'], app(ReceiptPrintSettings::class)->read()['font_student']);
        $this->assertSame(1, Setting::where('key', 'like', 'receipt_print_%')->count());
        $this->assertDatabaseHas('settings', ['key' => ReceiptPrintSettings::PROFILE, 'type' => 'json']);
        $this->assertDatabaseHas('settings_backups', ['backup_type' => 'automatic', 'created_by' => $user->id]);
        $this->assertSame(array_map('floatval', $values), app(ReceiptPrintSettings::class)->read());
        $profile = Setting::where('key', ReceiptPrintSettings::PROFILE)->firstOrFail();
        $user->revokePermissionTo('settings.pdf.manage');
        $this->actingAs($user)->postJson(route('esbtp.settings.reset', $profile->id))->assertStatus(422);
        $this->actingAs($user)->deleteJson(route('esbtp.settings.destroy', $profile->id))->assertStatus(422);
        $this->actingAs($user)->deleteJson(route('esbtp.settings.backup.delete', $profile->id))->assertStatus(422);
        $backup = \App\Models\SettingsBackup::where('created_by', $user->id)->latest('id')->firstOrFail();
        $this->actingAs($user)->postJson(route('esbtp.settings.restore', $backup->id))->assertForbidden();
        $this->assertDatabaseHas('settings', ['key' => ReceiptPrintSettings::PROFILE, 'value' => $profile->value]);

        $upload = \Illuminate\Http\UploadedFile::fake()->createWithContent('reglages.json', json_encode(['settings' => [[
            'key' => ReceiptPrintSettings::PROFILE, 'value' => '{"signature_space":1}', 'type' => 'json',
        ]]]));
        $this->actingAs($user)->post(route('esbtp.settings.import'), ['settings_file' => $upload])->assertForbidden();
        $user->givePermissionTo('settings.pdf.manage');
        $this->actingAs($user)->post(route('esbtp.settings.import'), ['settings_file' => $upload])->assertStatus(422);
        $this->assertSame(array_map('floatval', $values), app(ReceiptPrintSettings::class)->read());
    }
}
