<?php

namespace Tests\Unit\Services\LMD;

use App\Services\LMD\LmdRetainedAggregateVerifier;
use LogicException;
use PHPUnit\Framework\TestCase;

class LmdRetainedAggregateVerifierTest extends TestCase
{
    private function reference(): object
    {
        return json_decode(json_encode([
            'subjects' => [
                ['id' => 1, 'reference_lmd' => ['ue_id' => 1, 'credit_ue' => 6, 'coefficient_ecue' => 2]],
                ['id' => 2, 'reference_lmd' => ['ue_id' => 1, 'credit_ue' => 6, 'coefficient_ecue' => 1]],
                ['id' => 3, 'reference_lmd' => ['ue_id' => 2, 'credit_ue' => 4, 'coefficient_ecue' => 1]],
            ],
            'regles_observees' => ['validation' => 10, 'compensation_inter_ue' => true, 'minimum_inter_ue' => 8],
        ], JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
    }

    private function notes(): array
    {
        return [
            ['matiere_id' => 1, 'note' => 15.0], ['matiere_id' => 2, 'note' => 0.0],
            ['matiere_id' => 3, 'note' => 12.0],
        ];
    }

    public function test_recalcule_avec_zero_et_coefficients_conserves(): void
    {
        $v = LmdRetainedAggregateVerifier::depuisReference($this->reference());
        $resultat = $v->verifier($this->notes(), (object) [
            'moyenne_generale' => '10.80', 'credits_capitalises' => 10, 'credits_totaux' => 10,
        ]);
        self::assertSame(10.8, $resultat['moyenne']);
        self::assertSame(10, $resultat['credits_obtenus']);
        self::assertSame(10, $resultat['credits_attendus']);
    }

    public function test_compensation_et_arrondi_intermediaire(): void
    {
        $r = $this->reference();
        $notes = $this->notes();
        $notes[0]['note'] = 13.0; // UE1 = 8,67 ; UE2 = 12 ; MGA = 10,00.
        $v = LmdRetainedAggregateVerifier::depuisReference($r);
        self::assertSame(10.0, $v->recalculer($notes)['moyenne']);
        self::assertSame(10, $v->recalculer($notes)['credits_obtenus']);
        $r->regles_observees->compensation_inter_ue = false;
        self::assertSame(4, LmdRetainedAggregateVerifier::depuisReference($r)->recalculer($notes)['credits_obtenus']);
    }

    public function test_refuse_bulletin_divergent(): void
    {
        $this->expectException(LogicException::class);
        LmdRetainedAggregateVerifier::depuisReference($this->reference())->verifier($this->notes(), (object) [
            'moyenne_generale' => 10.8, 'credits_capitalises' => 4, 'credits_totaux' => 10,
        ]);
    }

    public function test_refuse_note_absente(): void
    {
        $notes = $this->notes();
        $notes[1]['note'] = null;
        $this->expectException(LogicException::class);
        LmdRetainedAggregateVerifier::depuisReference($this->reference())->recalculer($notes);
    }

    public function test_reference_sans_coefficients_ne_certifie_rien(): void
    {
        $r = $this->reference();
        foreach ($r->subjects as $matiere) {
            unset($matiere->reference_lmd);
        }
        self::assertNull(LmdRetainedAggregateVerifier::depuisReference($r));
    }

    public function test_refuse_reference_partielle(): void
    {
        $r = $this->reference();
        unset($r->subjects[1]->reference_lmd);
        $this->expectException(LogicException::class);
        LmdRetainedAggregateVerifier::depuisReference($r);
    }
}
