<?php

namespace App\Domain\Notes;

use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPNote;
use Illuminate\Support\Facades\DB;
use App\Models\User;

/**
 * Changer le statut d'une évaluation — l'annuler, la réactiver, ou poser un
 * statut choisi — et en tirer les conséquences sur les moyennes.
 *
 * L'annulation retire les notes de l'évaluation de toute moyenne, la
 * réactivation les y remet, sans qu'aucune note ne soit enregistrée : rien ne
 * relance donc l'observateur des notes, et la moyenne enregistrée, qui
 * l'emporte sur les notes, gardait l'état d'avant. Chaque changement de statut
 * passe ici, et donc par {@see RecalculApresDeplacement::apresChangementDeStatut()} :
 * un écran qui annule une évaluation ne peut plus oublier le recalcul, faute
 * d'autre entrée.
 *
 * La publication suit le statut au même endroit : annuler dépublie, planifier
 * publie, réactiver publie selon le choix de la personne.
 */
final class ChangementDeStatut
{
    /** @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>} */
    public static function annuler(ESBTPEvaluation $evaluation, ?User $auteur): array
    {
        return self::appliquer($evaluation, $auteur, function (ESBTPEvaluation $e) {
            $e->status = ESBTPEvaluation::STATUS_CANCELLED;
            $e->is_published = false;
        });
    }

    /**
     * Le statut rendu dépend de la publication (brouillon tant qu'elle ne
     * l'est pas) : elle est posée d'abord.
     *
     * @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>}
     */
    public static function reactiver(ESBTPEvaluation $evaluation, bool $publier, ?User $auteur): array
    {
        return self::appliquer($evaluation, $auteur, function (ESBTPEvaluation $e) use ($publier) {
            $e->is_published = $publier;
            $e->status = $e->determineAutomaticStatus(null, false);
        });
    }

    /**
     * Un statut choisi. Planifier publie, annuler dépublie ; les autres
     * statuts laissent la publication telle quelle.
     *
     * @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>}
     */
    public static function poser(ESBTPEvaluation $evaluation, string $statut, ?User $auteur): array
    {
        return self::appliquer($evaluation, $auteur, function (ESBTPEvaluation $e) use ($statut) {
            $e->status = $statut;

            if ($statut === ESBTPEvaluation::STATUS_SCHEDULED) {
                $e->is_published = true;
            } elseif ($statut === ESBTPEvaluation::STATUS_CANCELLED) {
                $e->is_published = false;
            }
        });
    }

    /**
     * Transition historique de la régularisation LMD, dans sa transaction.
     * Ne pas acquérir ici de dossiers supplémentaires après des écritures.
     * La coordination complète de ce writer doit être faite au niveau du lot.
     */
    public static function terminerBrouillonLmd(ESBTPEvaluation $evaluation, ?User $auteur): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Transaction de régularisation obligatoire.');
        }
        $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
        if (! $courante || $courante->status !== ESBTPEvaluation::STATUS_DRAFT) {
            throw new \DomainException('Le statut de la régularisation a changé.');
        }
        foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode'] as $champ) {
            if ((string) $courante->{$champ} !== (string) $evaluation->{$champ}) {
                throw new \DomainException('Le périmètre de la régularisation a changé.');
            }
        }
        $courante->status = ESBTPEvaluation::STATUS_COMPLETED;
        $courante->updated_by = $auteur?->id;
        if (! $courante->save()) {
            throw new \RuntimeException('Statut de régularisation non enregistré.');
        }
        $evaluation->setRawAttributes($courante->getAttributes(), true);
        // Brouillon -> terminée ne traverse pas l'annulation : le recalcul
        // BTS historique ne faisait aucune opération sur cette transition.
    }

    /**
     * Le recalcul part après l'enregistrement, hors de toute transaction :
     * un recalcul en échec ne défait pas le changement de statut, il est
     * compté et dit dans l'avertissement.
     *
     * @param  \Closure(ESBTPEvaluation): void  $changer
     * @return array{avertissement: ?string, liens: array<int, array{libelle:string, url:string}>}
     */
    private static function appliquer(ESBTPEvaluation $evaluation, ?User $auteur, \Closure $changer): array
    {
        $dossiers = ESBTPNote::query()->where('evaluation_id', $evaluation->id)
            ->distinct()->pluck('etudiant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        // Seules ces intentions de publication sont transmises par le CLI.
        // Ne jamais réappliquer aveuglément les autres attributs d'un modèle ancien.
        $intentions = array_intersect_key($evaluation->getDirty(), array_flip(['is_published', 'notes_published']));
        if (array_diff_key($evaluation->getDirty(), $intentions) !== []) {
            throw new \DomainException('Des modifications de l’évaluation ne sont pas enregistrées.');
        }
        [$courante, $statutAvant] = DB::transaction(function () use ($evaluation, $auteur, $changer, $dossiers, $intentions) {
            foreach (array_chunk($dossiers, 100) as $lot) {
                if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                    throw new \DomainException('Un dossier étudiant a changé. Actualisez l’évaluation.');
                }
            }
            $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
            if (! $courante) {
                throw new \DomainException('Cette évaluation n’est plus disponible.');
            }
            foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'status', 'is_published', 'notes_published'] as $champ) {
                if ((string) $courante->getRawOriginal($champ) !== (string) $evaluation->getRawOriginal($champ)) {
                    throw new \DomainException('L’évaluation a changé. Actualisez avant de modifier son statut.');
                }
            }
            if (ESBTPNote::query()->where('evaluation_id', $courante->id)
                ->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Les dossiers de cette évaluation ont changé. Actualisez avant de modifier son statut.');
            }
            $statutAvant = $courante->status;
            $courante->forceFill($intentions);
            $changer($courante);
            $courante->updated_by = $auteur?->id;
            if (! $courante->save()) {
                throw new \RuntimeException('Changement de statut non enregistré.');
            }

            return [$courante, $statutAvant];
        });

        // Garder le contrat des appelants qui sérialisent leur modèle.
        $evaluation->setRawAttributes($courante->getAttributes(), true);
        $recalcul = RecalculApresDeplacement::apresChangementDeStatut($courante, $statutAvant, $auteur?->id);

        return [
            'avertissement' => MoyennesLaissees::apresChangementDeStatut($recalcul, $evaluation),
            'liens' => MoyennesLaissees::liens($recalcul, $auteur),
        ];
    }
}
