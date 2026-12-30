<?php

namespace App\Domain\Comptabilite\Reconciliation\Actions;

use App\Domain\Comptabilite\Reconciliation\Events\PaymentAdjusted;
use App\Domain\Comptabilite\Reconciliation\Models\PaymentReconciliationLog;
use App\Domain\Comptabilite\Reconciliation\Models\ReconciliationDiscrepancy;
use App\Domain\Comptabilite\Reconciliation\Models\ReconciliationSession;
use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Enums\ModePaiement;
use App\Models\ESBTPPaiement;
use App\Services\Admissions\VersementAdmission;
use App\Services\Finances\RattachementPriseEnCharge;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Action orchestrant les 4 sous-actions de résolution d'écart :
 * - adjust_payment   : modifie un paiement existant (montant/mode/date/motif)
 * - create_corrective: crée un paiement correctif lié au discrepancy
 * - cancel_payment   : passe un paiement existant en status='rejeté'
 * - no_action        : accepte l'écart avec motif documenté
 *
 * Toute mutation crée une PaymentReconciliationLog row immutable (snapshot before/after).
 */
class ResolveDiscrepancy
{
    public function execute(
        ReconciliationDiscrepancy $discrepancy,
        User $user,
        string $resolutionType,
        string $motif,
        array $payload = []
    ): ReconciliationDiscrepancy {
        if (!$discrepancy->session->isModifiable()) {
            throw new \DomainException("Session {$discrepancy->session->code} non modifiable.");
        }
        if (strlen($motif) < 10) {
            throw new \InvalidArgumentException('Motif obligatoire (≥ 10 caractères).');
        }
        if (!in_array($resolutionType, ['adjust_payment', 'create_corrective', 'cancel_payment', 'no_action'], true)) {
            throw new \InvalidArgumentException("Resolution type invalide : {$resolutionType}");
        }

        return DB::transaction(function () use ($discrepancy, $user, $resolutionType, $motif, $payload) {
            $resolutionPayment = match ($resolutionType) {
                'adjust_payment' => $this->adjustPayment($discrepancy, $user, $motif, $payload),
                'create_corrective' => $this->createCorrective($discrepancy, $user, $motif, $payload),
                'cancel_payment' => $this->cancelPayment($discrepancy, $user, $motif, $payload),
                'no_action' => null,
            };

            $discrepancy->update([
                'action' => 'resolu',
                'resolution_type' => $resolutionType,
                'resolution_payment_id' => $resolutionPayment?->id,
                'motif' => $motif,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
            ]);

            return $discrepancy->refresh();
        });
    }

    private function adjustPayment(
        ReconciliationDiscrepancy $discrepancy,
        User $user,
        string $motif,
        array $payload
    ): ESBTPPaiement {
        $paiement = $this->paiementCible($discrepancy, $payload);
        $before = $paiement->toArray();

        app(DateOperationCaisse::class)->verifierCorrection($user, $paiement,
            $payload['date_paiement'] ?? $paiement->date_paiement->toDateString(),
            $payload['mode_paiement'] ?? (string) $paiement->mode_paiement, $motif);

        $delta = [];
        foreach (['montant', 'mode_paiement', 'date_paiement', 'motif'] as $field) {
            if (array_key_exists($field, $payload) && $payload[$field] !== $paiement->{$field}) {
                $delta[$field] = ['from' => $paiement->{$field}, 'to' => $payload[$field]];
                $paiement->{$field} = $payload[$field];
            }
        }

        if (!empty($delta)) {
            // Un avoir garde le financeur de son versement ; hors prise en
            // charge, son mode se corrige comme avant.
            $avoirSansFinanceur = $paiement->isAvoir()
                && ! ModePaiement::fromLegacy($before['mode_paiement'] ?? null)?->estPriseEnCharge()
                && ! ModePaiement::fromLegacy($paiement->mode_paiement)?->estPriseEnCharge();
            if (isset($delta['mode_paiement']) && $paiement->mode_paiement && ! $avoirSansFinanceur) {
                app(RattachementPriseEnCharge::class)->appliquer(
                    $paiement,
                    $paiement->mode_paiement,
                    isset($payload['organisme_financeur_id']) ? (int) $payload['organisme_financeur_id'] : null,
                );
            }
            $paiement->updated_by = $user->id;
            $paiement->save();
            app(VersementAdmission::class)->suivreAvoir($paiement);

            $this->log($discrepancy->session, $paiement, 'adjust_montant', $before, $paiement->fresh()->toArray(), $delta, $motif, $user);
            event(new PaymentAdjusted($paiement, $discrepancy->session, $delta));
        }

        return $paiement;
    }

    private function createCorrective(
        ReconciliationDiscrepancy $discrepancy,
        User $user,
        string $motif,
        array $payload
    ): ESBTPPaiement {
        app(DateOperationCaisse::class)->verifier($user, $payload['date_paiement'] ?? today()->toDateString(),
            (string) ($payload['mode_paiement'] ?? ''), $motif);
        $paiement = ESBTPPaiement::create([
            'etudiant_id' => $payload['etudiant_id'] ?? null,
            'inscription_id' => $payload['inscription_id'] ?? null,
            'annee_universitaire_id' => $payload['annee_universitaire_id'] ?? $discrepancy->session->annee_universitaire_id,
            'montant' => $payload['montant'] ?? abs((float) $discrepancy->montant_ecart),
            'mode_paiement' => $payload['mode_paiement'] ?? null,
            'motif' => "[Correctif réconciliation {$discrepancy->session->code}] {$motif}",
            'date_paiement' => $payload['date_paiement'] ?? now()->toDateString(),
            'status' => 'validé',
            'created_by' => $user->id,
            'validateur_id' => $user->id,
            'date_validation' => now(),
        ]);

        $this->log($discrepancy->session, $paiement, 'create', [], $paiement->toArray(), ['create' => true], $motif, $user);
        return $paiement;
    }

    private function cancelPayment(
        ReconciliationDiscrepancy $discrepancy,
        User $user,
        string $motif,
        array $payload = []
    ): ESBTPPaiement {
        $paiement = $this->paiementCible($discrepancy, $payload);
        $before = $paiement->toArray();
        app(DateOperationCaisse::class)->verifierCorrection($user, $paiement,
            $paiement->date_paiement->toDateString(), (string) $paiement->mode_paiement, $motif);
        app(VersementAdmission::class)->retirer($paiement);
        $paiement->status = 'rejeté';
        $paiement->updated_by = $user->id;
        $paiement->save();
        app(VersementAdmission::class)->suivreAvoir($paiement);

        $this->log($discrepancy->session, $paiement, 'cancel', $before, $paiement->fresh()->toArray(), ['status' => ['from' => $before['status'], 'to' => 'rejeté']], $motif, $user);
        return $paiement;
    }

    /**
     * Le paiement sur lequel porte une resolution « ajuster » ou « annuler ».
     *
     * DetectDiscrepancies ne renseigne PAS paiement_concerne_id (il ne pose que
     * cash_count_id) : pour un écart auto-détecté, ce champ est nul et un
     * findOrFail(null) levait une ModelNotFoundException (404) au lieu d'agir.
     * L'écran de réconciliation envoie déjà payload.paiement_id ; on l'accepte
     * en priorité, et on rattache le paiement à l'écart pour la traçabilité.
     */
    private function paiementCible(ReconciliationDiscrepancy $discrepancy, array $payload): ESBTPPaiement
    {
        $paiementId = $payload['paiement_id'] ?? $discrepancy->paiement_concerne_id;

        if (empty($paiementId)) {
            throw new \InvalidArgumentException(
                "Aucun paiement n'est lié à cet écart : précisez le paiement à corriger, "
                .'ou enregistrez un paiement correctif.'
            );
        }

        $paiement = ESBTPPaiement::lockForUpdate()->find($paiementId);

        if (!$paiement) {
            throw new \InvalidArgumentException("Paiement introuvable (identifiant {$paiementId}).");
        }

        if (isset($paiement->metadata['decharge'])) {
            throw new \DomainException('La décharge émise doit rester conforme à la pièce signée.');
        }

        if ((int) $discrepancy->paiement_concerne_id !== (int) $paiement->id) {
            $discrepancy->paiement_concerne_id = $paiement->id;
            $discrepancy->save();
        }

        return $paiement;
    }

    private function log(
        ReconciliationSession $session,
        ESBTPPaiement $paiement,
        string $actionType,
        array $before,
        array $after,
        array $delta,
        string $motif,
        User $user
    ): void {
        PaymentReconciliationLog::create([
            'reconciliation_session_id' => $session->id,
            'paiement_id' => $paiement->id,
            'action_type' => $actionType,
            'snapshot_before' => $before,
            'snapshot_after' => $after,
            'delta' => $delta,
            'motif' => $motif,
            'performed_by' => $user->id,
            'performed_at' => now(),
        ]);
    }
}
