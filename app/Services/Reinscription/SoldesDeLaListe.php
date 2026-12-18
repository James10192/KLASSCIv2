<?php

namespace App\Services\Reinscription;

use App\Models\ESBTPInscription;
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

        // Même dossier finalisé que ClassesDeReinscription pour l’année à solder.
        $inscriptions = $anneeId ? ESBTPInscription::query()
            ->where('annee_universitaire_id', $anneeId)
            ->whereIntegerInRaw('etudiant_id', $etudiants->pluck('id')->unique()->all())
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->whereNotNull('classe_id')
            ->latest('id')->get(['id', 'etudiant_id'])
            ->unique('etudiant_id')->pluck('id', 'etudiant_id')->all() : [];
        $soldes = SoldeDeReinscription::pourInscriptions(array_values(array_filter($inscriptions)));
        $tolerance = EligibiliteReinscription::tolerance();
        foreach ($etudiants as $etudiant) {
            $id = $inscriptions[$etudiant->id] ?? null;
            $montants = $soldes[$id] ?? ['du' => 0, 'paye' => 0];
            $etudiant->solde_disponible = $id !== null;
            $etudiant->montant_attendu = $montants['du'];
            $etudiant->montant_paye = $montants['paye'];
            $etudiant->solde_restant = $montants['du'] - $montants['paye'];
            $etudiant->peut_reinscrire = $id !== null && $etudiant->solde_restant <= $tolerance;
            $dejaLus[spl_object_id($etudiant)] = true;
        }

        return $dejaLus;
    }
}
