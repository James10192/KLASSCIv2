<?php

namespace App\Services\Dashboard;

use App\Models\ESBTPClasse;
use App\Models\ESBTPEmploiTemps;

/** Lecture partagée entre le dashboard coordinateur et son actualisation AJAX. */
final class IndicateursEmploiTemps
{
    /** @return array{totalEmploiTemps:int,activeEmploiTemps:int,expiredEmploiTemps:int,classesWithoutTimetable:int} */
    public function pour(?int $anneeId): array
    {
        $date = today()->toDateString();
        $query = ESBTPEmploiTemps::query()
            ->when($anneeId !== null, fn ($q) => $q->where('annee_universitaire_id', $anneeId));

        $ligne = (clone $query)->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN is_active = ? AND DATE(date_debut) <= ? AND DATE(date_fin) >= ? THEN 1 END) AS actifs', [true, $date, $date])
            ->selectRaw('COUNT(CASE WHEN DATE(date_fin) < ? THEN 1 END) AS expires', [$date])
            ->first();

        // Même NOT IN que la liste d'identifiants historique, y compris sa
        // sémantique SQL pour une valeur NULL. Ne pas hydrater les emplois du temps.
        $classesSans = ESBTPClasse::where('is_active', true)
            ->whereNotIn('id', (clone $query)->select('classe_id')->toBase())
            ->count();

        return [
            'totalEmploiTemps' => (int) $ligne->total,
            'activeEmploiTemps' => (int) $ligne->actifs,
            'expiredEmploiTemps' => (int) $ligne->expires,
            'classesWithoutTimetable' => $classesSans,
        ];
    }
}
