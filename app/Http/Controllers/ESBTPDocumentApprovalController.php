<?php

namespace App\Http\Controllers;

use App\Models\ESBTPDocumentApproval;
use App\Services\DocumentPrintGuard;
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
        $validated = $request->validate([
            'document_type' => 'required|in:certificat,attestation,bulletin',
            'etudiant_id' => 'required|exists:esbtp_etudiants,id',
            'document_id' => 'nullable|integer',
        ]);

        abort_unless(DocumentPrintGuard::peutPreparer($request->user(), $validated['document_type']), 403);

        $etudiantId = (int) $validated['etudiant_id'];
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
            'requested_by' => $request->user()->id,
        ]);

        return $request->expectsJson() ? response()->json(['message' => 'Demande d’impression envoyée.']) : back()->with('success', 'Demande d impression envoyee.');
    }

    public function approve(ESBTPDocumentApproval $approval): RedirectResponse
    {
        $approval->update([
            'status' => ESBTPDocumentApproval::STATUS_APPROVED,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Document approuve.');
    }

    public function reject(ESBTPDocumentApproval $approval): RedirectResponse
    {
        $approval->update([
            'status' => ESBTPDocumentApproval::STATUS_REJECTED,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Document refuse.');
    }
}