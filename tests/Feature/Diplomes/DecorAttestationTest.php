<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\DecorAttestation;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class DecorAttestationTest extends TestCase
{
    public function test_le_filigrane_reprend_les_reglages_pdf_et_conserve_la_rotation_nulle(): void
    {
        $config = DecorAttestation::defauts([
            'watermark' => 'École de démonstration',
            'watermark_opacity' => .12,
            'watermark_rotation' => 0,
        ]);
        $this->assertSame(12, $config['opacite_filigrane']);
        $this->assertSame(0, $config['angle_filigrane']);
        $this->assertTrue(Validator::make($config, DecorAttestation::regles())->passes());
        $html = view('esbtp.diplomes.modeles.filigrane', ['config' => $config, 'brouillon' => true])->render();
        $this->assertStringContainsString('École de démonstration', $html);
        $this->assertStringContainsString('opacity:0.12', $html);
        $this->assertSame('', trim(view('esbtp.diplomes.modeles.filigrane', ['config' => []])->render()));
    }

    public function test_le_decor_refuse_les_valeurs_incompatibles_avec_le_document(): void
    {
        $valeurs = [
            'retrait_cadre' => 90, 'epaisseur_cadre' => -3, 'angle_filigrane' => 91,
            'opacite_filigrane' => 100, 'motif_cadre' => 'inconnu',
            'couleur_filigrane' => 'rouge', 'filigrane' => '<b>texte</b>',
        ];
        $this->assertEqualsCanonicalizing(array_keys($valeurs), Validator::make($valeurs, DecorAttestation::regles())->errors()->keys());
    }
}
