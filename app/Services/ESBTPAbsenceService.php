<?php

namespace App\Services;

use App\Models\ESBTPAbsence;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPClasse;
use Illuminate\Support\Facades\DB;

class ESBTPAbsenceService
{
    /**
     * Enregistrer une absence
     */
    public function enregistrerAbsence(array $data)
    {
        return DB::transaction(function () use ($data) {
            return ESBTPAbsence::create([
                'etudiant_id' => $data['etudiant_id'],
                'matiere_id' => $data['matiere_id'],
                'date' => $data['date_absence'],
                'hours' => $data['nombre_heures'],
                'motif' => $data['motif'] ?? null,
                'justified' => $data['est_justifiee'] ?? false,
                'justification_text' => $data['justification'] ?? null,
                'justification_date' => ($data['est_justifiee'] ?? false) ? now() : null,
                'periode' => $data['periode'],
                'annee_universitaire_id' => $data['annee_universitaire_id'],
                'created_by' => auth()->id()
            ]);
        });
    }

    /**
     * Justifier une absence
     */
    public function justifierAbsence(ESBTPAbsence $absence, string $justification)
    {
        return DB::transaction(function () use ($absence, $justification) {
            $absence->update([
                'justified' => true,
                'justification_text' => $justification,
                'justification_date' => now(),
                'updated_by' => auth()->id()
            ]);
            return $absence;
        });
    }

    /**
     * Annuler une justification d'absence
     */
    public function annulerJustification(ESBTPAbsence $absence)
    {
        return DB::transaction(function () use ($absence) {
            $absence->update([
                'justified' => false,
                'justification_text' => null,
                'justification_date' => null,
                'updated_by' => auth()->id()
            ]);
            return $absence;
        });
    }

    /**
     * Calculer le total des absences pour un étudiant sur une période
     */
    public function calculerTotalAbsences(ESBTPEtudiant $etudiant, $periode, $anneeUniversitaireId)
    {
        $heures = ESBTPAbsence::where('etudiant_id', $etudiant->id)
            ->where('periode', $periode)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->selectRaw('SUM(hours) AS total, SUM(CASE WHEN justified THEN hours ELSE 0 END) AS justifiees')
            ->toBase()->first();
        $total = (float) $heures->total;
        $justifiees = (float) $heures->justifiees;

        return [
            'total' => $total,
            'justifiees' => $justifiees,
            'non_justifiees' => round($total - $justifiees, 2),
        ];
    }

    /**
     * Calculer le pourcentage d'absences par matière
     */
    public function calculerPourcentageAbsencesParMatiere(ESBTPEtudiant $etudiant, ESBTPMatiere $matiere, $periode, $anneeUniversitaireId)
    {
        $totalHeuresMatiere = $matiere->heures_cm + $matiere->heures_td + $matiere->heures_tp;

        $totalAbsences = ESBTPAbsence::where('etudiant_id', $etudiant->id)
            ->where('matiere_id', $matiere->id)
            ->where('periode', $periode)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->sum('hours');

        if ($totalHeuresMatiere <= 0) {
            return 0;
        }

        return round(($totalAbsences / $totalHeuresMatiere) * 100, 2);
    }

    /**
     * Générer un rapport d'absences pour une classe
     */
    public function genererRapportClasse(ESBTPClasse $classe, $periode, $anneeUniversitaireId)
    {
        $rapport = [];
        $etudiants = $classe->etudiants()
            ->where('esbtp_inscriptions.annee_universitaire_id', $anneeUniversitaireId)
            ->where('esbtp_inscriptions.status', 'active')
            ->get()->unique('id');
        $matieres = $classe->matieres;
        $totaux = ESBTPAbsence::query()
            ->whereIn('etudiant_id', $etudiants->modelKeys())
            ->whereIn('matiere_id', $matieres->modelKeys())
            ->where('periode', $periode)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->selectRaw('etudiant_id, matiere_id, SUM(hours) as total, SUM(CASE WHEN justified THEN hours ELSE 0 END) as justifiees')
            ->groupBy('etudiant_id', 'matiere_id')
            ->get()->keyBy(fn ($ligne) => $ligne->etudiant_id.'-'.$ligne->matiere_id);

        foreach ($etudiants as $etudiant) {
            $absencesEtudiant = [
                'etudiant' => $etudiant->nom_complet,
                'matricule' => $etudiant->matricule,
                'total_absences' => 0,
                'absences_justifiees' => 0,
                'absences_non_justifiees' => 0,
                'matieres' => []
            ];

            foreach ($matieres as $matiere) {
                $ligne = $totaux->get($etudiant->id.'-'.$matiere->id);
                $totalMatiere = (float) ($ligne->total ?? 0);
                $justifieesMatiere = (float) ($ligne->justifiees ?? 0);
                $nonJustifieesMatiere = $totalMatiere - $justifieesMatiere;
                $heures = $matiere->heures_cm + $matiere->heures_td + $matiere->heures_tp;

                $absencesEtudiant['matieres'][$matiere->name] = [
                    'total' => $totalMatiere,
                    'justifiees' => $justifieesMatiere,
                    'non_justifiees' => $nonJustifieesMatiere,
                    'pourcentage' => $heures > 0 ? round(100 * $totalMatiere / $heures, 2) : 0
                ];

                $absencesEtudiant['total_absences'] += $totalMatiere;
                $absencesEtudiant['absences_justifiees'] += $justifieesMatiere;
                $absencesEtudiant['absences_non_justifiees'] += $nonJustifieesMatiere;
            }

            $rapport[] = $absencesEtudiant;
        }

        return $rapport;
    }
}
