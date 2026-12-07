<?php

namespace App\Services\Finances;

use App\Models\ESBTPPaiement;

/** Agrégats nets validés, sans reliquats, par inscription. */
final class MontantsNetsParInscription
{
    /**
     * Même périmètre que netPaidForInscription(id), sans catégorie ni attente.
     * Deux agrégats groupés, indépendants du nombre d'années : conserver les
     * scopes historiques et la borne à zéro séparément pour chaque inscription.
     * Aucun cache ; les avoirs et reliquats restent traités par leurs règles.
     *
     * @param array<int, int> $ids
     * @return array<int, float>
     */
    public static function pour(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $base = ESBTPPaiement::query()->whereIn('inscription_id', $ids)->valides()->horsReliquat();
        $encaissements = (clone $base)->encaissements()
            ->groupBy('inscription_id')->selectRaw('inscription_id, SUM(montant) AS total')
            ->pluck('total', 'inscription_id');
        $avoirs = (clone $base)->avoires()
            ->groupBy('inscription_id')->selectRaw('inscription_id, SUM(montant) AS total')
            ->pluck('total', 'inscription_id');

        $nets = [];
        foreach ($ids as $id) {
            $nets[$id] = max(0.0, (float) ($encaissements[$id] ?? 0) - (float) ($avoirs[$id] ?? 0));
        }

        return $nets;
    }
}
