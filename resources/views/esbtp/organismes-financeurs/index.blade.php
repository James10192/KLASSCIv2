@extends('layouts.app')
@section('title', 'Organismes financeurs - KLASSCI')
@section('content')
<div class="dashboard-acasi" id="of-catalogue">
    <div class="dashboard-header mb-3">
        <div class="header-content"><div class="header-left">
            <h1 class="dashboard-title"><i class="fas fa-landmark me-2"></i>Organismes financeurs</h1>
            <p class="dashboard-subtitle">Configurez les partenaires de prise en charge de votre établissement.</p>
        </div></div>
    </div>
    <p class="text-muted">Un organisme archivé reste dans l’historique. Ce catalogue ne crée aucun paiement et ne modifie aucun solde.</p>
    @if(session('success'))<p class="alert alert-success">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div data-of-status role="status" aria-live="polite" class="mb-2"></div>
    @can('organismes_financeurs.create')
        <details class="main-card p-3 mb-3" @if($errors->any() && old('code')) open @endif>
            <summary class="btn-acasi primary">Ajouter un organisme</summary>
            <form method="POST" action="{{ route('esbtp.organismes-financeurs.store', request()->only(['q', 'actif', 'categorie'])) }}" data-of-mutation class="mt-3">
                @csrf
                @include('esbtp.organismes-financeurs._champs', ['organisme' => null])
                <button type="submit" class="btn-acasi primary mt-3">Créer</button>
            </form>
        </details>
    @endcan
    <form method="GET" action="{{ route('esbtp.organismes-financeurs.index') }}" data-of-filter class="main-card p-3 mb-3">
        <div class="row align-items-end g-3">
            <div class="col-md-4"><label class="form-label" for="of-q">Rechercher</label><input id="of-q" class="form-control" name="q" value="{{ request('q') }}" maxlength="180" placeholder="Nom, code ou catégorie"></div>
            <div class="col-md-3"><label class="form-label" for="of-categorie">Catégorie</label><input id="of-categorie" class="form-control" name="categorie" value="{{ request('categorie') }}" maxlength="120" placeholder="Toutes les catégories"></div>
            <div class="col-md-3"><span class="form-label d-block">Statut</span><x-au-select name="actif" :value="request('actif', '')" :options="[['value'=>'1','label'=>'Actifs'],['value'=>'0','label'=>'Archivés']]" placeholder="Tous les statuts" label="Statut de l’organisme" class="w-100" /></div>
            <div class="col-md-2"><button class="btn-acasi secondary" type="submit">Filtrer</button></div>
        </div>
    </form>
    <noscript>
        <style>#of-catalogue [data-of-filter]{display:none!important}</style>
        <form method="GET" action="{{ route('esbtp.organismes-financeurs.index') }}" class="main-card p-3 mb-3">
            <label for="of-q-html">Rechercher</label><input id="of-q-html" class="form-control mb-2" name="q" value="{{ request('q') }}" maxlength="180">
            <label for="of-categorie-html">Catégorie</label><input id="of-categorie-html" class="form-control mb-2" name="categorie" value="{{ request('categorie') }}" maxlength="120">
            <fieldset class="mb-2"><legend class="h6">Statut</legend>
                @foreach([''=>'Tous','1'=>'Actifs','0'=>'Archivés'] as $valeur => $libelle)
                    <label class="me-3"><input type="radio" name="actif" value="{{ $valeur }}" @checked((string) request('actif', '') === (string) $valeur)> {{ $libelle }}</label>
                @endforeach
            </fieldset>
            <button class="btn-acasi secondary" type="submit">Filtrer</button>
        </form>
    </noscript>
    <section data-of-results aria-label="Liste des organismes" aria-busy="false">@include('esbtp.organismes-financeurs._liste')</section>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/organismes-financeurs.js') }}?v={{ filemtime(public_path('js/organismes-financeurs.js')) }}" defer></script>
@endpush
