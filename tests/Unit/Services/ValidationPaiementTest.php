<?php

namespace Tests\Unit\Services;

use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\WorkflowNextStepResolver;
use PHPUnit\Framework\TestCase;

class ValidationPaiementTest extends TestCase
{
    public function test_le_conseil_de_validation_respecte_la_separation_et_la_derogation(): void
    {
        $workflow = new WorkflowNextStepResolver();
        foreach ([false, true] as $derogation) {
            $agent = $this->createMock(User::class);
            $agent->method('__get')->with('id')->willReturn(42);
            $agent->method('can')->willReturnCallback(
                static fn ($permission) => $permission !== 'paiements.validate.self_override' || $derogation
            );

            self::assertTrue(ESBTPPaiement::respecteSeparationValidation($agent, 41));
            self::assertTrue(ESBTPPaiement::respecteSeparationValidation($agent, null));
            self::assertSame($derogation, ESBTPPaiement::respecteSeparationValidation($agent, 42));
            self::assertSame($derogation, $workflow->actorCanDoNextStep('paiement.created', $agent));
        }
    }
}
