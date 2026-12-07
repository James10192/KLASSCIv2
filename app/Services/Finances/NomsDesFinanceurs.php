<?php

namespace App\Services\Finances;

use App\Models\ESBTPOrganismeFinanceur;
use App\Models\ESBTPPaiement;
use Illuminate\Support\Collection;

/**
 * Sous quel nom compter un versement pris en charge, dans les états financiers.
 *
 * Les états regroupent par nom COURANT du catalogue, archivés compris : un
 * organisme renommé reste une seule ligne. Les reçus, eux, gardent le nom figé
 * à l'encaissement (organisme_financeur_libelle).
 *
 * Le catalogue est lu une fois par requête (service `scoped`), pas une fois par
 * versement.
 */
final class NomsDesFinanceurs
{
    public const INCONNU = 'Organisme non renseigné';

    private ?Collection $catalogue = null;

    public function nomPour(ESBTPPaiement $versement): string
    {
        // Le mode historique fait foi, même si une ancienne correction a laissé
        // un rattachement incohérent.
        $code = PriseEnChargeHistorique::codePourMode($versement->mode_paiement);
        if ($code !== null) {
            return $this->catalogue()->firstWhere('code', $code)['nom']
                ?? PriseEnChargeHistorique::organismesParCode()[$code]['nom'];
        }

        return $this->catalogue()->get((int) $versement->organisme_financeur_id)['nom'] ?? self::INCONNU;
    }

    /** @return Collection<int, array{code: string, nom: string}> */
    private function catalogue(): Collection
    {
        if ($this->catalogue === null) {
            $organismes = ESBTPOrganismeFinanceur::query()->get(['id', 'code', 'nom']);
            // Deux organismes homonymes ne fusionnent pas leurs montants.
            $homonymes = $organismes->countBy('nom');
            $this->catalogue = $organismes->mapWithKeys(fn ($o) => [(int) $o->id => [
                'code' => $o->code,
                'nom' => $homonymes[$o->nom] > 1 ? "{$o->nom} ({$o->code})" : $o->nom,
            ]]);
        }

        return $this->catalogue;
    }
}
