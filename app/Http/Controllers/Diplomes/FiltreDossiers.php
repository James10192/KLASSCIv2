<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\DossierDiplome;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

final class FiltreDossiers
{
    public static function appliquer(Request $request): Builder
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'statut' => 'nullable|in:pret,a_verifier,correction,non_admis',
            'etudiant_id' => 'nullable|integer|min:1',
            'session_id' => 'nullable|integer|min:1',
        ]);
        $query = DossierDiplome::query();
        foreach (['etudiant_id', 'session_id'] as $filtre) {
            if ($request->filled($filtre)) {
                $query->where($filtre, $request->integer($filtre));
            }
        }
        if ($request->filled('q')) {
            $texte = addcslashes(trim($request->input('q')), '%_\\').'%';
            $query->where(fn ($q) => $q->where('matricule', 'like', $texte)
                ->orWhere('reference_pv', 'like', $texte)->orWhere('diplome', 'like', $texte));
        }
        match ($request->input('statut')) {
            'pret' => $query->where('statut', 'valide')->where('decision', 'admis'),
            'a_verifier' => $query->whereIn('statut', ['a_verifier', 'correction']),
            'correction' => $query->where('statut', 'correction'),
            'non_admis' => $query->where('statut', 'valide')->where('decision', '!=', 'admis'),
            default => null,
        };
        return $query;
    }
}
