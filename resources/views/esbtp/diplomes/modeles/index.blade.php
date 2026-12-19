@extends('layouts.app')
@section('title', 'Modèles de diplômes et de jury')
@section('content')
<div class="dashboard-acasi" id="dm-root">
    <style>
        #dm-root { --dm-blue:#0453cb; color:#1e293b; padding:clamp(12px,2.5vw,32px); max-width:1600px; margin:auto; }
        #dm-root h1 {font-size:clamp(1.35rem,2vw,2rem); font-weight:750; margin:12px 0 8px;}
        #dm-root h2 {font-size:1.1rem;font-weight:700; margin:0 0 12px}
        #dm-root .dm-muted {color:#526479; font-size:.88rem; line-height:1.5}
        #dm-root .main-card {padding:20px;margin:0; border:1px solid #dce6ef; border-radius:16px; background:white;min-width:0;}
        #dm-root .dm-tabs, #dm-root .dm-actions {display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:16px 0}
        #dm-root .dm-tabs a {color:#334155;background:white;border:1px solid #dce6ef; border-radius:12px;padding:10px 16px; text-decoration:none; font-weight:600}
        #dm-root .dm-tabs a[aria-current] {color:white;background:var(--dm-blue);border-color:var(--dm-blue)}
        #dm-root .dm-grid {display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.05fr);gap:20px;align-items:start}
        #dm-root .dm-two {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
        #dm-root .dm-side {min-width:0; position:sticky;top:80px}
        #dm-root label {display:block;margin:10px 0 0;font-size:.89rem;font-weight:600}
        #dm-root input:not([type=hidden],[type=checkbox]), #dm-root select, #dm-root textarea {font:inherit;font-weight:400;color:#1e293b;width:100%;max-width:100%;border:1px solid #cbd5e1;border-radius:9px;padding:9px;margin-top:5px;background:#fff}
        #dm-root input[type=color] {height:42px; padding:4px}
        #dm-root input[type=checkbox] {accent-color:var(--dm-blue);vertical-align:middle}
        #dm-root details {border-top:1px solid #e2e8f0;padding:14px 0}
        #dm-root summary {font-weight:650;color:#16375f;cursor:pointer}
        #dm-root .dm-order,#dm-root .dm-version {display:flex;gap:10px;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid #edf2f7;flex-wrap:wrap}
        #dm-root form:has(select[name="config[style]"] option:checked:not([value="classique"])) #dm-order {display:none}
        #dm-root .dm-order button {border:1px solid #cbd5e1;border-radius:6px;background:white;min-width:34px;height:34px;color:var(--dm-blue)}
        #dm-root .dm-order button:disabled,#dm-root .btn-acasi:disabled {opacity:.48;cursor:not-allowed}
        #dm-root .btn-acasi {display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 14px;border-radius:10px;font-weight:600;border:1px solid #d8e3f1;white-space:normal}
        #dm-root .btn-acasi.primary {background:var(--dm-blue);color:white;border-color:var(--dm-blue)}
        #dm-root .btn-acasi.secondary {color:var(--dm-blue);background:#f5f9ff}
        #dm-root .dm-empty {display:grid;place-items:center;text-align:center;background:#f4f8fc;border-radius:12px;padding:40px 16px;min-height:220px}
        #dm-root iframe {width:100%;height:62vh;border:1px solid #d8e3f1;border-radius:10px}
        #dm-root .dm-result:not(:empty) {padding:12px 16px;margin:12px 0;border-radius:10px;background:#eef5ff;color:#133d74;white-space:pre-line}
        #dm-root .dm-result[data-error]:not(:empty) {background:#fff1f2;color:#991b1b}
        #dm-root .dm-flag {font-size:.8rem;background:#e9f7ef;color:#175e39;padding:4px 9px;border-radius:8px}
        #dm-root [hidden] {display:none!important}
        @media(max-width:1000px){#dm-root .dm-grid{grid-template-columns:minmax(0,1fr)}#dm-root .dm-side{position:static}}
        @media(max-width:520px){#dm-root .dm-two{grid-template-columns:1fr}#dm-root .main-card{padding:14px}#dm-root .dm-tabs a{flex:1 0 100%}}
        @media print { #dm-root .dm-grid{display:block}#dm-root .dm-side,#dm-root .dm-actions,#dm-root button{display:none} }
    </style>
    @can('diplomes.view')<a href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left"></i> Registre des diplômes</a>@endcan
    <h1>Modèles de documents</h1>
    <p class="dm-muted">Chaque publication s’applique aux nouveaux documents de cet établissement. Les originaux déjà émis restent inchangés.</p>
    <div id="dm-result" class="dm-result" role="status" aria-live="polite">{{ session('success') ?: $errors->first() }}</div>
    <div id="dm-workspace">@include('esbtp.diplomes.modeles.editeur')</div>
</div>
@include('esbtp.diplomes.modeles.script')
@endsection
