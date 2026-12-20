@extends('layouts.app')
@section('title','Émission par lot')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours">
    <header class="dashboard-header dip-form-head">
        <div class="header-left"><h1>Émettre en lot</h1></div>
        <div class="header-actions"><a class="btn-acasi secondary dip-btn" href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Registre des diplômes</a></div>
    </header>
    <p>Vérifiez les dossiers inclus et exclus. Sélectionnez jusqu’à 12 originaux par envoi. Chaque dossier est contrôlé séparément.</p>
    @include('diplomes.retour')
    <form data-dip-filter class="dip-actions dip-card">
        @foreach(['session_id','etudiant_id','statut'] as $cle)
            @if(request()->filled($cle))<input type="hidden" name="{{ $cle }}" value="{{ request($cle) }}">@endif
        @endforeach
        <div class="dip-field">Type de document
                <x-au-select name="type" label="Type de document" :options="\App\Domain\Diplomes\AttestationDiplome::TYPES" :value="$type" :placeholder-is-first-option="false" />
            </div>
        <label class="dip-field">Matricule, diplôme ou PV<input name="q" maxlength="100" value="{{ request('q') }}"></label>
        <button class="dip-btn"><i class="fas fa-filter" aria-hidden="true"></i>Filtrer</button>
        <a href="{{ route('esbtp.diplomes.lot') }}">Effacer les filtres</a>
    </form>
    <div role="status" class="dip-card" data-dip-recap @if(!session('resultats')) hidden @endif>
        @foreach(session('resultats',[]) as $id=>$message)<p>Dossier n° {{ $id }} — {{ $message }}</p>@endforeach
    </div>
    <form data-dip-lot method="post" action="{{ route('esbtp.diplomes.lot.emettre') }}">@csrf
        <div data-dip-results aria-live="polite">@include('diplomes.lignes-lot')</div>
        <button class="dip-btn" type="submit">Émettre les attestations sélectionnées</button>
    </form>
</main>
@endsection
