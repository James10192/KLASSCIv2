<?php

namespace App\Services\Dashboard;

use App\Models\ESBTPInscription;

/** Indicateurs du dashboard secrétaire, sans cache ni changement des périmètres. */
final class InscriptionsEnAttente
{
    /** @return array{pendingInscriptionsCount:int,pendingCurrentYearInscriptionsCount:int,pendingCurrentYearInscriptionsByStep:array<string,int>} */
    public function pourSecretaire(?int $anneeId): array
    {
        $query = ESBTPInscription::query()->pendingValidation();

        if ($anneeId === null) {
            return [
                'pendingInscriptionsCount' => $query->count(),
                'pendingCurrentYearInscriptionsCount' => 0,
                'pendingCurrentYearInscriptionsByStep' => [],
            ];
        }

        // Le compteur principal inclut les actives à workflow null. Le sous-total
        // historique et sa ventilation ne les incluent pas, sauf statut en attente.
        $ligne = $query->where('annee_universitaire_id', $anneeId)->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN status IN (?, ?) OR workflow_step IS NOT NULL THEN 1 END) AS annee', ['en_attente', 'pending'])
            ->selectRaw('COUNT(CASE WHEN workflow_step = ? THEN 1 END) AS prospect', ['prospect'])
            ->selectRaw('COUNT(CASE WHEN workflow_step = ? THEN 1 END) AS documents_complets', ['documents_complets'])
            ->selectRaw('COUNT(CASE WHEN workflow_step = ? THEN 1 END) AS en_validation', ['en_validation'])
            ->first();

        return [
            'pendingInscriptionsCount' => (int) $ligne->total,
            'pendingCurrentYearInscriptionsCount' => (int) $ligne->annee,
            'pendingCurrentYearInscriptionsByStep' => [
                'prospect' => (int) $ligne->prospect,
                'documents_complets' => (int) $ligne->documents_complets,
                'en_validation' => (int) $ligne->en_validation,
            ],
        ];
    }
}
