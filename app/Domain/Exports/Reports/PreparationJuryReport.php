<?php

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\LmdPreparationJuryExport;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromCollection;

/** Tableau de préparation du jury : document de travail, jamais un acte officiel. */
class PreparationJuryReport extends ExportableReport
{
    /** @param list<array> $payloads un par classe et semestre (PvSemestreDetailleAssembler::pourPreparation) */
    public function __construct(private array $payloads) {}

    public function title(): string
    {
        return 'Tableau de préparation du jury';
    }

    public function subtitle(): ?string
    {
        return 'Document de travail, non officiel · '.($this->payloads[0]['annee'] ?? '');
    }

    public function pdfView(): string
    {
        return 'esbtp.lmd.jurys.pdf.pv-semestre-detaille';
    }

    public function viewData(): array
    {
        return ['payloads' => $this->payloads];
    }

    public function excelExport(): FromCollection
    {
        return new LmdPreparationJuryExport($this->payloads);
    }

    public function orientation(): string
    {
        return 'landscape';
    }

    public function filename(): string
    {
        $perimetre = count($this->payloads) === 1
            ? Str::slug($this->payloads[0]['classe'].' s'.$this->payloads[0]['semestre'])
            : count($this->payloads).'-tableaux';

        return 'preparation-jury-'.$perimetre.'-'.now()->format('Ymd');
    }

    public function cacheKey(): string
    {
        return hash('sha256', $this->pdfView().'|'.json_encode($this->payloads));
    }
}
