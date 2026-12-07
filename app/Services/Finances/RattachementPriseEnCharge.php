<?php

namespace App\Services\Finances;

use App\Enums\ModePaiement;
use App\Models\ESBTPPaiement;
use App\Services\OrganismesFinanceursService;
use Illuminate\Validation\ValidationException;

/**
 * Point unique de rattachement d'un versement à son organisme financeur. Tout
 * parcours qui écrit un mode de paiement passe par ici.
 */
final class RattachementPriseEnCharge
{
    /** Règle de validation partagée par tous les formulaires d'encaissement. */
    public const REGLE = 'nullable|integer|min:1|required_if:mode_paiement,prise_en_charge|prohibited_unless:mode_paiement,prise_en_charge';

    public function __construct(private readonly OrganismesFinanceursService $catalogue)
    {
    }

    /** Crée un versement déjà rattaché, dans la transaction de l'appelant. */
    public function creer(array $attributs, int|string|null $organismeId): ESBTPPaiement
    {
        $paiement = new ESBTPPaiement($attributs);
        $this->appliquer($paiement, (string) $attributs['mode_paiement'], $organismeId ? (int) $organismeId : null);
        $paiement->save();

        return $paiement;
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

            $paiement->organisme_financeur_libelle = null;
            $paiement->mode_paiement = $mode;
            return;
        }

        if ($organismeId === null || $organismeId <= 0) {
            throw ValidationException::withMessages(['organisme_financeur_id' => 'Sélectionnez un organisme financeur.']);
        }

        // Une correction ne changeant pas le financeur déjà rattaché
        // conserve son nom historique, même s'il a été renommé ou archivé.
        if ($paiement->exists
            && $paiement->getOriginal('mode_paiement') === PriseEnChargeHistorique::MODE_GENERIQUE
            && (int) $paiement->getOriginal('organisme_financeur_id') === $organismeId
            && trim((string) $paiement->getOriginal('organisme_financeur_libelle')) !== '') {
            $paiement->mode_paiement = PriseEnChargeHistorique::MODE_GENERIQUE;
            $paiement->organisme_financeur_id = $organismeId;
            $paiement->organisme_financeur_libelle = $paiement->getOriginal('organisme_financeur_libelle');

            return;
        }

        $organisme = $this->catalogue->organismeActifPourEcriture($organismeId);
        $paiement->mode_paiement = PriseEnChargeHistorique::MODE_GENERIQUE;
        // Pas de mass assignment : seule cette méthode rattache un organisme.
        $paiement->organisme_financeur_id = $organisme->id;
        $paiement->organisme_financeur_libelle = $organisme->nom;
    }
}
