@extends('layouts.app')

@section('title', 'Préparation Attestation de Fréquentation - ' . $etudiant->nom . ' ' . $etudiant->prenoms)

@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<link rel="stylesheet" href="{{ asset('css/student-document-preparation.css') }}?v={{ @filemtime(public_path('css/student-document-preparation.css')) ?: '1' }}">
@endsection

@section('content')
@include('components.partials.modal-premium-select-template')
<div class="dashboard-acasi">
<div class="main-content kdoc" data-document-page data-fragment="{{ auth()->user()->can('students.view') ? '1' : '0' }}"><div data-preparation-message role="status" aria-live="polite"></div><button type="button" class="kd-retry" data-preparation-retry hidden>Réessayer le chargement</button><div data-preparation-content>

@include('esbtp.etudiants.partials.preparation-attestation')

</div></div>
</div><script src="{{ asset('js/student-document-preparation.js') }}?v={{ @filemtime(public_path('js/student-document-preparation.js')) ?: '1' }}" defer></script>

@endsection
