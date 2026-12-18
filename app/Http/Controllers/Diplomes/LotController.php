<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\EmissionDiplomeService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class LotController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(AttestationDiplome::TYPES))],
        ]);
        $type = $data['type'] ?? 'diplome';
        $dossiers = FiltreDossiers::appliquer($request)->with(['etudiant', 'session', 'attestations' => fn ($q) => $q->where('type', $type)])
            ->latest('id')->cursorPaginate(12)->withQueryString();

        return view($request->ajax() ? 'diplomes.lignes-lot' : 'diplomes.emission-lot', compact('dossiers', 'type'));
    }

    public function emettre(Request $request, EmissionDiplomeService $service)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(AttestationDiplome::TYPES))],
            'selection' => ['required', 'array', 'min:1', 'max:12'],
            'selection.*' => ['integer', 'distinct', 'min:1'],
        ]);
        $dossiers = DossierDiplome::whereKey($data['selection'])->get()->keyBy('id');
        $resultats = [];
        foreach ($data['selection'] as $id) {
            $dossier = $dossiers->get($id);
            try {
                if (! $dossier) {
                    $resultats[$id] = 'Dossier indisponible.';
                    continue;
                }
                $document = $service->emettre($dossier, $data['type'], $request->user());
                $resultats[$id] = 'Original disponible · '.$document->reference;
            } catch (ValidationException $e) {
                $resultats[$id] = collect($e->errors())->flatten()->first();
            } catch (Throwable $e) {
                report($e);
                $resultats[$id] = 'Émission impossible. Vérifiez le dossier puis réessayez.';
            }
        }

        return $request->expectsJson() ? response()->json(['resultats' => $resultats]) : back()->with('resultats', $resultats);
    }
}
