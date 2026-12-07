@extends('layouts.app')
@section('title', 'Organismes financeurs - KLASSCI')
@push('styles')
<style>
.ofi-hero{display:flex;align-items:center;gap:1rem;padding:1.75rem 2rem;margin-bottom:1.25rem;border-radius:18px;color:#fff;background:linear-gradient(135deg,#0a3d8f 0%,#0453cb 40%,#3b7ddb 100%)}
.ofi-hero-icon{flex-shrink:0;display:flex;align-items:center;justify-content:center;width:52px;height:52px;border-radius:14px;font-size:1.35rem;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.15)}
.ofi-hero h1{margin:0;font-size:1.45rem;font-weight:700;color:#fff}
.ofi-hero p{margin:.2rem 0 0;font-size:.88rem;color:rgba(255,255,255,.8)}
#of-catalogue .ofi-card{padding:1.1rem 1.25rem;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.05)}
#of-catalogue summary{cursor:pointer}
#of-catalogue summary.btn-acasi{display:inline-flex;list-style:none}
@@media(max-width:576px){.ofi-hero{padding:1.25rem}}
</style>
@endpush
@section('content')
<div class="dashboard-acasi"><div class="main-content" id="of-catalogue">
    <div class="ofi-hero">
        <span class="ofi-hero-icon"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i></span>
        <div>
            <h1>Organismes financeurs</h1>
            <p>ONG, entreprises, collectivités : ceux qui règlent des frais pour vos étudiants. Un organisme archivé n’est plus proposé à la caisse, son historique reste.</p>
        </div>
    </div>
    @if(session('success'))<p class="alert alert-success">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div data-of-status role="status" aria-live="polite" class="mb-2"></div>
    @can('organismes_financeurs.create')
        <details class="ofi-card mb-3" @if($errors->any() && old('code')) open @endif>
            <summary class="btn-acasi primary">Ajouter un organisme</summary>
            <form method="POST" action="{{ route('esbtp.organismes-financeurs.store', request()->only(['q', 'actif', 'categorie'])) }}" data-of-mutation class="mt-3">
                @csrf
                @include('esbtp.organismes-financeurs._champs', ['organisme' => null])
                <button type="submit" class="btn-acasi primary mt-3">Créer</button>
            </form>
        </details>
    @endcan
    <form method="GET" action="{{ route('esbtp.organismes-financeurs.index') }}" data-of-filter class="ofi-card mb-3">
        <div class="row align-items-end g-3">
            <div class="col-md-4"><label class="form-label" for="of-q">Rechercher</label><input id="of-q" class="form-control" name="q" value="{{ request('q') }}" maxlength="180" placeholder="Nom, code ou catégorie"></div>
            <div class="col-md-3"><label class="form-label" for="of-categorie">Catégorie</label><input id="of-categorie" class="form-control" name="categorie" value="{{ request('categorie') }}" maxlength="120" placeholder="Toutes les catégories"></div>
            <div class="col-md-3"><span class="form-label d-block">Statut</span><x-au-select name="actif" :value="request('actif', '')" :options="[['value'=>'1','label'=>'Actifs'],['value'=>'0','label'=>'Archivés']]" placeholder="Tous les statuts" label="Statut de l’organisme" class="w-100" /></div>
            <div class="col-md-2"><button class="btn-acasi secondary" type="submit">Filtrer</button></div>
        </div>
    </form>
    <noscript>
        <style>#of-catalogue [data-of-filter]{display:none!important}</style>
        <form method="GET" action="{{ route('esbtp.organismes-financeurs.index') }}" class="ofi-card mb-3">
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
</div></div>
@endsection
@push('scripts')
<script src="{{ asset('js/organismes-financeurs.js') }}?v={{ filemtime(public_path('js/organismes-financeurs.js')) }}" defer></script>
@endpush
