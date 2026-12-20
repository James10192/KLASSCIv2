@extends('layouts.app')
@section('title', 'Sessions et procès-verbaux')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours dip-register">
    <a href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Registre des diplômes</a>
    <header class="dip-hero">
        <div class="dip-heading"><i class="fas fa-folder-open" aria-hidden="true"></i><div><h1>Sessions et procès-verbaux</h1><p>Suivi des PV signés par promotion.</p></div></div>
        @can('diplomes.create')
            <a class="dip-btn" href="{{ route('esbtp.diplomes.sessions.create') }}"><i class="fas fa-plus"></i> Nouvelle session</a>
        @endcan
    </header>
    @include('diplomes.retour')
    <form class="dip-actions dip-card" action="{{ route('esbtp.diplomes.sessions.index') }}" data-dip-filter>
        <label class="dip-field">Référence du PV ou promotion
            <input type="search" name="q" maxlength="100" value="{{ request('q') }}">
        </label>
        <button class="dip-btn"><i class="fas fa-search" aria-hidden="true"></i>Rechercher</button>
        <a href="{{ route('esbtp.diplomes.sessions.index') }}"><i class="fas fa-undo" aria-hidden="true"></i>Tout afficher</a>
    </form>
    <div data-dip-results aria-live="polite">@include('diplomes.registre.sessions-liste')</div>
</main>
@endsection
