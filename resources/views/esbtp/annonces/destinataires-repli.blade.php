@extends('layouts.app')
@section('title', 'Choisir les destinataires — KLASSCI')
@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
@include('esbtp.annonces._form-styles')
@endsection

@section('content')
<div class="dashboard-acasi">
    <div class="main-content">
        <div class="dashboard-header">
            <div class="header-left">
                <h1>Choisir les destinataires</h1>
                <p class="header-subtitle">Sélection préalable à la rédaction de l’annonce. Aucun message ne sera envoyé.</p>
            </div>
        </div>
        @if($erreur)
            <div role="alert" class="alert alert-warning">{{ $erreur }}</div>
        @endif
        <form method="GET" action="{{ route('esbtp.annonces.destinataires.recherche') }}">
            <input type="hidden" name="retour" value="{{ $navigation['retour'] }}">
            @if(isset($navigation['annonce_id']))
                <input type="hidden" name="annonce_id" value="{{ $navigation['annonce_id'] }}">
            @endif
            <input type="hidden" name="page" value="{{ $page->currentPage() }}">
            @foreach($selection as $etudiant)
                <input type="hidden" name="selected[]" value="{{ $etudiant->id }}">
            @endforeach
            <div class="ac-card mb-3 p-3">
                <label class="ac-label" for="q">Nom, prénoms ou matricule</label>
                <input id="q" name="q" class="ac-input" type="search" maxlength="100" value="{{ $filtres['q'] ?? '' }}">
                <label class="ac-label mt-3" for="classe_id">Classe</label>
                <select class="form-select" id="classe_id" name="classe_id">
                    <option value="">Toutes les classes</option>
                    @foreach($classes as $id => $nom)
                        <option value="{{ $id }}" @selected((string)($filtres['classe_id'] ?? '') === (string)$id)>{{ $nom }}</option>
                    @endforeach
                </select>
                <button class="ac-btn ac-btn-primary mt-3" name="action" value="rechercher">Rechercher et conserver les choix cochés</button>
            </div>

            <fieldset class="ac-card mb-3 p-3">
                <legend class="h5">{{ $selection->count() }} / 50 sélectionné(s)</legend>
                @forelse($selection as $etudiant)
                    <label class="d-block py-2">
                        <input type="checkbox" name="retirer[]" value="{{ $etudiant->id }}">
                        Retirer {{ $etudiant->nom }} {{ $etudiant->prenoms }} · {{ $etudiant->matricule }}
                    </label>
                @empty
                    <p>Aucun étudiant sélectionné.</p>
                @endforelse
            </fieldset>
            <fieldset class="ac-card mb-3 p-3">
                <legend class="h5">Résultats — page {{ $page->currentPage() }}</legend>
                @php($choisis = $selection->modelKeys())
                @forelse($page as $etudiant)
                    <label class="d-block py-2">
                        @if(in_array($etudiant->id, $choisis, true))
                            <span aria-label="Déjà sélectionné">✓</span>
                        @else
                            <input type="checkbox" name="ajouter[]" value="{{ $etudiant->id }}">
                        @endif
                        {{ $etudiant->nom }} {{ $etudiant->prenoms }} · {{ $etudiant->matricule }}
                    </label>
                @empty
                    <p>Aucun résultat. Essayez un autre filtre.</p>
                @endforelse
            </fieldset>
            <div class="d-flex flex-wrap gap-2">
                @if($page->currentPage() > 1)
                    <button class="ac-btn ac-btn-secondary" name="action" value="precedent">Page précédente</button>
                @endif
                @if($page->hasMorePages() && $page->currentPage() < 1000)
                    <button class="ac-btn ac-btn-secondary" name="action" value="suivant">Page suivante</button>
                @endif
                <button class="ac-btn ac-btn-primary" name="action" value="retour">Appliquer la sélection et revenir au formulaire</button>
            </div>
        </form>
    </div>
</div>
@endsection
