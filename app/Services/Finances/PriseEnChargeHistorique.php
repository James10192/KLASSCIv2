<?php

namespace App\Services\Finances;

use App\Enums\ModePaiement;

/**
 * Pont de reprise, pas un catalogue des partenaires. Ces deux identifiants
 * représentent exclusivement les modes historiques livrés par la PR #1950.
 * Les futurs organismes seront des données du tenant, jamais des cases enum.
 */
final class PriseEnChargeHistorique
{
    public const MODE_GENERIQUE = 'prise_en_charge';

    /** @return array<string, array{nom: string, categorie: string}> */
    public static function organismesParCode(): array
    {
        return [
            ModePaiement::MAIRIE->value => ['nom' => 'Mairie', 'categorie' => 'Collectivité territoriale'],
            ModePaiement::CONSEIL_REGIONAL->value => ['nom' => 'Conseil régional', 'categorie' => 'Collectivité territoriale'],
        ];
    }

    public static function codePourMode(?string $mode): ?string
    {
        $canonical = ModePaiement::fromLegacy($mode);

        return match ($canonical) {
            ModePaiement::MAIRIE, ModePaiement::CONSEIL_REGIONAL => $canonical->value,
            default => null,
        };
    }

    /**
     * Ne pas inférer l'identité du financeur à partir d'une référence,
     * d'un motif ou du nom de l'établissement. Seul le mode historique
     * explicite autorise ce rattachement.
     */
    public static function estModeHistorique(?string $mode): bool
    {
        return self::codePourMode($mode) !== null;
    }
}
