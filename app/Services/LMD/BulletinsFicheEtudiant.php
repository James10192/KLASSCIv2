<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lecture des bulletins LMD de la fiche uniquement.
 * Le cumul des CECT garde son périmètre historique par classe ; les cartes
 * annuelles utilisent toujours le couple exact classe/année.
 */
final class BulletinsFicheEtudiant
{
    public function charger(int $etudiantId, iterable $classes): Collection
    {
        $ids = collect($classes)->filter()->unique()->values()->all();
        if ($ids === []) {
            return new Collection();
        }

        return ESBTPLMDBulletin::query()
            ->where('etudiant_id', $etudiantId)
            ->whereIn('classe_id', $ids)
            ->get();
    }

    public function pourClasseAnnee(Collection $bulletins, int $classeId, int $anneeId): Collection
    {
        return $bulletins->filter(fn (ESBTPLMDBulletin $b) =>
            (int) $b->classe_id === $classeId && (int) $b->annee_universitaire_id === $anneeId
        )->sortBy('semestre')->values();
    }
}
