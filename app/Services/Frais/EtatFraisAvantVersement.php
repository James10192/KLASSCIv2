<?php

namespace App\Services\Frais;

use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPReliquatDetail;
use Illuminate\Support\Collection;

/** Lecture seule : les montants déjà versés et les plafonds issus de la même lecture. */
final class EtatFraisAvantVersement
{
    /** @return array{paye: Collection<int, float>, valide: Collection<int, float>, reste: array<int, float>} */
    public function pour(int $inscriptionId, ?int $saufPaiementId = null): array
    {
        $ventilation = app(MontantsParFrais::class);
        $base = ESBTPPaiement::query()->where('inscription_id', $inscriptionId)->horsReliquat()
            ->when($saufPaiementId !== null, fn ($q) => $q->where('id', '!=', $saufPaiementId));
        $versements = $ventilation->parStatutEtFrais((clone $base)->encaissements()->whereIn('status', ['validé', 'en_attente']));
        $avoirs = $ventilation->parFrais($base->avoires()->where('status', 'validé'));
        $valide = collect();
        $paye = collect();
        $valides = $versements['validé'] ?? [];
        $attentes = $versements['en_attente'] ?? [];
        foreach (array_keys($valides + $attentes) as $cat) {
            $net = ($valides[$cat] ?? 0.0) - ($avoirs[$cat] ?? 0.0);
            $valide[$cat] = max(0.0, $net);
            $paye[$cat] = max(0.0, $net + ($attentes[$cat] ?? 0.0));
        }

        $souscriptions = ESBTPFraisSubscription::query()
            ->where('inscription_id', $inscriptionId)
            ->where('is_active', true)
            ->with('fraisCategory')
            ->get()
            // L'ordre de service est celui que l'ecole a range. Aucune priorite
            // n'est codee ici : elle imposerait la reponse d'un etablissement a
            // tous les autres.
            ->sortBy(fn ($s) => [$s->fraisCategory->sort_order ?? 9999, $s->fraisCategory->id ?? 0])
            ->values();

        // L'origine ne peut pas réclamer la part transférée à un reliquat.
        // Même règle que SituationFinanciereEtudiant : un seul report par
        // souscription, le plus récent si des doublons historiques existent.
        $montantsReportes = ESBTPReliquatDetail::query()
            ->where('inscription_source_id', $inscriptionId)
            ->orderByDesc('id')
            ->get(['id', 'frais_subscription_id', 'montant_reliquat'])
            ->unique('frais_subscription_id')
            ->pluck('montant_reliquat', 'frais_subscription_id');

        $reste = [];

        foreach ($souscriptions as $sub) {
            // Montant non defini : l'ecole n'a pas encore dit ce que ce frais
            // coute. On ne lui oppose donc aucun plafond.
            if ($sub->montantNonDefini()) {
                continue;
            }

            $du = (float) $sub->chargedAmount();
            $dejaPaye = (float) ($paye[$sub->frais_category_id] ?? 0);
            $dejaReporte = (float) ($montantsReportes[$sub->id] ?? 0);

            $reste[(int) $sub->frais_category_id] = max(0.0, round($du - $dejaPaye - $dejaReporte, 2));
        }

        return ['paye' => $paye, 'valide' => $valide, 'reste' => $reste];
    }

}
