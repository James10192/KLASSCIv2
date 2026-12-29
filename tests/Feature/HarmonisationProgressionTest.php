<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class HarmonisationProgressionTest extends TestCase
{
    public function test_annees_homonymes_et_jurys_semestriels_restent_distincts(): void
    {
        $base = [
            'annee' => 54, 'periode' => '2026-2027', 'semestre' => null,
            'departement' => 'Sciences', 'termine' => false, 'total' => 4, 'valides' => 2,
        ];
        $jurys = [
            $base,
            ['departement' => 'Lettres', 'termine' => true, 'valides' => 4] + $base,
            ['annee' => 55] + $base,
            ['semestre' => 1] + $base,
        ];
        $html = view('esbtp.lmd.harmonisation.progression', compact('jurys'))->render();
        $this->assertSame(3, substr_count($html, '<progress '));
        foreach (['(n° 54)', '(n° 55)', '1 / 2 terminés', '2 propositions en attente', 'Semestre 1', 'Lettres'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertSame('', trim(view('esbtp.lmd.harmonisation.progression', ['jurys' => []])->render()));
    }
}
