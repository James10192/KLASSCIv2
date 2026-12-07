<?php

namespace Tests\Unit\Services;

use App\Services\OrganismesFinanceursService;
use LogicException;
use Tests\TestCase;

class OrganismesFinanceursServiceTest extends TestCase
{
    public function test_la_selection_pour_ecriture_exige_une_transaction(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('La sélection du financeur exige une transaction active.');

        (new OrganismesFinanceursService())->organismeActifPourEcriture(1);
    }
}
