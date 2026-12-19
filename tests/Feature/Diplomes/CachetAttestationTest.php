<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\AttestationDiplome;
use App\Support\CodeQr;
use Tests\TestCase;

final class CachetAttestationTest extends TestCase
{
    public function test_seul_un_original_affiche_le_code_de_verification_et_sa_reference(): void
    {
        $url = AttestationDiplome::urlVerification(str_repeat('a', 64));
        $code = app(CodeQr::class)->svg($url, 320);
        $this->assertNotEmpty($code);
        $numero = 'AUT-2026-000018';
        foreach ([true, false] as $brouillon) {
            $html = view('esbtp.diplomes.modeles.cev', compact('code', 'numero', 'brouillon'))->render();
            $this->assertStringContainsString('CEV · KLASSCI', $html);
            $this->assertSame(!$brouillon, str_contains($html, $code));
            $this->assertSame(!$brouillon, str_contains($html, $numero));
            $this->assertSame($brouillon, str_contains($html, 'Sans valeur officielle'));
        }
    }
}
