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
        $this->post("$url/apercu", $input)->assertOk()->assertSee('2026-2027 · Courante');
        $this->post("$url/inscription", ['student' => 1]);
        $this->get($url)->assertSee('Simuler l’invitation');
        $this->post("$url/personnel", ['staff' => 'Comptable']);
        file_put_contents(public_path('bilan.html'), $this->get($url)->assertOk()->assertSee('Bâtiment 1A')->getContent());
        $view = file_get_contents(resource_path('views/esbtp/lmd/jurys/index.blade.php'));
        $css = \Illuminate\Support\Str::between($view, '<style>', '</style>');
        $hero = \Illuminate\Support\Str::before(\Illuminate\Support\Str::after($view, "@section('content')"), "@include('esbtp.lmd.partials.premium-filters'");
        $html = \Illuminate\Support\Facades\Blade::render($hero, [
            'annee' => (object) ['display_name' => '2025-2026'],
            'kpis' => ['total' => 3, 'preparation' => 1, 'en_cours' => 1, 'publies' => 1],
        ]);
        $this->assertStringContainsString('Jurys de délibération', $html);
        file_put_contents(public_path('jury.html'), '<!DOCTYPE html><meta charset="utf-8"><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css"><link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"><style>'.$css.'</style>'.$html);
    }
}
