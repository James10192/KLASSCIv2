<?php

namespace App\Services\Admissions;

use App\Models\ESBTPCandidature;
use App\Models\ESBTPCandidatureWorkflow;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\Finances\PriseEnChargeHistorique;
use App\Services\Finances\RattachementPriseEnCharge;
use App\Services\MobileMoneyPaymentGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Le versement de préinscription et le jalon « payé » qu'il porte.
 *
 * Les gestes de la comptabilité (valider, supprimer, restaurer, annuler par
 * avoir, réconcilier) passent ici pour que le dossier d'admission suive.
 */
final class VersementAdmission
{
    public function __construct(
        private readonly ManagedInscriptionWorkflow $dossiers,
        private readonly ManagedInscriptionSequence $sequence,
        private readonly InscriptionWorkflowSettings $settings,
        private readonly RattachementPriseEnCharge $rattachement,
        private readonly MobileMoneyPaymentGuard $modes,
    ) {
    }

    /** Sous verrou du workflow, montant et frais déjà contrôlés. */
    public function enregistrer(
        ESBTPCandidature $candidature,
        ESBTPEtudiant $etudiant,
        array $data,
        float $montant,
        ?int $organismeId,
        int $userId,
    ): ESBTPPaiement {
        $generique = $data['mode_paiement'] === PriseEnChargeHistorique::MODE_GENERIQUE;
        $paiement = new ESBTPPaiement([
            'inscription_id' => null,
            'etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $candidature->annee_universitaire_id,
            'frais_category_id' => (int) $data['frais_category_id'],
            'type_paiement' => 'inscription',
            'montant' => $montant,
            'reference_paiement' => $data['reference_paiement'] ?? null,
            'mode_paiement' => $data['mode_paiement'],
            'numero_transaction' => $data['numero_transaction'] ?? null,
            'date_paiement' => now()->toDateString(),
            // Colonnes réelles de esbtp_paiements : `statut` et `createur_id`
            // n'existent pas sur cette table (ils appartiennent aux factures),
            // les écrire faisait échouer chaque encaissement.
            'status' => $generique ? 'en_attente' : 'validé',
            'motif' => 'Préinscription — '.$data['frais_nom'],
            'numero_recu' => ESBTPPaiement::genererNumeroRecu('PRE'),
            'validateur_id' => $generique ? null : $userId,
            'date_validation' => $generique ? null : now(),
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);
        // La colonne appartient au nouveau parcours et reste volontairement
        // hors du fillable historique du modèle Paiement.
        $paiement->candidature_id = $candidature->id;
        if ($generique) {
            $this->rattachement->appliquer($paiement, $data['mode_paiement'], $organismeId);
        }
        $paiement->save();

        return $paiement;
    }

    /** Jalon « payé » : unique endroit qui pose paid_at et déclenche la suite. */
    public function marquerPaye(ESBTPCandidatureWorkflow $workflow, int $agentId): void
    {
        $workflow->forceFill(['paid_at' => now(), 'paid_by' => $agentId])->save();
        $this->dossiers->advance($workflow);
        $this->dossiers->maybeIssueActivation($workflow);
    }

    /**
     * Le versement qui portait le jalon « payé » disparaît : le dossier non
     * finalisé revient à la caisse. Un compte déjà activé le reste.
     */
    public function retirer(ESBTPPaiement $paiement): void
    {
        if ($paiement->candidature_id === null || $paiement->inscription_id !== null) {
            return;
        }

        $workflow = ESBTPCandidatureWorkflow::query()->where('candidature_id', $paiement->candidature_id)->lockForUpdate()->first();
        if (! $workflow || (int) $workflow->paiement_id !== (int) $paiement->id
            || $workflow->final_inscription_id || ! $workflow->paymentRecorded()) {
            return;
        }

        $workflow->forceFill(['paid_at' => null, 'paid_by' => null])->save();
        $this->dossiers->advance($workflow);
    }

    /** Le versement sort de la corbeille : il reprend sa place, si elle est libre. */
    public function retablir(ESBTPPaiement $paiement): void
    {
        if ($paiement->candidature_id === null || $paiement->inscription_id !== null) {
            return;
        }

        $workflow = ESBTPCandidatureWorkflow::query()->where('candidature_id', $paiement->candidature_id)->lockForUpdate()->first();
        if (! $workflow) {
            return;
        }
        if ((int) $workflow->paiement_id !== (int) $paiement->id) {
            throw new \DomainException('Un autre versement a été enregistré depuis pour ce dossier d’admission : celui-ci ne peut plus être rétabli.');
        }
        if ($paiement->status === 'validé' && ! $workflow->paymentRecorded()) {
            $this->marquerPaye($workflow, (int) ($paiement->validateur_id ?: $paiement->created_by));
        }
    }

    /**
     * Un avoir vient d'être émis, corrigé, annulé, supprimé ou restauré : le
     * jalon « payé » suit ce qu'il reste du versement d'origine. Annuler
     * l'avoir d'un versement déjà remplacé est refusé, comme sa restauration.
     */
    public function suivreAvoir(ESBTPPaiement $avoir): void
    {
        $parent = $avoir->parent_paiement_id
            ? ESBTPPaiement::query()->lockForUpdate()->find($avoir->parent_paiement_id)
            : null;
        if (! $parent || $parent->candidature_id === null || $parent->inscription_id !== null) {
            return;
        }
        if ($parent->avoir_disponible <= 0.009) {
            $this->retirer($parent);

            return;
        }

        $avoirEnVigueur = ! $avoir->trashed() && $avoir->status === 'validé';
        if (! $avoirEnVigueur || ESBTPCandidatureWorkflow::query()->where('paiement_id', $parent->id)->exists()) {
            $this->retablir($parent);
        }
    }

    public function organismeDemande(array $data, bool $generique, int $userId): ?int
    {
        $organismeId = isset($data['organisme_financeur_id']) ? (int) $data['organisme_financeur_id'] : null;

        if (! $generique) {
            if ($organismeId !== null) {
                throw ValidationException::withMessages(['organisme_financeur_id' => 'Le financeur est réservé à la prise en charge.']);
            }

            return null;
        }

        abort_unless($this->modes->allowsMode(User::findOrFail($userId), $data['mode_paiement']), 403);
        if ($organismeId === null || $organismeId <= 0) {
            throw ValidationException::withMessages(['organisme_financeur_id' => 'Sélectionnez un organisme financeur.']);
        }

        return $organismeId;
    }

    /**
     * Sous verrou du workflow. Son pointeur réserve une seule saisie active :
     * rejouer la même est sans effet, en saisir une autre est refusé. Un
     * versement rejeté, supprimé ou annulé par un avoir libère la place.
     */
    public function dejaEnAttente(ESBTPCandidatureWorkflow $workflow, array $data, ?int $organismeId): bool
    {
        $precedent = $workflow->paiement_id ? ESBTPPaiement::find($workflow->paiement_id) : null;
        if ($precedent?->status !== 'en_attente') {
            return false;
        }

        $identique = (int) $precedent->frais_category_id === (int) ($data['frais_category_id'] ?? 0)
            && abs((float) $precedent->montant - (float) $data['montant']) <= 0.009
            && $precedent->mode_paiement === $data['mode_paiement']
            && (int) $precedent->organisme_financeur_id === (int) $organismeId;
        if (! $identique) {
            throw ValidationException::withMessages(['paiement' => 'Un versement est déjà enregistré pour ce dossier : faites-le valider ou rejeter avant une nouvelle saisie.']);
        }

        return true;
    }

    /**
     * Transition canonique, appelée uniquement après validation du paiement
     * dans la même transaction et sous son verrou. Ne jamais avancer depuis
     * une simple saisie ni depuis un paiement ancien remplacé.
     */
    public function confirmer(ESBTPPaiement $paiement, User $validateur): void
    {
        if (DB::transactionLevel() === 0 || $paiement->status !== 'validé') {
            throw new \LogicException('La confirmation exige une validation transactionnelle.');
        }
        $workflow = ESBTPCandidatureWorkflow::query()
            ->where('candidature_id', $paiement->candidature_id)->lockForUpdate()->firstOrFail();
        if ((int) $workflow->paiement_id !== (int) $paiement->id
            || $workflow->paymentRecorded() || $workflow->final_inscription_id
            || ! $this->settings->usesManagedWorkflow()
            || $workflow->candidature?->statut !== ESBTPCandidature::STATUT_ACCEPTEE) {
            throw new \DomainException('Ce versement ne correspond plus à un dossier en attente de validation.');
        }
        try {
            $this->sequence->assertPaymentAllowed($workflow);
        } catch (ValidationException $e) {
            // Une pièce refusée entre-temps ne doit pas faire échouer tout un
            // lot de validations : même famille d'erreur que les autres refus.
            throw new \DomainException($e->getMessage(), 0, $e);
        }
        $this->marquerPaye($workflow, $validateur->id);
        DB::afterCommit(function () use ($workflow) {
            try {
                app(AdmissionWhatsappActivationLink::class)->sendIfDue($workflow);
            } catch (\Throwable $e) {
                Log::warning('Activation WhatsApp après validation admission indisponible', [
                    'workflow_id' => $workflow->id, 'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
