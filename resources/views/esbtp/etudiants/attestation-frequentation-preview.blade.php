@extends('layouts.app')

@section('title', 'Préparation Attestation de Fréquentation - ' . $etudiant->nom . ' ' . $etudiant->prenoms)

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

    .doc-divider {
        height:3px;
        background:linear-gradient(90deg, var(--doc-accent) 0%, color-mix(in srgb, var(--doc-accent) 20%, transparent) 100%);
        border-radius:2px; margin:20px 0;
    }

    .doc-title-wrap { text-align:center; margin:0 0 28px; }
    .doc-title {
        display:inline-block; font-size:1.3rem; font-weight:800;
        text-transform:uppercase; letter-spacing:.12em; color:var(--doc-accent);
        border-bottom:3px solid var(--doc-accent); padding-bottom:6px;
    }

    /* Alerte workflow */
    .doc-alert {
        background:#fffbeb; border-left:4px solid #f59e0b;
        border-radius:8px; padding:12px 16px; margin-bottom:20px;
        font-size:.84rem; color:#92400e;
    }
    .doc-alert strong { color:#78350f; }

    /* Corps */
    .doc-body { font-size:.92rem; line-height:1.85; color:var(--doc-body); text-align:justify; }
    .doc-body p { margin-bottom:14px; }
    .doc-hl {
        font-weight:700; color:var(--doc-accent);
        border-bottom:1px solid color-mix(in srgb, var(--doc-accent) 40%, transparent);
    }

    /* Bloc infos étudiant (fond accent) */
    .doc-student-block {
        background: color-mix(in srgb, var(--doc-accent) 8%, white);
        border-left:4px solid var(--doc-accent);
        border-radius:8px; padding:16px 20px; margin:16px 0;
    }
    .doc-student-row {
        display:flex; align-items:baseline; gap:8px;
        margin-bottom:8px; font-size:.88rem;
    }
    .doc-student-row:last-child { margin-bottom:0; }
    .doc-student-lbl {
        font-weight:700; color:var(--doc-accent); min-width:200px; flex-shrink:0;
    }
    .doc-student-val { color:var(--doc-body); }

    /* Bloc statut */
    .doc-status-block {
        background:#f8fafc; border:1px solid var(--doc-border);
        border-radius:8px; padding:12px 20px; margin:16px 0;
        text-align:center; font-size:.86rem; font-style:italic;
        color:var(--doc-muted);
    }
    .doc-status-block strong { color:var(--doc-body); }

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
    .doc-sig-note  { text-align:center; font-size:.73rem; font-style:italic; color:var(--doc-muted); margin:16px 0; }

    .doc-note {
        margin-top:16px; text-align:center; font-size:.73rem;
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

@include('esbtp.etudiants.partials.preparation-attestation')

</div>
</div>
@endsection
