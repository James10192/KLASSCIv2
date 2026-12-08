<?php

namespace App\Http\Controllers\ESBTP;

use App\Http\Controllers\Controller;
use App\Services\Paiements\DocumentRecuPaiement;
use App\Services\Paiements\ReceiptPdf;
use App\Services\Paiements\ReceiptSample;
use App\Services\Paiements\SaveReceiptPrintSettings;
use App\Support\ReceiptPrintSettings;
use App\Support\ReceiptTemplate;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ReceiptPrintController extends Controller
{
    public function preview(Request $request, ReceiptPrintSettings $settings, ReceiptPdf $renderer, ReceiptSample $sample, DocumentRecuPaiement $document)
    {
        abort_unless($request->user()->can('settings.pdf.manage'), 403);
        $template = $this->template($request);
        $values = array_replace($settings->read()->valeurs($template), ReceiptPrintSettings::overrides($request->all(), $template));
        $resultat = $renderer->composer($sample->donnees($document->parametresDocument()), $values, $template);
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
        $template = $this->template($request);
        $adaptation = $service->save($template, ReceiptPrintSettings::overrides($request->all(), $template), (int) $request->user()->id);

        return response()->json([
            'success' => true,
            'message' => $template->label().' actif. '.($adaptation > 0 ? 'Préférences enregistrées. Le reçu de démonstration nécessite un ajustement automatique.' : 'Réglages du reçu enregistrés.'),
            'template' => $template->value,
            'pages' => 1,
            'adaptation' => $adaptation,
        ]);
    }

    private function template(Request $request): ReceiptTemplate
    {
        // Obligatoire : une page restée ouverte avant la mise à jour ne dit pas son
        // modèle, et remettrait le moderne sans que personne l'ait choisi.
        $request->validate(
            ['receipt_template' => ['required', Rule::enum(ReceiptTemplate::class)]],
            ['receipt_template.required' => 'Rechargez la page, puis choisissez le modèle de reçu.'],
            ['receipt_template' => 'modèle de reçu'],
        );

        return ReceiptTemplate::from($request->input('receipt_template'));
    }
}
