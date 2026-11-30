<?php

namespace App\Exports;

use App\Domain\Exports\GabaritExcelEtablissement;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

final class LmdReleveConsultationExport extends DefaultValueBinder implements FromCollection, WithHeadings, WithEvents, WithCustomValueBinder, WithStrictNullComparison
{
    public function __construct(private readonly array $payload) {}

    public function headings(): array
    {
        return ['Matricule', 'Étudiant', 'Semestre', 'État du bulletin', 'Type', 'Code', 'Libellé',
            'Crédits attendus', 'Crédits acquis', 'Session normale /20', 'Rattrapage /20', 'Moyenne effective /20', 'Statut / décision'];
    }

    public function collection(): Collection
    {
        $rows = collect();
        foreach ($this->payload['etudiants'] as $student) {
            foreach ($student['periodes'] as $p) {
                $prefix = [$student['matricule'], $student['nom'], $p['semestre'], $p['etat']];
                $rows->push([...$prefix, 'Semestre', null, 'Résultat du semestre', $p['credits_totaux'],
                    $p['credits_acquis'], null, null, $p['moyenne'], $p['decision']]);
                foreach ($p['ues'] as $ue) {
                    $rows->push([...$prefix, 'UE', $ue['code'], $ue['nom'], $ue['credits'],
                        null, null, null, $ue['moyenne'], $ue['statut']]);
                    foreach ($ue['ecues'] as $e) {
                        $rows->push([...$prefix, 'ECUE', $e['code'], $e['nom'], $e['credits'],
                            null, $e['normale'], $e['rattrapage'], $e['effective'], null]);
                    }
                }
            }
        }

        return $rows;
    }

    // Matricules (zéros initiaux), codes et texte libre : jamais de formule.
    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }
        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event) {
            $sheet = $event->sheet->getDelegate();
            $gabarit = new GabaritExcelEtablissement();
            $header = $gabarit->poserBandeau($sheet, 1, 'M', 'Relevé de notes LMD — consultation',
                $this->payload['classe'].' · '.$this->payload['annee'].' · S'.implode(', S', $this->payload['semestres']).' · Non officiel');
            $last = $sheet->getHighestRow();
            $gabarit->styleEntete($sheet, 'A'.$header.':M'.$header);
            $gabarit->miseEnPage($sheet, 'landscape', $header);
            $sheet->freezePane('C'.($header + 1));
            $sheet->setAutoFilter('A'.$header.':M'.$last);
            $sheet->getStyle('J'.($header + 1).':L'.$last)->getNumberFormat()->setFormatCode('0.00');
            foreach (['A'=>19,'B'=>29,'C'=>10,'D'=>18,'E'=>12,'F'=>16,'G'=>36,'H'=>13,'I'=>13,'J'=>15,'K'=>15,'L'=>16,'M'=>24] as $col=>$width) {
                $sheet->getColumnDimension($col)->setWidth($width);
            }
            $sheet->getStyle('A'.$header.':M'.$last)->getAlignment()->setWrapText(true);
            $sheet->getRowDimension($header)->setRowHeight(32);
        }];
    }
}
