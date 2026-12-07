<?php

namespace App\Services\Finances;

use App\Enums\ModePaiement;
use App\Models\ESBTPPaiement;
use App\Services\OrganismesFinanceursService;
use Illuminate\Validation\ValidationException;

/**
 * Point unique de rattachement pour les futurs parcours qui supportent le mode
 * générique. Ne pas appeler depuis une lecture ni activer le mode dans les
 * sélecteurs tant que tous les parcours et rapports ne sont pas raccordés.
 */
final class RattachementPriseEnCharge
{
    public function __construct(private readonly OrganismesFinanceursService $catalogue)
    {
    }

    /**
     * Appliquer sur une nouvelle écriture ou une correction explicitement autorisée,
     * dans la MÊME transaction que son save(). Ne valide jamais le paiement.
     * Les droits de caisse et les verrous comptables restent à l'appelant.
     */
    public function appliquer(ESBTPPaiement $paiement, string $mode, ?int $organismeId): void
    {
        if ($paiement->getConnection()->transactionLevel() === 0) {
            throw new \LogicException('Le rattachement exige une transaction active.');
        }

        if ($paiement->isAvoir()) {
            throw ValidationException::withMessages(['mode_paiement' => 'Le financeur d’un avoir est celui du versement parent.']);
        }

        if ($mode !== PriseEnChargeHistorique::MODE_GENERIQUE) {
            if ($organismeId !== null) {
                throw ValidationException::withMessages(['organisme_financeur_id' => 'Le choix d’un organisme est réservé à la prise en charge générique.']);
            }

            // Un ancien mode reste lisible même après une correction. On n'en
            // déduit jamais un nouvel organisme nommé depuis des données libres.
            if (PriseEnChargeHistorique::codePourMode($mode) === null) {
                $paiement->organisme_financeur_id = null;
            } elseif (PriseEnChargeHistorique::codePourMode($paiement->getOriginal('mode_paiement')) !== PriseEnChargeHistorique::codePourMode($mode)) {
                $paiement->organisme_financeur_id = null;
            }

            $paiement->mode_paiement = $mode;
            return;
        }

        if ($organismeId === null || $organismeId <= 0) {
            throw ValidationException::withMessages(['organisme_financeur_id' => 'Sélectionnez un organisme financeur.']);
        }

        $organisme = $this->catalogue->organismeActifPourEcriture($organismeId);
        $paiement->mode_paiement = PriseEnChargeHistorique::MODE_GENERIQUE;
        // Pas de mass assignment : seule cette méthode rattache un organisme.
        $paiement->organisme_financeur_id = $organisme->id;
    }
}
