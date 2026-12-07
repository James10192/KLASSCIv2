<?php

namespace App\Http\Controllers\ESBTP;

use App\Http\Controllers\Controller;
use App\Models\ESBTPCandidature;
use App\Models\ESBTPCandidatureWorkflow;
use App\Models\ESBTPPieceDeposee;
use App\Services\Admissions\AdmissionWhatsappActivationLink;
use App\Services\Admissions\InscriptionWorkflowSettings;
use App\Services\Admissions\ManagedInscriptionSequence;
use App\Services\Admissions\ManagedInscriptionWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Écritures des étapes physiques du parcours géré.
 *
 * La séquence est vérifiée ici avant chaque mutation, de sorte qu'une URL
 * appelée directement ne puisse pas inverser « caisse puis pièces » ou
 * « pièces puis caisse ».
 */
final class ManagedInscriptionStepController extends Controller
{
    public function __construct(
        private readonly ManagedInscriptionWorkflow $managed,
        private readonly ManagedInscriptionSequence $sequence,
        private readonly InscriptionWorkflowSettings $settings,
        private readonly AdmissionWhatsappActivationLink $whatsapp,
    ) {
    }

    public function pay(Request $request, ESBTPCandidature $candidature)
    {
        $this->guardManagedWorkflow();
        $allowedModes = app(\App\Services\MobileMoneyPaymentGuard::class)->managedAdmissionOptions($request->user());
        $mode = $request->input('mode_paiement');
        abort_unless(is_string($mode) && isset($allowedModes[$mode]), 403);
        $data = $request->validate([
            'frais_category_id' => ['required', 'integer'],
            'montant' => ['required', 'numeric', 'min:1'],
            'mode_paiement' => ['required', 'string', Rule::in(array_keys($allowedModes))],
            'organisme_financeur_id' => \App\Services\Finances\RattachementPriseEnCharge::REGLE,
            'reference_paiement' => ['nullable', 'string', 'max:120'],
            'numero_transaction' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            app(\App\Services\Caisse\CashSessionService::class)->assertEspecesAutorisees($request->user(), $data['mode_paiement']);
        } catch (\App\Exceptions\CaisseCloturee $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['mode_paiement' => $e->getMessage()]);
        }
        $workflow = $this->managed->ensure($candidature);
        $this->sequence->assertPaymentAllowed($workflow);
        $workflow = $this->managed->recordPayment($candidature, $data, (int) Auth::id());

        if (! $workflow->paymentRecorded()) {
            return redirect()
                ->route('esbtp.admissions.workflow.show', $candidature)
                ->with('success', 'Prise en charge enregistrée. Reçu n° '.($workflow->paiement?->numero_recu ?? '—').'. Le dossier avancera quand un agent habilité aura validé ce versement.');
        }

        if ($this->settings->accountActivationStep() === InscriptionWorkflowSettings::ACTIVATION_AFTER_PAYMENT) {
            $this->whatsapp->sendIfDue($workflow);
        }

        $suite = $this->settings->mode() === InscriptionWorkflowSettings::MODE_CAISSE_AVANT_PIECES
            ? "L'étudiant doit maintenant présenter ses pièces au secrétariat."
            : "Le dossier passe à l'activation de l'espace étudiant.";

        return redirect()
            ->route('esbtp.admissions.workflow.show', $candidature)
            ->with('success', 'Paiement enregistré. Reçu n° '.($workflow->paiement?->numero_recu ?? '—').'. '.$suite);
    }

    public function receivePiece(Request $request, ESBTPCandidatureWorkflow $workflow)
    {
        $this->guardManagedWorkflow();
        $this->sequence->assertDocumentsAllowed($workflow->fresh());

        $data = $request->validate([
            'piece_id' => ['required', 'integer'],
            'quantite' => ['required', 'integer', 'min:1', 'max:50'],
        ]);

        $this->managed->receivePiece(
            $workflow,
            (int) $data['piece_id'],
            (int) $data['quantite'],
            (int) Auth::id(),
        );

        return back()->with('success', 'Pièce enregistrée dans le dossier physique.');
    }

    public function decidePiece(
        Request $request,
        ESBTPCandidatureWorkflow $workflow,
        ESBTPPieceDeposee $depot,
    ) {
        $this->guardManagedWorkflow();
        $this->sequence->assertDocumentsAllowed($workflow->fresh());

        $data = $request->validate([
            'decision' => ['required', Rule::in(['valider', 'refuser'])],
            'motif' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->managed->decidePiece(
            $workflow,
            $depot,
            $data['decision'] === 'valider',
            $data['motif'] ?? null,
            (int) Auth::id(),
        );

        return back()->with(
            'success',
            $data['decision'] === 'valider' ? 'Pièce validée.' : 'Pièce refusée avec motif.',
        );
    }

    public function validateDocuments(ESBTPCandidatureWorkflow $workflow)
    {
        $this->guardManagedWorkflow();
        $this->sequence->assertDocumentsAllowed($workflow->fresh());
        $workflow = $this->managed->validateDocuments($workflow, (int) Auth::id());

        if ($this->settings->accountActivationStep() === InscriptionWorkflowSettings::ACTIVATION_AFTER_DOCUMENTS) {
            $this->whatsapp->sendIfDue($workflow);
        }

        return back()->with('success', 'Contrôle physique terminé : le dossier de pièces est complet.');
    }

    private function guardManagedWorkflow(): void
    {
        abort_unless($this->settings->usesManagedWorkflow(), 404);
    }
}
