<?php

namespace App\Exports;

use App\Models\ESBTPPaiement;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class JournalCaisseExport extends DefaultValueBinder implements FromCollection, WithCustomValueBinder, WithHeadings, WithStyles
{
    public function __construct(private readonly Collection $mouvements) {}

    public function headings(): array
    {
        return ['Date', 'N° reçu / avoir', 'Étudiant', 'Frais', 'Mode', 'Montant (FCFA)', 'Encaissé par', 'Validé par', 'Statut'];
    }

    public function collection(): Collection
    {
        return $this->mouvements->map(function (ESBTPPaiement $p) {
            $etudiant = $p->inscription?->etudiant;

            return [
                $p->date_paiement?->format('d/m/Y'),
                ($p->isAvoir() ? $p->numero_avoir : $p->numero_recu) ?: '#'.$p->id,
                trim($etudiant?->prenoms.' '.$etudiant?->nom),
                $p->fraisCategory?->name ?? $p->motif,
                \App\Enums\ModePaiement::libelleJournal($p->mode_paiement),
                $p->montantCaisseSigne(),
                $p->createdBy?->name,
                $p->validatedBy?->name,
                ucfirst(str_replace('_', ' ', $p->status)),
            ];
        })->push(['Total net', null, null, null, null, ESBTPPaiement::netCashFrom($this->mouvements)]);
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $last = $this->mouvements->count() + 2;
        $sheet->setAutoFilter('A1:I'.($last - 1));
        foreach ([14, 23, 42, 30, 22, 21, 28, 28, 16] as $index => $width) {
            $sheet->getColumnDimension(chr(65 + $index))->setWidth($width);
        }
        $sheet->getStyle("F2:F{$last}")->getNumberFormat()->setFormatCode('#,##0;[Red]-#,##0;0');
        $sheet->getStyle('A1:I1')->getFill()->setFillType('solid')->getStartColor()->setRGB('0453CB');

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']]], $last => ['font' => ['bold' => true]]];
    }
}
