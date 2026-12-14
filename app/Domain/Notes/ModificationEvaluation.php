<?php

namespace App\Domain\Notes;

use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPNote;
use Illuminate\Support\Facades\DB;

final class ModificationEvaluation
{
    // Même ordre que la saisie. Les notes courantes servent également au contrôle du barème.
    public static function sousVerrou(ESBTPEvaluation $evaluation, \Closure $modifier)
    {
        $dossiers = ESBTPNote::where('evaluation_id', $evaluation->id)->distinct()->pluck('etudiant_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        return DB::transaction(function () use ($evaluation, $modifier, $dossiers) {
            foreach (array_chunk($dossiers, 100) as $lot) {
                if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                    throw new \DomainException('Un dossier étudiant a changé.');
                }
            }
            $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
            if (! $courante) {
                throw new \DomainException('Cette évaluation n’est plus disponible.');
            }
            foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'status', 'is_published', 'notes_published', 'bareme', 'coefficient', 'titre', 'description', 'type', 'date_evaluation', 'duree_minutes'] as $champ) {
                if ((string) $courante->getRawOriginal($champ) !== (string) $evaluation->getRawOriginal($champ)) {
                    throw new \DomainException('L’évaluation a changé.');
                }
            }
            $query = ESBTPNote::where('evaluation_id', $courante->id);
            if ((clone $query)->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Les dossiers de l’évaluation ont changé.');
            }
            $notes = $query->whereIn('etudiant_id', $dossiers)->orderBy('id')
                ->lockForUpdate()->get(['id', 'note', 'is_absent']);

            return $modifier($courante, $notes);
        });
    }
}
