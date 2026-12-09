@extends('layouts.app')

@section('title', 'Préparation Certificat - ' . $etudiant->nom . ' ' . $etudiant->prenoms)

@section('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
@include('pdf.partials.theme')
@php
    $pdfSettings  = \App\Helpers\SettingsHelper::getPdfSettings();
    $headerBg     = $pdfSettings['header_bg_color']   ?? '#0453cb';
    $accentColor  = $pdfSettings['primary_color']     ?? $headerBg;
    $accentText   = $pdfSettings['header_text_color'] ?? '#ffffff';
    $bodyText     = $pdfSettings['text_color']        ?? '#1f2937';
@endphp
<style>
    :root {
        --doc-header-bg: {{ $headerBg }};
        --doc-accent: {{ $accentColor }};
        --doc-atext:  {{ $accentText }};
        --doc-body:   {{ $bodyText }};
        --doc-muted:  #6b7280;
        --doc-border: #e5e7eb;
        --doc-radius: 12px;
        --doc-shadow: 0 1px 3px rgba(0,0,0,.07), 0 6px 24px rgba(0,0,0,.07);
    }
    .doc-toolbar {
        display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap;
        gap:12px; padding:14px 22px; background:#fff;
        border:1px solid var(--doc-border); border-radius:var(--doc-radius);
        margin-bottom:28px; box-shadow:0 1px 4px rgba(0,0,0,.06);
    }
    .doc-toolbar-title { font-size:1rem; font-weight:700; color:var(--doc-body); display:flex; align-items:center; gap:8px; }
    .doc-toolbar-title i { color:var(--doc-accent); }
    .doc-toolbar-sub { font-size:.78rem; color:var(--doc-muted); margin-top:1px; }
    .doc-toolbar-btns { display:flex; gap:8px; flex-wrap:wrap; }
    .doc-history {
        max-width:820px; margin:0 auto 20px; padding:16px 18px;
        background:#fff; border:1px solid var(--doc-border); border-radius:var(--doc-radius);
        box-shadow:0 1px 4px rgba(0,0,0,.05);
    }
    .doc-history-head { display:flex; gap:10px; align-items:flex-start; margin-bottom:12px; }
    .doc-history-head i { color:var(--doc-accent); margin-top:3px; }
    .doc-history-title { font-weight:800; color:var(--doc-body); }
    .doc-history-help { font-size:.78rem; color:var(--doc-muted); margin-top:2px; }
    .doc-history-row {
        display:grid; grid-template-columns:minmax(0,1fr) 150px auto; gap:10px;
        align-items:center; padding:10px 0; border-top:1px solid var(--doc-border);
    }
    .doc-history-label { min-width:0; font-size:.84rem; color:var(--doc-body); }
    .doc-history-label strong { display:block; }
    .doc-history-input { width:100%; border:1px solid #d1d5db; border-radius:8px; padding:8px 10px; }
    @media (max-width:640px) {
        .doc-history-row { grid-template-columns:1fr; }
    }

    .doc-page-wrap { max-width:820px; margin:0 auto; }
    .doc-paper {
        background:#fff; border:1px solid var(--doc-border);
        border-radius:var(--doc-radius); box-shadow:var(--doc-shadow);
        overflow:hidden; position:relative;
    }
    .doc-watermark {
        position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
        opacity:.10; width:60%; z-index:0; pointer-events:none; text-align:center;
    }
    .doc-watermark img { max-width:100%; }
    .doc-inner { position:relative; z-index:1; padding:36px 42px 32px; }

    /* Header établissement */
    .doc-header {
        background:var(--doc-header-bg); color:var(--doc-atext);
        border-radius:10px; padding:20px 24px;
        display:flex; align-items:center; gap:18px;
        position:relative; overflow:hidden;
    }
    .doc-header::after {
        content:''; position:absolute; bottom:-28px; right:-28px;
        width:110px; height:110px; border-radius:50%;
        background:rgba(255,255,255,.08); pointer-events:none;
    }
    .doc-header-logo img { max-height:60px; max-width:100px; }
    .doc-header-info { flex:1; }
    .doc-school-name {
        font-size:1.1rem; font-weight:800; text-transform:uppercase;
        color:var(--doc-atext); letter-spacing:.02em; margin-bottom:4px;
    }
    .doc-school-meta { font-size:.78rem; opacity:.82; line-height:1.55; color:var(--doc-atext); }

    /* Diviseur */
    .doc-divider {
        height:3px;
        background:linear-gradient(90deg, var(--doc-accent) 0%, color-mix(in srgb, var(--doc-accent) 20%, transparent) 100%);
        border-radius:2px; margin:20px 0;
    }

    /* Titre document */
    .doc-title-wrap { text-align:center; margin:0 0 28px; }
    .doc-title {
        display:inline-block; font-size:1.3rem; font-weight:800;
        text-transform:uppercase; letter-spacing:.12em; color:var(--doc-accent);
        border-bottom:3px solid var(--doc-accent); padding-bottom:6px;
    }

    /* Corps */
    .doc-body { font-size:.92rem; line-height:1.85; color:var(--doc-body); text-align:justify; }
    .doc-body p { margin-bottom:14px; }
    .doc-hl {
        font-weight:700; color:var(--doc-accent);
        border-bottom:1px solid color-mix(in srgb, var(--doc-accent) 40%, transparent);
    }

    /* Table */
    .doc-table { width:100%; border-collapse:collapse; font-size:.84rem; margin:18px 0 6px; }
    .doc-table thead th {
        background:var(--doc-header-bg); color:var(--doc-atext);
        padding:9px 12px; font-weight:700; font-size:.73rem;
        letter-spacing:.07em; text-transform:uppercase; border:none; text-align:center;
    }
    .doc-table thead th:first-child { border-radius:8px 0 0 0; }
    .doc-table thead th:last-child  { border-radius:0 8px 0 0; }
    .doc-table tbody tr { border-bottom:1px solid var(--doc-border); }
    .doc-table tbody tr:last-child { border-bottom:none; }
    .doc-table tbody td { padding:9px 12px; text-align:center; color:var(--doc-body); }

    /* Footer */
    .doc-footer {
        display:flex; justify-content:space-between; align-items:flex-end;
        margin-top:80px; gap:20px;
    }
    .doc-date { font-style:italic; font-size:.85rem; color:var(--doc-muted); }
    .doc-signature {
        text-align:right; border-top:2px solid var(--doc-accent);
        padding-top:24px; min-width:200px;
    }
    .doc-sig-title { font-weight:700; color:var(--doc-accent); font-size:.88rem; margin-bottom:8px; }
    .doc-sig-name  { font-style:italic; color:var(--doc-muted); font-size:.84rem; margin-top:48px; }

    .doc-note {
        margin-top:28px; text-align:center; font-size:.73rem;
        font-style:italic; color:var(--doc-muted);
        border-top:1px solid var(--doc-border); padding-top:12px;
    }

    @media print {
        .doc-toolbar, .no-print { display:none !important; }
        .doc-paper { box-shadow:none; border:none; }
        .doc-page-wrap { max-width:100%; }
        .doc-inner { padding:20px; }
    }
</style>
@endsection

@section('content')
<div class="dashboard-acasi">
<div class="main-content">

<div class="doc-toolbar no-print">
    <div>
        <div class="doc-toolbar-title"><i class="fas fa-eye"></i>Préparation du certificat de scolarité</div>
        <div class="doc-toolbar-sub">{{ $etudiant->nom }} {{ $etudiant->prenoms }} — {{ $etudiant->matricule }}</div>
    </div>
    <div class="doc-toolbar-btns">
        @can('students.view')
        <a href="{{ route('esbtp.etudiants.show', $etudiant->id) }}" class="btn-acasi secondary">
            <i class="fas fa-arrow-left me-1"></i>Retour
        </a>
        @endcan
        @if(\App\Services\DocumentPrintGuard::peutPreparer(auth()->user(), 'attestation'))
        <a href="{{ route('esbtp.etudiants.attestation-frequentation.preview', $etudiant->id) }}" class="btn-acasi info">
            <i class="fas fa-file-contract me-1"></i>Attestation
        </a>
        @endif
        @php $printDecision = app(\App\Services\DocumentPrintGuard::class)->decide(auth()->user(), 'certificat', (int) $etudiant->id); $printAllowed = $printDecision->allowed; @endphp
        @include('esbtp.documents._request-approval', [
            'documentType' => 'certificat',
            'etudiantId' => $etudiant->id,
            'printDecision' => $printDecision,
        ])
        @if($printAllowed)
        <a href="{{ route('esbtp.etudiants.certificat.preview-pdf', $etudiant->id) }}" class="btn-acasi info" target="_blank" title="Aperçu PDF dans un nouvel onglet">
            <i class="fas fa-eye me-1"></i>Aperçu PDF
        </a>
        <a href="{{ route('esbtp.etudiants.certificat', $etudiant->id) }}" class="btn-acasi success">
            <i class="fas fa-file-pdf me-1"></i>Générer PDF
        </a>
        <a href="{{ route('esbtp.etudiants.certificat.preview-pdf', $etudiant->id) }}" target="_blank" rel="noopener" class="btn-acasi info">
            <i class="fas fa-print me-1"></i>Imprimer
        </a>
        @endif
    </div>
</div>

@php
    $moyennesHistoriques = $inscriptions->filter(
        fn ($inscription) => (bool) ($inscription->moyenne_historique_saisissable ?? false)
    );
@endphp
@if(auth()->user()->can('bulletins.edit') && auth()->user()->can('students.view'))
@if($moyennesHistoriques->isNotEmpty())
<div class="doc-history no-print">
    <div class="doc-history-head">
        <i class="fas fa-clock-rotate-left"></i>
        <div>
            <div class="doc-history-title">Completer une ancienne moyenne annuelle</div>
            <div class="doc-history-help">Uniquement pour une annee BTS terminee dont la moyenne annuelle ne peut pas etre reconstruite depuis les semestres. Cette saisie ne modifie aucune note et devient secondaire des que S1/S2 permettent un calcul officiel.</div>
        </div>
    </div>
    @foreach($moyennesHistoriques as $inscription)
    <form method="POST"
          action="{{ route('esbtp.etudiants.certificat.moyenne-historique', ['etudiant' => $etudiant->id, 'inscription' => $inscription->id]) }}"
          class="doc-history-row">
        @csrf
        @method('PATCH')
        <div class="doc-history-label">
            <strong>{{ $inscription->anneeUniversitaire?->display_name ?? 'Annee historique' }}</strong>
            <span>{{ $inscription->classe?->name ?? $inscription->niveauEtude?->name ?? 'BTS' }}</span>
        </div>
        <input class="doc-history-input" type="number" name="moyenne" min="0" max="20" step="0.01"
               value="{{ $inscription->moyenne_historique_existante !== null ? number_format((float) $inscription->moyenne_historique_existante, 2, '.', '') : '' }}"
               placeholder="Moyenne /20" required aria-label="Moyenne annuelle sur 20">
        <button class="btn-acasi primary" type="submit"><i class="fas fa-save me-1"></i>Enregistrer</button>
    </form>
    @endforeach
</div>
@endif
@endif

<section class="main-card p-3 p-md-4">
    <h2 class="h5">Inscriptions du dossier</h2>
    <p class="text-muted">Cette page permet de préparer le document et son approbation. Seul le PDF autorisé constitue le document imprimable.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Année</th><th>Classe</th><th>Moyenne annuelle /20</th></tr></thead>
            <tbody>
                @foreach($inscriptions as $ligne)
                    <tr><td>{{ $ligne->anneeUniversitaire?->display_name ?? $ligne->anneeUniversitaire?->name ?? '—' }} @if($ligne->is_sous_reserve)<small>(Sous réserve)</small>@endif</td><td>{{ $ligne->classe?->name ?? '—' }}</td><td>{{ $ligne->moyenne_generale_calculee !== null ? number_format($ligne->moyenne_generale_calculee, 2, ',', ' ') : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

</div>
</div>
@endsection
