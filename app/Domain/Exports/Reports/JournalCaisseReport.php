<?php

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\JournalCaisseExport;
use Illuminate\Support\Collection;

final class JournalCaisseReport extends ExportableReport
{
    public function __construct(private readonly Collection $lignes, private readonly array $contexte) {}

    public function title(): string
    {
        return 'Journal de caisse';
    }

    public function pdfView(): string
    {
        return 'esbtp.comptabilite.journal-caisse.pdf';
    }

    public function viewData(): array
    {
        return $this->contexte + ['paiements' => $this->lignes];
    }

    public function excelExport(): JournalCaisseExport
    {
        return new JournalCaisseExport($this->lignes);
    }

    public function filename(): string
    {
        return 'journal-caisse_'.$this->contexte['dateDebut']->toDateString().'_au_'.$this->contexte['dateFin']->toDateString();
    }
}
