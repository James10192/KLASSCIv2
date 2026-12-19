@extends('layouts.app')
@section('title', 'Sessions et procès-verbaux')
@section('content')
<main class="dip-wrap">
    <a href="{{ route('esbtp.diplomes.index') }}">← Registre des diplômes</a>
    <div class="dip-line">
        <h1>Sessions et procès-verbaux</h1>
        @can('diplomes.create')
            <a class="dip-btn" href="{{ route('esbtp.diplomes.sessions.create') }}"><i class="fas fa-plus"></i> Nouvelle session</a>
        @endcan
    </div>
    @include('diplomes.retour')
    <form class="dip-actions dip-card" action="{{ route('esbtp.diplomes.sessions.index') }}" data-dip-filter>
        <label class="dip-field">Référence du PV ou promotion
            <input type="search" name="q" maxlength="100" value="{{ request('q') }}">
        </label>
        <button class="dip-btn">Rechercher</button>
        <a href="{{ route('esbtp.diplomes.sessions.index') }}">Tout afficher</a>
    </form>
    <div data-dip-results>@include('diplomes.registre.sessions-liste')</div>
</main>
@endsection
