<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use App\Domain\Exports\GabaritExcelEtablissement;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class ClasseEtudiantsExport implements FromCollection, WithHeadings, WithMapping, WithTitle, WithEvents, ShouldAutoSize
{
    protected $classe;
    protected $etudiants;
    protected $anneeCourante;
    protected $etablissement;
    private int $index = 0;

    public function __construct($classe, $etudiants, $anneeCourante, $etablissement = null)
    {
        $this->classe = $classe;
        $this->etudiants = $etudiants;
        $this->anneeCourante = $anneeCourante;
        $this->etablissement = $etablissement;
    }

    /**
     * Isole la ligne exportée : Eloquent peut partager le même modèle étudiant
     * entre plusieurs inscriptions. Ne jamais modifier le modèle source.
     */
    public static function etudiantsPourExport(\Illuminate\Support\Collection $inscriptions): \Illuminate\Support\Collection
    {
        return $inscriptions->map(function ($inscription) {
            if (! $inscription->etudiant) {
                return null;
            }

            $etudiant = clone $inscription->etudiant;
            $etudiant->setAttribute('date_inscription_export', $inscription->date_inscription);

            return $etudiant;
        })->filter()->sortBy(['nom', 'prenoms'])->values();
    }

    /**
     * Résout le parent/tuteur principal depuis la relation déjà chargée
     * (évite un N+1 via l'accesseur getTuteurAttribute). Priorité au tuteur.
     */
    private function resolveParent($etudiant)
    {
        $parents = $etudiant->relationLoaded('parents') ? $etudiant->parents : collect();

        if ($parents->isEmpty()) {
            return null;
        }

        return $parents->first(fn ($p) => (bool) optional($p->pivot)->is_tuteur) ?? $parents->first();
    }

    /**
     * @return \Illuminate\Support\Collection
     */
    public function collection()
    {
        return $this->etudiants;
    }

    /**
     * Définir les en-têtes de colonnes
     */
    public function headings(): array
    {
        $h = [
            'N°',
            'Matricule',
            'Nom',
            'Prénom',
            'Sexe',
            'Date de naissance',
            'Lieu de naissance',
            'Téléphone',
            'Email',
            'Adresse',
            'Nom du parent/tuteur',
            'Prénom du parent/tuteur',
            'Téléphone parent',
            'Email parent',
            'Profession parent',
            'Statut inscription',
            'Date inscription',
            'Classe',
            'Filière',
            'Niveau',
            'Année universitaire'
        ];

        if ($this->canIncludeAccessibility()) {
            $h[] = 'Accessibilité';
            $h[] = 'Aménagements';
        }

        return $h;
    }

    private function canIncludeAccessibility(): bool
    {
        $user = auth()->user();
        return $user !== null && $user->can('students.accessibility.export');
    }

    /**
     * Mapper chaque étudiant vers une ligne du fichier Excel
     */
    public function map($etudiant): array
    {
        $this->index++;

        $parent = $this->resolveParent($etudiant);
        $dateInscription = $etudiant->getAttribute('date_inscription_export');

        $row = [
            $this->index,
            $etudiant->matricule ?? 'N/A',
            $etudiant->nom ?? '',
            $etudiant->prenoms ?? '',
            $etudiant->sexe ?? 'N/A',
            $etudiant->date_naissance ? \Carbon\Carbon::parse($etudiant->date_naissance)->format('d/m/Y') : 'N/A',
            $etudiant->lieu_naissance ?? 'N/A',
            $etudiant->telephone ?? 'N/A',
            $etudiant->emailPersonnelRenseigne() ?? 'Non renseigné',
            $etudiant->adresseResidence() ?? 'Non renseigné',
            $parent ? ($parent->nom ?? 'N/A') : 'N/A',
            $parent ? ($parent->prenoms ?? 'N/A') : 'N/A',
            $parent ? ($parent->telephone ?? 'N/A') : 'N/A',
            $parent ? ($parent->email ?? 'N/A') : 'N/A',
            $parent ? ($parent->profession ?? 'N/A') : 'N/A',
            'Actif', // Statut inscription (la requête ne remonte que les inscriptions actives)
            $dateInscription ? \Carbon\Carbon::parse($dateInscription)->format('d/m/Y') : 'N/A',
            $this->classe->name,
            $this->classe->filiere ? $this->classe->filiere->name : 'N/A',
            $this->classe->niveau ? $this->classe->niveau->name : 'N/A',
            $this->anneeCourante ? $this->anneeCourante->name : 'N/A'
        ];

        if ($this->canIncludeAccessibility()) {
            $profile = $etudiant->accessibilityProfile ?? null;
            $row[] = $profile ? $profile->summaryBadge() : '—';
            $row[] = $profile ? implode(', ', $profile->accommodationLabels()) : '—';
        }

        return $row;
    }

    /**
     * Titre de la feuille Excel
     */
    public function title(): string
    {
        return mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':', "'"], ' ', $this->classe->name), 0, 20).' '.$this->classe->id;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = Coordinate::stringFromColumnIndex(count($this->headings()));
                $gabarit = new GabaritExcelEtablissement();
                $heading = $gabarit->poserBandeau($sheet, 1, $lastColumn,
                    'Liste complète des étudiants',
                    $this->classe->name.' · '.($this->anneeCourante?->name ?? 'Année courante'));
                $gabarit->styleEntete($sheet, "A{$heading}:{$lastColumn}{$heading}");
                $sheet->getRowDimension($heading)->setRowHeight(32);
                $sheet->freezePane('C'.($heading + 1));
                $sheet->setAutoFilter("A{$heading}:{$lastColumn}".$sheet->getHighestDataRow());
                // Le logo partagé occupe la colonne A : réserver sa largeur minimale.
                $sheet->getColumnDimension('A')->setAutoSize(false)->setWidth(16);
                $gabarit->miseEnPage($sheet, 'landscape', $heading);
            },
        ];
    }
}
