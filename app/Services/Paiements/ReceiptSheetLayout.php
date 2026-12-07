<?php

namespace App\Services\Paiements;

use Dompdf\Canvas;
use Dompdf\Frame;

/** Géométrie physique constatée après composition, en points PDF. */
final class ReceiptSheetLayout
{
    private const PT_PAR_MM = 72 / 25.4;

    private const TOLERANCE = 2.0;

    private array $blocs = [];

    public function observer(Frame $frame, Canvas $canvas): void
    {
        $node = $frame->get_node();
        if (! $node instanceof \DOMElement) {
            return;
        }
        $id = $node->getAttribute('id');
        if (! in_array($id, ['receipt-copy-0', 'receipt-cut', 'receipt-copy-1', 'receipt-header-0', 'receipt-header-1', 'receipt-footer-0', 'receipt-footer-1', 'receipt-cut-label'], true)) {
            return;
        }
        $box = $frame->get_border_box();
        $this->blocs[$id] = [
            'haut' => $box['y'], 'bas' => $box['y'] + $box['h'],
            'page' => $canvas->get_page_number(),
        ];
    }

    /** @return array{0: float, 1: float}|null */
    public function espaces(Canvas $canvas, array $print): ?array
    {
        if (! $this->mesuresValides($canvas)) {
            return null;
        }
        $cut = $this->blocs['receipt-cut'];
        $centre = ($cut['haut'] + $cut['bas']) / 2;
        $haut = $canvas->get_height() / 2 - $centre;
        // Petite réserve pour les arrondis DomPDF, jamais au-delà de la marge.
        $limite = $canvas->get_height() - $print['margin_bottom'] * self::PT_PAR_MM - 1.5;
        $bas = $limite - $this->blocs['receipt-footer-1']['bas'] - $haut;
        if ($haut < -self::TOLERANCE || $bas < -self::TOLERANCE) {
            return null;
        }

        return [max(0, $haut), max(0, $bas)];
    }

    public function conforme(Canvas $canvas, array $print): bool
    {
        if (! $this->mesuresValides($canvas)) {
            return false;
        }
        $cut = $this->blocs['receipt-cut'];
        $centre = ($cut['haut'] + $cut['bas']) / 2;
        $limite = $canvas->get_height() - $print['margin_bottom'] * self::PT_PAR_MM;
        $fin = $this->blocs['receipt-footer-1']['bas'];
        $label = $this->blocs['receipt-cut-label'];

        return abs($centre - $canvas->get_height() / 2) <= self::TOLERANCE
            && abs(($label['haut'] + $label['bas']) / 2 - $canvas->get_height() / 2) <= 3
            && $fin <= $limite + 0.1 && $fin >= $limite - 4
            && abs($this->blocs['receipt-footer-0']['bas'] - $cut['haut']) <= 4
            && abs($this->blocs['receipt-header-1']['haut'] - $cut['bas']) <= 4
            && $this->blocs['receipt-header-0']['haut'] >= $print['margin_top'] * self::PT_PAR_MM - self::TOLERANCE;
    }

    private function mesuresValides(Canvas $canvas): bool
    {
        if ($canvas->get_page_count() !== 1 || count($this->blocs) !== 8) {
            return false;
        }
        [$haut, $cut, $bas] = [
            $this->blocs['receipt-copy-0'], $this->blocs['receipt-cut'], $this->blocs['receipt-copy-1'],
        ];

        return collect($this->blocs)->every(fn ($bloc) => $bloc['page'] === 1)
            && $haut['bas'] <= $cut['haut'] + 0.1
            && $cut['bas'] <= $bas['haut'] + 0.1
            && $cut['bas'] - $cut['haut'] >= 8 * self::PT_PAR_MM;
    }
}
