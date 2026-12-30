<?php

namespace Tests\Feature\Comptabilite;

use App\Domain\Analytics\DTOs\PredictionResult;
use App\Domain\Analytics\Predictors\DefaultRiskPredictor;
use App\Domain\Exports\Reports\RecouvrementReport;
use App\Http\Controllers\ESBTPRecouvrementController;
use App\Services\ExportRenderer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

class RecouvrementMontantsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_file_pdf_et_excel_totalisent_seulement_les_echus_filtres(): void
    {
        $rows = [];
        foreach ([[0, 80000], [20000, 0], [30000, 90000], [45000, 130000], [15000, 60000]] as $index => [$echu, $solde]) {
            $rows[] = [
                'inscription_id' => 900000 + $index, 'etudiant_nom' => 'Exemple',
                'level' => 'haut', 'jours_retard' => $index === 4 ? 5 : 45,
                'montant_echu' => $echu, 'solde_restant' => $solde,
            ];
        }

        $predictor = $this->createMock(DefaultRiskPredictor::class);
        $predictor->method('name')->willReturn('test_file_filtree');
        $predictor->method('predict')->willReturn(new PredictionResult(
            'test_file_filtree', 5, 'haut', null, 'indicatif', [], metadata: ['top_at_risk' => $rows]
        ));
        $renderer = $this->createMock(ExportRenderer::class);
        $renderer->expects(self::once())->method('pdfPreview')
            ->willReturnCallback(function (RecouvrementReport $rapport) {
                $data = $rapport->viewData();
                self::assertSame([900002], array_column($data['rows'], 'inscription_id'));
                self::assertEquals(30000, $data['kpis']['total_echu']);
                self::assertSame(1, $data['kpis']['total_actifs']);
                $excel = $rapport->excelExport();
                $ligne = array_combine($excel->headings(), $excel->map($excel->collection()->sole()));
                self::assertEquals(30000, $ligne['Montant échu (FCFA)']);
                self::assertEquals(90000, $ligne['Solde total (FCFA)']);

                return new Response;
            });

        $request = Request::create('/recouvrement', 'GET', [
            'retard_min' => 30, 'level' => 'haut', 'search' => 'exemple',
            'file_ids' => '900000,900001,900002,900004',
        ]);
        app(ESBTPRecouvrementController::class)->previewPdf($request, $predictor, $renderer);
    }
}
