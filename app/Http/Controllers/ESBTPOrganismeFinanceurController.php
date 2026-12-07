<?php

namespace App\Http\Controllers;

use App\Services\OrganismesFinanceursService;
use Illuminate\Http\Request;

class ESBTPOrganismeFinanceurController extends Controller
{
    public function __construct(private readonly OrganismesFinanceursService $catalogue)
    {
    }

    public function index(Request $request)
    {
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:180'],
            'actif' => ['nullable', 'in:0,1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $actif = isset($filtres['actif']) ? $filtres['actif'] === '1' || $filtres['actif'] === 1 : null;
        $organismes = $this->catalogue->rechercher($filtres['q'] ?? null, $actif);

        return view($request->ajax() ? 'esbtp.organismes-financeurs._liste' : 'esbtp.organismes-financeurs.index', compact('organismes'));
    }

    public function store(Request $request)
    {
        $this->catalogue->creer($request->except(['_token', '_method']));

        return $this->resultat($request, 'Organisme créé.', 201);
    }

    public function update(Request $request, int $organisme)
    {
        $this->catalogue->modifier($organisme, $request->except(['_token', '_method']));

        return $this->resultat($request, 'Organisme modifié.');
    }

    public function statut(Request $request, int $organisme)
    {
        $donnees = $request->validate(['is_active' => ['required', 'boolean']]);
        $actif = (bool) $donnees['is_active'];
        $this->catalogue->definirActif($organisme, $actif);

        return $this->resultat($request, $actif ? 'Organisme réactivé.' : 'Organisme archivé.');
    }

    private function resultat(Request $request, string $message, int $status = 200)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return redirect()->route('esbtp.organismes-financeurs.index')->with('success', $message);
    }
}
