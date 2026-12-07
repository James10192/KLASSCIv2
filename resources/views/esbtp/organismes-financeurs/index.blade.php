@extends('layouts.app')
@section('title', 'Organismes financeurs - KLASSCI')
@push('styles')
<style>
.ofi-hero{display:flex;align-items:center;gap:1rem;padding:1.75rem 2rem;margin-bottom:1.25rem;border-radius:18px;color:#fff;background:linear-gradient(135deg,#0a3d8f 0%,#0453cb 40%,#3b7ddb 100%)}
.ofi-hero-icon{flex-shrink:0;display:flex;align-items:center;justify-content:center;width:52px;height:52px;border-radius:14px;font-size:1.35rem;background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.15)}
.ofi-hero h1{margin:0;font-size:1.45rem;font-weight:700;color:#fff}
.ofi-hero p{margin:.2rem 0 0;font-size:.88rem;color:rgba(255,255,255,.8)}
#of-catalogue .ofi-card{padding:1.1rem 1.25rem;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 1px 3px rgba(15,23,42,.05)}
#of-catalogue [aria-busy=true]{opacity:.6;transition:opacity .2s}
.ofi-hero>div{flex:1 1 260px}
.ofi-carte-tete{display:flex;justify-content:space-between;gap:.75rem}
.ofi-carte-tete h2{margin:0;font-size:1.05rem;font-weight:700;color:#1e293b}
.ofi-carte-tete p{margin:.15rem 0 .5rem;font-size:.82rem;color:#64748b}
.ofi-statut{align-self:flex-start;padding:.2rem .6rem;border-radius:999px;font-size:.72rem;font-weight:700;color:#64748b;background:#f1f5f9}
.ofi-statut--actif{color:#047857;background:rgba(16,185,129,.12)}
.ofi-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.9rem}
.ofi-btn{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:0 1rem;border:1px solid #cbd8ec;border-radius:10px;background:#fff;color:#0453cb;font-size:.85rem;font-weight:600;text-decoration:none;cursor:pointer}
.ofi-btn:hover{border-color:#0453cb;color:#033a8e}
.ofi-btn:disabled{opacity:.6;cursor:wait}
.ofi-btn--plein{border-color:#0453cb;background:#0453cb;color:#fff}
.ofi-btn--plein:hover{background:#033a8e;color:#fff}
.ofi-btn:focus-visible,.ofi-fermer:focus-visible{outline:2px solid #5e91de;outline-offset:2px}
.ofi-dialog{position:fixed;inset:0;margin:auto;box-sizing:border-box;width:min(600px,calc(100vw - 24px));max-width:calc(100vw - 24px);max-height:calc(100dvh - 24px);padding:0;overflow-y:auto;border:0;border-radius:16px;background:#fff;color:#1e293b;box-shadow:0 24px 60px rgba(8,25,51,.28)}
.ofi-dialog--court{width:min(460px,calc(100vw - 24px))}
.ofi-dialog::backdrop{background:rgba(8,25,51,.55)}
.ofi-dialog header,.ofi-dialog footer{position:sticky;z-index:1;display:flex;align-items:center;gap:.6rem;padding:.85rem 1.25rem;background:#fff}
.ofi-dialog header{top:0;justify-content:space-between;border-bottom:1px solid #e2e8f0}
.ofi-dialog footer{bottom:0;justify-content:flex-end;border-top:1px solid #e2e8f0}
.ofi-dialog header h2{margin:0;font-size:1.05rem;font-weight:700;overflow-wrap:anywhere}
.ofi-fermer{flex-shrink:0;width:44px;height:44px;border:0;border-radius:10px;background:transparent;color:#64748b}
.ofi-corps{padding:1.1rem 1.25rem}
.ofi-grille{display:grid;grid-template-columns:1fr 1fr;gap:.9rem}
.ofi-large{grid-column:1/-1}
.ofi-grille label{display:block;margin-bottom:.3rem;font-size:.82rem;font-weight:600}
.ofi-grille input,.ofi-grille textarea{width:100%;min-height:44px;padding:.55rem .75rem;border:1px solid #dce3ef;border-radius:10px;background:#fff;color:#1e293b;font-size:.9rem}
.ofi-grille input:focus,.ofi-grille textarea:focus{outline:0;border-color:#0453cb;box-shadow:0 0 0 3px rgba(4,83,203,.14)}
.ofi-grille input:disabled{background:#f8fafc;color:#64748b}
.ofi-grille small{color:#64748b;font-size:.74rem}
.ofi-plus{margin-top:1rem}
.ofi-plus summary{display:flex;align-items:center;min-height:44px;font-size:.85rem;font-weight:600;color:#0453cb;cursor:pointer}
.ofi-plus summary::before{content:'+';width:1.2rem}
.ofi-plus[open] summary::before{content:'−'}
.ofi-erreur{margin:0 0 .9rem;padding:.65rem .8rem;border-radius:10px;background:#fef2f2;color:#b91c1c;font-size:.85rem}
.ofi-fiche{display:grid;grid-template-columns:auto 1fr;gap:.55rem 1rem;margin:0;font-size:.88rem}
.ofi-fiche dt{font-weight:600;color:#64748b}
.ofi-fiche dd{margin:0;overflow-wrap:anywhere;white-space:pre-line}
.ofi-message{position:fixed;z-index:99999;top:84px;left:50%;transform:translateX(-50%);max-width:calc(100vw - 32px);padding:.7rem 1.1rem;border-radius:12px;background:#0f172a;color:#fff;font-size:.88rem;box-shadow:0 10px 30px rgba(15,23,42,.25)}
.ofi-message:empty{display:none}
.ofi-message--erreur{background:#b91c1c}
@@media(max-width:576px){.ofi-hero{flex-wrap:wrap;padding:1.25rem}.ofi-hero .ofi-btn{width:100%}.ofi-dialog{inset:auto 0 0;margin:0;width:100%;max-width:none;max-height:92dvh;border-radius:20px 20px 0 0;overscroll-behavior:contain}.ofi-dialog footer{padding-bottom:calc(.85rem + env(safe-area-inset-bottom))}.ofi-dialog footer .ofi-btn{flex:1}.ofi-grille{grid-template-columns:1fr}.ofi-grille input,.ofi-grille textarea{font-size:16px}.ofi-actions .ofi-btn{flex:1}}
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
        @can('organismes_financeurs.create')<button type="button" class="ofi-btn" data-of-ouvrir="creer"><i class="fas fa-plus me-2" aria-hidden="true"></i>Ajouter un organisme</button>@endcan
    </div>
    @if(session('success'))<p class="alert alert-success">{{ session('success') }}</p>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <div data-of-status role="status" aria-live="polite" class="ofi-message"></div>
    <form method="GET" action="{{ route('esbtp.organismes-financeurs.index') }}" data-of-filter class="ofi-card mb-3">
        <div class="row align-items-end g-3">
            <div class="col-md-4"><label class="form-label" for="of-q">Rechercher</label><input id="of-q" class="form-control" name="q" value="{{ request('q') }}" maxlength="180" placeholder="Nom, code ou catégorie"></div>
            <div class="col-md-3"><label class="form-label" for="of-categorie">Catégorie</label><input id="of-categorie" class="form-control" name="categorie" value="{{ request('categorie') }}" maxlength="120" placeholder="Toutes les catégories"></div>
            <div class="col-md-3"><span class="form-label d-block">Statut</span><x-au-select name="actif" :value="request('actif', '')" :options="[['value'=>'1','label'=>'Actifs'],['value'=>'0','label'=>'Archivés']]" placeholder="Tous les statuts" label="Statut de l’organisme" class="w-100" /></div>
            <div class="col-md-2"><button class="ofi-btn" type="submit">Filtrer</button></div>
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
    @include('esbtp.organismes-financeurs._fenetres')
</div></div>
@endsection
@push('scripts')
<script src="{{ asset('js/organismes-financeurs.js') }}?v={{ filemtime(public_path('js/organismes-financeurs.js')) }}" defer></script>
@endpush
