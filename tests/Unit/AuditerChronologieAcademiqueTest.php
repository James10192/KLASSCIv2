<?php

namespace Tests\Unit;

use App\Console\Commands\AuditerChronologieAcademique as Audit;
use PHPUnit\Framework\TestCase;

final class AuditerChronologieAcademiqueTest extends TestCase
{
    public function test_les_dates_priment_sur_les_identifiants_et_les_conflits_sont_signales(): void
    {
        $codes = [];
        $emit = function ($code) use (&$codes) {
            $codes[] = $code;
        };
        $past = (object) ['id' => 9, 'name' => 'A', 'is_current' => false,
            'start_date' => '2023-09-01', 'end_date' => '2024-10-01'];
        $current = (object) ['id' => 1, 'name' => 'B', 'is_current' => true,
            'start_date' => '2024-09-01', 'end_date' => '2025-07-01'];
        $reference = Audit::calendar([$current, $past], $emit);
        self::assertSame('2024-09-01', $reference);
        self::assertSame(['chevauchement'], $codes);
        $row = (object) ['class_id' => 5, 'removed' => null, 'class_year' => 9,
            'class_level' => 1, 'niveau_id' => 1, 'class_field' => 2, 'filiere_id' => 2,
            'status' => 'active', 'workflow_step' => 'documents_complets'];
        self::assertSame(['active_historique'], Audit::diagnose($row, $past, $reference));
        $row->status = 'terminée';
        $row->class_year = 1;
        self::assertSame(['rattachement', 'workflow_incomplet'], Audit::diagnose($row, $past, $reference));
        $past->is_current = true;
        $past->name = 'B';
        $past->start_date = '2023-02-29';
        self::assertNull(Audit::calendar([$current, $past], $emit));
        self::assertNull(Audit::calendar([], $emit));
        self::assertSame(['chevauchement', 'annees_doubles', 'dates_invalides',
            'courantes_multiples', 'courante_absente'], $codes);
    }
}
