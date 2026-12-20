@extends('layouts.app')
@section('title', 'Registre des diplômes')
@include('diplomes.presentation')
@include('diplomes.registre.styles-registre')
@section('content')
<main class="dip-wrap dip-register">
    <header class="dip-hero">
        <div class="dip-heading"><i class="fas fa-graduation-cap" aria-hidden="true"></i><div><h1>Registre des diplômes</h1><p>Vérifiez la décision avant émission.</p></div></div>
        <nav class="dip-actions" aria-label="Gestion des diplômes">
            <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.demandes.index') }}"><i class="fas fa-inbox"></i> Demandes</a>
            @can('diplomes.templates')
                <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.modeles.index') }}"><i class="fas fa-sliders-h"></i> Modèles</a>
            @endcan
            @include('diplomes.lot')
        </nav>
    </header>
    @include('diplomes.retour')
    <section class="reg-tools">
        <div class="dip-line" x-data="{ expanded: false }">
            <h2><i class="fas fa-gavel" aria-hidden="true"></i> {{ $session ? 'PV '.$session->reference : ($etudiant?->nom_complet ?? 'Décisions de jury') }}</h2>
            <button type="button" class="dip-btn secondary reg-toggle" aria-controls="reg-actions" x-cloak
                    :aria-expanded="expanded" @click="expanded = !expanded">
                Actions <i class="fas" :class="expanded ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
            </button>
            <div class="dip-actions" id="reg-actions" :class="{'reg-collapsed': !expanded}">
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
            <div class="reg-search">
                <label><i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" aria-label="Recherche dans le registre par matricule, diplôme ou PV" placeholder="Rechercher…" enterkeyhint="search" name="q" maxlength="100" value="{{ request('q') }}">
                </label>
                <button class="dip-btn" aria-label="Rechercher"><i class="fas fa-search" aria-hidden="true"></i><span>Rechercher</span></button>
                <button type="button" class="dip-btn secondary" data-reg-clear aria-label="Effacer"><i class="fas fa-times" aria-hidden="true"></i><span>Effacer</span></button>
                @if($session || $etudiant)
                    <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.index') }}">Tout afficher</a>
                @endif
            </div>
            <fieldset class="reg-states">
                <legend class="sr-only">État du dossier</legend>
                @foreach(['' => 'Tous', 'a_verifier' => 'À vérifier', 'correction' => 'En correction', 'pret' => 'Admissions validées', 'non_admis' => 'Sans admission'] as $code => $label)
                    <label>
                        <input type="radio" name="statut" value="{{ $code }}" @checked((string) request('statut') === $code)>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </fieldset>
        </form>
    </section>
    <div class="reg-columns" aria-hidden="true"><span>Étudiant</span><span>Diplôme et décision</span><span>État du dossier</span><span>Consultation</span></div>
    <div data-dip-results aria-live="polite">@include('diplomes.registre.liste')</div>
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
</main>
@endsection
