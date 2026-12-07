<?php

namespace App\Services\Reinscription;

use Illuminate\Support\Collection;

/** Lecture de l'éligibilité sur les objets déjà sélectionnés pour la liste. */
final class SoldesDeLaListe
{
    /**
     * @param array<int, true> $dejaLus objets calculés dans cette même requête
     * @return array<int, true>
     */
    public function appliquer(Collection $lignes, ?int $anneeId, array $dejaLus = []): array
    {
        $etudiants = $lignes->map(fn ($ligne) => is_array($ligne) ? ($ligne['etudiant'] ?? null) : null)
            ->filter(fn ($etudiant) => is_object($etudiant) && ! isset($dejaLus[spl_object_id($etudiant)]))
            ->values();
        if ($etudiants->isEmpty()) {
            return $dejaLus;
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
            $dejaLus[spl_object_id($etudiant)] = true;
        }

        return $dejaLus;
    }
}
