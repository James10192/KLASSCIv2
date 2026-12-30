<?php

namespace App\Enums;

/**
 * Modes de paiement canoniques KLASSCI.
 *
 * Source unique de vérité — utiliser via Rule::enum(ModePaiement::class)
 * dans les FormRequests.
 *
 * `carte`, `djamo` et `autre` figuraient dans config/payment_modes.php et dans
 * les ecrans de caisse, mais manquaient ici. Or c'est cette enum que lit la RECONCILIATION : un
 * encaissement par carte etait donc accepte au guichet puis invisible du
 * rapprochement — de l'argent recu qu'aucun comptage ne pouvait justifier.
 *
 * Back-compat : la DB esbtp_paiements stocke des strings libres (legacy).
 * Cette enum n'a PAS de migration de valeur — elle agit côté code uniquement
 * pour empêcher de nouvelles dérives. Les valeurs DB historiques (ex: 'Espèces',
 * 'mobile') passent toujours, mais les nouveaux saves doivent matcher.
 */
enum ModePaiement: string
{
    case ESPECES = 'especes';
    case MOBILE_MONEY = 'mobile_money';
    case VIREMENT = 'virement';
    case CARTE = 'carte';
    case CHEQUE = 'cheque';
    case WAVE = 'wave';
    case ORANGE_MONEY = 'orange_money';
    case MTN_MONEY = 'mtn_money';
    case MOOV_MONEY = 'moov_money';
    case DJAMO = 'djamo';

    /**
     * Celtiis Cash — le mobile money de SBIN SA, l'operateur public beninois.
     *
     * Absent tant que KLASSCI ne servait que la Cote d'Ivoire ; `ucao-benin` est
     * la premiere instance hors CI, et un mode manquant ne fait pas refuser
     * l'encaissement, il le rend INVISIBLE du rapprochement de caisse.
     *
     * Les autres operateurs beninois sont deja couverts et n'ont PAS besoin de
     * cases a eux : MTN Benin encaisse sous MoMo (`MTN_MONEY`) et Moov Africa
     * Benin sous Flooz (`MOOV_MONEY`, que `fromLegacy()` reconnait deja).
     *
     * Ne retirez aucun mode ivoirien en echange : l'enum est partage par les
     * huit instances. Un mode inutilise ne coute rien.
     */
    case CELTIIS_CASH = 'celtiis_cash';

    /**
     * Versement effectivement reçu d'un tiers (ONG, entreprise, collectivité…),
     * jamais une promesse. L'organisme est une donnée de l'école
     * (esbtp_organismes_financeurs), pas une case de cet enum.
     */
    case PRISE_EN_CHARGE = 'prise_en_charge';

    // Les deux modes d'avant le catalogue : lus et acceptés, plus proposés.
    case MAIRIE = 'mairie';
    case CONSEIL_REGIONAL = 'conseil_regional';

    case AUTRE = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::ESPECES => 'Espèces',
            self::MOBILE_MONEY => 'Mobile Money (générique)',
            self::VIREMENT => 'Virement bancaire',
            self::CARTE => 'Carte bancaire',
            self::CHEQUE => 'Chèque',
            self::WAVE => 'Wave',
            self::ORANGE_MONEY => 'Orange Money',
            self::MTN_MONEY => 'MTN MoMo',
            self::MOOV_MONEY => 'Moov Money',
            self::DJAMO => 'Djamo',
            self::CELTIIS_CASH => 'Celtiis Cash',
            self::PRISE_EN_CHARGE => 'Prise en charge',
            self::MAIRIE => 'Prise en charge – Mairie',
            self::CONSEIL_REGIONAL => 'Prise en charge – Conseil régional',
            self::AUTRE => 'Autre',
        };
    }

    /** Affichage des prises en charge dans les documents, sans réécrire les valeurs historiques. */
    public static function libelleDocument(?string $raw): ?string
    {
        $mode = self::fromLegacy($raw);

        return $mode?->estPriseEnCharge() ? $mode->label() : $raw;
    }

    /** Les filtres du journal gardent la clé enregistrée, y compris pour les anciens modes. */
    public static function libelleJournal(?string $valeur): ?string
    {
        if ($valeur === null || trim($valeur) === '') {
            return null;
        }
        $mode = self::tryFrom(mb_strtolower(trim($valeur), 'UTF-8'));

        if ($mode) {
            return $mode->label();
        }

        $libelle = self::libelleDocument($valeur);

        return str_contains($libelle, '_') ? \Illuminate\Support\Str::ucfirst(str_replace('_', ' ', $libelle)) : $libelle;
    }

    public function estPriseEnCharge(): bool
    {
        return $this === self::PRISE_EN_CHARGE || $this->estFinanceurHistorique();
    }

    public function estFinanceurHistorique(): bool
    {
        return $this === self::MAIRIE || $this === self::CONSEIL_REGIONAL;
    }

    /** Proposé à la saisie ; un mode écarté ici reste lisible partout. */
    public function estSaisissable(): bool
    {
        return $this !== self::AUTRE && ! $this->estFinanceurHistorique();
    }

    public function isDrawer(): bool
    {
        return $this === self::ESPECES;
    }

    /**
     * Ce mode est-il un portefeuille mobile ?
     *
     * Trois endroits répondaient à cette question chacun de leur côté, par une
     * liste recopiée : le garde de permission du caissier, le regroupement du
     * tableau de bord, et le catalogue de l'écran de caisse. Ajouter Celtiis
     * Cash à l'enum seul ne les touchait pas — le garde REFUSAIT le mode à un
     * caissier n'ayant que la permission « mobile money », et le tableau de
     * bord le rangeait dans « autres ». C'est l'anti-pattern 4 de
     * `rien-en-dur.md` : une liste de valeurs recopiée à côté de son enum.
     *
     * La réponse vit donc ici, une fois. Un mode ajouté plus tard n'a plus
     * qu'un endroit à renseigner.
     */
    public function estMobile(): bool
    {
        return match ($this) {
            self::MOBILE_MONEY, self::WAVE, self::ORANGE_MONEY,
            self::MTN_MONEY, self::MOOV_MONEY, self::DJAMO,
            self::CELTIIS_CASH => true,
            default => false,
        };
    }

    /**
     * Les modes qu'un guichet peut encaisser, `'Libellé' => 'valeur'`.
     *
     * L'écran de caisse portait cette liste en dur et elle avait dérivé :
     * ni Djamo, ni Celtiis Cash, alors que la réconciliation les connaît. Un
     * mode absent d'ici n'est jamais proposé, quel que soit le réglage — donc
     * un encaissement réel n'a aucune façon d'être saisi sous son vrai nom.
     *
     * `AUTRE` est écarté, et c'est une décision : c'est un fourre-tout de
     * reprise de données. L'offrir au guichet reviendrait à laisser un
     * encaissement échapper au rapprochement par le choix le plus rapide.
     * Mairie et conseil régional se saisissent comme des organismes de la
     * prise en charge.
     *
     * @return array<string, string>
     */
    public static function optionsDeGuichet(): array
    {
        $options = [];

        foreach (self::cases() as $mode) {
            if (! $mode->estSaisissable()) {
                continue;
            }

            $options[$mode->label()] = $mode->value;
        }

        return $options;
    }

    public function icon(): string
    {
        return match ($this) {
            self::ESPECES => 'fa-money-bill-wave',
            self::CHEQUE => 'fa-money-check',
            self::VIREMENT => 'fa-university',
            self::CARTE => 'fa-credit-card',
            self::PRISE_EN_CHARGE => 'fa-hand-holding-dollar',
            self::MAIRIE, self::CONSEIL_REGIONAL => 'fa-university',
            self::AUTRE => 'fa-question-circle',
            default => 'fa-mobile-screen',
        };
    }

    /**
     * @return array<int,string>
     */
    public static function values(): array
    {
        return array_map(fn (self $c) => $c->value, self::cases());
    }

    /**
     * Pour `<x-au-select :options="$modes">`.
     *
     * @return array<string,string>
     */
    public static function selectOptions(): array
    {
        $out = [];
        foreach (self::cases() as $c) {
            $out[$c->value] = $c->label();
        }
        return $out;
    }

    /**
     * Normalise une valeur libre legacy ('Espèces', 'ESP', 'mobile') vers une case canonique.
     * Retourne null si non reconnaissable (caller décide quoi faire).
     */
    public static function fromLegacy(?string $raw): ?self
    {
        if (!$raw) {
            return null;
        }
        $normalized = mb_strtolower(trim($raw), 'UTF-8');
        $normalized = str_replace(['é', 'è', 'ê'], 'e', $normalized);

        return match (true) {
            in_array($normalized, ['especes', 'esp', 'cash', 'liquide'], true) => self::ESPECES,
            in_array($normalized, ['mairie', 'prise_en_charge_mairie', 'prise en charge mairie', 'prise en charge – mairie', 'prise en charge - mairie'], true) => self::MAIRIE,
            in_array($normalized, ['conseil_regional', 'conseil regional', 'prise_en_charge_conseil_regional', 'prise en charge conseil regional', 'prise en charge – conseil regional', 'prise en charge - conseil regional'], true) => self::CONSEIL_REGIONAL,
            in_array($normalized, ['prise_en_charge', 'prise en charge'], true) => self::PRISE_EN_CHARGE,
            str_contains($normalized, 'wave') => self::WAVE,
            str_contains($normalized, 'orange') => self::ORANGE_MONEY,
            str_contains($normalized, 'mtn') || str_contains($normalized, 'momo') => self::MTN_MONEY,
            str_contains($normalized, 'moov') || str_contains($normalized, 'flooz') => self::MOOV_MONEY,
            // Avant le repli 'mobile' : « Celtiis Mobile Money » y tomberait sinon.
            // Le mot « cash » de la marque ne peut pas, lui, faire confondre avec
            // les especes : ce controle-la est un `in_array` exact, pas un contains.
            str_contains($normalized, 'celtiis') => self::CELTIIS_CASH,
            str_contains($normalized, 'mobile') => self::MOBILE_MONEY,
            str_contains($normalized, 'virement') || str_contains($normalized, 'bank') => self::VIREMENT,
            str_contains($normalized, 'cheque') || str_contains($normalized, 'cheq') => self::CHEQUE,
            // « Carte bancaire » est un libelle saisi : sans ce cas, il ne rend rien.
            str_contains($normalized, 'carte') => self::CARTE,
            default => self::tryFrom($normalized),
        };
    }
}
