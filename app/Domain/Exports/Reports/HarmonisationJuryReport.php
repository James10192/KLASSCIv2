<?php

declare(strict_types=1);

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\HarmonisationJuryExport;
use Maatwebsite\Excel\Concerns\FromCollection;

final class HarmonisationJuryReport extends ExportableReport
{
    public function __construct(
        private readonly array $rows,
        private readonly string $jury,
        private readonly bool $annexe,
        private readonly bool $nominatif,
        private readonly int $editableFrom,
    ) {}

    public function title(): string
    {
        return $this->annexe ? 'Annexe confidentielle des harmonisations' : 'Propositions d’harmonisation';
    }

    public function subtitle(): string
    {
        return $this->jury.' · '.($this->annexe ? 'Diffusion restreinte' : 'Document de travail non officiel');
    }

    public function pdfView(): string
    {
        return 'esbtp.lmd.jurys.pdf.harmonisations';
    }

    public function viewData(): array
    {
        return ['rows' => $this->rows, 'annexe' => $this->annexe, 'nominatif' => $this->nominatif];
    }

    public function excelExport(): FromCollection
    {
        return new HarmonisationJuryExport($this->rows, $this->editableFrom);
    }

    public function orientation(): string
    {
        return 'landscape';
    }
}
