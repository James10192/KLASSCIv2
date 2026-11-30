<?php

namespace Tests\Unit\Exports;

use App\Exports\PaiementDetailleExport;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\PaiementExportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PaiementDetailleExportTest extends TestCase
{
    public function test_projection_preserves_cash_and_ownership_with_or_without_legacy_status(): void
    {
        config(['database.default' => 'sqlite_exports_paiements', 'database.connections.sqlite_exports_paiements' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        Schema::create('esbtp_paiements', function (Blueprint $table) {
            $table->id();
            foreach (['etudiant_id', 'inscription_id', 'created_by'] as $column) {
                $table->unsignedInteger($column)->nullable();
            }
            foreach (['numero_recu', 'mode_paiement', 'status', 'nature', 'avoir_kind', 'metadata'] as $column) {
                $table->string($column)->nullable();
            }
            $table->date('date_paiement');
            $table->decimal('montant', 10, 2);
            $table->softDeletes();
        });
        // Les relations facultatives sont absentes des lignes, sans lecture
        // de leur table ; le test MariaDB couvre les relations peuplées.
        foreach ([
            [1, 10000, 'encaissement', null, null],
            [1, 2000, 'avoir', 'refund', null],
            [1, 3000, 'avoir', 'credit', null],
            [2, 90000, 'encaissement', null, null],
            [1, 90000, 'encaissement', null, '2026-11-30 10:00:00'],
        ] as [$owner, $montant, $nature, $kind, $deleted]) {
            DB::table('esbtp_paiements')->insert([
                'created_by' => $owner, 'montant' => $montant,
                'nature' => $nature, 'avoir_kind' => $kind,
                'date_paiement' => '2026-11-30', 'status' => 'validé',
                'deleted_at' => $deleted, 'metadata' => '{}',
            ]);
        }
        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = 1;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $service = app(PaiementExportService::class);
        $rows = $service->lirePourExport([], $user, 3);
        $this->assertSame([3, 2, 1], $rows->modelKeys());
        $this->assertSame(8000.0, ESBTPPaiement::netCashFrom($rows));
        $this->assertFalse($rows->first()->relationLoaded('createdBy'));
        $this->assertArrayNotHasKey('metadata', $rows->first()->getAttributes());

        Schema::table('esbtp_paiements', fn (Blueprint $table) => $table->string('statut')->nullable());
        DB::table('esbtp_paiements')->where('id', 1)->update(['status' => null, 'statut' => 'valide']);
        $rows = $service->lirePourExport([], $user, 3);
        $this->assertSame('valide', $rows->last()->statut);
        $this->assertSame(8000.0, ESBTPPaiement::netCashFrom($rows));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Affinez les filtres');
        $service->lirePourExport([], $user, 2);
    }

    public function test_csv_fallback_reuses_the_same_scalar_rows_and_cash_total(): void
    {
        foreach (['school_name', 'school_address', 'school_phone', 'school_email'] as $key) {
            Cache::put('setting_'.$key, 'Test', 600);
        }
        $paiement = new ESBTPPaiement([
            'date_paiement' => '2026-11-30', 'numero_recu' => 'REC-CSV',
            'mode_paiement' => 'espèces', 'montant' => 15000, 'status' => 'validé',
        ]);
        $paiement->setRelation('etudiant', null);
        $paiement->setRelation('inscription', null);
        $user = $this->createPartialMock(User::class, ['can']);
        $user->id = 1;
        $user->method('can')->willReturnCallback(fn ($ability) => $ability === 'paiements.view_own');
        $service = \Mockery::mock(PaiementExportService::class)->makePartial();
        $service->shouldReceive('lirePourExport')->once()->andReturn(new \Illuminate\Database\Eloquent\Collection([$paiement]));
        config(['app.traces_lentes' => false]);
        Excel::shouldReceive('download')->once()->andThrow(new \RuntimeException('xlsx indisponible'));
        $response = $service->exportExcel([], $user);

        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);
        ob_start();
        try {
            $response->sendContent();
            $csv = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('REC-CSV', $csv);
        $this->assertStringContainsString('15 000', $csv);
        $this->assertStringNotContainsString('Encaissé par', $csv);
    }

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
            $rows = PaiementDetailleExport::instantane([$paiement], $showCreator);
            $this->assertIsArray($rows->first());
            $this->assertSame($showCreator, array_key_exists('encaisseur', $rows->first()));
            $export = new PaiementDetailleExport($rows, $showCreator, 1, 15000);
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
