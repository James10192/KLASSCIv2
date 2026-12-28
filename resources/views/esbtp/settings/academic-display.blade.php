@extends('layouts.app')
@section('title', 'Systèmes académiques')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
<style>
.ac-display { max-width: 64rem; margin-inline: auto; overflow-wrap: anywhere; }
.ac-display .dashboard-header, .ac-display .ac-actions { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
.ac-display .dashboard-header { justify-content: space-between; }
.ac-display .ac-panel { border: 1px solid var(--border,#dbe3ee); background: var(--surface,#fff); border-radius: var(--radius-large,1rem); box-shadow: var(--shadow-card); }
.ac-display .ac-body, .ac-display .ac-actions { padding: clamp(1rem, 3vw, 1.75rem); }
.ac-display .ac-actions { border-top: 1px solid var(--border,#dbe3ee); }
.ac-display .ac-top { display: flex; align-items: center; gap: .85rem; margin-bottom: 1.25rem; }
.ac-display .ac-top i { background: linear-gradient(135deg,#0453cb,#3b7ddb); padding: .85rem; border-radius: .75rem; color: #fff; }
.ac-display h2 { font-size: 1.2rem; margin: 0; }
.ac-display .ac-choice { cursor: pointer; display: flex; align-items: center; gap: 1rem; padding: 1rem; margin: 0; border-block-start: 1px solid var(--border,#dbe3ee); }
.ac-display .ac-choice:has(:checked) { background: color-mix(in srgb, var(--primary,#0453cb) 8%, transparent); box-shadow: inset .2rem 0 var(--primary,#0453cb); }
.ac-display input[type=radio] { accent-color: var(--primary,#0453cb); width: 1.25rem; height: 1.25rem; flex-shrink: 0; margin: 0; }
.ac-display .ac-choice strong, .ac-display .ac-choice small { display: block; }
.ac-display small, .ac-display dd { font-size: .93rem; line-height: 1.5; }
.ac-display .btn-acasi, .ac-display .ac-issue a { min-height: 44px; white-space: normal; display: inline-flex; align-items: center; justify-content: center; }
.ac-display .ac-issue a { margin-inline-start: .4rem; text-decoration: underline; }
.ac-display dd { margin-block-end: 1rem; }
.ac-display :focus-visible { outline: 3px solid var(--primary,#0453cb); outline-offset: 3px; }
@media(max-width: 540px) { .ac-display .ac-actions form, .ac-display .ac-actions button { width: 100%; } }
</style>
@endpush

@section('content')
<div class="dashboard-acasi">
    <div class="main-content">
        <main class="ac-display">
            <div class="dashboard-header">
                <div class="header-left">
                    <h1 class="dashboard-title">Systèmes académiques</h1>
                    <p class="header-subtitle">Affichage de l’établissement · <strong>{{ $labels[$state['mode']] }}</strong></p>
                </div>
                <a class="btn-acasi secondary" href="{{ route('esbtp.settings.index') }}"><i class="fas fa-arrow-left me-2" aria-hidden="true"></i>Paramètres</a>
            </div>
            @if(session('academic-display.success'))
                <p class="alert alert-success" role="status">{{ session('academic-display.success') }}</p>
            @endif
            <p id="ac-feedback" role="alert" tabindex="-1" hidden></p>
            <section id="ac-panel" class="ac-panel" aria-labelledby="ac-heading">
                @include('esbtp.settings.academic-display-panel')
            </section>
        </main>
    </div>
</div>
<script>
(() => {
    const panel = document.getElementById('ac-panel');
    const feedback = document.getElementById('ac-feedback');
    if (!window.fetch || !window.FormData) return;
    panel.addEventListener('submit', async event => {
        event.preventDefault();
        if (panel.getAttribute('aria-busy') === 'true') return;
        const form = event.target;
        const body = new FormData(form);
        panel.setAttribute('aria-busy', 'true');
        feedback.hidden = true;
        panel.querySelectorAll('button').forEach(button => button.disabled = true);
        try {
            const response = await fetch(form.action, {
                method: 'POST', body, headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            });
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            panel.innerHTML = result.html;
            panel.querySelector('#ac-heading').focus();
        } catch {
            feedback.hidden = false;
            feedback.className = 'alert alert-danger';
            feedback.textContent = 'Impossible de vérifier le résultat. Consultez l’affichage en vigueur avant de réessayer.';
            feedback.focus();
        } finally {
            panel.removeAttribute('aria-busy');
            panel.querySelectorAll('button').forEach(button => button.disabled = false);
        }
    });
})();
</script>
@endsection
