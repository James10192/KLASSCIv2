<?php

namespace App\Domain\Notes;

use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPNote;
use App\Models\ESBTPSeanceCours;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Supprimer une évaluation, et en tirer les conséquences sur les moyennes.
 *
 * La suppression est douce : les notes restent en base, mais le recalcul ne
 * lit plus que celles d'une évaluation vivante. Sans recalcul, la moyenne
 * enregistrée — qui l'emporte sur les notes — gardait celles d'une évaluation
 * que plus personne ne voit. Les deux écrans qui suppriment une évaluation
 * (la liste des évaluations, et la suppression d'une séance de devoir)
 * passent par ici.
 *
 * Le recalcul part après la suppression, hors de toute transaction : un
 * recalcul en échec ne la défait pas, il est compté et dit.
 */
final class SuppressionDEvaluation
{
    /** @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>} */
    public static function supprimer(ESBTPEvaluation $evaluation, ?User $auteur): array
    {
        $dossiers = self::dossiers($evaluation);
        $supprimee = DB::transaction(function () use ($evaluation, $dossiers) {
            $courante = self::verrouillerPourSuppression($evaluation, $dossiers);
            if (! $courante->delete()) {
                throw new \RuntimeException('Suppression de l’évaluation refusée.');
            }

            return $courante;
        });

        return self::recalculerApres($supprimee, $auteur);
    }

    /**
     * Une séance, et son devoir de séance s'il y en a un : l'un ne part pas
     * sans l'autre.
     *
     * @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>}
     */
    public static function supprimerLaSeance(ESBTPSeanceCours $seance, ?User $auteur): array
    {
        $devoir = self::devoirDe($seance);

        $dossiers = $devoir ? self::dossiers($devoir) : [];
        $supprime = DB::transaction(function () use ($seance, $devoir, $dossiers) {
            // Dossiers, puis évaluation, puis séance : ne jamais repartir
            // de la séance verrouillée pour chercher de nouveaux dossiers.
            $courant = $devoir ? self::verrouillerPourSuppression($devoir, $dossiers) : null;
            $seanceCourante = ESBTPSeanceCours::query()->lockForUpdate()->find($seance->getKey());
            if (! $seanceCourante
                || $seanceCourante->type !== $seance->type
                || (int) $seanceCourante->homework_evaluation_id !== (int) $seance->homework_evaluation_id
                || ($seanceCourante->type === ESBTPSeanceCours::TYPE_HOMEWORK
                    && $seanceCourante->homework_evaluation_id && ! $courant)) {
                throw new \DomainException('La séance ou son devoir a changé. Actualisez avant de supprimer.');
            }
            if ($courant && ! $courant->delete()) {
                throw new \RuntimeException('Suppression du devoir refusée.');
            }
            if (! $seanceCourante->delete()) {
                throw new \RuntimeException('Suppression de la séance refusée.');
            }

            return $courant;
        });

        return $supprime ? self::recalculerApres($supprime, $auteur) : ['avertissement' => null, 'liens' => []];
    }

    /**
     * Le devoir qui retient la séance, ou null si elle peut partir.
     * Supprimer une séance emporte son devoir : la même règle
     * ({@see ESBTPEvaluation::isDeletable()}) s'applique.
     */
    public static function devoirQuiRetient(ESBTPSeanceCours $seance): ?ESBTPEvaluation
    {
        $devoir = self::devoirDe($seance);

        return $devoir !== null && ! $devoir->isDeletable() ? $devoir : null;
    }

    /** Le refus nomme le devoir, pour qu'on le retrouve dans la liste. */
    public static function refusDeLaSeance(ESBTPEvaluation $devoir): string
    {
        $date = $devoir->date_evaluation ? ' du '.$devoir->date_evaluation->format('d/m/Y') : '';

        // Le libellé de statut est celui d'une évaluation, au féminin : on le
        // cite (« Terminée ») plutôt que de l'accorder avec « devoir ».
        return 'Le devoir « '.($devoir->titre ?: 'sans titre').' »'.$date.' a le statut « '.$devoir->status_label
            .' » : annulez-le d\'abord depuis la liste des évaluations, puis supprimez la séance.';
    }

    private static function dossiers(ESBTPEvaluation $evaluation): array
    {
        return ESBTPNote::query()->where('evaluation_id', $evaluation->id)
            ->distinct()->pluck('etudiant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    private static function verrouillerPourSuppression(ESBTPEvaluation $evaluation, array $dossiers): ESBTPEvaluation
    {
        foreach (array_chunk($dossiers, 100) as $lot) {
            if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                throw new \DomainException('Un dossier étudiant a changé. Actualisez avant de supprimer.');
            }
        }
        $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
        if (! $courante || ! $courante->isDeletable()) {
            throw new \DomainException('Cette évaluation ne peut plus être supprimée dans son état actuel.');
        }
        foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'status'] as $champ) {
            if ((string) $courante->{$champ} !== (string) $evaluation->{$champ}) {
                throw new \DomainException('Le périmètre de l’évaluation a changé. Actualisez avant de supprimer.');
            }
        }

        // Lecture courante du périmètre : ne pas acquérir tardivement un
        // nouveau dossier si une note a été ajoutée depuis le préchargement.
        if (ESBTPNote::query()->where('evaluation_id', $courante->id)
            ->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
            throw new \DomainException('Les dossiers de cette évaluation ont changé. Actualisez avant de supprimer.');
        }

        return $courante;
    }

    private static function devoirDe(ESBTPSeanceCours $seance): ?ESBTPEvaluation
    {
        return $seance->type === ESBTPSeanceCours::TYPE_HOMEWORK ? $seance->homeworkEvaluation : null;
    }

    /** @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>} */
    private static function recalculerApres(ESBTPEvaluation $evaluation, ?User $auteur): array
    {
        $recalcul = RecalculApresDeplacement::apresSuppression($evaluation, $auteur?->id);

        return [
            'avertissement' => MoyennesLaissees::apresSuppression($recalcul),
            'liens' => MoyennesLaissees::liens($recalcul, $auteur),
        ];
    }
}
