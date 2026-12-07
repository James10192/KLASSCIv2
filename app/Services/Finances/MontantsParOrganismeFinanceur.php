<?php

namespace App\Services\Finances;

use App\Models\ESBTPOrganismeFinanceur;
use App\Models\ESBTPPaiement;
use Illuminate\Support\Collection;

/**
 * Projection préparatoire, sans modifier les états existants. Les anciennes
 * collectivités et leurs écritures rattachées convergent sur le même code.
 */
final class MontantsParOrganismeFinanceur
{
    /**
     * @return array{valides: array, en_attente: array}
     * Dimensions : inscription, catégorie (0 = non attribuée), clé financeur.
     * Ne mélange jamais les dettes antérieures avec les frais courants.
     */
    public function pourInscriptions(array $inscriptionIds): array
    {
        if ($inscriptionIds === []) {
            return ['valides' => [], 'en_attente' => []];
        }

        $base = ESBTPPaiement::query()->whereIn('inscription_id', $inscriptionIds)->horsReliquat();
        $parents = (clone $base)->encaissements()->whereIn('status', ['validé', 'en_attente']);
        $modes = (clone $parents)->distinct()->pluck('mode_paiement')
            ->filter(fn ($mode) => $mode === PriseEnChargeHistorique::MODE_GENERIQUE || PriseEnChargeHistorique::estModeHistorique($mode))
            ->values()->all();

        if ($modes === []) {
            return ['valides' => [], 'en_attente' => []];
        }

        $parents->whereIn('mode_paiement', $modes);
        $versements = (clone $base)->where(function ($q) use ($parents) {
            $q->whereIn('id', (clone $parents)->select('id'))
                ->orWhere(fn ($avoir) => $avoir->avoires()->valides()->whereIn('parent_paiement_id', (clone $parents)->valides()->select('id')));
        })->with('allocations:id,paiement_id,frais_category_id,montant')
            ->get(['id', 'inscription_id', 'frais_category_id', 'mode_paiement', 'organisme_financeur_id', 'montant', 'nature', 'status', 'type_paiement', 'parent_paiement_id']);

        return $this->projeter($versements, $this->codesHistoriques());
    }

    /**
     * Dette d'origine, jamais la catégorie de frais de l'année courante.
     * Les avoirs validés suivent le parent même si leur propre FK reliquat
     * est absent. Les réservations restent distinctes du net validé.
     *
     * @return array{valides: array, en_attente: array}
     */
    public function pourReliquats(array $reliquatIds): array
    {
        $totaux = ['valides' => [], 'en_attente' => []];
        if ($reliquatIds === []) {
            return $totaux;
        }

        $perimetre = ESBTPPaiement::query()->whereIn('reliquat_detail_id', $reliquatIds)
            ->where('type_paiement', 'reliquat')->encaissements()
            ->whereIn('status', ['validé', 'en_attente']);
        $modes = (clone $perimetre)->distinct()->pluck('mode_paiement')
            ->filter(fn ($mode) => $mode === PriseEnChargeHistorique::MODE_GENERIQUE || PriseEnChargeHistorique::estModeHistorique($mode))
            ->values()->all();
        if ($modes === []) {
            return $totaux;
        }

        $parents = $perimetre->whereIn('mode_paiement', $modes)
            ->get(['id', 'reliquat_detail_id', 'inscription_id', 'mode_paiement', 'organisme_financeur_id', 'montant', 'status']);
        if ($parents->isEmpty()) {
            return $totaux;
        }

        $avoirs = ESBTPPaiement::query()->valides()->avoires()
            ->whereIn('parent_paiement_id', $parents->where('status', 'validé')->pluck('id'))
            ->selectRaw('parent_paiement_id, inscription_id, SUM(montant) AS total')
            ->groupBy('parent_paiement_id', 'inscription_id')->get()
            ->keyBy(fn ($avoir) => $avoir->parent_paiement_id.':'.$avoir->inscription_id);
        $codes = $this->codesHistoriques();
        foreach ($parents as $parent) {
            $cle = $this->cleFinanceur($parent, $codes);
            if ($cle === null) {
                continue;
            }
            $statut = $parent->status === 'validé' ? 'valides' : 'en_attente';
            $id = (int) $parent->reliquat_detail_id;
            $net = (int) round((float) $parent->montant * 100);
            if ($statut === 'valides') {
                $avoir = $avoirs->get($parent->id.':'.$parent->inscription_id);
                $net -= (int) round((float) ($avoir?->total ?? 0) * 100);
            }
            $totaux[$statut][$id][$cle] = ($totaux[$statut][$id][$cle] ?? 0) + $net;
        }
        foreach ($totaux as &$parReliquat) {
            foreach ($parReliquat as &$parFinanceur) {
                foreach ($parFinanceur as &$centimes) {
                    $centimes = $centimes / 100;
                }
                unset($centimes);
            }
            unset($parFinanceur);
        }
        unset($parReliquat);

        return $totaux;
    }

    private function codesHistoriques(): Collection
    {
        return ESBTPOrganismeFinanceur::query()
            ->whereIn('code', array_keys(PriseEnChargeHistorique::organismesParCode()))
            ->pluck('id', 'code');
    }

    private function cleFinanceur(ESBTPPaiement $parent, Collection $codes): ?string
    {
        $code = PriseEnChargeHistorique::codePourMode($parent->mode_paiement);
        if ($code !== null) {
            // Le mode historique fait foi, même si une ancienne correction
            // a laissé un FK incohérent. Aucun nom de ville inféré.
            return isset($codes[$code]) ? 'organisme:'.$codes[$code] : 'historique:'.$code;
        }

        if ($parent->mode_paiement === PriseEnChargeHistorique::MODE_GENERIQUE) {
            return $parent->organisme_financeur_id
                ? 'organisme:'.$parent->organisme_financeur_id
                : 'non_rattache';
        }

        return null;
    }

    /** Projection pure : aucune lecture relationnelle implicite. */
    public function projeter(Collection $versements, Collection $codes): array
    {
        $parents = $versements->keyBy('id');
        $totaux = ['valides' => [], 'en_attente' => []];

        foreach ($versements as $versement) {
            if ($versement->type_paiement === 'reliquat') {
                continue;
            }
            $avoir = $versement->isAvoir();
            if ($avoir && $versement->status !== 'validé') {
                continue;
            }
            $parent = $avoir ? $parents->get($versement->parent_paiement_id) : $versement;
            if (! $parent || $parent->isAvoir() || $parent->type_paiement === 'reliquat'
                || ! in_array($parent->nature, [null, 'encaissement'], true)
                || (int) $parent->inscription_id !== (int) $versement->inscription_id
                || ! in_array($parent->status, ['validé', 'en_attente'], true)
                || ($avoir && $parent->status !== 'validé')) {
                continue;
            }

            $cle = $this->cleFinanceur($parent, $codes);
            if ($cle === null) {
                continue;
            }

            if (! $versement->relationLoaded('allocations')) {
                throw new \LogicException('Précharger les allocations avant la projection.');
            }

            $parts = $versement->allocations->isNotEmpty() ? $versement->allocations : collect([$versement]);
            $statut = $parent->status === 'validé' ? 'valides' : 'en_attente';
            $inscription = (int) $parent->inscription_id;
            foreach ($parts as $part) {
                $categorie = (int) $part->frais_category_id;
                // Somme en centimes, pour éviter l'accumulation d'erreurs float.
                $centimes = (int) round((float) $part->montant * 100);
                $totaux[$statut][$inscription][$categorie][$cle] =
                    ($totaux[$statut][$inscription][$categorie][$cle] ?? 0)
                    + ($avoir ? -$centimes : $centimes);
            }
        }

        foreach ($totaux as &$parInscription) {
            foreach ($parInscription as &$parCategorie) {
                foreach ($parCategorie as &$parFinanceur) {
                    foreach ($parFinanceur as &$centimes) {
                        $centimes = $centimes / 100;
                    }
                    unset($centimes);
                }
                unset($parFinanceur);
            }
            unset($parCategorie);
        }
        unset($parInscription);

        return $totaux;
    }
}
