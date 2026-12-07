<?php

namespace App\Services;

use App\Enums\ModePaiement;
use App\Models\User;

class MobileMoneyPaymentGuard
{
    /** Les permissions qui ouvrent l'écran d'encaissement, pour au moins un mode. */
    public const PERMISSIONS_ENCAISSEMENT = ['paiements.create', 'paiements.create.non_cash', 'paiements.create.mobile_money', 'paiements.create.prise_en_charge'];

    public function canCreate(User $user): bool
    {
        return $this->allowedModes($user) !== [];
    }

    /**
     * - `paiements.create` : tous les modes (la caisse, qui tient le tiroir) ;
     * - `paiements.create.non_cash` : tout sauf les espèces ;
     * - `paiements.create.mobile_money` : les portefeuilles mobiles seulement ;
     * - `paiements.create.prise_en_charge` : les versements d'organismes.
     *
     * @return list<string>
     */
    public function allowedModes(User $user): array
    {
        if ($user->can('paiements.create')) {
            return ModePaiement::values();
        }

        if ($user->can('paiements.create.non_cash')) {
            return array_values(array_map(
                fn (ModePaiement $mode) => $mode->value,
                array_filter(ModePaiement::cases(), fn (ModePaiement $mode) => ! $mode->isDrawer()),
            ));
        }

        $modes = $user->can('paiements.create.mobile_money') ? $this->mobileMoneyModes() : [];

        if ($user->can('paiements.create.prise_en_charge')) {
            $modes = array_merge($modes, array_values(array_map(
                fn (ModePaiement $mode) => $mode->value,
                array_filter(ModePaiement::cases(), fn (ModePaiement $mode) => $mode->estPriseEnCharge()),
            )));
        }

        return $modes;
    }

    /** Options canoniques pour les composants premium (pas de fourre-tout legacy). */
    public function selectOptions(User $user): array
    {
        $modes = array_filter($this->allowedModes($user), fn (string $mode) => ModePaiement::from($mode)->estSaisissable());

        return array_intersect_key(ModePaiement::selectOptions(), array_flip($modes));
    }

    /**
     * Modes proposés à la caisse d'une admission gérée.
     *
     * Une prise en charge y est toujours saisie en attente, puis validée par un
     * second agent : le droit de saisie suffit. Les autres modes valident et
     * avancent le dossier aussitôt, donc exigent aussi le droit de valider, et
     * la dérogation « créateur = validateur » pour qui n'a pas la caisse complète.
     */
    public function managedAdmissionOptions(User $user): array
    {
        $options = $this->selectOptions($user);
        $valideAussitot = $user->can('paiements.validate')
            && ($user->can('paiements.create') || $user->can('paiements.validate.self_override'));

        return $valideAussitot
            ? $options
            : array_intersect_key($options, [ModePaiement::PRISE_EN_CHARGE->value => true]);
    }

    public function allowsMode(User $user, ?string $mode): bool
    {
        $canonical = ModePaiement::fromLegacy($mode)?->value;
        if ($canonical === null) {
            return false;
        }

        return in_array($canonical, $this->allowedModes($user), true);
    }

    /**
     * Dérivé de l'enum, et non recopié : cette liste avait déjà divergé (ni
     * Djamo ni Celtiis Cash), et un mode absent d'ici est REFUSÉ au caissier
     * qui n'a que la permission « mobile money ».
     *
     * @return list<string>
     */
    public function mobileMoneyModes(): array
    {
        return array_values(array_map(
            fn (ModePaiement $mode) => $mode->value,
            array_filter(ModePaiement::cases(), fn (ModePaiement $mode) => $mode->estMobile()),
        ));
    }
}