@extends('layouts.app')
@section('title', 'Demandes d’attestations')
@section('content')
<main class="dip-wrap">
    <a href="{{ route('esbtp.diplomes.index') }}">← Registre des diplômes</a>
    <h1>Demandes d’attestations</h1>
    @include('diplomes.retour')
    <form class="dip-actions dip-card" data-dip-filter>
        <label class="dip-field">Matricule<input name="q" value="{{ $q }}" maxlength="100"></label>
        <button class="dip-btn">Filtrer</button>
        <a href="{{ route('esbtp.diplomes.demandes.index') }}">Tout afficher</a>
    </form>
    <div data-dip-results>@include('diplomes.suivi')</div>
</main>
@endsection
