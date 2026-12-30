<?php

namespace App\Http\Controllers\Comptabilite;

use App\Exceptions\AvoirForbiddenException;
use App\Exceptions\CaisseCloturee;
use App\Http\Controllers\Controller;
use App\Models\ESBTPInscription;
use App\Services\AvoirService;
use App\Services\Frais\RembourserTropPercu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class RemboursementController extends Controller
{
    public function choix(Request $request, ESBTPInscription $inscription, int $frais, RembourserTropPercu $service): JsonResponse
    {
        return response()->json($service->choix($inscription, $request->user(), $frais))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, ESBTPInscription $inscription, AvoirService $avoirs): JsonResponse
    {
        $request->merge(array_map(fn ($valeur) => is_string($valeur) ? trim($valeur) : $valeur,
            $request->only('beneficiaire', 'reference', 'motif', 'motif_date')));
        $donnees = $request->validate([
            'frais_id' => 'required|integer|min:1',
            'paiement_id' => 'required|integer|min:1',
            'montant' => 'required|integer|min:1|max:99999999',
            'beneficiaire' => 'required|string|min:3|max:120|not_regex:/[\\x00-\\x1F]/',
            'reference' => 'required|string|min:3|max:80',
            'mode_paiement' => 'required|string|max:60',
            'date_paiement' => 'required|date_format:Y-m-d|before_or_equal:today',
            'motif' => 'required|string|min:10|max:180',
            'motif_date' => 'nullable|string|min:10|max:300',
            'remise_confirmee' => 'accepted',
        ]);
        try {
            $piece = $avoirs->rembourser($inscription, $donnees, $request->user());
        } catch (AvoirForbiddenException|CaisseCloturee $e) {
            throw ValidationException::withMessages(['montant' => $e->getMessage()]);
        }

        return response()->json([
            'numero' => $piece->numero_avoir,
            'decharge' => route('esbtp.paiements.avoir.pdf', $piece),
            'reste' => $piece->metadata['decharge']['apres'],
        ], 201);
    }
}
