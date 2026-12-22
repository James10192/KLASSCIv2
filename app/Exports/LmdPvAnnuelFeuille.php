<?php

namespace App\Exports;

use App\Exports\Support\HabillageEcole;
use App\Exports\Support\TexteSansFormule;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class LmdPvAnnuelFeuille extends TexteSansFormule implements FromArray, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    private const IDENTITE = ['ordre' => 'N° d’ordre', 'matricule' => 'IP', 'nom' => 'Nom', 'prenoms' => 'Prénoms',
        'date_naissance' => 'Date de naissance', 'lieu_naissance' => 'Lieu de naissance', 'sexe' => 'Sexe', 'nationalite' => 'Nationalité'];

    // Les chemins de lecture et les en-têtes sont construits ensemble, une fois par feuille.
    private array $colonnes = [];

    private array $groupes = [];

    private array $legende = [];

    public function __construct(private readonly array $payload, private readonly ?int $semestre = null)
    {
        foreach (self::IDENTITE as $cle => $titre) {
            $this->colonne($titre, [$cle]);
        }
        $numero = 0;
        foreach ($semestre === null ? $payload['semestres'] : [$semestre] as $s) {
            $debut = count($this->colonnes) + 1;
            foreach ($payload['details'][$s] ?? [] as $id => $ue) {
                $this->unite($s, $id, $ue, ++$numero);
            }
            $bilan = count($this->colonnes) + 1;
            $this->resultats(['details', $s], true);
            $this->groupe(11, $bilan, 'Résultats semestriels');
            if ($semestre === null) {
                $this->groupe(10, $debut, 'SEMESTRE '.$s);
            }
        }
        if ($semestre === null) {
            $debut = count($this->colonnes) + 1;
            $this->colonne('Moyenne annuelle', ['moy_annuelle']);
            $this->colonne('Total crédits', ['credits_annuels']);
            $this->colonne('Décision de fin d’année', ['decision']);
            $this->colonne('Mention', ['mention_annuelle']);
            $this->groupe(10, $debut, 'RÉSULTATS ANNUELS', 11);
        }
    }

    private function colonne(string $titre, array $chemin): void
    {
        $this->colonnes[] = [$titre, $chemin];
    }

    private function groupe(int $ligne, int $debut, string $titre, ?int $fin = null): void
    {
        $this->groupes[] = [$ligne, $debut, count($this->colonnes), $titre, $fin ?? $ligne];
    }

    private function unite(int $s, int $id, array $ue, int $numero): void
    {
        $chemin = ['details', $s, 'ues', $id];
        $debut = count($this->colonnes) + 1;
        $libelle = trim(($ue['code'] ?? '').' '.($ue['name'] ?? ''));
        $this->legende[] = ['S'.$s.' · UE '.$numero, $libelle, implode(' / ', $ue['ecues']), $ue['credit'] ?? null];
        foreach ($ue['ecues'] as $matiere => $nom) {
            $base = [...$chemin, 'ecues', $matiere];
            if ($this->semestre === null) {
                $this->colonne($nom, [...$base, 'moyenne']);
            } else {
                $ecue = count($this->colonnes) + 1;
                foreach (['cc' => 'CC', 'cm' => 'CM', 'moyenne' => 'Moy. ECUE'] as $cle => $titre) {
                    $this->colonne($titre, [...$base, $cle]);
                }
                $this->groupe(11, $ecue, $nom);
            }
        }
        $this->resultats($chemin, false);
        $this->groupe($this->semestre === null ? 11 : 10, $debut, "UE $numero · ".$libelle);
    }

    private function resultats(array $chemin, bool $bilan): void
    {
        $this->colonne($bilan ? 'Moy_Sem' : 'Moyenne UE', [...$chemin, 'moyenne']);
        if ($bilan) {
            $this->colonne('Crédits', [...$chemin, 'credits']);
            $this->colonne('Décision', [...$chemin, 'decision']);
        }
        if ($this->semestre === null) {
            $this->colonne('Mention', [...$chemin, 'mention']);
        }
        $this->colonne('Année d’obtention', [...$chemin, 'annee']);
        $this->colonne('Session', [...$chemin, 'session']);
    }

    public function title(): string
    {
        return $this->semestre === null ? 'PV annuel' : 'Semestre '.$this->semestre;
    }

    public function array(): array
    {
        $p = $this->payload;
        $rows = [[''], ['', $p['ecole']['name'] ?? 'Établissement'], ['', $this->title().' · '.($p['classe'] ?? '').' · Document de travail']];
        foreach (['annee' => 'ANNÉE UNIVERSITAIRE', 'departement' => 'DÉPARTEMENT', 'parcours' => 'PARCOURS', 'niveau' => 'NIVEAU'] as $cle => $titre) {
            $rows[] = ['', '', $titre, $p[$cle] ?? null];
        }
        $rows[] = ['', $this->semestre === null ? 'SN = session normale    ·    SR = rattrapage    ·    Une case vide indique une donnée indisponible.' : 'CC = contrôle continu   ·   CM = examen   ·   Moy. ECUE = moyenne du bulletin (SN)   ·   Vide = indisponible.'];
        $rows[] = [''];
        $rows[] = array_fill(0, count($this->colonnes), null);
        $rows[] = $rows[9];
        foreach ($this->groupes as [$ligne, $col, , $titre]) {
            $rows[$ligne - 1][$col - 1] = $titre;
        }
        $rows[] = array_column($this->colonnes, 0);
        foreach ($p['rows'] as $etudiant) {
            $ligne = [];
            foreach ($this->colonnes as [, $chemin]) {
                $v = $etudiant;
                foreach ($chemin as $cle) {
                    $v = $v[$cle] ?? null;
                }
                $ligne[] = $v;
            }
            $rows[] = $ligne;
        }
        $rows[] = [''];
        $rows[] = ['UE', null, 'Intitulé', null, 'ECUE dans l’ordre des colonnes', null, null, 'CECT'];
        foreach ($this->legende as [$ue, $nom, $ecues, $credit]) {
            $rows[] = [$ue, null, $nom, null, $ecues, null, null, $credit];
        }

        return $rows;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->presenter($e->sheet->getDelegate())];
    }

    private function presenter(Worksheet $sheet): void
    {
        $lettre = fn (int $i) => Coordinate::stringFromColumnIndex($i);
        $fin = $lettre(count($this->colonnes));
        $dernier = 12 + count($this->payload['rows']);
        $sheet->setShowGridlines(false);
        $sheet->freezePane('D13');
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A3)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 12)->setColumnsToRepeatAtLeftByStartAndEnd('A', 'D')
            ->setFitToWidth(max(1, (int) ceil(count($this->colonnes) / 24)))->setFitToHeight(0);
        foreach ($this->colonnes as $idx => [$titre, $path]) {
            $col = $lettre($idx + 1);
            $width = [10, 19, 29, 29, 17, 20, 9, 16][$idx] ?? (str_starts_with($titre, 'Décision') ? 26 : (in_array('ecues', $path) && $this->semestre === null ? 18 : 14));
            $sheet->getColumnDimension($col)->setWidth($width);
            if ($dernier > 12 && in_array(end($path), ['moyenne', 'cc', 'cm', 'moy_annuelle'], true)) {
                $sheet->getStyle($col.'13:'.$col.$dernier)->getNumberFormat()->setFormatCode('0.00');
            }
        }
        foreach ([2, 3, 8] as $i) {
            $sheet->mergeCells("B$i:H$i");
        }
        foreach (range(4, 7) as $i) {
            $sheet->mergeCells("D$i:H$i");
        }
        $sheet->getRowDimension(2)->setRowHeight(31);
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(15);
        $sheet->getStyle('C4:C7')->getFont()->setBold(true);
        $sheet->getStyle('B2:H8')->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(8)->setRowHeight(26);
        $sheet->getStyle('B8')->getAlignment()->setWrapText(true);
        $image = $this->payload['logo_binary'] ?? null;
        if ($image && function_exists('imagecreatefromstring')) {
            HabillageEcole::logo($sheet, 'A2', 32, @imagecreatefromstring($image));
        }
        $primary = ltrim($this->payload['primary'] ?? '', '#');
        if (preg_match('/^[a-f0-9]{6}$/i', $primary)) {
            $sheet->getStyle('B3:H3')->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB($primary);
        }
        $this->bandeau($sheet, 'B2:H2', '92D050');
        $this->bandeau($sheet, "A10:{$fin}12", 'DCE8F6');
        $sheet->mergeCells('A10:H11')->setCellValue('A10', 'IDENTIFICATION');
        foreach ($this->groupes as [$ligne, $debut, $stop, $titre, $bas]) {
            $plage = $lettre($debut).$ligne.':'.$lettre($stop).$bas;
            $sheet->mergeCells($plage);
            $this->bandeau($sheet, $plage, $bas !== $ligne ? '92D050' : ($ligne === 10 ? '49C4EB' : 'B5D1EF'));
        }
        $sheet->getRowDimension(10)->setRowHeight(29);
        $sheet->getRowDimension(11)->setRowHeight(40);
        $sheet->getRowDimension(12)->setRowHeight(48);
        $sheet->getStyle("A10:{$fin}{$dernier}")->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle("A10:{$fin}{$dernier}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('9EADC0');
        for ($r = 13; $r <= $dernier; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(32);
        }
        $base = $dernier + 2;
        $this->bandeau($sheet, "A$base:H$base", 'B5D1EF');
        $sheet->getStyle("A$base:H".$sheet->getHighestRow())->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        for ($r = $base; $r <= $base + count($this->legende); $r++) {
            $sheet->mergeCells("A$r:B$r")->mergeCells("C$r:D$r")->mergeCells("E$r:G$r");
            $sheet->getRowDimension($r)->setRowHeight($r === $base ? 24 : 45);
        }
    }

    private function bandeau(Worksheet $sheet, string $plage, string $couleur): void
    {
        $style = $sheet->getStyle($plage);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($couleur);
        $style->getFont()->setBold(true)->getColor()->setRGB('102B47');
    }
}
