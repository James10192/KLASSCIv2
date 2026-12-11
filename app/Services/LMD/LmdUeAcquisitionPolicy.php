<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPLMDResultatUE;
use RuntimeException;

/** Règle pure AQ/APC/NAQ, identique pour le bulletin et sa projection. */
final class LmdUeAcquisitionPolicy
{
    public function __construct(
        private readonly float $seuil,
        private readonly bool $compensation,
        private readonly float $minimum,
    ) {}

    /** Aucune valeur manquante n'est remplacée par un réglage courant. */
    public static function depuisReference(array $regles): self
    {
        foreach (['validation', 'minimum_inter_ue'] as $cle) {
            if (! is_numeric($regles[$cle] ?? null)
                || ! is_finite((float) $regles[$cle])
                || (float) $regles[$cle] < 0 || (float) $regles[$cle] > 20) {
                throw new RuntimeException('Seuil LMD conservé absent ou invalide : '.$cle);
            }
        }
        if (! is_bool($regles['compensation_inter_ue'] ?? null)) {
            throw new RuntimeException('Règle de compensation LMD conservée absente ou invalide.');
        }

        return new self((float) $regles['validation'], $regles['compensation_inter_ue'], (float) $regles['minimum_inter_ue']);
    }

    /** Paramètres de cette instance de politique, sans relecture de réglages. */
    public function parametres(): array
    {
        return ['validation' => $this->seuil, 'compensation_inter_ue' => $this->compensation,
            'minimum_inter_ue' => $this->minimum];
    }

    /** null signifie moyenne absente ; zéro reste une note. */
    public function statut(?float $moyenneUE, ?float $moyenneGenerale): ?string
    {
        if ($moyenneUE === null) {
            return null;
        }
        if ($moyenneUE >= $this->seuil) {
            return ESBTPLMDResultatUE::STATUT_AQ;
        }
        if ($this->compensation && $moyenneUE >= $this->minimum
            && $moyenneGenerale !== null && $moyenneGenerale >= $this->seuil) {
            return ESBTPLMDResultatUE::STATUT_APC;
        }

        return ESBTPLMDResultatUE::STATUT_NAQ;
    }
}
