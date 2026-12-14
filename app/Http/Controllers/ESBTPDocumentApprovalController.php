<?php

namespace App\Http\Controllers;

use App\Models\ESBTPDocumentApproval;
use App\Models\ESBTPInscription;
use App\Services\DocumentPrintGuard;
use App\Services\Documents\EligibiliteAttestation;
use App\Services\Documents\PreuveHistorique;
use App\Services\SoldeEtudiant;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ESBTPDocumentApprovalController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('permission:documents.approve')->only(['approve', 'reject']);
        $this->middleware('permission:documents.view|documents.approve|documents.print|certificates.view|certificates.print|attestations.view|attestations.print')->only(['store']);
    }

    public function store(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $type = $request->input('document_type');
        abort_if(is_string($type) && ! DocumentPrintGuard::peutPreparer($request->user(), $type), 403);
        $validated = $request->validate([
            'document_type' => 'required|in:certificat,attestation,bulletin',
            'etudiant_id' => 'required|integer|exists:esbtp_etudiants,id',
            'document_id' => 'required_if:document_type,attestation|nullable|integer',
        ]);


        $etudiantId = (int) $validated['etudiant_id'];
        $attestation = $validated['document_type'] === ESBTPDocumentApproval::TYPE_ATTESTATION;
        if ($attestation) {
            $this->verifierInscription($etudiantId, (int) $validated['document_id']);
        }

        $decision = app(DocumentPrintGuard::class)->decide(
            $request->user(),
            $validated['document_type'],
            $etudiantId,
            isset($validated['document_id']) ? (int) $validated['document_id'] : null
        );

        if ($decision->isUnpaid()) {
            return $request->expectsJson() ? response()->json(['message' => $decision->message()], 422) : back()->with('error', $decision->message());
        }

        ESBTPDocumentApproval::create([
            'document_type' => $validated['document_type'],
            'etudiant_id' => $etudiantId,
            'document_id' => $validated['document_id'] ?? null,
            'status' => ESBTPDocumentApproval::STATUS_PENDING,
            'notes' => $attestation ? DocumentPrintGuard::PORTEE_INSCRIPTION : null,
            'requested_by' => $request->user()->id,
        ]);

        return $request->expectsJson() ? response()->json(['message' => 'Demande d’impression envoyée.']) : back()->with('success', 'Demande d impression envoyee.');
    }

    public function approve(ESBTPDocumentApproval $approval): RedirectResponse
    {
        $this->statuer($approval, ESBTPDocumentApproval::STATUS_APPROVED);

        return back()->with('success', 'Document approuvé.');
    }

    public function reject(ESBTPDocumentApproval $approval): RedirectResponse
    {
        $this->statuer($approval, ESBTPDocumentApproval::STATUS_REJECTED);

        return back()->with('success', 'Document refusé.');
    }

    private function statuer(ESBTPDocumentApproval $approval, string $status): void
    {
        DB::transaction(function () use ($approval, $status) {
            $demande = ESBTPDocumentApproval::query()->lockForUpdate()->findOrFail($approval->getKey());
            abort_unless($demande->status === ESBTPDocumentApproval::STATUS_PENDING, 409, 'Demande déjà traitée.');

            if ($status === ESBTPDocumentApproval::STATUS_APPROVED
                && $demande->document_type === ESBTPDocumentApproval::TYPE_ATTESTATION) {
                abort_unless($demande->notes === DocumentPrintGuard::PORTEE_INSCRIPTION, 422,
                    'Nouvelle demande requise pour préciser l’inscription.');
                $this->verifierInscription((int) $demande->etudiant_id, (int) $demande->document_id, true);
                if (app(DocumentPrintGuard::class)->requiresApproval()) {
                    abort_if(app(SoldeEtudiant::class)->impaye((int) $demande->etudiant_id) > 0, 422,
                        'Le solde ne permet pas cette validation.');
                }
            }

            $demande->update([
                'status' => $status,
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);
        });
    }

    private function verifierInscription(int $etudiantId, int $inscriptionId, bool $verrouiller = false): void
    {
        $inscription = ESBTPInscription::query()
            ->where('etudiant_id', $etudiantId)
            ->whereHas('etudiant')
            ->with('anneeUniversitaire')
            ->when($verrouiller, fn ($query) => $query->lockForUpdate())
            ->findOrFail($inscriptionId);

        PreuveHistorique::charger(collect([$inscription]));
        $motif = app(EligibiliteAttestation::class)->motif($inscription);
        abort_if($motif !== null, 422, $motif ?? '');
    }
}
