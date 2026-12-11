<?php

namespace Tests\Unit;

use App\Services\Reinscription\SyntheseMoyennesReinscription;
use PHPUnit\Framework\TestCase;

final class SyntheseMoyennesReinscriptionTest extends TestCase
{
    public function test_distinction_annuelle_et_decision_s2(): void
    {
        $s = SyntheseMoyennesReinscription::depuisAnalyse([
            'moyenne_generale' => 10.82,
            'moyenne_source' => 'bulletin_semestre2',
            'moyennes_semestres' => ['moyenne' => 10.19, 'semestre1' => 8.92, 'semestre2' => 10.82, 'poids' => ['semester1' => 1, 'semester2' => 2]],
        ], 0);
        self::assertTrue($s['decision_disponible']);
        self::assertSame(10.82, $s['moyenne_decision']);
        self::assertSame(10.19, $s['moyenne_annuelle']);
    }

    public function test_zero_reel_et_moyenne_absente_ne_sont_pas_confondus(): void
    {
        $zero = SyntheseMoyennesReinscription::depuisAnalyse(['moyenne_generale' => 0, 'moyenne_source' => 'notes_brutes'], 1);
        self::assertTrue($zero['decision_disponible']);
        self::assertSame(0.0, $zero['moyenne_decision']);

        $absente = SyntheseMoyennesReinscription::depuisAnalyse(['moyenne_generale' => null, 'moyenne_source' => 'bulletin_incomplet'], 5);
        self::assertFalse($absente['decision_disponible']);
        self::assertNull($absente['moyenne_decision']);

        $sansNote = SyntheseMoyennesReinscription::depuisAnalyse(['moyenne_generale' => 0, 'moyenne_source' => 'lmd_notes_brutes'], 0);
        self::assertFalse($sansNote['decision_disponible']);
    }
}
