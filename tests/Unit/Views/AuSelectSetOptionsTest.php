<?php

namespace Tests\Unit\Views;

use Tests\TestCase;

class AuSelectSetOptionsTest extends TestCase
{
    public function test_au_select_exposes_set_options(): void
    {
        $source = file_get_contents(resource_path('views/components/au-select.blade.php'));

        $this->assertStringContainsString('setOptions(items, selectedValue', $source);
        $this->assertStringContainsString("native.innerHTML = ''", $source);
    }

    public function test_payment_create_uses_set_options_instead_of_native_options(): void
    {
        $source = file_get_contents(resource_path('views/esbtp/paiements/create.blade.php'));

        $this->assertStringContainsString('setOptions(', $source);
        $this->assertStringContainsString("@include('esbtp.paiements.partials._caisse-inscription-picker')", $source);
        $picker = file_get_contents(resource_path('views/esbtp/paiements/partials/_caisse-inscription-picker.blade.php'));
        $this->assertStringContainsString("route('esbtp.api.caisse.inscriptions')", $picker);
        $this->assertStringContainsString('caisseInscriptionPicker', $source);
        $this->assertStringNotContainsString('new Option(', $source);
        $this->assertStringNotContainsString('$inscriptionSelect', $source);
        $this->assertStringNotContainsString('pc-select-field', $source);
        $this->assertStringNotContainsString('->limit(10)', $source);
    }

    public function test_au_select_menu_suit_le_champ_sans_detruire_les_lignes_au_clic(): void
    {
        $source = file_get_contents(resource_path('views/components/au-select.blade.php'));

        $this->assertStringContainsString("opt.value + '|' + opt.label", $source);
        $this->assertStringNotContainsString("opt.value + ':' + idx", $source);
        $this->assertStringContainsString('this._menuWidth = layoutWidth < 768 ? viewportWidth : Math.min(triggerRect.width, viewportWidth)', $source);
        $this->assertStringContainsString('document.documentElement.clientWidth', $source);
    }
}
