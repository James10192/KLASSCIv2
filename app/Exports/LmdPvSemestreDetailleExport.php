<?php

namespace App\Exports;

use App\Exports\Support\HabillageEcole;
use App\Exports\Support\TexteSansFormule;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Le PV de délibération détaillé d'un semestre, au format que les universités
 * tiennent sous Excel (modèle USAT) : identité, un bloc par UE (notes des ECUE,
 * moyenne, année d'obtention, session), résultat semestriel, puis les crédits
 * des UE et les statistiques. Mêmes cases et mêmes libellés que le modèle ; le
 * logo et les teintes sont ceux de l'école.
 */
class LmdPvSemestreDetailleExport extends TexteSansFormule implements FromCollection, WithCustomValueBinder, WithStrictNullComparison, WithTitle, WithEvents
{
    public const MENTION_TRAVAIL = 'DOCUMENT DE TRAVAIL · PRÉPARATION DU JURY · NON OFFICIEL';

    private const IDENTITE = ['N°', 'IP', 'NOM', 'PRÉNOMS', 'DATE DE NAISSANCE', 'LIEU DE NAISSANCE', 'SEXE', 'Nationalité'];
    private const LARGEURS_IDENTITE = [5, 24, 18, 28, 17, 19, 7, 14];
    private const RESULTAT = ['Moy_Sem', 'Crédit', 'Décision', "Année d'obtention", 'Session'];
    private const ENTETE = 7;
    /** Une ligne vide doit porter une cellule : la feuille saute `[]`, et tout remonterait d'un cran. */
    private const LIGNE_VIDE = [''];

    public function __construct(private array $payload, private ?string $onglet = null) {}

    public function title(): string
    {
        return $this->onglet ?? 'Semestre '.($this->payload['semestre'] ?? '');
    }

    public function collection(): Collection
    {
        return collect($this->array());
    }

    public function array(): array
    {
        $p = $this->payload;
        $travail = $p['travail'] ?? false;
        $rows = [
            [mb_strtoupper((string) ($p['ecole']['name'] ?? 'Établissement'), 'UTF-8')],
            $travail ? [self::MENTION_TRAVAIL] : self::LIGNE_VIDE,
            ['', 'ANNÉE UNIVERSITAIRE', $p['annee'] ?? ''],
            ['', 'DÉPARTEMENT', $p['departement'] ?? ''],
            ['', 'PARCOURS', $p['parcours'] ?? ''],
            ['', 'NIVEAU', trim(($p['niveau'] ?? '').' · '.($p['classe'] ?? ''), ' ·')],
            [...array_fill(0, count(self::IDENTITE), ''), 'SEMESTRE '.($p['semestre'] ?? '')],
            $this->ligneUe(),
            $this->ligneEcue(),
        ];

        foreach ($p['rows'] as $row) {
            $line = [$row['ordre'], $row['matricule'], $row['nom'], $row['prenoms'], $row['date_naissance'],
                $row['lieu_naissance'], $row['sexe'], $row['nationalite']];
            foreach ($row['ues'] as $ue) {
                array_push($line, ...$ue['notes']);
                array_push($line, $ue['moyenne'], $ue['annee'], $ue['session']);
            }
            array_push($line, $row['moyenne'], $row['credits'], $row['decision'], $row['annee'], $row['session']);
            $rows[] = $line;
        }

        $rows[] = self::LIGNE_VIDE;
        $rows[] = ['', '', '', '', '', '', '', 'CECT', '', 'STATISTIQUE S'.($p['semestre'] ?? ''), '', '', 'NOMBRE', '%'];
        $max = max(count($p['ues']), count($p['statistiques']));
        for ($i = 0; $i < $max; $i++) {
            $ue = $p['ues'][$i] ?? null;
            $stat = $p['statistiques'][$i] ?? null;
            $rows[] = [$ue ? 'UE : '.$ue['code'] : '', '', $ue['name'] ?? '', '', '', '', '', $ue['credit'] ?? '', '',
                $stat['libelle'] ?? '', '', '', $stat['nombre'] ?? '', $stat ? $stat['pourcentage'] / 100 : ''];
        }
        $rows[] = self::LIGNE_VIDE;
        if ($travail) {
            $rows[] = ['Case vide : aucune note. Note avec commentaire : élément passé au rattrapage, la note affichée est celle qui compte. Une absence compte zéro dans la moyenne.'];

            return $rows;
        }
        $lieu = trim((string) ($p['ecole']['city'] ?? ''));
        $rows[] = ['', '', '', '', '', '', '', '', '', '', mb_strtoupper(($lieu !== '' ? $lieu.', ' : '').'LE '.($p['date_jury'] ?? '…'), 'UTF-8')];

        return $rows;
    }

    private function ligneUe(): array
    {
        $line = array_fill(0, count(self::IDENTITE), '');
        foreach ($this->payload['ues'] as $i => $ue) {
            $line[] = sprintf('UE %d : (%s : %s)', $i + 1, $ue['code'], mb_strtoupper((string) $ue['name'], 'UTF-8'));
            array_push($line, ...array_fill(0, count($ue['ecues']) + 2, ''));
        }
        $line[] = 'Résultats semestriels';

        return $line;
    }

    private function ligneEcue(): array
    {
        $line = self::IDENTITE;
        foreach ($this->payload['ues'] as $ue) {
            foreach ($ue['ecues'] as $ecue) {
                $line[] = $ecue['name'];
            }
            array_push($line, 'Moyenne', "Année d'obtention", 'Session');
        }

        return array_merge($line, self::RESULTAT);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $premiere = self::ENTETE + 3;
            $fin = max($premiere, $premiere + count($this->payload['rows']) - 1);
            $resultat = count(self::IDENTITE) + 1 + array_sum(array_map(fn ($ue) => count($ue['ecues']) + 3, $this->payload['ues']));
            $derniere = self::col($resultat + count(self::RESULTAT) - 1);

            $this->habillerLeCadre($sheet, $derniere);
            $this->habillerLesUes($sheet, $premiere, $fin);
            $this->habillerLesResultats($sheet, $resultat, $premiere, $fin);
            $this->habillerLePied($sheet, $premiere + count($this->payload['rows']) + 1);

            $sheet->getStyle('A'.(self::ENTETE + 1).':'.$derniere.$fin)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            foreach (self::LARGEURS_IDENTITE as $i => $largeur) {
                $sheet->getColumnDimension(self::col($i + 1))->setWidth($largeur);
            }
            $sheet->freezePane('I'.$premiere);
            if ($this->payload['rows'] !== []) {
                $sheet->setAutoFilter('A'.(self::ENTETE + 2).':'.$derniere.$fin);
            }
            // Identité et en-têtes reprises sur chaque feuille imprimée.
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A3)->setScale(70)
                ->setRowsToRepeatAtTopByStartAndEnd(self::ENTETE + 1, self::ENTETE + 2)->setColumnsToRepeatAtLeftByStartAndEnd('A', 'D');
            $sheet->getHeaderFooter()->setOddFooter('&L&A&RPage &P / &N');
        }];
    }

    private function habillerLeCadre(Worksheet $sheet, string $derniere): void
    {
        $sheet->mergeCells('A1:G1');
        $sheet->getRowDimension(1)->setRowHeight(30);
        HabillageEcole::fond($sheet, 'A1:G1', 0.4);
        $sheet->getStyle('A1')->getFont()->setName('Arial Narrow')->setBold(true)->setSize(18);
        $sheet->getStyle('A1:G1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setShrinkToFit(true);
        HabillageEcole::logo($sheet, 'I1', 110);
        if ($this->payload['travail'] ?? false) {
            $sheet->mergeCells('A2:G2');
            $sheet->getStyle('A2')->getFont()->setBold(true)->getColor()->setRGB('B45309');
            $sheet->getStyle('A2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach (range(3, 6) as $ligne) {
            $sheet->mergeCells('C'.$ligne.':G'.$ligne);
        }
        $sheet->getStyle('B3:G6')->getFont()->setName('Arial Narrow')->setBold(true)->setSize(11);
        $sheet->getStyle('B3:G6')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        HabillageEcole::fond($sheet, 'B3:B6', 0.8);

        $sheet->getStyle('A'.self::ENTETE.':'.$derniere.(self::ENTETE + 2))->getFont()->setName('Times New Roman')->setSize(12)->setBold(true);
        $sheet->getStyle('A'.self::ENTETE.':'.$derniere.(self::ENTETE + 2))->getAlignment()->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('I'.self::ENTETE.':'.$derniere.self::ENTETE);
        $sheet->getStyle('I'.self::ENTETE)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getRowDimension(self::ENTETE + 1)->setRowHeight(34);
        $sheet->getRowDimension(self::ENTETE + 2)->setRowHeight(64);
        HabillageEcole::fond($sheet, 'I'.self::ENTETE.':'.$derniere.(self::ENTETE + 1), 0.6);
        HabillageEcole::fond($sheet, 'A'.(self::ENTETE + 2).':H'.(self::ENTETE + 2), 0.4);
    }

    /** Deux décimales, moyenne en gras, rattrapage en commentaire. */
    private function habillerLesUes(Worksheet $sheet, int $premiere, int $fin): void
    {
        $col = count(self::IDENTITE) + 1;
        foreach ($this->payload['ues'] as $u => $ue) {
            $moyenne = $col + count($ue['ecues']);
            $sheet->mergeCells(self::col($col).(self::ENTETE + 1).':'.self::col($moyenne + 2).(self::ENTETE + 1));
            $sheet->getStyle(self::col($col).$premiere.':'.self::col($moyenne).$fin)->getNumberFormat()->setFormatCode('0.00');
            $sheet->getStyle(self::col($moyenne).$premiere.':'.self::col($moyenne).$fin)->getFont()->setBold(true);
            $sheet->getStyle(self::col($col).$premiere.':'.self::col($moyenne + 2).$fin)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (range($col, $moyenne + 2) as $i) {
                $sheet->getColumnDimension(self::col($i))->setWidth($i < $moyenne ? 18 : 12);
            }
            foreach ($this->payload['rows'] as $i => $row) {
                foreach (array_filter($row['ues'][$u]['rattrapages'] ?? []) as $e => $r) {
                    $sheet->getComment(self::col($col + $e).($premiere + $i))->getText()
                        ->createText(sprintf('Session normale : %s. Rattrapage : %s.', $r['normale'] ?? 'aucune note', $r['rattrapage']));
                }
            }
            $col = $moyenne + 3;
        }
    }

    private function habillerLesResultats(Worksheet $sheet, int $col, int $premiere, int $fin): void
    {
        $sheet->mergeCells(self::col($col).(self::ENTETE + 1).':'.self::col($col + 4).(self::ENTETE + 1));
        $sheet->getStyle(self::col($col).$premiere.':'.self::col($col + 4).$fin)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle(self::col($col).$premiere.':'.self::col($col).$fin)->getNumberFormat()->setFormatCode('0.00');
        $sheet->getStyle(self::col($col).$premiere.':'.self::col($col + 2).$fin)->getFont()->setBold(true);
        foreach ([11, 9, 34, 12, 10] as $i => $largeur) {
            $sheet->getColumnDimension(self::col($col + $i))->setWidth($largeur);
        }
        foreach ($this->payload['rows'] as $i => $row) {
            if (! preg_match('/(^|: )Admis( \(jury\))?$/u', (string) $row['decision'])) {
                $cellule = $sheet->getStyle(self::col($col + 2).($premiere + $i));
                $cellule->getFont()->getColor()->setRGB('9C0006');
                $cellule->getFill()->setFillType('solid')->getStartColor()->setRGB('FFC7CE');
            }
        }
    }

    private function habillerLePied(Worksheet $sheet, int $titre): void
    {
        $ues = count($this->payload['ues']);
        $stats = count($this->payload['statistiques']);
        $sheet->getStyle('A'.$titre.':N'.$titre)->getFont()->setBold(true);
        HabillageEcole::fond($sheet, 'H'.$titre, 0.6);
        HabillageEcole::fond($sheet, 'J'.$titre.':N'.$titre, 0.6);
        for ($ligne = $titre + 1; $ligne <= $titre + $ues; $ligne++) {
            $sheet->mergeCells('A'.$ligne.':B'.$ligne);
            $sheet->mergeCells('C'.$ligne.':G'.$ligne);
        }
        if ($ues > 0) {
            $sheet->getStyle('A'.($titre + 1).':H'.($titre + $ues))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }
        foreach (range($titre, $titre + $stats) as $ligne) {
            $sheet->mergeCells('J'.$ligne.':L'.$ligne);
        }
        $sheet->getStyle('J'.$titre.':N'.($titre + $stats))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('N'.($titre + 1).':N'.($titre + $stats))->getNumberFormat()->setFormatCode('0.0%');
    }

    private static function col(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index);
    }
}
