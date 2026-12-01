<?php

namespace App\Http\Controllers\ESBTP;

use App\Http\Controllers\Controller;
use App\Services\Paiements\DocumentRecuPaiement;
use App\Services\Paiements\ReceiptPdf;
use App\Services\Paiements\ReceiptSample;
use App\Services\Paiements\SaveReceiptPrintSettings;
use App\Support\ReceiptPrintSettings;
use Illuminate\Http\Request;

final class ReceiptPrintController extends Controller
{
    public function preview(Request $request, ReceiptPrintSettings $settings, ReceiptPdf $renderer, ReceiptSample $sample, DocumentRecuPaiement $document)
    {
        abort_unless($request->user()->can('settings.pdf.manage'), 403);
        $values = array_replace($settings->read(), ReceiptPrintSettings::overrides($request->all()));
        $resultat = $renderer->composer($sample->donnees($document->parametresDocument()), $values);
        $pdf = $resultat['pdf'];

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="apercu-recu-demonstration.pdf"',
            'X-Receipt-Pages' => (string) $renderer->pages($pdf),
            'X-Receipt-Adaptation' => (string) $resultat['adaptation'],
            'Cache-Control' => 'no-store',
        ]);
    }

    public function save(Request $request, SaveReceiptPrintSettings $service)
    {
        abort_unless($request->user()->can('settings.pdf.manage'), 403);
        $adaptation = $service->save(ReceiptPrintSettings::overrides($request->all()), (int) $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => $adaptation > 0 ? 'Préférences enregistrées. Le reçu de démonstration nécessite un ajustement automatique.' : 'Réglages du reçu enregistrés.',
            'pages' => 1,
            'adaptation' => $adaptation,
        ]);
    }
}
