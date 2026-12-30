<?php

namespace Tests\Feature\Exports;

use App\Services\Exports\PdfParLots;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use setasign\Fpdi\Fpdi;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class PdfParLotsFichiersTest extends TestCase
{
    private string $stockageInitial;

    private string $stockageTest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageInitial = storage_path();
        $this->stockageTest = sys_get_temp_dir().'/klassci-pdf-'.bin2hex(random_bytes(12));
        $this->app->useStoragePath($this->stockageTest);
        File::ensureDirectoryExists(storage_path('app/temp'));
        file_put_contents(storage_path('app/temp/autre-export.pdf'), 'autre requête');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->stockageInitial);
        File::deleteDirectory($this->stockageTest);
        parent::tearDown();
    }

    private function morceau(string $contenu): \Mockery\MockInterface
    {
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'portrait')->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn($contenu);

        return $pdf;
    }

    private function pdfValide(): string
    {
        $pdf = new Fpdi();
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(40, 10, 'Test');

        return $pdf->Output('S');
    }

    private function fichiers(): array
    {
        $noms = array_map('basename', glob(storage_path('app/temp/*.pdf')));
        sort($noms);

        return $noms;
    }

    public function test_un_echec_de_rendu_supprime_les_lots_deja_ecrits(): void
    {
        Pdf::shouldReceive('loadView')->once()->ordered()->andReturn($this->morceau($this->pdfValide()));
        Pdf::shouldReceive('loadView')->once()->ordered()->andThrow(new \RuntimeException('rendu interrompu'));

        try {
            app(PdfParLots::class)->reponse('test', collect(range(1, 401)), [], 'lignes', 'test.pdf');
            self::fail('Le rendu devait échouer.');
        } catch (\RuntimeException $e) {
            self::assertSame('rendu interrompu', $e->getMessage());
        }
        self::assertSame(['autre-export.pdf'], $this->fichiers());
    }

    public function test_un_echec_import_fpdi_supprime_tous_les_lots(): void
    {
        Pdf::shouldReceive('loadView')->once()->ordered()->andReturn($this->morceau($this->pdfValide()));
        Pdf::shouldReceive('loadView')->once()->ordered()->andReturn($this->morceau('pas un PDF'));
        // Le deuxième fichier est importé avant de demander le troisième rendu :
        // un PDF invalide interrompt le traitement dès le lot fautif.
        $this->expectException(\setasign\Fpdi\PdfParser\PdfParserException::class);
        try {
            app(PdfParLots::class)->reponse('test', collect(range(1, 401)), [], 'lignes', 'test.pdf');
        } finally {
            self::assertSame(['autre-export.pdf'], $this->fichiers());
        }
    }

    public function test_la_fusion_reussie_ne_conserve_que_le_pdf_final_et_preserve_les_reperes(): void
    {
        $lots = [];
        Pdf::shouldReceive('loadView')->times(3)->andReturnUsing(function ($vue, $donnees) use (&$lots) {
            $lots[] = [$donnees['lignes']->count(), $donnees['isFirstChunk'], $donnees['isLastChunk'], $donnees['rowOffset'], $donnees['pageOffset']];

            return $this->morceau($this->pdfValide());
        });
        $response = app(PdfParLots::class)->reponse('test', collect(range(1, 401)), [], 'lignes', 'test.pdf', inline: true);
        self::assertInstanceOf(BinaryFileResponse::class, $response);
        $final = $response->getFile()->getPathname();
        try {
            self::assertSame([[200, true, false, 0, 0], [200, false, false, 200, 1], [1, false, true, 400, 2]], $lots);
            self::assertSame(['autre-export.pdf', basename($final)], $this->fichiers());
            self::assertSame('inline; filename="test.pdf"', $response->headers->get('Content-Disposition'));
            $reader = new Fpdi();
            self::assertSame(3, $reader->setSourceFile($final));
            unset($reader);
            ob_start();
            try {
                $response->sendContent();
            } finally {
                ob_end_clean();
            }
            self::assertSame(['autre-export.pdf'], $this->fichiers());
        } finally {
            if (is_file($final)) {
                unlink($final);
            }
        }
    }
}
