<?php

namespace App\Domain\Comptabilite\Paiements\Actions;

use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rejette un versement en attente, sous le même verrou que sa validation.
 *
 * Le statut est relu sous verrou : sans cela, un rejet parti d'une page déjà
 * ouverte pouvait écraser une validation faite entre-temps, et laisser un
 * dossier d'admission « payé » sur un versement rejeté.
 *
 * Les verrous de période et de réconciliation sont vérifiés par l'appelant.
 */
class RejeterPaiement
{
    public function execute(ESBTPPaiement $paiement, ?User $agent, string $motif): ESBTPPaiement
    {
        return DB::transaction(function () use ($paiement, $agent, $motif) {
            $verrou = ESBTPPaiement::query()->lockForUpdate()->findOrFail($paiement->id);

            if (in_array($verrou->status, ['validé', 'rejeté', 'annulé'], true)) {
                throw new \DomainException(match ($verrou->status) {
                    'validé' => 'Ce paiement est déjà validé et ne peut pas être rejeté.',
                    'rejeté' => 'Ce paiement est déjà rejeté.',
                    default => 'Ce paiement a déjà été traité.',
                });
            }

            $verrou->update([
                'status' => 'rejeté',
                'date_validation' => now(),
                'validateur_id' => $agent?->id,
                'commentaire' => $motif,
            ]);

            return $verrou;
        });
    }
}
