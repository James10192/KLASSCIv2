<?php

namespace App\Http\Controllers\AcademicPilotage;

use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AcademicReferenceApprovalController extends Controller
{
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
