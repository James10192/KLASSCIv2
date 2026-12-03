<?php

namespace Tests\Unit\Services;

use App\Services\Finances\PriseEnChargeHistorique;
use PHPUnit\Framework\TestCase;

class PriseEnChargeHistoriqueTest extends TestCase
{
    public function test_les_modes_historiques_sont_rattaches_sans_deviner(): void
    {
        foreach (['mairie', 'Prise en charge – Mairie', 'PRISE_EN_CHARGE_MAIRIE'] as $mode) {
            $this->assertSame('mairie', PriseEnChargeHistorique::codePourMode($mode));
        }
        foreach (['conseil_regional', 'Conseil régional', 'Prise en charge – Conseil régional'] as $mode) {
            $this->assertSame('conseil_regional', PriseEnChargeHistorique::codePourMode($mode));
        }

        foreach ([null, '', 'Espèces', 'wave', 'ONG partenaire', 'avoir', 'prise_en_charge'] as $mode) {
            $this->assertNull(PriseEnChargeHistorique::codePourMode($mode));
        }
    }

    public function test_les_organismes_de_reprise_ne_sont_pas_un_catalogue_fige(): void
    {
        $this->assertSame(['mairie', 'conseil_regional'], array_keys(PriseEnChargeHistorique::organismesParCode()));
        $this->assertSame('prise_en_charge', PriseEnChargeHistorique::MODE_GENERIQUE);
    }
}
