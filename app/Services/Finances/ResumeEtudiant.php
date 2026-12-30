<?php

namespace App\Services\Finances;

use App\Models\ESBTPInscription;

/** Même année de référence et mêmes reports que la fiche étudiant. */
final class ResumeEtudiant
{
    public function __construct(private readonly SituationFinanciereEtudiant $situation) {}

    /** @return array{du:float,paye:float,courant:float,credit:float,arrieres:float,total:float,taux:float} */
    public function pour(ESBTPInscription $inscription): array
    {
        $dossier = $this->situation->pour((int) $inscription->etudiant_id, (int) $inscription->id);
        $annee = $dossier['annees']->firstWhere('inscription_id', (int) $inscription->id);
        $du = (float) ($annee['du'] ?? 0);
        $paye = (float) ($annee['paye'] ?? 0);

        return [
            'du' => $du,
            'paye' => $paye,
            'courant' => $dossier['courant'],
            'credit' => (float) ($annee['credit'] ?? 0),
            'arrieres' => $dossier['arrieres'],
            'total' => $dossier['total'],
            'taux' => $du > 0 ? min(100.0, round(100 * $paye / $du, 2)) : 0.0,
        ];
    }
}
