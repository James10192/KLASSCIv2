<?php

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\LmdReleveConsultationExport;
use Maatwebsite\Excel\Concerns\FromCollection;

final class LmdReleveConsultationReport extends ExportableReport
{
    public function __construct(private readonly array $payload) {}

    public function title(): string { return 'Relevé de notes LMD — consultation'; }

    public function pdfView(): string { return 'esbtp.lmd.releves.consultation-pdf'; }

    public function viewData(): array { return ['payload' => $this->payload]; }

    public function excelExport(): FromCollection { return new LmdReleveConsultationExport($this->payload); }

    public function filters(): array
    {
        return ['Classe' => $this->payload['classe'], 'Année' => $this->payload['annee'],
            'Semestres' => implode(', ', $this->payload['semestres']), 'Contenu' => ($this->payload['detail'] ?? false) ? 'Détaillé' : 'Synthétique'];
    }

    public function filename(): string
    {
        return 'releve-lmd-classe-'.$this->payload['classe_id'].'-annee-'.$this->payload['annee_id'].'-s'.implode('-', $this->payload['semestres']).(($this->payload['detail'] ?? false) ? '-detail' : '');
    }
}
