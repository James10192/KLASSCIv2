@extends('layouts.app')

@section('title', 'Dossiers d\'inscription en cours - KLASSCI')

@push('styles')
<style>
.miw{max-width:1180px;margin:0 auto;padding:24px}
.miw-head h1{font-size:1.5rem;font-weight:700;color:#0f172a;margin:0}
.miw-head p{margin:4px 0 0;color:#64748b;font-size:.9rem}
.miw-search{display:flex;gap:8px;margin-top:16px}
.miw-search input{flex:1;border:1px solid #dce3ed;border-radius:10px;padding:10px 12px;min-height:44px}
.miw-search button{border:0;border-radius:10px;padding:0 16px;background:#0453cb;color:#fff;font-weight:600;min-height:44px}
.miw-list{margin-top:16px;background:#fff;border:1px solid #e2e8f0;border-radius:14px}
.miw-row{display:grid;grid-template-columns:1.5fr 1.2fr 1fr auto;gap:16px;align-items:center;padding:14px 18px;border-bottom:1px solid #f1f5f9}
.miw-row:last-child{border-bottom:0}
.miw-name{font-weight:600;color:#0f172a}
.miw-muted{font-size:.82rem;color:#64748b;margin-top:2px}
.miw-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;border-radius:10px;background:#0453cb;color:#fff;text-decoration:none;font-weight:600;min-height:44px}
.miw-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-top:16px}.miw-tab{padding:8px 12px;border-radius:999px;border:1px solid #dce3ed;color:#475569;text-decoration:none;font-size:.85rem;font-weight:600;min-height:40px;display:inline-flex;align-items:center}.miw-tab.actif{background:#0453cb;border-color:#0453cb;color:#fff}.miw-step{font-size:.82rem;color:#0453cb;font-weight:600}.miw-empty{text-align:center;padding:40px;color:#64748b}.miw-more{margin:12px auto;border:0;cursor:pointer}.miw-more[hidden],#miw-pagination[hidden]{display:none!important}.miw-more:disabled{opacity:.6;cursor:wait}
@media(max-width:800px){.miw{padding:14px}.miw-row{grid-template-columns:1fr;gap:6px}}
</style>
@endpush

@section('content')
@inject('presentateur', 'App\\Services\\Admissions\\ManagedWorkflowPresenter')
<div class="miw" id="miw-queue">
    <div class="miw-head">
        <h1>Dossiers d'inscription en cours</h1>
        <p>Candidatures acceptées en ligne. L'identité vient de la candidature : rien à ressaisir.</p>
    </div>

    <nav class="miw-tabs" aria-label="Étape">
        @foreach($etapes as $cle => $libelle)
            <a class="miw-tab {{ $etape === $cle ? 'actif' : '' }}" href="{{ route('esbtp.admissions.workflow.index', ['etape' => $cle, 'q' => $recherche ?: null]) }}" @if($etape === $cle) aria-current="page" @endif>{{ $libelle }}</a>
        @endforeach
    </nav>

    @if(session('success'))<div class="alert alert-success mt-3">{{ session('success') }}</div>@endif
    @if(session('info'))<div class="alert alert-info mt-3">{{ session('info') }}</div>@endif
    @if(session('warning'))<div class="alert alert-warning mt-3">{{ session('warning') }}</div>@endif

    <form class="miw-search" method="GET" role="search">
        <input type="hidden" name="etape" value="{{ $etape }}">
        <label class="visually-hidden" for="miw-q">Rechercher un candidat</label>
        <input id="miw-q" name="q" maxlength="150" value="{{ $recherche }}" placeholder="Nom, téléphone ou référence">
        <button type="submit"><i class="fas fa-search" aria-hidden="true"></i> Rechercher</button>
    </form>

    <p id="miw-count" class="miw-muted mt-3" aria-live="polite">{{ $candidatures->total() }} dossier(s)</p>
    <section class="miw-list" id="miw-results" aria-label="Dossiers en attente" aria-busy="false">
        @include('esbtp.admissions.workflow.partials.queue-rows')
    </section>

    <div id="miw-pagination" class="mt-3">{{ $candidatures->links() }}</div>
    <p id="miw-status" class="miw-muted mt-3" role="status" aria-live="polite"></p>
    <button type="button" id="miw-more" class="miw-btn miw-more" hidden data-next="{{ $candidatures->nextPageUrl() }}">Charger plus</button>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const root = document.getElementById('miw-queue');
    if (!root || !window.fetch || !window.AbortController) return;
    const list = root.querySelector('#miw-results');
    const form = root.querySelector('.miw-search');
    const more = root.querySelector('#miw-more');
    const status = root.querySelector('#miw-status');
    const count = root.querySelector('#miw-count');
    const tabs = root.querySelector('.miw-tabs');
    const fallback = root.querySelector('#miw-pagination');
    const field = form.elements.q;
    const etape = form.elements.etape;
    let next = more.dataset.next || null;
    let controller = null;
    let revision = 0;
    let busy = false;
    let auto = true;
    let observer;
    let activeUrl = new URL(window.location.href);
    let committedQuery = field.value;
    let retry = null;

    function displayMore() {
        more.hidden = !next;
        more.disabled = busy;
        if (observer) {
            observer.disconnect();
            if (auto && next && !busy) observer.observe(more);
        }
    }

    function syncFilters(data) {
        etape.value = data.etape;
        field.value = data.q;
        committedQuery = data.q;
        tabs.querySelectorAll('a').forEach(link => {
            const url = new URL(link.href);
            url.searchParams.set('q', data.q);
            link.href = url.href;
            const active = url.searchParams.get('etape') === data.etape;
            link.classList.toggle('actif', active);
            if (active) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    async function load(url, append = false, push = true) {
        if (append && (busy || !next || field.value !== committedQuery)) return;
        if (controller) controller.abort();
        const current = ++revision;
        controller = new AbortController();
        busy = true;
        retry = null;
        if (!append) auto = true;
        list.setAttribute('aria-busy', 'true');
        status.textContent = append ? 'Chargement des dossiers suivants…' : 'Recherche en cours…';
        displayMore();
        try {
            const response = await fetch(url, {
                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                signal: controller.signal,
                credentials: 'same-origin'
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (current !== revision) return;
            const fragment = document.createElement('template');
            fragment.innerHTML = data.html;
            if (append) {
                const ids = new Set(Array.from(list.querySelectorAll('[data-dossier-id]'), row => row.dataset.dossierId));
                fragment.content.querySelectorAll('[data-dossier-id]').forEach(row => {
                    if (!ids.has(row.dataset.dossierId)) list.append(row);
                });
            } else {
                list.replaceChildren(fragment.content);
                activeUrl = new URL(url);
                syncFilters(data);
                if (push) history.pushState(null, '', activeUrl);
            }
            next = data.next_page_url || null;
            count.textContent = list.querySelectorAll('[data-dossier-id]').length + ' dossier(s) affiché(s) sur ' + data.total;
            status.textContent = next ? '' : 'Tous les dossiers disponibles sont affichés.';
        } catch (error) {
            if (current !== revision || error.name === 'AbortError') return;
            auto = false;
            retry = {url, append, push};
            status.textContent = 'Chargement impossible. Réessayez avec le bouton ou relancez la recherche.';
            if (!append) {
                // Les anciens résultats restent visibles ; ne pas mélanger leurs pages
                // avec une recherche qui n'a pas encore abouti.
                next = null;
                more.hidden = false;
            }
        } finally {
            if (current === revision) {
                busy = false;
                list.setAttribute('aria-busy', 'false');
                displayMore();
                if (retry) {
                    more.hidden = false;
                    more.textContent = 'Réessayer';
                } else more.textContent = 'Charger plus';
            }
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        const url = new URL(form.action || activeUrl.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        load(url.href);
    });
    tabs.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
        event.preventDefault();
        const url = new URL(link.href);
        url.searchParams.set('q', field.value);
        url.searchParams.delete('page');
        load(url.href);
    });
    more.addEventListener('click', () => {
        if (busy) return;
        if (retry) {
            const attempt = retry;
            retry = null;
            load(attempt.url, attempt.append, attempt.push);
        } else if (next) load(next, true, false);
    });
    window.addEventListener('popstate', () => load(window.location.href, false, false));
    if ('IntersectionObserver' in window) {
        observer = new IntersectionObserver(entries => {
            if (entries.some(entry => entry.isIntersecting) && auto && next && !busy) load(next, true, false);
        }, {rootMargin: '160px'});
    }
    fallback.hidden = true;
    displayMore();
})();
</script>
@endpush
