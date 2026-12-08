<?php

namespace App\Exports;

use App\Exports\Support\HabillageEcole;
use App\Exports\Support\NomsDeFeuilles;
use App\Exports\Support\TexteSansFormule;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/** Une feuille par étudiant : chaque note, puis les moyennes du bulletin (ReleveDetailleAssembler). */
class FichesNotesExport extends TexteSansFormule implements FromCollection, WithCustomValueBinder, WithStrictNullComparison, WithEvents, WithMultipleSheets, WithTitle
{
    public function __construct(private array $payload, private ?array $etudiant = null, private string $onglet = 'Fiches', private \GdImage|false|null $logo = null) {}

    public function sheets(): array
    {
        $noms = new NomsDeFeuilles;
        $logo = HabillageEcole::imageDuLogo(90);

        return array_map(
            fn (array $e) => new self($this->payload, $e, $noms->nom($e['nom'], isset($e['semestre']) ? ' - S'.$e['semestre'] : ''), $logo),
            $this->payload['etudiants'],
        );
    }

    public function title(): string
    {
        return $this->onglet;
    }

    public function collection(): Collection
    {
        $e = $this->etudiant ?? ['nom' => '', 'matricule' => '', 'naissance' => '', 'blocs' => [], 'resultat' => []];
        $lignes = [
            [mb_strtoupper((string) ($this->payload['ecole']['name'] ?? ''), 'UTF-8')],
            [LmdPvSemestreDetailleExport::MENTION_TRAVAIL],
            ['Étudiant', $e['nom'], 'Matricule', $e['matricule']],
            ['Naissance', $e['naissance'], 'Année', $this->payload['annee'] ?? ''],
            ['Classe', $e['classe'] ?? $this->payload['classe'] ?? '', 'Période', $e['periode'] ?? $this->payload['periode'] ?? ''],
            [''],
            ['Code', 'Élément', 'Crédits', 'Notes des évaluations (sur 20)', 'Session normale', 'Rattrapage', 'Note retenue'],
        ];
        foreach ($e['blocs'] as $bloc) {
            $lignes[] = [$bloc['code'], mb_strtoupper((string) $bloc['libelle'], 'UTF-8'), $bloc['credit'], $bloc['acquis'] ? 'UE acquise' : 'UE non acquise', '', '', $bloc['moyenne']];
            foreach ($bloc['elements'] as $el) {
                $lignes[] = [$el['code'], $el['libelle'], $el['poids'], self::notes($el['notes']), $el['moyenne'], $el['rattrapage'] ?? null, $el['retenue'] ?? $el['moyenne']];
            }
        }
        $lignes[] = [''];
        foreach ($e['resultat'] as $libelle => $valeur) {
            $lignes[] = [$libelle, $valeur];
        }

        return collect($lignes);
    }

    public static function notes(array $notes): string
    {
        return $notes === [] ? 'Aucune note saisie' : implode(' | ', array_map(
            fn ($n) => $n['titre'].' : '.($n['note'] === null ? 'absent' : number_format($n['note'], 2, ',', '')),
            $notes,
        ));
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $fin = 7 + array_sum(array_map(fn ($b) => 1 + count($b['elements']), $this->etudiant['blocs'] ?? []));
            foreach (['A' => 20, 'B' => 38, 'C' => 11, 'D' => 60, 'E' => 12, 'F' => 12, 'G' => 12] as $col => $largeur) {
                $sheet->getColumnDimension($col)->setWidth($largeur);
            }
            $sheet->mergeCells('A1:D1');
            $sheet->mergeCells('A2:D2');
            $sheet->getRowDimension(1)->setRowHeight(28);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15);
            $sheet->getStyle('A2')->getFont()->setBold(true)->getColor()->setRGB('B45309');
            $sheet->getStyle('A3:A5')->getFont()->setBold(true);
            $sheet->getStyle('C3:C5')->getFont()->setBold(true);
            HabillageEcole::fond($sheet, 'A1:D1', 0.4);
            HabillageEcole::logo($sheet, 'E1', 90, $this->logo);
            HabillageEcole::fond($sheet, 'A7:G7', 0.4);
            $sheet->getStyle('A7:G7')->getFont()->setBold(true);
            $sheet->getStyle('A7:G'.$fin)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle('A7:G'.$fin)->getAlignment()->setWrapText(true)->setVertical('center');
            $sheet->getStyle('E8:G'.max(8, $fin))->getNumberFormat()->setFormatCode('0.00');
            $ligne = 8;
            foreach ($this->etudiant['blocs'] ?? [] as $bloc) {
                HabillageEcole::fond($sheet, 'A'.$ligne.':G'.$ligne, 0.8);
                $sheet->getStyle('A'.$ligne.':G'.$ligne)->getFont()->setBold(true);
                $ligne += 1 + count($bloc['elements']);
            }
            $sheet->getStyle('A'.($fin + 2).':B'.($fin + 4))->getFont()->setBold(true);
            $sheet->getStyle('B'.($fin + 2).':B'.($fin + 4))->getAlignment()->setHorizontal('left');
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        }];
    }
}
