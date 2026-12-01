<?php

namespace App\Services\Reinscription;

use Illuminate\Support\Collection;

/** Lecture de l'éligibilité sur les objets déjà sélectionnés pour la liste. */
final class SoldesDeLaListe
{
    public function appliquer(Collection $lignes, ?int $anneeId): void
    {
        $etudiants = $lignes->map(fn ($ligne) => is_array($ligne) ? ($ligne['etudiant'] ?? null) : null)
            ->filter()->values();
        if ($etudiants->isEmpty()) {
            return;
        }

        // Garder la sélection historique latest() de l'inscription : aucune
        // nouvelle règle sur les dates ex aequo ou les statuts.
        $inscriptions = [];
        foreach ($etudiants as $etudiant) {
            if (! array_key_exists($etudiant->id, $inscriptions)) {
                $inscriptions[$etudiant->id] = $anneeId
                    ? $etudiant->inscriptions()->where('annee_universitaire_id', $anneeId)->latest()->value('id')
                    : null;
            }
        }
        $soldes = SoldeDeReinscription::pourInscriptions(array_values(array_filter($inscriptions)));
        $tolerance = EligibiliteReinscription::tolerance();
        foreach ($etudiants as $etudiant) {
            $id = $inscriptions[$etudiant->id];
            $montants = $soldes[$id] ?? ['du' => 0, 'paye' => 0];
            $etudiant->montant_attendu = $montants['du'];
            $etudiant->montant_paye = $montants['paye'];
            $etudiant->solde_restant = $montants['du'] - $montants['paye'];
            $etudiant->peut_reinscrire = $id !== null && $etudiant->solde_restant <= $tolerance;
        }
    }
}
