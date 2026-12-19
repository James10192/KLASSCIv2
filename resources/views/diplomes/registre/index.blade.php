@extends('layouts.app')
@section('title', 'Registre des diplômes')
@section('content')
<main class="dip-wrap">
    <div class="dip-line">
        <h1>Registre des diplômes</h1>
        <nav class="dip-actions" aria-label="Gestion des diplômes">
            <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.demandes.index') }}"><i class="fas fa-inbox"></i> Demandes</a>
            @can('diplomes.templates')
                <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.modeles.index') }}"><i class="fas fa-sliders-h"></i> Modèles</a>
            @endcan
            @include('diplomes.lot')
        </nav>
    </div>
    @include('diplomes.retour')
    @if(\App\Domain\Diplomes\SimulationCev::disponible() && auth()->user()->can('system.manage') && auth()->user()->can('diplomes.create'))
        <details class="dip-card">
            <summary>Recette des attestations LMD</summary>
            <p>Chaque exercice crée une seule fiche fictive inactive sans compte et un justificatif de test. Toute émission consomme un numéro du registre de présentation.</p>
            <div class="dip-actions">
                @foreach(\App\Domain\Diplomes\SimulationCev::RECETTE as $type => $matricule)
                    <form method="post" action="{{ route('esbtp.diplomes.recette', $type) }}">
                        @csrf
                        <button class="dip-btn secondary">{{ $type === 'authenticite' ? 'Authenticité' : 'Licence' }} · {{ $matricule }}</button>
                    </form>
                @endforeach
            </div>
        </details>
    @endif
    <section class="dip-card">
        <div class="dip-line">
            <h2>{{ $session ? 'PV '.$session->reference : ($etudiant?->nom_complet ?? 'Décisions de jury') }}</h2>
            <div class="dip-actions">
                <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.sessions.index') }}"><i class="fas fa-folder-open"></i> Sessions et PV</a>
                @can('diplomes.create')
                    @unless($session)
                        <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.sessions.create') }}"><i class="fas fa-plus"></i> Nouvelle session</a>
                    @endunless
                    <a class="dip-btn" href="{{ route('esbtp.diplomes.create', request()->only(['session_id','etudiant_id'])) }}">
                        <i class="fas fa-pen"></i> {{ $session ? 'Saisir une décision' : 'Reprendre un ancien dossier' }}
                    </a>
                @endcan
            </div>
        </div>
        <form class="dip-actions" action="{{ route('esbtp.diplomes.index') }}" data-dip-filter>
            @if($session)<input type="hidden" name="session_id" value="{{ $session->id }}">@endif
            @if($etudiant)<input type="hidden" name="etudiant_id" value="{{ $etudiant->id }}">@endif
            <label class="dip-field">Rechercher
                <input type="search" placeholder="Matricule, diplôme ou PV" name="q" maxlength="100" value="{{ request('q') }}">
            </label>
            <label class="dip-field">File de traitement
                <select name="statut">
                    @foreach(['' => 'Tous les dossiers', 'pret' => 'Admissions validées', 'a_verifier' => 'À vérifier', 'correction' => 'En correction', 'non_admis' => 'Sans admission'] as $code => $libelle)
                        <option value="{{ $code }}" @selected(request('statut') === $code)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </label>
            <button class="dip-btn"><i class="fas fa-filter"></i> Filtrer</button>
            <a href="{{ route('esbtp.diplomes.index') }}">Tout afficher</a>
        </form>
    </section>
    <div data-dip-results>@include('diplomes.registre.liste')</div>
</main>
@endsection
