<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Services\Finances\PriseEnChargeHistorique;
use App\Services\MobileMoneyPaymentGuard;
use App\Services\OrganismesFinanceursService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Organismes proposés au guichet : droit de caisse, sans ouvrir le catalogue. */
class OptionsFinanceursController extends Controller
{
    public function __invoke(Request $request, OrganismesFinanceursService $catalogue, MobileMoneyPaymentGuard $garde): JsonResponse
    {
        abort_unless($garde->allowsMode($request->user(), PriseEnChargeHistorique::MODE_GENERIQUE), 403);

        $filtres = $request->validate([
            'q' => 'nullable|string|max:120',
            'selected' => 'nullable|integer|min:1',
        ]);
        $options = $catalogue->optionsActives($filtres['q'] ?? null, 30, (int) ($filtres['selected'] ?? 0) ?: null);

        return response()->json(['results' => $options->map(fn ($nom, $id) => [
            'id' => (string) $id, 'label' => $nom,
        ])->values()])->header('Cache-Control', 'private, no-store');
    }
}
