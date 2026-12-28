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
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class HarmonisationJuryExport extends DefaultValueBinder implements FromCollection, WithCustomValueBinder, WithStrictNullComparison, WithStyles, WithTitle
{
    public function __construct(private readonly array $rows, private readonly int $editableFrom) {}

    public function title(): string
    {
        return 'Harmonisations';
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
        $last = $sheet->getHighestDataColumn();
        $sheet->setAutoFilter('A2:'.$last.count($this->rows));
        $sheet->getRowDimension(1)->setRowHeight(36);
        $sheet->mergeCells('D1:R1');
        $sheet->getStyle('D1')->getAlignment()->setWrapText(true);
        $sheet->getStyle('C1')->getNumberFormat()->setFormatCode(';;;');
        $sheet->getColumnDimension('K')->setVisible(false);
        $sheet->getRowDimension(2)->setRowHeight(24);
        foreach ($this->rows[1] as $index => $heading) {
            $column = chr(65 + $index);
            $sheet->getColumnDimension($column)->setWidth(['A' => 31, 'B' => 26, 'D' => 24, 'E' => 30, 'P' => 38, 'R' => 29][$column] ?? max(13, mb_strlen($heading) + 5));
            if ($index >= $this->editableFrom) {
                $sheet->getStyle($column.'3:'.$column.count($this->rows))
                    ->getFill()->setFillType('solid')->getStartColor()->setRGB('EAF2FF');
            }
        }
        foreach (['L' => 'oui,non', 'M' => 'TD,CM,TP', 'O' => 'matiere,ue,semestre,annee', 'Q' => 'oui,non', 'R' => 'unanime,majorite,partage_voix_president'] as $column => $choices) {
            $validation = (new DataValidation)->setType(DataValidation::TYPE_LIST)
                ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setError('Choisissez une valeur de la liste.')->setFormula1('"'.$choices.'"');
            $sheet->setDataValidation($column.'3:'.$column.count($this->rows), $validation);
        }
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => '033A8E']]],
            2 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0453CB']]],
        ];
    }
}
