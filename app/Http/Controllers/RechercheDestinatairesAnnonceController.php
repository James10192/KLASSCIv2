<?php

namespace App\Http\Controllers;

use App\Services\Annonces\RechercheDestinatairesAnnonce;
use App\Models\ESBTPClasse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;

final class RechercheDestinatairesAnnonceController extends Controller
{
    public function __invoke(Request $request, RechercheDestinatairesAnnonce $recherche): JsonResponse|Response|RedirectResponse
    {
        $filtres = $request->validate([
            'q' => 'nullable|string|max:100',
            'classe_id' => 'nullable|integer|min:1',
            'page' => 'nullable|integer|min:1|max:1000',
        ]);
        if (!$request->expectsJson()) {
            return $this->html($request, $recherche, $filtres);
        }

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

    /** Repli explicite de sélection avant la saisie du formulaire, sans JS. */
    private function html(Request $request, RechercheDestinatairesAnnonce $recherche, array $filtres): Response|RedirectResponse
    {
        $navigation = $request->validate([
            'retour' => 'required|in:create,edit',
            'annonce_id' => 'required_if:retour,edit|nullable|integer|min:1',
            'selected' => 'nullable|array|max:50',
            'selected.*' => 'integer|min:1',
            'ajouter' => 'nullable|array|max:30',
            'ajouter.*' => 'integer|min:1',
            'retirer' => 'nullable|array|max:50',
            'retirer.*' => 'integer|min:1',
            'action' => 'nullable|in:rechercher,suivant,precedent,retour',
        ]);
        $action = $navigation['action'] ?? 'rechercher';
        $anciens = array_map('intval', $navigation['selected'] ?? []);
        $retirer = array_map('intval', $navigation['retirer'] ?? []);
        $ids = array_values(array_unique(array_merge(
            array_diff($anciens, $retirer), array_map('intval', $navigation['ajouter'] ?? [])
        )));
        $erreur = null;
        if (count($ids) > RechercheDestinatairesAnnonce::MAX_SELECTION) {
            $erreur = 'Vous pouvez sélectionner au maximum 50 étudiants. Les choix précédents sont conservés.';
            $ids = $anciens;
        }
        $selection = $recherche->selection($ids);
        $params = ['selection_repli' => '1', 'destinataires' => $selection->modelKeys()];
        $urlRetour = $navigation['retour'] === 'edit'
            ? route('esbtp.annonces.edit', ['annonce' => $navigation['annonce_id']] + $params)
            : route('esbtp.annonces.create', $params);
        if ($action === 'retour' && !$erreur) {
            return redirect()->to($urlRetour);
        }
        $numero = (int) ($filtres['page'] ?? 1);
        if ($action === 'suivant') {
            $numero = min(1000, $numero + 1);
        } elseif ($action === 'precedent') {
            $numero = max(1, $numero - 1);
        } elseif (!$erreur) {
            $numero = 1;
        }

        $page = $recherche->rechercher(trim($filtres['q'] ?? ''), isset($filtres['classe_id']) ? (int) $filtres['classe_id'] : null, $numero);
        $classes = ESBTPClasse::where('is_active', true)->orderBy('name')->pluck('name', 'id');

        return response()->view('esbtp.annonces.destinataires-repli', compact(
            'page', 'selection', 'navigation', 'filtres', 'classes', 'erreur'
        ))->header('Cache-Control', 'private, no-store');
    }
}
