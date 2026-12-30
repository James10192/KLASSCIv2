<?php

namespace App\Http\Controllers;

use App\Models\ESBTPClasse;
use App\Models\ESBTPLMDBulletin;
use App\Services\LMD\Departements;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

final class SuiviDepartementController extends Controller
{
    public function __invoke(Request $request, Departements $service)
    {
        $user = $request->user();
        abort_unless($user->is_active, 403);
        $request->validate([
            'classe' => 'nullable|integer|min:1',
            'annee' => 'nullable|integer|min:1',
        ]);
        $usages = array_filter(['statistiques', 'resultats', 'pedagogie'],
            fn ($usage) => $user->can('lmd.departements.'.$usage));
        $scope = [];
        $classes = new Collection;
        foreach ($service->classesParUsage($user, $usages) as $usage => $liste) {
            foreach ($liste as $item) {
                $cle = $item->annee_universitaire_id.':'.$item->id;
                $classes->put($cle, $item);
                $scope[$cle][$usage] = true;
            }
        }
        // Même identifiant possible sur deux années, avec des usages différents.
        $classes->load('anneeUniversitaire');
        $classes = $classes->sortByDesc(fn ($c) => $c->anneeUniversitaire?->start_date);
        $classe = $classes->first(function (ESBTPClasse $c) use ($request) {
            return (! $request->filled('classe') || $c->id === $request->integer('classe'))
                && (! $request->filled('annee') || $c->annee_universitaire_id == $request->integer('annee'));
        });
        abort_if(($request->filled('classe') || $request->filled('annee')) && ! $classe, 403);
        $stats = $notes = $ues = null;
        if ($classe) {
            $droits = $scope[$classe->annee_universitaire_id.':'.$classe->id];
            $bulletins = ESBTPLMDBulletin::query()->cohorteInterannuelle()->where('classe_id', $classe->id)
                ->where('annee_universitaire_id', $classe->annee_universitaire_id)->where('is_published', true);
            if (isset($droits['statistiques'])) {
                $stats = (clone $bulletins)->selectRaw('semestre, count(distinct etudiant_id) as effectif, avg(moyenne_generale) as moyenne')
                    ->groupBy('semestre')->orderBy('semestre')->get();
            }
            if (isset($droits['resultats'])) {
                $notes = $bulletins->with('etudiant')->orderBy('semestre')->orderBy('etudiant_id')->orderBy('id')
                    ->simplePaginate(40)->appends(['classe' => $classe->id, 'annee' => $classe->annee_universitaire_id]);
            }
            if (isset($droits['pedagogie'])) {
                $ues = $classe->parcours?->unitesEnseignement()->wherePivotIn('semestre', $classe->getSemestresLMD())
                    ->orderByPivot('semestre')->orderByPivot('ordre')->get() ?? collect();
            }
        }

        return response()->view('esbtp.lmd.suivi-departement', compact('classes', 'classe', 'stats', 'notes', 'ues'))
            ->header('Cache-Control', 'private, no-store');
    }
}
