<?php

namespace App\Http\Controllers\AcademicPilotage;

use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\ESBTPAnneeUniversitaire;
use Illuminate\Http\Response;

final class AcademicReferenceApprovalController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()?->is_active && $request->user()->hasRole('superAdmin'), 403);
        $annees = ESBTPAnneeUniversitaire::query()->orderByDesc('start_date')->get(['id', 'name', 'is_current']);

        return response()->view('esbtp.pilotage-academique.references', [
            'annees' => $annees->pluck('name', 'id')->all(),
            'annee' => $annees->firstWhere('is_current', true)?->id ?? $annees->first()?->id,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function catalogue(Request $request, AcademicReferenceApprovals $approvals): JsonResponse
    {
        $filtres = $request->validate([
            'annee' => ['required', 'integer', 'min:1'],
            'recherche' => ['nullable', 'string', 'max:80'],
            'avant' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json($approvals->catalogue((int) $filtres['annee'], $filtres['recherche'] ?? null,
            isset($filtres['avant']) ? (int) $filtres['avant'] : null))->header('Cache-Control', 'private, no-store');
    }

    public function show(int $reference, AcademicReferenceApprovals $approvals): JsonResponse
    {
        return response()->json($approvals->apercu($reference))->header('Cache-Control', 'private, no-store');
    }

    public function store(int $reference, Request $request, AcademicReferenceApprovals $approvals): JsonResponse
    {
        $data = $request->validate([
            'empreinte' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'motif' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $id = $approvals->demander($reference, $data['empreinte'], $data['motif']);

        return response()->json(['id' => $id, 'status' => 'pending'], 201)->header('Cache-Control', 'private, no-store');
    }

    public function decide(int $reference, int $approval, Request $request, AcademicReferenceApprovals $approvals): JsonResponse
    {
        $data = $request->validate([
            'empreinte' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'decision' => ['required', 'in:approved,rejected'],
            'motif' => ['required', 'string', 'min:10', 'max:500'],
        ]);
        $approvals->trancher($reference, $approval, $data['empreinte'], $data['decision'], $data['motif']);

        return response()->json(['id' => $approval, 'status' => $data['decision']])->header('Cache-Control', 'private, no-store');
    }
}
