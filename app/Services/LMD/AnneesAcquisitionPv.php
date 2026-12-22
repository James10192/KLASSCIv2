<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDResultatUE;
use Illuminate\Support\Collection;

trait AnneesAcquisitionPv
{
    /**
     * L'année où chaque UE a réellement été acquise, quand c'est avant l'année
     * du jury : un redoublant garde ses UE capitalisées, et le PV doit dire
     * l'année où il les a obtenues, pas l'année où on le délibère.
     *
     * La source est le bulletin de l'année d'acquisition (UE acquise ou
     * acquise par compensation). Le portefeuille de crédits ne suffit pas : il
     * n'enregistre qu'un total par bulletin, pas le détail par UE.
     *
     * @return array<string, string> « etudiant:ue » => année civile
     */
    private function anneesDAcquisitionAnterieures(int $anneeId, Collection $bulletins, ?string $anneeDuJury): array
    {
        $ueIds = $bulletins->flatMap(fn ($b) => $b->resultatsUEs->pluck('unite_enseignement_id'))->unique()->values();
        if ($ueIds->isEmpty()) {
            return [];
        }

        $anterieures = ESBTPLMDResultatUE::query()
            ->whereIn('etudiant_id', $bulletins->pluck('etudiant_id')->unique())
            ->whereIn('unite_enseignement_id', $ueIds)
            ->whereIn('statut', [ESBTPLMDResultatUE::STATUT_AQ, ESBTPLMDResultatUE::STATUT_APC])
            // Un bulletin publié seulement : un brouillon n'est pas une acquisition.
            ->whereHas('bulletin', fn ($q) => $q->where('is_published', true)
                ->where('annee_universitaire_id', '!=', $anneeId))
            ->with('bulletin.anneeUniversitaire')
            ->get();

        $annees = [];
        foreach ($anterieures as $resultat) {
            $annee = $this->anneeCivile($resultat->bulletin?->anneeUniversitaire);
            $cle = $resultat->etudiant_id.':'.$resultat->unite_enseignement_id;
            // Antérieure au jury seulement : une UE acquise APRÈS la session (PV
            // régénéré plus tard) n'est pas une UE capitalisée. Quatre chiffres
            // des deux côtés : l'ordre des chaînes est l'ordre des années.
            $anterieure = $annee !== null && ($anneeDuJury === null || $annee < $anneeDuJury);
            if ($anterieure && (! isset($annees[$cle]) || $annee < $annees[$cle])) {
                $annees[$cle] = $annee;
            }
        }

        return $annees;
    }

    /** L'année civile qui clôt une année universitaire : « 2025-2026 » donne 2026. */
    private function anneeCivile($anneeUniversitaire): ?string
    {
        $libelle = (string) ($anneeUniversitaire?->name ?? $anneeUniversitaire?->libelle ?? '');

        return preg_match_all('/\d{4}/', $libelle, $m) ? end($m[0]) : null;
    }
}
