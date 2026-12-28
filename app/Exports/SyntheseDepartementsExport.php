<?php

declare(strict_types=1);

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class SyntheseDepartementsExport extends DefaultValueBinder implements FromCollection, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(private readonly array $rows) {}

    public function title(): string
    {
        return 'Départements';
    }

    public function collection(): Collection
    {
        return collect($this->rows);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        // Conserver les identifiants et empêcher toute interprétation des libellés en formule.
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('B3');
        $sheet->mergeCells('A1:F1');
        $sheet->getStyle('A1')->getAlignment()->setWrapText(true);
        $sheet->getRowDimension(1)->setRowHeight(34);
        foreach (['A' => 38, 'B' => 15, 'C' => 24, 'D' => 14, 'E' => 14, 'F' => 18] as $key => $width) {
            $sheet->getColumnDimension($key)->setWidth($width);
        }

        return [2 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0453CB']]], count($this->rows) => ['font' => ['bold' => true]]];
    }
}
