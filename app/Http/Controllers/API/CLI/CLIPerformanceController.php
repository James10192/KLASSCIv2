<?php

namespace App\Http\Controllers\API\CLI;

use App\Domain\Exploitation\DiagnosticMysql;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CLIPerformanceController extends Controller
{
    public function mysql(Request $request, DiagnosticMysql $diagnostic): JsonResponse
    {
        // Inventaire du schéma réservé aux jetons techniques administratifs.
        $user = $request->user();
        if (! ($user->currentAccessToken() instanceof \Laravel\Sanctum\PersonalAccessToken)
            || ! $user->tokenCan('cli:read') || ! $user->tokenCan('cli:admin')) {
            return response()->json(['success' => false, 'message' => 'Token missing cli:read and cli:admin abilities'], 403);
        }

        $v = $request->validate([
            'jours' => ['nullable', 'integer', 'min:1', 'max:90'],
            'annee' => ['nullable', 'required_with:classe,etudiant,semestre', 'integer', 'min:1'],
            'classe' => ['nullable', 'required_with:annee,etudiant,semestre', 'integer', 'min:1'],
            'etudiant' => ['nullable', 'required_with:annee,classe,semestre', 'integer', 'min:1'],
            'semestre' => ['nullable', 'in:semestre1,semestre2'],
        ]);

        try {
            $rapport = $diagnostic->rapport((int) ($v['jours'] ?? 7), DiagnosticMysql::contexte(array_intersect_key($v, array_flip(['annee', 'classe', 'etudiant', 'semestre']))));
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Diagnostic MySQL indisponible.'], 503);
        }

        return response()->json(['success' => true, 'data' => $rapport])
            ->header('Cache-Control', 'private, no-store');
    }
}
