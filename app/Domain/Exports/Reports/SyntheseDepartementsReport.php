<?php

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\SyntheseDepartementsExport;
use Maatwebsite\Excel\Concerns\FromCollection;

final class SyntheseDepartementsReport extends ExportableReport
{
    public function __construct(private array $data) {}

    public function title(): string
    {
        return 'Synthèse des départements';
    }

    public function pdfView(): string
    {
        return 'esbtp.lmd.harmonisation.synthese-pdf';
    }

    public function viewData(): array
    {
        $rows = [['Département', 'Classes', 'Étudiants distincts', 'Jurys', 'Clôturés', 'Progression']];
        $n = $clos = 0;
        foreach ($this->data['rows'] as $g) {
            $count = count($g['jurys']);
            $n += $count;
            $clos += $g['clos'];
            $rows[] = [$g['nom'], $g['classes'], $g['etudiants'], $count, $g['clos'], round(100 * $g['clos'] / $count).'%'];
        }
        $rows[] = ['Ensemble', $this->data['classes'], $this->data['etudiants'], $n, $clos, round(100 * $clos / max(1, $n)).'%'];
        $labels = [];
        foreach ($this->data['selection'] as $champ => $id) {
            if ($id !== '') {
                $labels[] = $this->data['choix'][$champ][$id] ?? '';
            }
        }

        return ['rows' => $rows, 'periode' => implode(' · ', $labels)];
    }

    public function excelExport(): FromCollection
    {
        $data = $this->viewData();

        return new SyntheseDepartementsExport([[$data['periode']], ...$data['rows']]);
    }
}
