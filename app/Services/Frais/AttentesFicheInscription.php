<?php

namespace App\Services\Frais;

use App\Models\ESBTPPaiement;

/**
 * Montants en attente affichés sur la fiche inscription : catégorie propre
 * du versement, comme historiquement, hors reliquats et hors avoirs.
 */
final class AttentesFicheInscription
{
    public function pour(int $inscriptionId): array
    {
        return ESBTPPaiement::query()
            ->where('inscription_id', $inscriptionId)
            ->where('status', 'en_attente')
            ->horsReliquat()
            ->whereNotNull('frais_category_id')
            ->get(['id', 'frais_category_id', 'montant', 'nature', 'status'])
            ->groupBy('frais_category_id')
            ->map(fn ($paiements) => ESBTPPaiement::pendingEncaissementsFrom($paiements))
            ->all();
    }
}
