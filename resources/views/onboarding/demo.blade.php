@extends('onboarding.layout')
@section('title', 'Démonstration avec Nanan')
@section('content')
@php
    $steps = ['mode'=>'Formations','academique'=>'Année et classes','inscription'=>'Inscription','personnel'=>'Équipe','bilan'=>'Bilan'];
    $i = array_search($step,array_keys($steps)) + 1;
    $url = fn ($s) => route('demo.index',['step'=>$s]);
@endphp
<div class="ob-meta">Démonstration · Nanan · {{ $i }}/5 · {{ $steps[$step] }}</div>
<progress value="{{ $i }}" max="5" aria-label="Progression"></progress>
<section class="ob-sheet">
    <p role="status">Simulation dans cette session. Utilisez des données fictives. Aucun dossier réel, aucun envoi.</p>
    @if($step === 'academique')
        @include('onboarding.academique')
        <div class="ob-actions">
            <a href="{{ $url('mode') }}">Précédent</a>
            @if($branches)<a href="{{ $url('inscription') }}">Continuer avec {{ $data['classe'] }}</a>@endif
        </div>
    @else
        <form method="post" action="{{ route('demo.action', $step === 'bilan' ? 'finish' : $step) }}">
            @csrf
            @if($step === 'mode')
                <h1>Quelles formations votre école propose-t-elle ?</h1>
                <p>Je suis Nanan. Je vous accompagne jusqu’à l’ouverture de votre première classe.</p>
                @foreach(['bts'=>'BTS','lmd'=>'LMD','mixte'=>'BTS et LMD'] as $key=>$label)
                    <label class="ob-choice"><input type="radio" name="mode" value="{{ $key }}" required @checked($mode===$key)> {{ $label }}</label>
                @endforeach
                @if($mode)<p class="mt-3">Changer de système recommence la simulation.</p>@endif
                <div class="ob-actions"><button class="ob-primary">Continuer</button></div>
            @elseif($step === 'inscription')
                <h1>Souhaitez-vous inscrire un étudiant ?</h1>
                <p>{{ $year->display_name }} · {{ $data['classe'] }}</p>
                <h2 class="h5">Awa Exemple · Étudiante fictive</h2>
                <p>Dans une vraie inscription, vous vérifierez les places, les doublons et les frais.</p>
                <div class="ob-actions">
                    <a href="{{ $url('academique') }}">Précédent</a>
                    <button class="ob-secondary">Inscrire plus tard</button>
                    <button class="ob-primary" name="student" value="1">Simuler l’inscription</button>
                </div>
            @elseif($step === 'personnel')
                <h1>Qui souhaitez-vous inviter ?</h1>
                <p>Je vous propose une fiche fictive pour Camille Exemple. Choisissez sa fonction pour simuler l’invitation.</p>
                @foreach(['Secrétaire','Enseignant','Comptable'] as $role)
                    <label class="ob-choice"><input type="radio" name="staff" value="{{ $role }}" required @checked(($data['staff'] ?? '')===$role)> {{ $role }}</label>
                @endforeach
                <div class="ob-actions">
                    <a href="{{ $url('inscription') }}">Précédent</a>
                    <button class="ob-secondary" name="skip" value="1" formnovalidate>Plus tard</button>
                    <button class="ob-primary">Simuler l’invitation</button>
                </div>
            @else
                <h1>Votre première classe est prête</h1>
                <p>{{ $year->display_name }}</p>
                @foreach($mode === 'mixte' ? ['bts','lmd'] : [$mode] as $branch)
                    <p><strong>{{ strtoupper($branch) }}</strong> · {{ $branches[$branch] ?? 'À compléter' }}</p>
                @endforeach
                <p>Inscription · {{ !empty($data['student']) ? 'Awa Exemple — '.$data['student'] : 'Reportée' }}</p>
                <p>Équipe · {{ !empty($data['staff']) ? 'Camille Exemple — '.$data['staff'] : 'Reportée' }}</p>
                <a href="{{ $url('academique') }}">Revoir les formations</a>
                <div class="ob-actions">
                    <a href="{{ $url('personnel') }}">Précédent</a>
                    <button class="ob-primary">Terminer et retrouver mon tableau de bord</button>
                </div>
            @endif
        </form>
    @endif
</section>
@endsection
