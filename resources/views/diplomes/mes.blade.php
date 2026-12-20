@extends('layouts.app')
@section('title', 'Mes attestations de diplôme')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours">
    <header class="dip-hero"><div class="dip-heading"><i class="fas fa-graduation-cap" aria-hidden="true"></i><div><h1>Mes attestations de diplôme</h1><p>Originaux et demandes à la scolarité.</p></div></div></header>
    @include('diplomes.retour')
    @foreach($dossiers as $dossier)
        <section class="dip-card">
            <h2>{{ $dossier->diplome }} · {{ $dossier->annee }}</h2>
            <p>{{ $dossier->specialite }}</p>
            @foreach(\App\Domain\Diplomes\AttestationDiplome::TYPES as $type => $libelle)
                @php($original = $dossier->attestations->first(fn($doc) => $doc->type === $type && $doc->statut === 'valide'))
                <div class="dip-line">
                    <strong>{{ $libelle }}</strong>
                    @if($original)
                        <a class="dip-btn" href="{{ route('esbtp.diplomes.download', $original) }}"><i class="fas fa-download" aria-hidden="true"></i>Télécharger · {{ $original->reference }}</a>
                    @else
                        <form method="post" action="{{ route('esbtp.diplomes.mes.store') }}">@csrf
                            <input type="hidden" name="type" value="{{ $type }}">
                            <input type="hidden" name="dossier_id" value="{{ $dossier->id }}">
                            <button class="dip-btn secondary" aria-label="Demander {{ $libelle }} pour {{ $dossier->diplome }}">Demander</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </section>
    @endforeach
    <section class="dip-card">
        <h2><i class="fas fa-search" aria-hidden="true"></i>Diplôme introuvable ?</h2>
        <p>Indiquez le diplôme et la promotion. La scolarité vérifiera vos archives avant toute délivrance.</p>
        <form class="dip-grid dip-ask" action="{{ route('esbtp.diplomes.mes.store') }}" method="post">@csrf
            <div class="dip-field">Document souhaité
                <x-au-select name="type" label="Document souhaité" :options="\App\Domain\Diplomes\AttestationDiplome::TYPES" :value="old('type', array_key_first(\App\Domain\Diplomes\AttestationDiplome::TYPES))" :placeholder-is-first-option="false" />
            </div>
            <label class="dip-field">Diplôme et promotion<input required name="objet" minlength="3" maxlength="255" value="{{ old('objet') }}" placeholder="Ex. Licence en gestion, 2022"></label>
            <div class="dip-actions"><button class="dip-btn">Transmettre à la scolarité</button></div>
        </form>
    </section>
    <section class="dip-card"><h2><i class="fas fa-inbox" aria-hidden="true"></i>Suivi de mes demandes</h2>
        <div data-dip-results aria-live="polite">@include('diplomes.suivi')</div>
    </section>
</main>
@endsection
