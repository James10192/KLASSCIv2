<?php

namespace App\Http\Controllers;

use App\Services\Annonces\RechercheDestinatairesAnnonce;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RechercheDestinatairesAnnonceController extends Controller
{
    public function __invoke(Request $request, RechercheDestinatairesAnnonce $recherche): JsonResponse
    {
        $filtres = $request->validate([
            'q' => 'nullable|string|max:100',
            'classe_id' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1|max:1000',
        ]);
        $page = $recherche->rechercher(
            trim($filtres['q'] ?? ''),
            isset($filtres['classe_id']) ? (int) $filtres['classe_id'] : null,
            (int) ($filtres['page'] ?? 1),
        );

        return response()->json([
            'data' => $page->getCollection()->map(fn ($e) => [
                'id' => $e->id,
                'label' => trim($e->nom.' '.$e->prenoms).' · '.$e->matricule,
                'current_year' => true,
            ])->values(),
            'next_page' => $page->hasMorePages() && $page->currentPage() < 1000 ? $page->currentPage() + 1 : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
