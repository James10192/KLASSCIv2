<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\StylesAttestation;
use App\Helpers\SettingsHelper;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class IdentiteModeleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_identite_de_l_instance_dans_les_deux_styles_et_version_figee(): void
    {
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class]);
        $agent = User::factory()->create();
        foreach (['system.manage', 'diplomes.templates'] as $droit) {
            $agent->givePermissionTo(Permission::findOrCreate($droit, 'web'));
        }
        $this->actingAs($agent);
        $this->putJson(route('esbtp.settings.update'), ['setting_school_subtitle' => str_repeat('X', 201)])->assertStatus(422);
        $this->put(route('esbtp.settings.update'), ['setting_school_subtitle' => 'Arts et sciences'])->assertSessionHasNoErrors();
        $this->assertSame('Arts et sciences', SettingsHelper::getSchoolInfo()['subtitle']);
        Storage::fake('local');
        Storage::fake('public')->put('logos/ecole.png', UploadedFile::fake()->image('ecole.png', 100, 40)->get());
        foreach (['school_name' => 'École des Arts', 'school_logo' => 'logos/ecole.png', 'pdf_primary_color' => '#832446', 'pdf_accent_color' => '#ABBCCD', 'pdf_watermark' => 'EXEMPLE'] as $cle => $valeur) {
            SettingsHelper::setOrCreate($cle, $valeur, 'pdf', 'string');
        }
        foreach (['authenticite' => 'institutionnel', 'diplome' => 'ornemental'] as $type => $style) {
            $config = StylesAttestation::appliquer($type, $style, ConfigurationModele::initiale($type));
            $this->assertSame('#832446', $config['couleur']);
            $this->assertSame('#ABBCCD', $config['accent_cadre']);
            $this->assertSame('EXEMPLE', $config['filigrane']);
            $this->assertSame('École des Arts', $config['etablissement']);
            $this->assertSame('Arts et sciences', $config['entete']);
            $this->postJson(route('esbtp.diplomes.modeles.store'), compact('type', 'config') + ['import_logo' => 1])->assertCreated();
            $modele = ModeleDiplome::where('type', $type)->latest('id')->firstOrFail();
            $this->assertNotEmpty($modele->configuration['logo']);
            $this->postJson(route('esbtp.diplomes.modeles.apercu', $modele))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        SettingsHelper::setOrCreate('school_name', 'Nouvelle école', 'pdf', 'string');
        $this->assertSame('École des Arts', $modele->fresh()->configuration['etablissement']);
    }
}
