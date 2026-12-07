<?php

namespace App\Services;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEvaluation;
use Carbon\Carbon;

class EvaluationPublishShortcutService
{
    public function getShortcutSummary(?ESBTPAnneeUniversitaire $anneeEnCours, ?Carbon $today = null): array
    {
        if (!$anneeEnCours) {
            return ['show' => false];
        }

        $today = $today ?: Carbon::today();

        $baseQuery = ESBTPEvaluation::query()
            ->where('annee_universitaire_id', $anneeEnCours->id)
            ->where('is_published', false)
            ->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED);

        // Les cinq comptes partagent exactement le même périmètre.
        $jour = $today->toDateString();
        $ligne = $baseQuery->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN date_evaluation IS NULL THEN 1 END) AS undated')
            ->selectRaw('COUNT(CASE WHEN DATE(date_evaluation) < ? THEN 1 END) AS overdue', [$jour])
            ->selectRaw('COUNT(CASE WHEN DATE(date_evaluation) >= ? THEN 1 END) AS upcoming', [$jour])
            ->selectRaw('COUNT(CASE WHEN date_evaluation BETWEEN ? AND ? THEN 1 END) AS soon', [
                $today->copy()->startOfDay(), $today->copy()->addDays(7)->endOfDay(),
            ])->first();

        if ((int) $ligne->total === 0) {
            return ['show' => false];
        }

        return [
            'show' => true,
            'total' => (int) $ligne->total,
            'undated' => (int) $ligne->undated,
            'overdue' => (int) $ligne->overdue,
            'upcoming' => (int) $ligne->upcoming,
            'soon' => (int) $ligne->soon,
        ];
    }
}
