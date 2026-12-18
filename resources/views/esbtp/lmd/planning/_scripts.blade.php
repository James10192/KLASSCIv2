{{-- Alpine factory for lpPlanning + UE expand/collapse delegation.
     Tour and help modal scripts live in _tour_help_scripts.blade.php. --}}
@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.data('lpPlanning', () => ({
        loading: false,
        error: '',
        partialSequence: 0,
        partialController: null,
        filters: {
            annee_id: @json($filters['annee_id']),
            parcours_id: @json($filters['parcours_id']),
            niveau_id: @json($filters['niveau_id']),
            semestre: @json($filters['semestre']),
        },
        partialUrl: @json(route('esbtp.lmd.planning.partial')),
        pageUrl: @json(route('esbtp.lmd.planning.index')),

        init() {
            this.onVolumeChanged = () => {
                if (this.loading || !document.querySelector('[data-lpv-ecue-id]')) return;
                window._lpvPromise = window.lpvRow()._bulkFetch();
            };
            window.addEventListener('lpv:changed', this.onVolumeChanged);
        },
        destroy() {
            window.removeEventListener('lpv:changed', this.onVolumeChanged);
        },

        async reload(value, key) {
            window.dispatchEvent(new CustomEvent('lpt:context-changed'));
            // Server-side cascade : just fetch with the new filter, the
            // backend computes the available semestres for the new niveau
            // and re-renders the semestre dropdown HTML accordingly.
            this.filters[key] = value || null;
            const loaded = await this.fetchPartial();
            if (loaded) this.syncUrl();
        },

        async retryFilters() {
            const loaded = await this.fetchPartial();
            if (loaded) this.syncUrl();
        },

        async fetchPartial() {
            const sequence = ++this.partialSequence;
            if (this.partialController) this.partialController.abort();
            this.partialController = typeof AbortController === 'function' ? new AbortController() : null;
            this.loading = true;
            this.error = '';
            try {
                const params = new URLSearchParams();
                Object.entries(this.filters).forEach(([k, v]) => {
                    if (v !== null && v !== '') params.append(k, v);
                });
                const resp = await fetch(this.partialUrl + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: this.partialController ? this.partialController.signal : undefined,
                });
                if (!resp.ok) throw new Error('HTTP ' + resp.status);
                const json = await resp.json();
                if (sequence !== this.partialSequence) return false;
                // Le montage Alpine de chaque ligne lit immédiatement ce contexte.
                this.filters = json.filters;
                const root = document.querySelector('[data-lpe-context]');
                root.dataset.lpeContext = JSON.stringify({
                    filiere_id: json.filiere_id ?? null,
                    niveau_id: this.filters.niveau_id,
                    semestre: this.filters.semestre,
                    annee_universitaire_id: this.filters.annee_id,
                });
                window._lpvGeneration++;
                window._lpvStore = null;
                window._lpvPromise = null;
                document.getElementById('lpYearLabel').textContent = json.annee_name
                    ? 'Année ' + json.annee_name : 'Choisissez une année universitaire';
                document.getElementById('lpExamens').innerHTML = json.examens || '';
                document.getElementById('lpKpis').innerHTML = json.kpis || '';
                const lpContent = document.getElementById('lpContent');
                lpContent.innerHTML = json.listing || '';
                if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                    window.Alpine.initTree(lpContent);
                }
                // Replace the semestre filter HTML and re-init Alpine on it
                // so the new au-select component options take effect.
                const semestreWrap = document.getElementById('lpFilterSemestre');
                if (semestreWrap && json.filters_semestre) {
                    // Keep the label, only replace the select component (which
                    // sits after it). Easiest : full innerHTML swap restores
                    // the label too because the partial doesn't include it.
                    const label = semestreWrap.querySelector('.lp-filter-label');
                    semestreWrap.innerHTML = (label ? label.outerHTML : '<label class="lp-filter-label">Semestre</label>') + json.filters_semestre;
                    if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                        window.Alpine.initTree(semestreWrap);
                    }
                }

                return true;
            } catch (e) {
                if (sequence !== this.partialSequence || e.name === 'AbortError') return false;
                console.error('Planning fetch failed:', e);
                this.error = 'Le chargement du planning a échoué. Aucun changement n’a été appliqué ; réessayez.';
                return false;
            } finally {
                if (sequence === this.partialSequence) this.loading = false;
            }
        },

        syncUrl() {
            const params = new URLSearchParams();
            Object.entries(this.filters).forEach(([k, v]) => {
                if (v !== null && v !== '') params.append(k, v);
            });
            const newUrl = this.pageUrl + (params.toString() ? '?' + params : '');
            history.replaceState({}, '', newUrl);
        },
    }));
});

// ---- lpvRow — Volume budget widget (réalisé vs planifié par ECUE) ----
// One bulk fetch per listing render, cached in window._lpvStore so each
// lpvRow component doesn't fire its own request (anti N+1).
window._lpvSequence = 0;
window._lpvGeneration = 0;
window._lpvStore   = null;  // {ecueId: {cm, td, tp}} | null
window._lpvPromise = null;  // shared in-flight Promise | null

window.lpvRow = function () {
    return {
        loaded: false,
        bars: [],
        _handler: null,
        generation: window._lpvGeneration,

        init() {
            const ecueId = parseInt(this.$el.dataset.lpvEcueId, 10);
            if (!ecueId) { this.loaded = true; return; }

            // Already fetched for this render cycle?
            if (window._lpvStore) this._apply(ecueId, window._lpvStore);

            // Listen for when the shared fetch completes.
            this._handler = (e) => {
                if (this.generation === window._lpvGeneration) this._apply(ecueId, e.detail || {});
            };
            window.addEventListener('lpv:ready', this._handler);

            // First instance triggers the bulk fetch; others just wait.
            if (!window._lpvPromise) {
                window._lpvPromise = this._bulkFetch();
            }
        },

        _apply(ecueId, store) {
            const d = store[ecueId];
            if (!d) { this.loaded = true; return; }
            this.bars = [
                d.cm && d.cm.planifie + d.cm.realise > 0 ? { type: 'CM', ...d.cm } : null,
                d.td && d.td.planifie + d.td.realise > 0 ? { type: 'TD', ...d.td } : null,
                d.tp && d.tp.planifie + d.tp.realise > 0 ? { type: 'TP', ...d.tp } : null,
            ].filter(Boolean);
            this.loaded = true;
        },

        _finish(store = {}) {
            if (this.generation !== window._lpvGeneration || this.sequence !== window._lpvSequence) return;
            window._lpvStore = store || {};
            window.dispatchEvent(new CustomEvent('lpv:ready', { detail: window._lpvStore }));
        },

        async _bulkFetch() {
            this.sequence = ++window._lpvSequence;
            try {
                const root = document.querySelector('[data-lpe-context]');
                const ctx  = root ? JSON.parse(root.dataset.lpeContext || '{}') : {};
                if (!ctx.annee_universitaire_id) { this._finish({}); return; }
                if (!ctx.filiere_id || !ctx.niveau_id || !ctx.semestre) {
                    this._finish({});
                    return;
                }

                const params = new URLSearchParams({
                    filiere_id: ctx.filiere_id,
                    niveau_id:  ctx.niveau_id,
                    semestre:   ctx.semestre,
                    annee_id:   ctx.annee_universitaire_id || '',
                });
                const resp = await fetch(@json(route('esbtp.lmd.planning.volumes')) + '?' + params, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!resp.ok) {
                    this._finish({});
                    return;
                }
                const json = await resp.json();
                this._finish(json.budgets || {});
            } catch (e) {
                console.error('lpvRow bulk fetch failed:', e);
                this._finish({});
            }
        },

        destroy() {
            if (this._handler) window.removeEventListener('lpv:ready', this._handler);
        },
    };
};

// UE row expand/collapse — event delegation survives AJAX innerHTML replace.
document.addEventListener('click', function (e) {
    const row = e.target.closest('.js-ue-row');
    if (!row || e.target.closest('button, a, input, select, textarea, [role="button"]')) return;
    const container = row.closest('#lpContent');
    if (!container) return;
    const idx = row.dataset.idx;
    const caret = row.querySelector('.js-ue-caret');
    const ecues = container.querySelectorAll('.js-ecue-row[data-parent-idx="' + idx + '"]');
    const isOpen = caret.classList.toggle('lp-ue-caret-open');
    ecues.forEach(function (tr) { tr.style.display = isOpen ? '' : 'none'; });
});
</script>
@endpush
