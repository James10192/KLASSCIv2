<?php

namespace App\Domain\Exports\Reports;

use App\Domain\Exports\ExportableReport;
use App\Exports\FichesNotesExport;
use App\Exports\Support\TexteSansFormule;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

/**
 * Le relevé de notes détaillé d'une classe (document de travail du jury),
 * assemblé par ReleveDetailleAssembler. Une page par étudiant.
 */
class ReleveDetailleReport extends ExportableReport
{
    public const PDF_MAX_ETUDIANTS = 200;

    /** $fiches : l'Excel tient une feuille par étudiant au lieu d'une liste à plat. */
    public function __construct(private array $payload, private string $cle, private bool $fiches = false) {}

    public function title(): string
    {
        return 'Relevé de notes détaillé';
    }

    public function subtitle(): ?string
    {
        return trim(($this->payload['periode'] ?? '').' · '.($this->payload['annee'] ?? ''), ' ·');
    }

    public function pdfView(): string
    {
        return 'esbtp.releves.pdf.releve-detaille';
    }

    public function viewData(): array
    {
        return ['payload' => $this->payload];
    }

    /** Une ligne par note : la même matière, à plat, pour qui veut trier. */
    public function excelExport(): FromCollection
    {
        if ($this->fiches) {
            return new FichesNotesExport($this->payload);
        }
        $lignes = collect([['Matricule', 'Étudiant', 'Code', 'Élément', 'Évaluation', 'Note /20', 'Moyenne']]);
        foreach ($this->payload['etudiants'] as $e) {
            foreach ($e['blocs'] as $bloc) {
                foreach ($bloc['elements'] as $el) {
                    foreach ($el['notes'] ?: [['titre' => '', 'note' => null]] as $n) {
                        $lignes->push([$e['matricule'], $e['nom'], $el['code'], $el['libelle'], $n['titre'], $n['titre'] !== '' && $n['note'] === null ? 'absent' : $n['note'], $el['moyenne']]);
                    }
                }
            }
        }

        return new class($lignes) extends TexteSansFormule implements FromCollection, WithCustomValueBinder, WithStrictNullComparison {
            public function __construct(private $lignes) {}

            public function collection()
            {
                return $this->lignes;
            }
        };
    }

    public function filename(): string
    {
        return 'releve-detaille-'.$this->cle;
    }

    public function cacheKey(): string
    {
        return hash('sha256', $this->pdfView().'|'.$this->cle.'|'.json_encode($this->payload));
    }

    public function depasseLeVolumePdf(): bool
    {
        return count($this->payload['etudiants']) > self::PDF_MAX_ETUDIANTS;
    }
}
