@extends('layouts.app')

@section('title', 'Document non disponible')

@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/student-document-preparation.css') }}?v={{ @filemtime(public_path('css/student-document-preparation.css')) ?: '1' }}">
@endsection

@section('content')
<div class="kdoc main-content">
    <section class="kd-panel" style="max-width:560px">
        <header>
            <i class="fas fa-file-alt" aria-hidden="true"></i>
            <div><strong>Document non disponible</strong><small>Certificat ou attestation de fréquentation</small></div>
        </header>
        <div class="kd-status kd-status--blocked mt-3" role="alert">
            <i class="fas fa-info-circle" aria-hidden="true"></i>
            <div><strong>Une vérification est nécessaire</strong><p>{{ $motif }}</p></div>
        </div>
        <p class="mt-3">Aucun PDF n’a été émis. Consultez le dossier pour identifier les conditions à remplir ou choisir une autre inscription.</p>
        <div class="kd-actions"><a class="btn-acasi primary" href="{{ $preparationUrl }}"><i class="fas fa-arrow-right" aria-hidden="true"></i> Vérifier le dossier</a></div>
    </section>
</div>
@endsection
