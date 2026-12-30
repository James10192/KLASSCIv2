<?php

namespace App\Http\Controllers\Comptabilite;

use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Http\Controllers\Controller;
use App\Models\ESBTPPaiement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Correction limitée à la date d'un encaissement en attente. */
final class RectifierDatePaiement extends Controller
{
    public function __invoke(Request $request, ESBTPPaiement $paiement, DateOperationCaisse $dates): JsonResponse
    {
        $this->authorize('view', $paiement);
        $this->authorize('update', $paiement);
        if (is_string($request->input('motif_date'))) {
            $request->merge(['motif_date' => trim($request->input('motif_date'))]);
        }
        $saisie = $request->validate([
            'date_paiement' => 'required|date_format:Y-m-d|before_or_equal:today',
            'origine' => 'required|date_format:Y-m-d|different:date_paiement',
            'motif_date' => 'required|string|min:10|max:300',
        ]);

        return DB::transaction(function () use ($request, $paiement, $saisie, $dates) {
            $versement = ESBTPPaiement::lockForUpdate()->findOrFail($paiement->id);
            $this->authorize('view', $versement);
            if ($versement->isAvoir() || $versement->status !== 'en_attente' || $versement->type_paiement === 'reliquat'
                || $versement->reconciliation_locked_at || $versement->date_paiement?->toDateString() !== $saisie['origine']) {
                throw ValidationException::withMessages(['origine' => 'Cette pièce a changé ou ne peut plus être corrigée. Consultez le reçu.']);
            }
            $trace = $dates->verifierCorrection($request->user(), $versement, $saisie['date_paiement'],
                (string) $versement->mode_paiement, $saisie['motif_date']);
            $meta = $versement->metadata ?? [];
            $meta['regularisations'][] = $trace + [
                'origine' => $saisie['origine'], 'jour' => $saisie['date_paiement'], 'motif' => $saisie['motif_date'],
                'agent_id' => $request->user()->id, 'saisi_le' => now()->toIso8601String(),
            ];
            $versement->metadata = $meta;
            $versement->date_paiement = $saisie['date_paiement'];
            $versement->updated_by = $request->user()->id;
            $versement->save();

            return response()->json(['date' => $versement->date_paiement->format('d/m/Y')]);
        });
    }
}
