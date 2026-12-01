<?php

namespace App\Services\Dashboard;

use App\Models\ESBTPEvaluation;
use Illuminate\Database\Eloquent\Builder;

/** Même périmètre et mêmes compteurs pour la page coordinateur et son AJAX. */
final class IndicateursEvaluations
{
    public function portee(?int $anneeId): Builder
    {
        return ESBTPEvaluation::query()->when($anneeId !== null, fn ($q) =>
            $q->whereHas('classe', fn ($classe) => $classe->where('annee_universitaire_id', $anneeId))
        );
    }

    /** @return array{totalExamens:int,evaluationsSansNotesCount:int} */
    public function compteurs(Builder $portee): array
    {
        // withExists applique les scopes de la relation notes, y compris les
        // notes archivées et supprimées. Le CASE exclut les évaluations du jour.
        $evaluations = (clone $portee)->select('id', 'date_evaluation')->withExists('notes')->toBase();
        $ligne = $portee->getModel()->getConnection()->query()
            ->fromSub($evaluations, 'evaluations')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN date_evaluation < ? AND notes_exists = 0 THEN 1 END) AS sans_notes', [today()->toDateString()])
            ->first();

        return [
            'totalExamens' => (int) $ligne->total,
            'evaluationsSansNotesCount' => (int) $ligne->sans_notes,
        ];
    }
}
