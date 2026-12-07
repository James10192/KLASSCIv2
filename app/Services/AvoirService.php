<?php

namespace App\Services;

use App\Exceptions\AvoirForbiddenException;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPPaiement;
use App\Services\Frais\RefletAllocationsSurAvoirs;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AvoirService
{
    public const KIND_CREDIT = 'credit';
    public const KIND_REFUND = 'refund';

    public function __construct(private readonly RefletAllocationsSurAvoirs $reflet)
    {
    }

    public function availableAmount(ESBTPPaiement $parent): float
    {
        return $parent->avoir_disponible;
    }

    public function issue(ESBTPPaiement $parent, float $montant, string $kind, string $motif, int $userId): ESBTPPaiement
    {
        return DB::transaction(function () use ($parent, $montant, $kind, $motif, $userId) {
            // La capacité de crédit dépend des avoirs déjà émis. Elle doit
            // être évaluée sous verrou du paiement parent, pas avant la
            // transaction (deux caisses peuvent émettre en parallèle).
            $parent = ESBTPPaiement::query()->lockForUpdate()->findOrFail($parent->id);
            $this->assertCanIssue($parent, $montant, $kind, $motif);

            $numero = ESBTPPaiement::genererNumeroRecu('AV');

            $avoir = new ESBTPPaiement([
                'inscription_id' => $parent->inscription_id,
                'etudiant_id' => $parent->etudiant_id,
                'annee_universitaire_id' => $parent->annee_universitaire_id,
                'frais_category_id' => $parent->frais_category_id,
                'categorie_id' => $parent->categorie_id,
                'type_paiement' => $parent->type_paiement ?: 'avoir',
                'montant' => $montant,
                'mode_paiement' => $kind === self::KIND_REFUND ? ($parent->mode_paiement ?: 'espèces') : 'avoir',
                'date_paiement' => now()->toDateString(),
                'status' => 'validé',
                'nature' => 'avoir',
                'avoir_kind' => $kind,
                'parent_paiement_id' => $parent->id,
                'numero_recu' => $numero,
                'numero_avoir' => $numero,
                'motif' => $motif,
                'created_by' => $userId,
                'validateur_id' => $userId,
                'date_validation' => now(),
            ]);
            if ($parent->mode_paiement === \App\Services\Finances\PriseEnChargeHistorique::MODE_GENERIQUE) {
                // Hériter de la pièce comptable et non du catalogue courant.
                // L'archivage ne doit jamais empêcher une écriture corrective.
                $avoir->organisme_financeur_id = $parent->organisme_financeur_id;
                $avoir->organisme_financeur_libelle = $parent->organisme_financeur_libelle;
            }
            $avoir->save();

            // Un avoir annule le versement LA OU CE VERSEMENT EST ALLE.
            //
            // Le versement d'origine a pu etre reparti sur plusieurs frais ; sans
            // ce reflet, l'avoir serait impute en entier a sa seule categorie, et
            // le `max(0, du - paye)` du calcul par frais avalerait l'excedent au
            // lieu de le reporter. Un remboursement integral laisserait alors
            // survivre du paiement fantome sur les autres frais.
            $this->reflet->refleter($avoir, $parent);

            // Versement d'admission entièrement annulé : le dossier revient à la caisse.
            if ($parent->candidature_id !== null && $parent->inscription_id === null
                && $this->availableAmount($parent->fresh()) <= 0.009) {
                app(\App\Services\Admissions\ManagedInscriptionWorkflow::class)->retirerVersement($parent);
            }

            // Un avoir sur un règlement d'arriéré REOUVRE la même créance.
            // Le reflet de ventilation ne suffit pas : le reliquat a son
            // compteur propre, indépendant des souscriptions de l'année.
            if ($parent->type_paiement === 'reliquat' && $parent->reliquat_detail_id) {
                $reliquat = \App\Models\ESBTPReliquatDetail::query()
                    ->lockForUpdate()->findOrFail($parent->reliquat_detail_id);
                $regle = max(0.0, round((float) $reliquat->montant_regle - $montant, 2));
                $reliquat->update([
                    'montant_regle' => $regle,
                    'statut' => $regle <= 0 ? 'actif' :
                        ($regle >= (float) $reliquat->montant_reliquat ? 'totalement_regle' : 'partiellement_regle'),
                    'date_derniere_maj' => now(),
                ]);
            }

            return $avoir;
        });
    }

    /**
     * Pourquoi cet avoir serait refusé, sans rien écrire : la même règle
     * qu'issue(), lue d'avance (Nanan la montre avant « Valider »).
     */
    public function refus(ESBTPPaiement $parent, float $montant, string $kind, string $motif): ?string
    {
        try {
            $this->assertCanIssue($parent, $montant, $kind, $motif);
        } catch (AvoirForbiddenException $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function assertCanIssue(ESBTPPaiement $parent, float $montant, string $kind, string $motif): void
    {
        if ($parent->isAvoir()) {
            throw new AvoirForbiddenException('Impossible d\'émettre un avoir sur un avoir.');
        }

        if ($parent->status !== 'validé') {
            throw new AvoirForbiddenException('Un avoir ne peut être émis que sur un paiement validé.');
        }

        if (! in_array($kind, [self::KIND_CREDIT, self::KIND_REFUND], true)) {
            throw new AvoirForbiddenException('Type d\'avoir invalide.');
        }

        if (mb_strlen(trim($motif)) < 5) {
            throw new AvoirForbiddenException('Le motif de l\'avoir est obligatoire (5 caractères minimum).');
        }

        if ($montant <= 0) {
            throw new AvoirForbiddenException('Le montant de l\'avoir doit être positif.');
        }

        $available = $this->availableAmount($parent);
        if ($montant - $available > 0.009) {
            throw new AvoirForbiddenException(
                'Montant supérieur au reliquat avoir disponible ('.number_format($available, 0, ',', ' ').' FCFA).'
            );
        }

        if ($parent->reconciliation_locked_at) {
            throw new AvoirForbiddenException('Ce paiement est verrouillé par une clôture de caisse.');
        }

        $periodLock = $this->periodLockMessage($parent);
        if ($periodLock) {
            throw new AvoirForbiddenException($periodLock);
        }
    }

    private function periodLockMessage(ESBTPPaiement $paiement): ?string
    {
        $lockedUntil = SettingsHelper::get('comptabilite.period_locked_until');
        if (! $lockedUntil) {
            return null;
        }

        try {
            $lockDate = Carbon::parse($lockedUntil)->endOfDay();
        } catch (\Throwable) {
            return null;
        }

        $paiementDate = $paiement->date_paiement
            ? Carbon::parse($paiement->date_paiement)
            : ($paiement->created_at ?: now());

        if ($paiementDate->gt($lockDate)) {
            return null;
        }

        return sprintf(
            'Période comptable verrouillée jusqu\'au %s.',
            $lockDate->translatedFormat('d/m/Y')
        );
    }
}
