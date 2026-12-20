@extends('layouts.app')
@section('title', 'Demandes d’attestations')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours dip-register">
    <a href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Registre des diplômes</a>
    <header class="dip-hero"><div class="dip-heading"><i class="fas fa-inbox" aria-hidden="true"></i><div><h1>Demandes d’attestations</h1><p>Recherche par matricule.</p></div></div></header>
    @include('diplomes.retour')
    <form class="dip-actions dip-card" data-dip-filter>
        <label class="dip-field">Matricule<input name="q" value="{{ $q }}" maxlength="100"></label>
        <button class="dip-btn"><i class="fas fa-filter" aria-hidden="true"></i>Filtrer</button>
        <a href="{{ route('esbtp.diplomes.demandes.index') }}"><i class="fas fa-undo" aria-hidden="true"></i>Tout afficher</a>
    </form>
    <div data-dip-results aria-live="polite">@include('diplomes.suivi')</div>
</main>
@endsection
