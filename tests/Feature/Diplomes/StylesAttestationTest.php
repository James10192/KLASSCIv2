<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\RenduDiplome;
use App\Domain\Diplomes\StylesAttestation;
use Tests\TestCase;

final class StylesAttestationTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_les_deux_attestations_acceptent_chaque_style_sur_une_page(): void
    {
        $rendu = app(RenduDiplome::class);
        foreach (['authenticite', 'diplome'] as $type) {
            $base = [
                'etablissement' => 'Institut de formation fictif',
                'fonction' => 'Direction générale',
                'signataire' => 'Signataire fictif',
                'ville' => 'Ville exemple',
                'entete' => 'Département des sciences',
                'pied' => null,
                'mentions' => 'Document de test',
            ] + ConfigurationModele::initiale($type);
            foreach (array_keys(StylesAttestation::STYLES) as $style) {
                gc_collect_cycles();
                $config = StylesAttestation::appliquer($type, $style, $base);
                $this->assertSame($base['etablissement'], $config['etablissement']);
                $modele = (new ModeleDiplome)->forceFill([
                    'type' => $type, 'instance' => ModeleDiplome::instance(),
                    'configuration' => $config, 'actif' => true, 'publie_le' => now(),
                ]);
                $this->assertStringStartsWith('%PDF-', $rendu->exemple($modele));
                $modele->configuration = ['position_cev' => 'droite', 'titre_avis' => 'Information'] + $config;
                $pdf = $rendu->pdf($modele, [
                    'nom' => 'EXEMPLE', 'prenoms' => 'Marie', 'diplome' => 'Master',
                    'date_jury' => '23/05/2025', 'date_emission' => '24/05/2025',
                ], 'TEST-001', 'https://example.org/verification/test');
                $this->assertStringStartsWith('%PDF-', $pdf);
            }
        }
    }
}
