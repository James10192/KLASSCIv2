@extends('layouts.app')
@section('title', 'Décision du jury')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours">
    <header class="dashboard-header dip-form-head">
        <div class="header-left"><h1>{{ $dossier->exists ? 'Corriger la décision' : ($session ? 'Saisir une décision' : 'Reprendre un dossier historique') }}</h1></div>
        <div class="header-actions"><a class="btn-acasi secondary dip-btn" href="{{ $session ? route('esbtp.diplomes.sessions.show', $session) : route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> {{ $session ? 'Session '.$session->reference : 'Registre des diplômes' }}</a></div>
    </header>
    @include('diplomes.retour')
    @if($dossier->motif_retour)<p class="dip-alert">{{ $dossier->motif_retour }}</p>@endif
    <form class="dip-card" method="post" enctype="multipart/form-data" action="{{ $dossier->exists ? route('esbtp.diplomes.update', $dossier) : route('esbtp.diplomes.store') }}">
        @csrf
        @if($dossier->exists)
            @method('PUT')
            <input type="hidden" name="revision" value="{{ $dossier->revision }}">
        @endif
        @if($session)
            <input type="hidden" name="session_id" value="{{ $session->id }}">
            <p>PV {{ $session->reference }} du {{ $session->date_jury->format('d/m/Y') }} · {{ $session->promotion }} · {{ $session->annee->display_name }}</p>
        @else
            <p class="dip-note">Pour une décision individuelle absente du registre, complétez cette fiche. Pour un PV collectif, <a href="{{ route('esbtp.diplomes.sessions.index') }}">ouvrez une session</a>.</p>
        @endif
        <h2 class="dip-group"><i class="fas fa-gavel" aria-hidden="true"></i>Décision et procès-verbal</h2>
        <div class="dip-grid">
            <label class="dip-field">Matricule exact
                <input required maxlength="100" name="matricule" autocomplete="off" value="{{ old('matricule', $dossier->matricule) }}">
                @if($identite)<small>Identité initiale · {{ $identite->nom_complet }}</small>@endif
            </label>
            <div class="dip-field">Décision du jury
                <x-au-select name="decision" label="Décision du jury" :options="$dossier::DECISIONS" :value="old('decision', $dossier->decision ?? array_key_first($dossier::DECISIONS))" :placeholder-is-first-option="false" required />
            </div>
            @if(!$session)
                <label class="dip-field">Année ou promotion<input required name="annee" maxlength="40" value="{{ old('annee', $dossier->annee) }}" placeholder="2024-2025"></label>
                <label class="dip-field">Date du jury<input type="date" required name="date_jury" max="{{ today()->toDateString() }}" value="{{ old('date_jury', $dossier->date_jury?->toDateString()) }}"></label>
                <label class="dip-field">Référence du PV si connue<input name="reference_pv" maxlength="100" value="{{ old('reference_pv', $dossier->reference_pv) }}"></label>
            @endif
            <label class="dip-field">Page du PV{{ $session ? ' (requise pour validation)' : ' si connue' }}
                <input type="number" name="page_pv" min="1" max="99999" value="{{ old('page_pv', $dossier->page_pv) }}">
            </label>
        </div>
        <h2 class="dip-group"><i class="fas fa-graduation-cap" aria-hidden="true"></i>Diplôme et mention</h2>
        <div class="dip-grid">
            <label class="dip-field">Diplôme<input name="diplome" required maxlength="190" @readonly($session) value="{{ $session?->diplome ?? old('diplome', $dossier->diplome) }}"></label>
            <label class="dip-field">Spécialité éventuelle<input name="specialite" maxlength="190" @readonly(filled($session?->specialite)) value="{{ $session?->specialite ?: old('specialite', $dossier->specialite) }}"></label>
            <label class="dip-field">Mention éventuelle<input name="mention" maxlength="120" value="{{ old('mention', $dossier->mention) }}"></label>
        </div>
        @unless($session)
            <h2 class="dip-group"><i class="fas fa-paperclip" aria-hidden="true"></i>Justificatif</h2>
            <label class="dip-field">{{ $dossier->preuve ? 'Nouveau justificatif, si la pièce a changé' : 'Justificatif privé requis pour validation' }}
                <input type="file" name="preuve" accept=".pdf,.jpg,.jpeg,.png">
            </label>
            <p>PDF, JPG ou PNG de 12 Mo maximum. Sans preuve, la fiche restera à vérifier.</p>
        @endunless
        @if($dossier->exists)
            <label class="dip-field">Motif de la correction<textarea name="motif" required minlength="5" maxlength="600">{{ old('motif') }}</textarea></label>
            <p>La direction devra valider de nouveau cette décision.</p>
        @endif
        <button class="dip-btn">{{ $dossier->exists ? 'Soumettre la correction' : 'Enregistrer le dossier' }}</button>
    </form>
</main>
@endsection
