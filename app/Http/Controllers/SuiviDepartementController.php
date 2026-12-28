<?php

namespace App\Http\Controllers;

use App\Models\ESBTPClasse;
use App\Models\ESBTPLMDBulletin;
use App\Services\LMD\Departements;
use Illuminate\Http\Request;

final class SuiviDepartementController extends Controller
{
    public function __invoke(Request $request, Departements $service)
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);
        $request->validate(['classe' => 'nullable|integer|min:1']);
        $scope = [];
        foreach (['statistiques', 'resultats', 'pedagogie'] as $usage) {
            $scope[$usage] = $user->can('lmd.departements.'.$usage) ? $service->idsClasses($user, $usage) : [];
        }
        $classes = ESBTPClasse::lmd()->whereIn('id', array_unique(array_merge(...array_values($scope))))
            ->with('anneeUniversitaire')->orderByDesc('annee_universitaire_id')->orderBy('name')->get()->keyBy('id');
        $classe = $request->filled('classe') ? $classes->get($request->integer('classe')) : $classes->first();
        abort_if($request->filled('classe') && ! $classe, 403);
        $stats = $notes = $ues = null;
        if ($classe) {
            $bulletins = ESBTPLMDBulletin::where('classe_id', $classe->id)
                ->where('annee_universitaire_id', $classe->annee_universitaire_id)->where('is_published', true);
            if (in_array($classe->id, $scope['statistiques'])) {
                $stats = (clone $bulletins)->selectRaw('semestre, count(distinct etudiant_id) as effectif, avg(moyenne_generale) as moyenne')
                    ->groupBy('semestre')->orderBy('semestre')->get();
            }
            if (in_array($classe->id, $scope['resultats'])) {
                $notes = $bulletins->with('etudiant')->orderBy('semestre')->orderBy('etudiant_id')->orderBy('id')
                    ->simplePaginate(40)->appends(['classe' => $classe->id]);
            }
            if (in_array($classe->id, $scope['pedagogie'])) {
                $ues = $classe->parcours?->unitesEnseignement()->wherePivotIn('semestre', $classe->getSemestresLMD())
                    ->orderByPivot('semestre')->orderByPivot('ordre')->get() ?? collect();
            }
        }

        return response()->view('esbtp.lmd.suivi-departement', compact('classes', 'classe', 'stats', 'notes', 'ues'))
            ->header('Cache-Control', 'private, no-store');
    }
}
