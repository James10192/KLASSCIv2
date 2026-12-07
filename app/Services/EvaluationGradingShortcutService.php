<?php

namespace App\Services;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEvaluation;
use App\Models\User;
use Carbon\Carbon;

class EvaluationGradingShortcutService
{
    public function getShortcutSummary(?ESBTPAnneeUniversitaire $anneeEnCours, User $user, ?Carbon $today = null, bool $avecDetails = true): array
    {
        if (! $anneeEnCours || ! $user) {
            return ['show' => false];
        }

        $today = $today ?: Carbon::today();

        $baseQuery = ESBTPEvaluation::query()
            ->where('annee_universitaire_id', $anneeEnCours->id)
            ->where('status', '!=', ESBTPEvaluation::STATUS_CANCELLED)
            ->whereNotNull('date_evaluation')
            ->whereDate('date_evaluation', '<', $today)
            ->where('is_published', true)
            ->where('notes_published', false);

        $isTeacher = $user->can('identity.teach');
        $canSeeAll = $user->can('admin.access')
            || $user->can('identity.school_manager')
            || $user->can('identity.coordinate')
            || $user->can('exams.view')
            || $user->can('evaluations.view');

        if ($isTeacher && ! $canSeeAll) {
            $baseQuery->where('enseignant_id', $user->id);
        }

        // La relation Eloquent conserve les scopes de notes archivées/supprimées.
        $evaluations = (clone $baseQuery)->select('id')->withExists('notes')->toBase();
        $ligne = $baseQuery->getModel()->getConnection()->query()
            ->fromSub($evaluations, 'evaluations')
            ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN notes_exists = 0 THEN 1 END) AS sans_notes')
            ->first();
        $total = (int) $ligne->total;
        if ($total === 0) {
            return ['show' => false];
        }

        $missingNotes = (int) $ligne->sans_notes;
        $notesUnpublished = $total - $missingNotes;

        // La navbar ne consomme que les compteurs. Les autres écrans
        // conservent par défaut les cinq évaluations détaillées.
        $items = $avecDetails ? (clone $baseQuery)
            ->with(['classe', 'matiere'])
            ->withCount('notes')
            ->orderBy('date_evaluation', 'asc')
            ->limit(5)
            ->get()
            ->map(function (ESBTPEvaluation $evaluation) {
                return [
                    'id' => $evaluation->id,
                    'title' => $evaluation->titre,
                    'date' => $evaluation->date_evaluation,
                    'classe' => $evaluation->classe?->name,
                    'matiere' => $evaluation->matiere?->name,
                    'notes_count' => $evaluation->notes_count ?? 0,
                ];
            })
            ->toArray() : [];

        return [
            'show' => true,
            'total' => $total,
            'missing_notes' => $missingNotes,
            'notes_unpublished' => $notesUnpublished,
            'items' => $items,
        ];
    }
}
