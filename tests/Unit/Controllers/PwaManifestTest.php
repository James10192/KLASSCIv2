<?php

namespace Tests\Unit\Controllers;

use App\Http\Controllers\PwaController;
use App\Models\User;
use App\Services\Mobile\MobileProfileResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PwaManifestTest extends TestCase
{
    private function reglages(string $nom, string $sigle, string $couleur): void
    {
        // Attentes strictes : une lecture d'un autre réglage fait échouer le test.
        Cache::shouldReceive('get')->once()->with('setting_school_name')->andReturn($nom);
        Cache::shouldReceive('get')->once()->with('setting_school_acronym')->andReturn($sigle);
        Cache::shouldReceive('get')->once()->with('setting_pdf_primary_color')->andReturn($couleur);
    }

    public function test_manifest_anonyme_ne_lit_que_trois_reglages(): void
    {
        $this->reglages('École de test', 'EDT', '#123ABC');
        Auth::shouldReceive('check')->once()->andReturn(false);
        $resolver = $this->mock(MobileProfileResolver::class);
        $resolver->shouldNotReceive('resolve');

        $response = (new PwaController)->manifest(Request::create('/manifest.webmanifest'), $resolver);
        $manifest = $response->getData(true);
        $this->assertSame('École de test', $manifest['name']);
        $this->assertSame('EDT', $manifest['short_name']);
        $this->assertSame('#123ABC', $manifest['theme_color']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('/', $manifest['id']);
        $this->assertCount(3, $manifest['icons']);
        $this->assertSame('application/manifest+json', $response->headers->get('Content-Type'));
        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertSame('3600', (string) $response->headers->getCacheControlDirective('max-age'));
        $this->assertContains('Cookie', $response->getVary());
    }

    public function test_manifest_connecte_conserve_le_profil_et_les_replis(): void
    {
        $this->reglages('  ', '', 'invalide');
        $user = new User;
        Auth::shouldReceive('check')->once()->andReturn(true);
        Auth::shouldReceive('user')->once()->andReturn($user);
        $resolver = $this->mock(MobileProfileResolver::class);
        $resolver->shouldReceive('resolve')->once()->with($user)->andReturn(MobileProfileResolver::CAISSIER);

        $response = (new PwaController)->manifest(Request::create('/manifest.webmanifest'), $resolver);
        $manifest = $response->getData(true);
        $this->assertSame('KLASSCI', $manifest['name']);
        $this->assertSame('KLASSCI', $manifest['short_name']);
        $this->assertSame('#0453cb', $manifest['theme_color']);
        $this->assertSame('/dashboard?profil=caissier', $manifest['start_url']);
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-cache'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
        $this->assertContains('Cookie', $response->getVary());
    }
}
