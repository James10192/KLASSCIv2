<?php

namespace App\Http\Controllers;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPNiveauEtude;
use App\Services\PaymentStatsService;
use Illuminate\Http\Request;

class ESBTPPaiementSuiviController extends Controller
{
    /**
     * Constructeur du contrôleur.
     */
    public function __construct(private readonly PaymentStatsService $statsService)
    {
        $this->middleware('auth');
        $this->middleware('permission:paiements.view');
    }

    public function suiviCategories(Request $request)
    {
        return view('esbtp.paiements.suivi-categories', $this->donneesSuivi($request) + [
            'annees' => ESBTPAnneeUniversitaire::orderByDesc('annee_debut')->get(),
            'filieres' => ESBTPFiliere::where('is_active', true)->get(),
            'niveaux' => ESBTPNiveauEtude::where('is_active', true)->get(),
        ]);
    }

    public function suiviCategoriesRefresh(Request $request)
    {
        if (! $request->ajax() && ! $request->wantsJson()) {
            return redirect()->route('esbtp.paiements.suivi-categories', $request->query());
        }

        $data = $this->donneesSuivi($request);

        return response()->json([
            'metrics' => view('esbtp.paiements.partials.suivi-metrics', $data)->render(),
            'content' => view('esbtp.paiements.partials.suivi-content', $data)->render(),
            'url' => $request->fullUrl(),
            'last_updated_at' => now()->toIso8601String(),
        ]);
    }

    private function donneesSuivi(Request $request): array
    {
        $filiereId = $request->input('filiere_id');
        $niveauId = $request->input('niveau_id');
        $anneeId = $request->input('annee_id') ?: ESBTPAnneeUniversitaire::where('is_current', true)->value('id');
        $categoryId = $request->integer('category_id') ?: null;
        $inscriptions = $this->statsService->inscriptionsSuivi($anneeId, $filiereId, $niveauId, false);
        $suivi = $this->statsService->suivi($inscriptions, categorieId: $categoryId);
        if ($categoryId && ! $suivi['detailsCategorie']) {
            abort(404, 'Catégorie introuvable');
        }

        return $suivi + compact('inscriptions', 'anneeId', 'filiereId', 'niveauId', 'categoryId');
    }
}
