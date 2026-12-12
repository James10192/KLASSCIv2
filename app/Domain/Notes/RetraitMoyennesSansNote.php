<?php

declare(strict_types=1);

namespace App\Domain\Notes;

use App\Models\ESBTPEtudiant;
use App\Models\ESBTPResultat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use DomainException;
use LogicException;

/** Retrait borné : même prédicat d'absence de note à la lecture et à l'écriture. */
final class RetraitMoyennesSansNote
{
    public function verrouiller(Builder $requete): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Transaction de retrait obligatoire.');
        }

        $cibles = (clone $requete)->orderBy('id')->limit(1001)->get(['id', 'etudiant_id']);
        if ($cibles->count() > 1000) {
            throw new DomainException('Trop de moyennes à retirer en une opération.');
        }
        $ids = $cibles->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return collect();
        }
        // Même ordre que les autres mutations du dossier académique.
        $etudiants = $cibles->pluck('etudiant_id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        foreach (array_chunk($etudiants, 100) as $lot) {
            $verrouilles = ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id']);
            if ($verrouilles->count() !== count($lot)) {
                throw new DomainException('Un dossier étudiant a changé.');
            }
        }
        $lignes = (clone $requete)->whereIn('esbtp_resultats.id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($lignes->pluck('id')->map(fn ($id) => (int) $id)->all() !== $ids) {
            throw new DomainException('Les moyennes sans note ont changé. Actualisez le dossier.');
        }

        return $lignes;
    }

    /**
     * À appeler sous les verrous étudiants et résultats, avant le retrait.
     * Ne jamais réécrire un bulletin signé ou publié via un nettoyage.
     */
    public function bulletinsACorriger(Collection $lignes, int $classeId, int $anneeId, array $periodes, \App\Models\User $acteur): Collection
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Transaction de retrait obligatoire.');
        }
        if ($lignes->isEmpty()) {
            return collect();
        }
        $bulletins = \App\Models\ESBTPBulletin::query()
            ->whereIn('etudiant_id', $lignes->pluck('etudiant_id')->unique()->values()->all())
            ->where('classe_id', $classeId)->where('annee_universitaire_id', $anneeId)
            ->whereIn('periode', $periodes)->orderBy('id')->lockForUpdate()
            ->limit(7)->get(['id', 'etudiant_id', 'classe_id', 'annee_universitaire_id', 'periode',
                'is_published', 'signature_responsable', 'signature_directeur', 'signature_parent']);
        if ($bulletins->contains(fn ($b) => $b->is_published || $b->signature_responsable
            || $b->signature_directeur || $b->signature_parent)) {
            throw new DomainException('Un bulletin est publié ou signé : correction officielle requise. Aucun retrait effectué.');
        }
        if ($bulletins->isNotEmpty() && ! $acteur->can('bulletins.edit')) {
            throw new DomainException('La régénération des bulletins existants nécessite le droit de modifier les bulletins.');
        }
        if ($bulletins->count() > 6) {
            throw new DomainException('Plus de six bulletins à régénérer : utilisez le retrait individuel ou une correction par dossier. Aucun retrait effectué.');
        }
        if ($bulletins->pluck('etudiant_id')->unique()->count() !== $bulletins->count()) {
            throw new DomainException('Plusieurs bulletins existent pour le même semestre : consolidation requise.');
        }

        return $bulletins;
    }

    public function retirer(Builder $requete, Collection $lignes, int $auteur, string $canal): int
    {
        if (DB::transactionLevel() === 0 || $auteur <= 0
            || ! in_array($canal, ['retrait_sans_note_web', 'retrait_sans_note_assistant'], true)) {
            throw new LogicException('Contexte de retrait invalide.');
        }
        $total = 0;
        foreach ($lignes->chunk(100) as $lot) {
            // Ne jamais remplacer ce prédicat par un delete() sur le modèle
            // déjà chargé : la note pourrait être revenue entre les deux.
            $nombre = (clone $requete)->whereIn('esbtp_resultats.id', $lot->pluck('id'))
                ->update(['deleted_at' => now()]);
            if ($nombre !== $lot->count()) {
                throw new DomainException('Une note ou une moyenne a changé. Retrait annulé.');
            }
            $traces = [];
            foreach ($lot as $ligne) {
                $traces[] = TraceSaisieMoyenne::mutation($ligne, TraceSaisieMoyenne::etat($ligne),
                    'retiree', $canal, $auteur);
            }
            TraceSaisieMoyenne::enregistrer($traces);
            $total += $nombre;
        }

        return $total;
    }
}
