@extends('onboarding.layout')
@section('content')
@php
    $labels = ['mode'=>'Formations','academique'=>'Année et classes','inscription'=>'Inscription','personnel'=>'Équipe','bilan'=>'Bilan'];
    $position = array_search($step, array_keys($labels)) + 1;
    $options = ['bts'=>['BTS','Filière et niveau d’études'], 'lmd'=>['LMD','Domaine, mention, niveau et parcours si nécessaire'], 'mixte'=>['BTS et LMD','Commencez par la formation de votre choix']];
    $url = fn ($s) => route('onboarding.index', ['step'=>$s]);
@endphp
@section('title', $labels[$step].' · Nanan')
<div class="ob-meta">Nanan · Étape {{ $position }} sur 5 · {{ $labels[$step] }}</div>
<progress value="{{ $position }}" max="5" aria-label="Progression de la mise en route"></progress>
<section class="ob-sheet">
@if($step === 'mode')
    <h1>Quelles formations votre école propose-t-elle ?</h1>
    <p>Je suis Nanan. Je vous accompagne jusqu’à l’ouverture de votre première classe.</p>
    <form action="{{ route('onboarding.mode') }}" method="post">
        @csrf
        <fieldset>
            <legend class="visually-hidden">Système académique</legend>
            @foreach($options as $value => [$title,$hint])
                <label class="ob-choice">
                    <input type="radio" name="mode" value="{{ $value }}" required @checked(old('mode',$mode)===$value)>
                    <span><strong>{{ $title }}</strong><br>{{ $hint }}</span>
                </label>
            @endforeach
        </fieldset>
        <div class="ob-actions"><button class="ob-primary">Continuer</button></div>
    </form>
@elseif($step === 'academique')
    @include('onboarding.academique', ['mode'=>$mode])
    <div class="ob-actions">
        <a href="{{ $url('mode') }}">Précédent</a>
        <a href="{{ $url('personnel') }}">Ajouter un collègue</a>
        @if($classe)
            <a class="ob-primary" href="{{ $url('inscription') }}">Continuer avec {{ $classe->name }}</a>
        @else
            <a href="{{ $url('academique') }}">Actualiser après une création avec Nanan</a>
        @endif
    </div>
@elseif($step === 'inscription')
    <h1>Souhaitez-vous inscrire un étudiant ?</h1>
    <p>{{ $year->display_name }} · {{ $classe->name }}</p>
    <p>Vous pouvez aussi attendre d’avoir les informations de l’étudiant et les barèmes de frais.</p>
    <div class="ob-actions">
        <a href="{{ $url('academique') }}">Précédent</a>
        <a href="{{ $url('personnel') }}">Inscrire plus tard</a>
        <a class="ob-primary" href="{{ route('esbtp.inscriptions.create') }}">Nouvelle inscription</a>
    </div>
@elseif($step === 'personnel')
    @include('onboarding.personnel')
    <div class="ob-actions">
        <a href="{{ $url($classe ? 'inscription' : 'academique') }}">Précédent</a>
        <a class="ob-primary" href="{{ $url($classe ? 'bilan' : 'academique') }}">{{ $classe ? 'Voir le bilan' : 'Reprendre la configuration' }}</a>
    </div>
@else
    <h1>Votre première classe est prête</h1>
    <p>{{ $options[$mode][0] }} · {{ $year->display_name }}</p>
    @foreach($branches as $branch => $ready)
        <p><strong>{{ strtoupper($branch) }}</strong> · {{ $ready?->name ?? 'À compléter après la mise en route' }}</p>
    @endforeach
    <p>{{ $state->enrolled_at ? 'Première inscription enregistrée.' : 'Vous pourrez inscrire vos étudiants depuis le tableau de bord.' }}</p>
    @if(isset($staffCount))
        <p>Équipe · {{ $staffCount ? $staffCount.' compte(s) créé(s)' : 'Ajout des collègues reporté' }}</p>
    @endif
    <a href="{{ $url('academique') }}">Revoir les formations</a>
    <form class="ob-actions" method="post" action="{{ route('onboarding.finish') }}">
        @csrf
        <a href="{{ $url('personnel') }}">Précédent</a>
        <button class="ob-primary">Accéder à mon tableau de bord</button>
    </form>
@endif
</section>
<p class="ob-foot">Les étapes validées sont enregistrées. Vous pourrez reprendre à votre prochaine connexion.</p>
@endsection
