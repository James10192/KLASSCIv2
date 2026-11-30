<?php

namespace Tests\Unit\Exports;

use App\Exports\PaiementDetailleExport;
use App\Models\ESBTPPaiement;
use Illuminate\Support\Facades\Cache;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PaiementDetailleExportTest extends TestCase
{
    public function test_xlsx_preserves_rows_and_totals_without_shifting_cells(): void
    {
        foreach (['school_name', 'school_address', 'school_phone', 'school_email'] as $key) {
            Cache::put('setting_'.$key, 'Test', 600);
        }

        $paiement = new ESBTPPaiement([
            'date_paiement' => '2026-11-30',
            'numero_recu' => 'REC-001',
            'mode_paiement' => 'espèces',
            'montant' => 15000,
            'status' => 'validé',
        ]);
        $paiement->setRelation('etudiant', null);
        $paiement->setRelation('inscription', null);
        $paiement->setRelation('createdBy', null);

        foreach ([true, false] as $showCreator) {
            $export = new PaiementDetailleExport(collect([$paiement]), $showCreator, 1, 15000);
            $file = tempnam(sys_get_temp_dir(), 'paiements-test-');
            try {
                file_put_contents($file, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
                $book = IOFactory::load($file);
                $sheet = $book->getActiveSheet();
                $this->assertSame('#', $sheet->getCell('A6')->getValue());
                $this->assertSame(1, (int) $sheet->getCell('A7')->getValue());
                $this->assertSame('REC-001', $sheet->getCell('C7')->getValue());
                $this->assertSame('espèces', $sheet->getCell('H7')->getValue());
                $this->assertSame(15000.0, (float) $sheet->getCell('I7')->getValue());
                $this->assertSame('#,##0 "FCFA"', $sheet->getStyle('I7')->getNumberFormat()->getFormatCode());
                $this->assertSame('Validé', $sheet->getCell('J7')->getValue());
                $this->assertSame($showCreator ? 'Encaissé par' : null, $sheet->getCell('K6')->getValue());
                $this->assertSame('TOTAL ENCAISSÉ', $sheet->getCell('A9')->getValue());
                $this->assertSame(15000.0, (float) $sheet->getCell('I9')->getValue());
                $this->assertSame('A7', $sheet->getFreezePane());
                $book->disconnectWorksheets();
            } finally {
                unlink($file);
            }
        }
    }
}
