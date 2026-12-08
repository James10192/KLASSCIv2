<?php

namespace Tests\Feature\Settings;

use App\Helpers\InstallationHelper;
use App\Models\Setting;
use App\Models\User;
use App\Support\ReceiptPrintProfile;
use App\Support\ReceiptPrintSettings;
use App\Support\ReceiptTemplate;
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
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), [])->assertJsonValidationErrors('receipt_template');
        $payload = ['receipt_template' => 'modern'];
        foreach ($values as $key => $value) {
            $payload['setting_receipt_print_'.$key] = $value;
        }
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-preview'), $payload)
            ->assertOk()->assertHeader('X-Receipt-Pages', '1')->assertHeader('X-Receipt-Adaptation', '0')->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseMissing('settings', ['key' => ReceiptPrintSettings::PROFILE]);
        $this->actingAs($user)->postJson(route('esbtp.settings.receipt-print'), $payload)->assertOk()->assertJsonPath('pages', 1)->assertJsonPath('adaptation', 0);
        $this->assertSame((float) $values['font_student'], app(ReceiptPrintSettings::class)->read()->valeurs()['font_student']);
        $this->assertSame(1, Setting::where('key', 'like', 'receipt_print_%')->count());
        $this->assertDatabaseHas('settings', ['key' => ReceiptPrintSettings::PROFILE, 'type' => 'json']);
        $this->assertDatabaseHas('settings_backups', ['backup_type' => 'automatic', 'created_by' => $user->id]);
        $this->assertSame(array_map('floatval', $values), app(ReceiptPrintSettings::class)->read()->valeurs());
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
        $this->assertSame(array_map('floatval', $values), app(ReceiptPrintSettings::class)->read()->valeurs());
    }

    public function test_choisir_le_classique_puis_revenir_au_moderne_sans_perdre_les_preferences(): void
    {
        Role::findOrCreate('superAdmin', 'web');
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        $user->assignRole('superAdmin');
        InstallationHelper::flushCachedStatus();
        Permission::findOrCreate('settings.pdf.manage', 'web');
        $user->givePermissionTo('settings.pdf.manage');
        $this->actingAs($user);

        // Profil moderne enregistré avant l'arrivée du modèle classique.
        $moderne = array_replace(ReceiptPrintSettings::defaults(), ['font_student' => 10]);
        Setting::create(['key' => ReceiptPrintSettings::PROFILE, 'value' => json_encode($moderne), 'type' => 'json', 'group' => 'comptabilite', 'category' => 'comptabilite', 'is_active' => true]);
        $this->assertSame(ReceiptTemplate::Modern, $this->profil()->active);

        $classique = array_replace(ReceiptPrintSettings::defaults(ReceiptTemplate::Classic), ['font_student' => 9]);
        $this->postJson(route('esbtp.settings.receipt-print'), $this->payload('classic', ['font_amount' => 18] + $classique))
            ->assertUnprocessable()->assertJsonValidationErrors('setting_receipt_print_font_amount');
        $this->postJson(route('esbtp.settings.receipt-print'), $this->payload('../classic', $classique))
            ->assertUnprocessable()->assertJsonValidationErrors('receipt_template');
        $this->postJson(route('esbtp.settings.receipt-preview'), $this->payload('classic', $classique))
            ->assertOk()->assertHeader('X-Receipt-Pages', '1')->assertHeader('X-Receipt-Adaptation', '0');
        $this->assertSame(ReceiptTemplate::Modern, $this->profil()->active);

        $this->postJson(route('esbtp.settings.receipt-print'), $this->payload('classic', $classique))->assertOk()->assertJsonPath('template', 'classic');
        $this->assertSame(ReceiptTemplate::Classic, $this->profil()->active);
        $this->assertSame(9.0, $this->profil()->valeurs()['font_student']);
        $this->assertSame(10.0, $this->profil()->valeurs(ReceiptTemplate::Modern)['font_student']);

        $this->postJson(route('esbtp.settings.receipt-print'), $this->payload('modern', $moderne))->assertOk();
        $this->assertSame(ReceiptTemplate::Modern, $this->profil()->active);
        $this->assertSame(9.0, $this->profil()->valeurs(ReceiptTemplate::Classic)['font_student']);

        // La sauvegarde prise avant ce dernier enregistrement rendrait le classique
        // actif. Restaurer ici viderait la table par TRUNCATE, hors transaction.
        $backup = \App\Models\SettingsBackup::where('created_by', $user->id)->latest('id')->firstOrFail();
        $sauvegarde = ReceiptPrintProfile::decode(collect($backup->settings_data)->firstWhere('key', ReceiptPrintSettings::PROFILE)['value']);
        $this->assertSame(ReceiptTemplate::Classic, $sauvegarde->active);
    }

    private function profil(): ReceiptPrintProfile
    {
        return app(ReceiptPrintSettings::class)->read();
    }

    private function payload(string $template, array $values): array
    {
        $payload = ['receipt_template' => $template];
        foreach ($values as $key => $value) {
            $payload['setting_receipt_print_'.$key] = $value;
        }

        return $payload;
    }
}
