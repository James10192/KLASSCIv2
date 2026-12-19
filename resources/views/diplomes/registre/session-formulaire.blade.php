@extends('layouts.app')
@section('title', 'Nouvelle session de jury')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap">
    <a href="{{ route('esbtp.diplomes.sessions.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Sessions et PV</a>
    <h1>Nouvelle session de jury</h1>
    @include('diplomes.retour')
    <form class="dip-card" method="post" action="{{ route('esbtp.diplomes.sessions.store') }}" enctype="multipart/form-data">
        @csrf
        <p>Créez une session par PV. Avec une classe, la liste des candidats et leurs moyennes seront proposées pour examen par le jury.</p>
        <h2 class="dip-group">Procès-verbal du jury</h2>
        <div class="dip-grid">
            <label class="dip-field">Référence du PV<input required name="reference" maxlength="100" value="{{ old('reference') }}"></label>
            <label class="dip-field">Date du jury<input required type="date" name="date_jury" value="{{ old('date_jury') }}"></label>
            <label class="dip-field">Type de jury ou de conseil<input required name="type_jury" maxlength="100" value="{{ old('type_jury') }}"></label>
        </div>
        <h2 class="dip-group">Promotion et formation</h2>
        <div class="dip-grid">
            <label class="dip-field">Promotion<input required name="promotion" maxlength="190" value="{{ old('promotion') }}"></label>
            <div class="dip-field">Année universitaire
                <x-au-select name="annee_universitaire_id" label="Année universitaire" :options="$annees->pluck('display_name','id')" :value="old('annee_universitaire_id', $anneeId)" :placeholder-is-first-option="false" required />
            </div>
            <div class="dip-field">Classe facultative
                <x-au-select name="classe_id" :value="old('classe_id', $classeId)" :options="$classes" :searchable="true" label="Classe" placeholder="Sans classe, par matricule"/>
            </div>
            <label class="dip-field">Diplôme<input required name="diplome" maxlength="190" value="{{ old('diplome') }}"></label>
            <label class="dip-field">Spécialité éventuelle<input name="specialite" maxlength="190" value="{{ old('specialite') }}"></label>
        </div>
        <label class="dip-field">Scan du PV signé, si disponible
            <input type="file" name="preuve" accept=".pdf,.jpg,.jpeg,.png">
        </label>
        <p>Fichier privé, PDF, JPG ou PNG de 12 Mo maximum. Vous pourrez aussi le déposer après la signature. Un scan déposé ne peut pas être remplacé.</p>
        <button class="dip-btn">Créer la session</button>
    </form>
</main>
@endsection
