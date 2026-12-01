<?php

namespace App\Services\Paiements;

use App\Domain\Exploitation\TracesLentes\EnregistreurDeTraces;
use App\Support\ReceiptPrintSettings;
use Barryvdh\DomPDF\PDF;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Illuminate\Support\Facades\Log;

final class ReceiptPdf
{
    public function render(array $data, array $print): PDF
    {
        $pdf = PdfFacade::loadView('esbtp.paiements.recu', array_replace($data, ['receiptPrint' => $print]))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'dpi' => 150, 'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true,
            ]);
        $pdf->render();

        return $pdf;
    }

    public function pages(PDF $pdf): int
    {
        return $pdf->getDomPDF()->getCanvas()->get_page_count();
    }

    public function forPayment(array $data, array $print): PDF
    {
        return $this->composer($data, $print)['pdf'];
    }

    /** @return array{pdf: PDF, adaptation: int} */
    public function composer(array $data, array $print): array
    {
        return app(EnregistreurDeTraces::class)->mesurer(
            EnregistreurDeTraces::TRAVAIL, 'recu.pdf:adaptation-a4',
            fn () => $this->adapter($data, $print)
        );
    }

    private function adapter(array $data, array $print): array
    {
        $profils = [$print, ReceiptPrintSettings::compact($print), ReceiptPrintSettings::equilibre($print), ReceiptPrintSettings::minimumLisible($print)];
        $precedent = null;
        foreach ($profils as $niveau => $profil) {
            if ($profil === $precedent) {
                continue;
            }
            $precedent = $profil;
            $pdf = $this->render($data, $profil);
            if ($this->pages($pdf) === 1) {
                if ($niveau > 0) {
                    Log::notice('Reçu A4 : profil adaptatif utilisé.', ['niveau' => $niveau]);
                }
                return ['pdf' => $pdf, 'adaptation' => $niveau];
            }
            unset($pdf);
        }

        Log::warning('Reçu A4 : contenu incompatible avec deux exemplaires lisibles.');
        abort(422, 'Ce reçu dépasse la capacité d’une feuille A4 avec deux exemplaires lisibles. Contactez le service technique.');
    }
}
