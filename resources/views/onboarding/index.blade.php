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
@include('onboarding.guide')
<section class="ob-sheet">
@if($step === 'mode')
    <h1>Quelles formations votre école propose-t-elle ?</h1>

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
    <form method="post" action="{{ route('onboarding.finish') }}">
        @csrf
        @include('onboarding.bilan')
    </form>
@endif
</section>
<p class="ob-foot">Les étapes validées sont enregistrées. Vous pourrez reprendre à votre prochaine connexion.</p>
@endsection
