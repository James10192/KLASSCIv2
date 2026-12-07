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
            'categorie' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $actif = isset($filtres['actif']) ? $filtres['actif'] === '1' || $filtres['actif'] === 1 : null;
        $organismes = $this->catalogue->rechercher($filtres['q'] ?? null, $actif, categorie: $filtres['categorie'] ?? null);
        $montants = $request->user()->can('paiements.view') ? $this->catalogue->montantsVerses($organismes->modelKeys()) : null;

        return view($request->ajax() ? 'esbtp.organismes-financeurs._liste' : 'esbtp.organismes-financeurs.index', compact('organismes', 'montants'));
    }

    public function store(Request $request)
    {
        $this->catalogue->creer($this->payload($request));

        return $this->resultat($request, 'Organisme créé.', 201);
    }

    public function update(Request $request, int $organisme)
    {
        $this->catalogue->modifier($organisme, $this->payload($request));

        return $this->resultat($request, 'Organisme modifié.');
    }

    public function statut(Request $request, int $organisme)
    {
        $donnees = $request->validate(['is_active' => ['required', 'boolean']]);
        $actif = (bool) $donnees['is_active'];
        $this->catalogue->definirActif($organisme, $actif);

        return $this->resultat($request, $actif ? 'Organisme réactivé.' : 'Organisme archivé.');
    }

    private function payload(Request $request): array
    {
        // Les filtres GET servent uniquement à revenir à la liste après une mutation.
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();

        return \Illuminate\Support\Arr::except($body, ['_token', '_method']);
    }

    private function resultat(Request $request, string $message, int $status = 200)
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        $filtres = [];
        $q = $request->query('q');
        $actif = $request->query('actif');
        $categorie = $request->query('categorie');
        if (is_string($categorie) && mb_strlen($categorie) <= 120 && $categorie !== '') {
            $filtres['categorie'] = $categorie;
        }
        if (is_string($q) && mb_strlen($q) <= 180 && $q !== '') {
            $filtres['q'] = $q;
        }
        if (in_array($actif, ['0', '1'], true)) {
            $filtres['actif'] = $actif;
        }

        return redirect()->route('esbtp.organismes-financeurs.index', $filtres)->with('success', $message);
    }
}
