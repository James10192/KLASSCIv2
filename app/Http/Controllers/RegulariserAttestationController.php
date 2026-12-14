<?php

namespace App\Http\Controllers;

use App\Models\ESBTPInscription;
use App\Services\Documents\EligibiliteAttestation;
use App\Services\Documents\PreuveHistorique;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RegulariserAttestationController extends Controller
{
    public function __invoke(Request $request, int $etudiant, int $inscription, EligibiliteAttestation $politique): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate(['justification' => ['required', 'string', 'min:20', 'max:1000']]);

        DB::transaction(function () use ($request, $etudiant, $inscription, $politique, $donnees) {
            $dossier = ESBTPInscription::query()->where('etudiant_id', $etudiant)
                ->whereHas('etudiant')->with('anneeUniversitaire')->lockForUpdate()->findOrFail($inscription);
            $collection = collect([$dossier]);
            PreuveHistorique::charger($collection);

            abort_unless($dossier->status === 'terminée' && ! $dossier->is_sous_reserve
                && $dossier->anneeUniversitaire?->estTerminee()
                && $politique->motif($dossier) === EligibiliteAttestation::PREUVE_MANQUANTE,
                422, 'Ce dossier ne nécessite pas de régularisation historique ou reste inéligible.');

            PreuveHistorique::enregistrer($dossier, $request->user()->id, trim($donnees['justification']));
            PreuveHistorique::charger($collection);
            abort_if($politique->motif($dossier) !== null, 422, 'Régularisation impossible pour cette inscription.');
        });

        $message = 'Preuve historique enregistrée pour cette attestation. Les contrôles d’impression restent applicables.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }
}
