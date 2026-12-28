<?php

namespace Tests\Feature\Onboarding;

use App\Models\User;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class DemonstrationTest extends TestCase
{
    private function loginDemo(bool $admin): void
    {
        config(['app.tenant_code' => 'presentation', 'session.driver' => 'array']);
        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $user = \Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes(['id' => 42]);
        $user->shouldReceive('hasRole')->with('superAdmin')->andReturn($admin);
        $this->actingAs($user);
    }

    public function test_no_access_for_staff_or_other_tenants(): void
    {
        $this->loginDemo(false);
        $this->getJson('/onboarding/demo')->assertForbidden();
        $this->loginDemo(true);
        config(['app.tenant_code' => 'other']);
        $this->postJson('/onboarding/demo/mode', ['mode' => 'bts'])->assertForbidden();
    }

    public function test_lmd_draft_resumes_and_both_optional_steps_can_be_skipped(): void
    {
        $this->loginDemo(true);
        $url = '/onboarding/demo';
        $this->post("$url/mode", ['mode' => 'lmd']);
        $input = ['branche' => 'lmd', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'domaine' => 'Sciences', 'code_domaine' => 'ST', 'mention' => 'Informatique', 'code_mention' => 'INFO',
            'niveau' => 'LMD-L1', 'classe' => 'Informatique L1', 'code_classe' => 'INFO-L1', 'places' => 30];
        $this->post("$url/brouillon", $input + ['quitter' => 1])->assertRedirect(route('esbtp.settings.index'));
        $this->get($url)->assertSee('Informatique L1')->assertDontSee('onboarding/academique/apercu');
        $this->post("$url/apercu", $input)->assertOk()->assertSee('Tronc commun');
        $this->post("$url/confirmer", ['ticket' => session('demo_nanan_42.ticket')])->assertRedirect();
        $this->post("$url/inscription");
        $this->post("$url/personnel", ['skip' => 1, 'staff' => 'Comptable']);
        $this->get($url)->assertSee('Reportée')->assertDontSee('Comptable');
        $this->post("$url/finish")->assertRedirect(route('dashboard'))->assertSessionMissing('demo_nanan_42');
    }

    public function test_demo_works_without_business_tables_or_real_assistant(): void
    {
        $this->loginDemo(true);
        $url = '/onboarding/demo';
        $this->get($url)->assertOk()->assertSee('BTS et LMD')->assertDontSee('ast-launcher" x-ref', false);
        $this->post("$url/mode", ['mode' => 'mixte'])->assertRedirect();
        $this->get("$url?branche=bts")->assertOk()->assertSee('demo/apercu');
        $input = ['branche' => 'bts', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'filiere' => 'Bâtiment', 'code_filiere' => 'BAT', 'niveau' => '1A', 'classe' => 'Bâtiment 1A', 'code_classe' => 'BAT-1A', 'places' => 25];
        $this->post("$url/apercu", $input)->assertOk()->assertSee('demo/confirmer');
        $this->post("$url/confirmer", ['ticket' => session('demo_nanan_42.ticket')])->assertRedirect();
        $this->get($url)->assertSee('Simuler l’inscription');
        $this->post("$url/inscription", ['student' => 1]);
        $this->get($url)->assertSee('Simuler l’invitation');
        $this->post("$url/personnel", ['staff' => 'Comptable']);
        $this->get($url)->assertSee('Bâtiment 1A')->assertSee('Comptable')->assertSee('À compléter');
        $this->post("$url/reset")->assertSessionMissing('demo_nanan_42');
    }
}
