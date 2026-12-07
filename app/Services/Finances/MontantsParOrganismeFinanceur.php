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

        $codes = ESBTPOrganismeFinanceur::query()
            ->whereIn('code', array_keys(PriseEnChargeHistorique::organismesParCode()))
            ->pluck('id', 'code');

        return $this->projeter($versements, $codes);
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

            $code = PriseEnChargeHistorique::codePourMode($parent->mode_paiement);
            if ($code !== null) {
                // Le mode historique fait foi, même si une ancienne correction
                // de mode a laissé un FK incohérent. Aucun nom de ville inféré.
                $cle = isset($codes[$code]) ? 'organisme:'.$codes[$code] : 'historique:'.$code;
            } elseif ($parent->mode_paiement === PriseEnChargeHistorique::MODE_GENERIQUE) {
                $cle = $parent->organisme_financeur_id
                    ? 'organisme:'.$parent->organisme_financeur_id
                    : 'non_rattache';
            } else {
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
