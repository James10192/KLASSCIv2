<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\ApprobationDiplome;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\PreuveDiplome;
use App\Domain\Diplomes\SaisieDiplome;
use App\Domain\Diplomes\SessionJury;
use App\Http\Controllers\Controller;
use App\Models\ESBTPEtudiant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RegistreDiplomeController extends Controller
{
    public function index(Request $request)
    {
        $query = FiltreDossiers::appliquer($request)->with(['etudiant:id,nom,prenoms,matricule,sexe,date_naissance,lieu_naissance,nationalite', 'session']);
        $dossiers = $query->orderByDesc('id')->cursorPaginate(20)->withQueryString();
        $session = $request->filled('session_id') ? SessionJury::findOrFail($request->integer('session_id')) : null;
        $etudiant = $request->filled('etudiant_id') ? ESBTPEtudiant::findOrFail($request->integer('etudiant_id')) : null;

        return view('diplomes.registre.'.($request->ajax() ? 'liste' : 'index'), compact('dossiers', 'session', 'etudiant'));
    }

    public function create(Request $request)
    {
        $session = $request->filled('session_id') ? SessionJury::findOrFail($request->integer('session_id')) : null;
        $matricule = $request->filled('etudiant_id')
            ? ESBTPEtudiant::findOrFail($request->integer('etudiant_id'))->matricule
            : (string) $request->string('matricule')->trim()->limit(100, '');
        $dossier = new DossierDiplome(['matricule' => $matricule, 'decision' => 'en_attente']);
        $identite = $matricule === '' ? null : SaisieDiplome::identifier($matricule);

        return view('diplomes.registre.formulaire', compact('dossier', 'session', 'identite'));
    }

    public function edit(DossierDiplome $dossier)
    {
        abort_if($dossier->attestations()->where('statut', 'valide')->exists(), 409, 'Annulez d’abord les attestations valides.');
        $session = $dossier->session;
        $identite = $dossier->etudiant;

        return view('diplomes.registre.formulaire', compact('dossier', 'session', 'identite'));
    }

    private function donnees(Request $request, ?DossierDiplome $dossier): array
    {
        $manuel = $dossier ? ! $dossier->session_id : ! $request->filled('session_id');

        return $request->validate([
            'revision' => [$dossier ? 'required' : 'nullable', 'integer', 'min:1'],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'matricule' => ['required', 'string', 'max:100'],
            'decision' => ['required', Rule::in(array_keys(DossierDiplome::DECISIONS))],
            'diplome' => 'required|string|max:190',
            'specialite' => 'nullable|string|max:190',
            'mention' => 'nullable|string|max:120',
            'annee' => [Rule::requiredIf($manuel), 'nullable', 'string', 'max:40'],
            'date_jury' => [Rule::requiredIf($manuel), 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference_pv' => 'nullable|string|max:100',
            'page_pv' => 'nullable|integer|min:1|max:99999',
            'preuve' => ['nullable', ...PreuveDiplome::REGLES],
            'motif' => [$dossier ? 'required' : 'nullable', 'string', 'min:5', 'max:600'],
        ]);
    }

    public function store(Request $request, SaisieDiplome $service)
    {
        $dossier = $service->enregistrer($this->donnees($request, null), $request->file('preuve'));

        return to_route('esbtp.diplomes.show', $dossier)->with('message', $dossier->statut === 'valide' ? 'Dossier enregistré et validé automatiquement.' : 'Dossier enregistré. La direction doit encore le vérifier.');
    }

    public function update(Request $request, DossierDiplome $dossier, SaisieDiplome $service)
    {
        $dossier = $service->enregistrer($this->donnees($request, $dossier), $request->file('preuve'), $dossier);

        return to_route('esbtp.diplomes.show', $dossier)->with('message', $dossier->statut === 'valide' ? 'Dossier enregistré et validé automatiquement.' : 'Correction enregistrée. Une nouvelle validation est nécessaire.');
    }

    public function show(DossierDiplome $dossier)
    {
        $dossier->load(['etudiant', 'session', 'attestations']);
        $historique = $this->journal($dossier);
        $verrouille = $dossier->attestations->contains('statut', 'valide');

        return view('diplomes.registre.show', compact('dossier', 'historique', 'verrouille'));
    }

    private function journal(DossierDiplome $dossier)
    {
        return $dossier->evenements()->with('acteur:id,name')->orderByDesc('id')
            ->cursorPaginate(10)->withPath(route('esbtp.diplomes.historique', $dossier));
    }

    public function historique(Request $request, DossierDiplome $dossier)
    {
        if (! $request->ajax()) {
            return $this->show($dossier);
        }

        $historique = $this->journal($dossier);
        if ($request->wantsJson()) {
            $verrouille = $dossier->attestations()->where('statut', 'valide')->exists();

            return response()->json([
                'html' => view('diplomes.registre.historique', compact('historique'))->render(),
                'actions' => $request->user()->can('diplomes.create')
                    ? view('diplomes.registre.modifier', compact('dossier', 'verrouille'))->render() : '',
            ]);
        }

        return view('diplomes.registre.historique', compact('historique'));
    }

    public function justificatif(DossierDiplome $dossier)
    {
        return PreuveDiplome::consulter($dossier->source());
    }

    public function controle(Request $request, DossierDiplome $dossier, ApprobationDiplome $service)
    {
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'action' => 'required|in:valider,retour',
            'motif' => 'nullable|required_if:action,retour|string|min:5|max:600',
            'compare' => 'accepted_if:action,valider',
            'controle' => 'nullable|required_if:action,valider|string|size:64',
        ], [
            'compare.accepted_if' => 'Confirmez le rapprochement avec la pièce signée avant de valider.',
            'motif.required_if' => 'Indiquez l’écart à corriger.',
        ]);
        $valide = $data['action'] === 'valider';
        $service->traiter($dossier, (int) $data['revision'], $valide ? null : $data['motif'], $data['controle'] ?? null);

        return to_route('esbtp.diplomes.show', $dossier)->with('message', $valide ? 'Décision validée.' : 'Dossier renvoyé à la scolarité.');
    }
}
