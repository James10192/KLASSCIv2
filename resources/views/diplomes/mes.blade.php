@extends('layouts.app')
@section('title', 'Mes attestations de diplôme')
@section('content')
<main class="dip-wrap">
    <h1>Mes attestations de diplôme</h1>
    <p>Retrouvez vos originaux ou transmettez une demande à la scolarité.</p>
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
                        <a class="dip-btn" href="{{ route('esbtp.diplomes.download', $original) }}">Télécharger · {{ $original->reference }}</a>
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
        <h2>Diplôme introuvable ?</h2>
        <p>Indiquez le diplôme et la promotion. La scolarité vérifiera vos archives avant toute délivrance.</p>
        <form class="dip-grid" action="{{ route('esbtp.diplomes.mes.store') }}" method="post">@csrf
            <label class="dip-field">Document souhaité
                <select name="type">@foreach(\App\Domain\Diplomes\AttestationDiplome::TYPES as $cle => $libelle)<option value="{{ $cle }}" @selected(old('type')===$cle)>{{ $libelle }}</option>@endforeach</select>
            </label>
            <label class="dip-field">Diplôme et promotion<input required name="objet" minlength="3" maxlength="255" value="{{ old('objet') }}" placeholder="Ex. Licence en gestion, 2022"></label>
            <div class="dip-actions"><button class="dip-btn">Transmettre à la scolarité</button></div>
        </form>
    </section>
    <section class="dip-card"><h2>Suivi de mes demandes</h2>
        <div data-dip-results>@include('diplomes.suivi')</div>
    </section>
</main>
@endsection
