@extends('layouts.app')
@section('title', 'Modèles de diplômes et de jury')
@section('content')
<div class="dashboard-acasi" id="dm-root">
    @include('esbtp.diplomes.modeles.studio')
    <header class="dashboard-header">
        <div class="header-left">
            <h1><i class="fas fa-file-alt" aria-hidden="true"></i>Modèles de documents LMD</h1>
            <p class="header-subtitle dm-muted">La publication concerne les prochains documents. Les originaux déjà émis restent inchangés.</p>
        </div>
        @can('diplomes.view')
            <div class="header-actions">
                <a class="btn-acasi secondary" href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Registre des diplômes</a>
            </div>
        @endcan
    </header>
    <div id="dm-result" class="dm-result" role="status" aria-live="polite">{{ session('success') ?: $errors->first() }}</div>
    <div id="dm-workspace">@include('esbtp.diplomes.modeles.editeur')</div>
</div>
@include('esbtp.diplomes.modeles.script')
@endsection
