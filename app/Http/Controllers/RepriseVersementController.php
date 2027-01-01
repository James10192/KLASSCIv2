<?php

namespace App\Http\Controllers;

use App\Models\ESBTPInscription;
use App\Services\SoumissionVersement;
use Illuminate\Http\Request;

final class RepriseVersementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function etatVersement(ESBTPInscription $inscription)
    {
        return response()->json(SoumissionVersement::etat($inscription->id))
            ->header('Cache-Control', 'private, no-store, no-cache');
    }

    public function reserverVersement(Request $request, ESBTPInscription $inscription)
    {
        $donnees = $request->validate(['submission_token' => 'nullable|uuid']);

        return response()->json(SoumissionVersement::reserver($inscription->id, $donnees['submission_token'] ?? null))
            ->header('Cache-Control', 'private, no-store, no-cache');
    }

    /**
     * Retrouver le reçu du caissier sans relancer une écriture.
     */
    public function verifierVersement(ESBTPInscription $inscription, string $uuid)
    {
        $paiement = SoumissionVersement::verifier($uuid, $inscription->id);

        return response()->json(SoumissionVersement::confirmation($paiement, true))
            ->header('Cache-Control', 'private, no-store, no-cache');
    }
}
