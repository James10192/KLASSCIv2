<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MoyennesZeroFormContractTest extends TestCase
{
    public function test_la_saisie_par_matiere_ne_remplace_pas_un_zero_par_un_repli(): void
    {
        $view = file_get_contents(__DIR__.'/../../resources/views/esbtp/resultats/classe-edit.blade.php');

        self::assertStringContainsString("moyenne ?? moyenneCalculee ?? ''", $view);
        self::assertStringNotContainsString("moyenne || moyenneCalculee || ''", $view);
    }

    public function test_la_saisie_individuelle_ne_masque_pas_un_zero(): void
    {
        $view = file_get_contents(__DIR__.'/../../resources/views/esbtp/resultats/moyennes-preview.blade.php');

        self::assertStringContainsString("\$existingMoyenne !== null ? number_format(\$existingMoyenne, 2, '.', '') : ''", $view);
    }
}
