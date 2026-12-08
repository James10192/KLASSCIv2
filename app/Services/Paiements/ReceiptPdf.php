<?php

namespace App\Services\Paiements;

use App\Domain\Exploitation\TracesLentes\EnregistreurDeTraces;
use App\Support\ReceiptPrintProfile;
use App\Support\ReceiptPrintSettings;
use App\Support\ReceiptTemplate;
use Barryvdh\DomPDF\PDF;
use Barryvdh\DomPDF\Facade\Pdf as PdfFacade;
use Illuminate\Support\Facades\Log;

final class ReceiptPdf
{
    public function render(array $data, array $print, ?ReceiptSheetLayout $layout = null, array $espaces = []): PDF
    {
        $pdf = PdfFacade::loadView('esbtp.paiements.recu', array_replace($data, ['receiptPrint' => $print, 'receiptEspaces' => $espaces]))
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'dpi' => 150, 'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false, 'isHtml5ParserEnabled' => true,
                'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true,
            ]);
        if ($layout !== null) {
            $pdf->getDomPDF()->setCallbacks([['event' => 'end_frame', 'f' => [$layout, 'observer']]]);
        }
        $pdf->render();
        $pdf->getDomPDF()->setCallbacks([]);

        return $pdf;
    }

    public function pages(PDF $pdf): int
    {
        return $pdf->getDomPDF()->getCanvas()->get_page_count();
    }

    public function forPayment(array $data, ReceiptPrintProfile $profile): PDF
    {
        return $this->composer($data, $profile->valeurs(), $profile->active)['pdf'];
    }

    /** @return array{pdf: PDF, adaptation: int} */
    public function composer(array $data, array $print, ReceiptTemplate $template = ReceiptTemplate::Modern): array
    {
        $data['receiptTemplate'] = $template;
        // Les couleurs sont les mêmes pour chaque tentative de composition.
        $data['pdfCfg'] = \App\Helpers\SettingsHelper::getPdfSettings();

        return app(EnregistreurDeTraces::class)->mesurer(
            EnregistreurDeTraces::TRAVAIL, 'recu.pdf:adaptation-a4',
            fn () => $this->adapter($data, $print, $template)
        );
    }

    private function adapter(array $data, array $print, ReceiptTemplate $template): array
    {
        $profils = [
            $print,
            ReceiptPrintSettings::compact($print),
            ReceiptPrintSettings::equilibre($print, $template),
            ReceiptPrintSettings::minimumLisible($print, $template),
        ];
        $precedent = null;
        foreach ($profils as $niveau => $profil) {
            if ($profil === $precedent) {
                continue;
            }
            $precedent = $profil;
            $pdf = $this->renduEquilibre($data, $profil);
            if ($pdf !== null) {
                if ($niveau > 0) {
                    Log::notice('Reçu A4 : profil adaptatif utilisé.', ['modele' => $template->value, 'niveau' => $niveau]);
                }
                return ['pdf' => $pdf, 'adaptation' => $niveau];
            }
        }

        Log::warning('Reçu A4 : contenu incompatible avec deux demi-pages lisibles.', ['modele' => $template->value]);
        abort(422, 'Ce reçu dépasse la capacité d’une feuille A4 avec deux exemplaires lisibles. Contactez le service technique.');
    }
    /** Mesure le flux naturel, puis répartit la réserve entre les sections de chaque exemplaire. */
    private function renduEquilibre(array $data, array $profil): ?PDF
    {
        $layout = new ReceiptSheetLayout;
        $pdf = $this->render($data, $profil, $layout);
        $canvas = $pdf->getDomPDF()->getCanvas();
        if ($layout->conforme($canvas, $profil)) {
            return $pdf;
        }
        $espaces = $layout->espaces($canvas, $profil);
        unset($canvas, $pdf);
        if ($espaces === null) {
            return null;
        }

        $layout = new ReceiptSheetLayout;
        $pdf = $this->render($data, $profil, $layout, $espaces);

        return $layout->conforme($pdf->getDomPDF()->getCanvas(), $profil) ? $pdf : null;
    }
}
