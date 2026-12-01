<?php

namespace App\Services\Attendance;

use App\Models\ESBTPAttendance;
use App\Models\ESBTPAttendanceManualHours;

/**
 * Lecture groupée pour les années affichées dans la fiche étudiant.
 * Le scope finalOnly reste la source de vérité des appels définitifs.
 */
final class PresencesFicheEtudiant
{
    public function pour(int $etudiantId, iterable $annees): array
    {
        $ids = collect($annees)->filter()->unique()->values()->all();
        if ($ids === []) {
            return ['seances' => collect(), 'manuelles' => collect()];
        }

        $seances = ESBTPAttendance::finalOnly()
            ->where('etudiant_id', $etudiantId)
            ->whereIn('annee_universitaire_id', $ids)
            ->selectRaw("annee_universitaire_id, COUNT(*) as total, SUM(CASE WHEN statut='present' THEN 1 ELSE 0 END) as nb_presences, SUM(CASE WHEN statut='absent' THEN 1 ELSE 0 END) as nb_absences, SUM(CASE WHEN statut='excuse' THEN 1 ELSE 0 END) as nb_absences_just, SUM(CASE WHEN statut IN ('retard','late') THEN 1 ELSE 0 END) as nb_retards")
            ->groupBy('annee_universitaire_id')
            ->get()
            ->keyBy('annee_universitaire_id');

        $manuelles = ESBTPAttendanceManualHours::with('matiere:id,name')
            ->where('etudiant_id', $etudiantId)
            ->whereIn('annee_universitaire_id', $ids)
            ->orderBy('matiere_id')
            ->orderBy('periode')
            ->get()
            ->groupBy('annee_universitaire_id');

        return ['seances' => $seances, 'manuelles' => $manuelles];
    }
}
