@extends('layouts.app')
@section('title', 'Session de jury')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours">
    <a href="{{ route('esbtp.diplomes.sessions.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Sessions et PV</a>
    <div class="dip-line">
        <h1>{{ $session->promotion }} · {{ $session->reference }}</h1>
        <span class="dip-badge" data-pv-statut>{{ $session->preuve ? 'PV signé déposé' : 'Signature attendue' }}</span>
    </div>
    @include('diplomes.retour')
    <section class="dip-card">
        <h2><i class="fas fa-graduation-cap" aria-hidden="true"></i>{{ $session->diplome }}{{ $session->specialite ? ' · '.$session->specialite : '' }}</h2>
        <p>{{ $session->type_jury }} du {{ $session->date_jury->format('d/m/Y') }} · {{ $session->annee->display_name }} · {{ $session->classe?->name ?: 'Saisie par matricule' }}</p>
        <div class="dip-actions">
            <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.index', ['session_id' => $session->id]) }}">Décisions ({{ $session->dossiers_count }})</a>
            @can('diplomes.create')
                <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.sessions.imprimer', $session) }}" target="_blank" rel="noopener"><i class="fas fa-print"></i> Imprimer le projet de PV</a>
                <a class="dip-btn" href="{{ route('esbtp.diplomes.create', ['session_id' => $session->id]) }}">Saisir par matricule</a>
            @endcan
            @if($session->preuve || auth()->user()->can('diplomes.create'))
                @canany(['diplomes.create','diplomes.approve'])
                    <a class="dip-btn secondary" data-registre-preuve @if(!$session->preuve) hidden @endif aria-controls="registre-apercu" aria-expanded="false" target="_blank" rel="noopener" href="{{ route('esbtp.diplomes.sessions.preuve', $session) }}">Consulter le PV signé</a>
                @endcanany
            @endif
        </div>
        @if(!$session->preuve)
            @can('diplomes.create')
                <hr>
                <p role="status" id="depot-etat"></p>
                <form id="depot-pv" method="post"  action="{{ route('esbtp.diplomes.sessions.scan', $session) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="dip-actions">
                        <label class="dip-field">Scan définitif du PV signé
                            <input required type="file" name="preuve" accept=".pdf,.jpg,.jpeg,.png">
                        </label>
                        <button class="dip-btn">Déposer le PV signé</button>
                    </div>
                    <small>PDF, JPG ou PNG privé, 12 Mo maximum. Ce dépôt unique sera commun à toutes les décisions de cette session.</small>
                </form>
                @include('diplomes.registre.depot')
            @endcan
        @endif
    </section>
    @include('diplomes.registre.apercu')
    <h2><i class="fas fa-user-graduate" aria-hidden="true"></i>Candidats et résultats</h2>
    <p>Les moyennes des bulletins sont indicatives. Seule la décision du jury signée fait foi. Corrigez tout écart avant de soumettre à la direction.</p>
    <div data-dip-results aria-live="polite">@include('diplomes.registre.candidats')</div>
</main>
@endsection
