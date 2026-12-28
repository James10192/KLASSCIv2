<?php

namespace Tests\Feature\Onboarding;

use App\Domain\Assistant\Consommation\JournalDeConsommation;
use App\Domain\Assistant\Fournisseurs\EvenementModele;
use App\Domain\Assistant\Modeles\ModeleIa;
use App\Domain\Assistant\Routage\Decision;
use App\Domain\Assistant\Routage\Routeur;
use App\Models\User;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

class CapturesJuryTest extends TestCase
{
    private function loginDemo(bool $admin): void
    {
        config(['app.tenant_code' => 'presentation', 'session.driver' => 'array']);
        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $user = \Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes(['id' => 42]);
        $user->shouldReceive('hasRole')->with('superAdmin')->andReturn($admin);
        $user->shouldReceive('can')->andReturn(true);
        $this->actingAs($user);
        \Illuminate\Support\Facades\Gate::shouldReceive('check')->andReturnUsing(fn ($ability) => in_array($ability, ['module.lmd.access', 'lmd.harmonisation.view', 'lmd.jury.preside'], true));
    }

    public function test_demo_works_without_business_tables_or_real_assistant(): void
    {
        $this->loginDemo(true);
        $url = '/onboarding/demo';
        file_put_contents(public_path('depart.html'), $this->get($url)->assertOk()->assertSee('BTS et LMD')->getContent());
        $this->post("$url/mode", ['mode' => 'mixte'])->assertRedirect();
        file_put_contents(public_path('formation.html'), $this->get("$url?branche=bts")->assertOk()->assertSee('demo/apercu')->getContent());
        $input = ['branche' => 'bts', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'filiere' => 'Bâtiment', 'code_filiere' => 'BAT', 'niveau' => '1A', 'classe' => 'Bâtiment 1A', 'code_classe' => 'BAT-1A', 'places' => 25];
        $this->post("$url/apercu", $input)->assertOk()->assertSee('demo/confirmer');
        $this->post("$url/confirmer", ['ticket' => session('demo_nanan_42.ticket')])->assertRedirect();
        $this->get($url)->assertSee('Simuler l’inscription');
        $this->post("$url/inscription", ['student' => 1]);
        file_put_contents(public_path('personnel.html'), $this->get($url)->assertOk()->assertSee('Simuler l’invitation')->getContent());
    }
}
