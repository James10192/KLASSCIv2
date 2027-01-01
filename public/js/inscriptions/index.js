/**
 * KLASSCI — Inscriptions Index
 * Gère : filtres AJAX, KPIs filtrables, sort colonnes, per_page, pagination,
 *        row cliquable (JS delegation), bulk actions, modals globaux,
 *        modals actions rapides (valider paiement / changer classe / créer paiement),
 *        refresh single row avec highlight animations, popstate.
 *
 * Dépendances globales :
 *   - window.KLASSCI_INSCRIPTIONS_ROUTES (injectée en inline script dans la vue)
 *   - window.KLASSCI_CSRF_TOKEN
 *   - window.iiConfirm (public/js/inscriptions/common.js, charge avant ce fichier)
 *   - bootstrap (via bundle Bootstrap 5)
 *   - debugLog/debugWarn/debugError (public/js/debug-helper.js)
 */
(function () {
    'use strict';

    const ROUTES = window.KLASSCI_INSCRIPTIONS_ROUTES || {};
    const CSRF_TOKEN = window.KLASSCI_CSRF_TOKEN || '';
    const HIGHLIGHT_DURATION = 3200;
    const HIGHLIGHT_STATUS_PASS_RATIO = 0.8;

    const resolveRoute = (template, id) => template.replace(':id', String(id));

    // ====================================================================
    // Helpers
    // ====================================================================

    function showToast(message, type = 'success') {
        if (!message) return;
        if (window.toastr && typeof window.toastr[type] === 'function') {
            window.toastr[type](message);
            return;
        }

        // Toast inline premium monochrome KLASSCI (fallback si toastr absent)
        const iconMap = {
            success: 'fa-check-circle',
            info: 'fa-info-circle',
            warning: 'fa-exclamation-triangle',
            error: 'fa-exclamation-circle',
        };
        const colorMap = {
            success: { bg: '#ecfdf5', border: '#a7f3d0', color: '#065f46' },
            info: { bg: '#eff6ff', border: '#bfdbfe', color: '#0453cb' },
            warning: { bg: '#fffbeb', border: '#fde68a', color: '#92400e' },
            error: { bg: '#fef2f2', border: '#fecaca', color: '#991b1b' },
        };
        const c = colorMap[type] || colorMap.info;
        const icon = iconMap[type] || iconMap.info;

        const toast = document.createElement('div');
        toast.setAttribute('role', 'alert');
        toast.style.cssText = `
            position: fixed; top: 24px; right: 24px; z-index: 10000;
            min-width: 280px; max-width: 440px;
            padding: .85rem 1.1rem; padding-right: 2.5rem;
            background: ${c.bg}; border: 1px solid ${c.border};
            border-left: 4px solid ${c.color};
            color: ${c.color}; border-radius: 12px;
            font-size: .88rem; font-weight: 500; line-height: 1.45;
            box-shadow: 0 10px 30px rgba(15,23,42,.15);
            display: flex; align-items: center; gap: .6rem;
            opacity: 0; transform: translateX(20px);
            transition: opacity .25s ease, transform .25s ease;
            cursor: pointer;
        `;
        toast.innerHTML = `
            <i class="fas ${icon}" style="font-size:1rem;flex-shrink:0;"></i>
            <span style="flex:1;"></span>
            <button type="button" aria-label="Fermer" style="position:absolute;top:.4rem;right:.5rem;background:transparent;border:none;color:inherit;opacity:.6;cursor:pointer;font-size:.8rem;"><i class="fas fa-times"></i></button>
        `;
        // Ne pas insérer le message utilisateur/serveur par innerHTML.
        toast.querySelector('span').textContent = String(message);
        document.body.appendChild(toast);
        requestAnimationFrame(() => {
            toast.style.opacity = '1';
            toast.style.transform = 'translateX(0)';
        });

        const dismiss = () => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(20px)';
            setTimeout(() => toast.remove(), 250);
        };
        toast.addEventListener('click', dismiss);
        setTimeout(dismiss, 5000);
    }

    function setRowLoading(inscriptionId, isLoading) {
        const row = document.querySelector(`tr[data-inscription-id="${inscriptionId}"]`);
        if (!row) return;
        row.classList.toggle('is-loading', Boolean(isLoading));
        const wrapper = row.querySelector('.inscription-actions-wrapper');
        if (wrapper) wrapper.classList.toggle('is-loading', Boolean(isLoading));
    }

    function triggerRowHighlight(row, actionType = 'update', options = {}) {
        if (!row) return;
        const isReject = ['reject', 'cancel', 'danger', 'delete'].includes(actionType);
        const onStatusPassed = typeof options.onStatusPassed === 'function' ? options.onStatusPassed : null;

        // Reset pour redéclencher l'animation
        row.classList.remove('inscription-row-flash', 'reject');
        void row.offsetWidth;

        row.classList.add('inscription-row-flash');
        if (isReject) row.classList.add('reject');

        if (onStatusPassed) {
            setTimeout(() => onStatusPassed(null), HIGHLIGHT_DURATION * HIGHLIGHT_STATUS_PASS_RATIO);
        }

        setTimeout(() => row.classList.remove('inscription-row-flash', 'reject'), HIGHLIGHT_DURATION);
    }

    function getFormURL(form, extraParams = {}) {
        const formData = new FormData(form);
        if (formData.get('systeme') === 'LMD') {
            formData.delete('filiere');
        } else {
            formData.delete('mention');
            formData.delete('parcours');
        }
        for (const [key, value] of Object.entries(extraParams)) {
            formData.set(key, value);
        }
        return `${form.action}?${new URLSearchParams(formData).toString()}`;
    }

    // ====================================================================
    // AJAX : fetch results et re-render
    // ====================================================================

    const form = document.getElementById('inscriptions-filter-form');
    const resultsContainer = document.getElementById('inscriptions-results');
    const countSpan = document.getElementById('ii-result-count');

    function setLoading(isLoading) {
        if (resultsContainer) resultsContainer.style.opacity = isLoading ? '0.5' : '1';
    }

    function updateKpisFromStats(stats) {
        if (!stats) return;
        const map = {
            all: stats.total,
            active: stats.actives,
            non_validee: stats.non_validees,
            en_attente: stats.en_attente,
            'annulée': stats.annulees,
        };
        document.querySelectorAll('#ii-kpis .ii-kpi').forEach((kpi) => {
            const f = kpi.dataset.kpiFilter;
            if (f in map) {
                const valueEl = kpi.querySelector('.ii-kpi-value');
                if (valueEl) valueEl.textContent = map[f] ?? 0;
            }
            // Badge warning si non_validees > 0
            if (f === 'non_validee') {
                const existing = kpi.querySelector('.ii-kpi-badge');
                if ((map[f] ?? 0) > 0) {
                    if (!existing) {
                        const badge = document.createElement('span');
                        badge.className = 'ii-kpi-badge';
                        kpi.style.position = 'relative';
                        kpi.appendChild(badge);
                    }
                } else if (existing) {
                    existing.remove();
                }
            }
        });
    }

    let listeEnCours;
    function fetchResults(url, options = {}) {
        if (!url) return Promise.resolve();
        listeEnCours?.abort();
        const requete = listeEnCours = new AbortController();
        setLoading(true);
        // Loading visual sur KPIs
        document.querySelectorAll('#ii-kpis .ii-kpi').forEach(k => k.style.opacity = '.6');
        return fetch(url, {
            signal: requete.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin',
        })
            .then((response) => {
                if (!response.ok) throw new Error('Erreur lors du chargement.');
                return response.json();
            })
            .then((data) => {
                if (requete.signal.aborted) return;
                resultsContainer.innerHTML = data.html;
                const annee = document.getElementById('annee');
                const titre = document.getElementById('ii-annee-affichee');
                if (annee && titre) {
                    annee.value = new URL(data.url || url, location.href).searchParams.get('annee') || '';
                    syncFilterLabel(annee);
                    titre.textContent = annee.value ? annee.selectedOptions[0].textContent : titre.dataset.courante;
                }
                // Le serveur remet deux dates a l'envers a l'endroit avant de
                // filtrer. Sans ce report, les champs et les pastilles gardaient
                // l'ordre saisi au-dessus d'une liste juste : l'ecran affirmait
                // « a partir du 22/09 » en montrant des dossiers du 02/09.
                if (data.periode) {
                    ['date_debut', 'date_fin'].forEach(function (cle) {
                        const champ = form && form.querySelector('#' + cle);
                        if (champ) champ.value = data.periode[cle] || '';
                    });
                }
                if (options.pushState !== false) {
                    window.history.pushState({ url: data.url }, '', data.url);
                }
                bindSortLinks();
                updateActiveFilterChips();
                updateKpiActiveState();
                clearSelection();
                // Update KPIs si stats renvoyées
                if (data.stats) updateKpisFromStats(data.stats);
                if (countSpan && typeof data.total !== 'undefined') {
                    countSpan.textContent = data.total;
                }
            })
            .catch((err) => {
                if (requete.signal.aborted) return;
                debugError('[inscriptions] fetchResults error:', err);
                showToast('Impossible de charger les inscriptions. Veuillez réessayer.', 'error');
            })
            .finally(() => {
                if (requete.signal.aborted) return;
                setLoading(false);
                document.querySelectorAll('#ii-kpis .ii-kpi').forEach(k => k.style.opacity = '');
            });
    }

    // Les changements programmatiques (KPI, retrait, remise à zéro) ne passent pas par le menu.
    // Relire la valeur une fois sans relancer la requête de filtrage.
    function syncFilterLabel(select) {
        select.dispatchEvent(new CustomEvent('change', { detail: { syncOnly: true } }));
    }

    function submitFilterForm() {
        if (!form) return;
        fetchResults(getFormURL(form), { pushState: true });
    }

    // ====================================================================
    // Filter form handlers
    // ====================================================================

    if (form) {
        let searchDebounce = null;
        const searchInput = form.querySelector('#filter-search');
        const selects = form.querySelectorAll('select');

        form.addEventListener('submit', (e) => {
            e.preventDefault();
            e.stopPropagation();
            submitFilterForm();
            return false;
        });

        selects.forEach((select) => {
            select.addEventListener('change', (event) => {
                if (!event.detail?.syncOnly) submitFilterForm();
            });
        });

        // Les bornes de periode sont des <input type="date"> : elles ne passent
        // pas par le handler des <select>, et sans ca il fallait valider au
        // clavier pour que la liste bouge.
        form.querySelectorAll('input[type="date"]').forEach((input) => {
            input.addEventListener('change', submitFilterForm);
        });

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(searchDebounce);
                searchDebounce = setTimeout(submitFilterForm, 400);
            });
        }

        // Le changement de mention peut aussi vider le parcours. Attendre la fin
        // de la cascade pour ne soumettre que la nouvelle combinaison.
        let lmdRefresh;
        for (const picker of form.querySelectorAll('input[name="mention"], input[name="parcours"]')) {
            picker.addEventListener('change', () => {
                clearTimeout(lmdRefresh);
                if (form.elements.systeme.value === 'LMD') {
                    lmdRefresh = setTimeout(submitFilterForm, 0);
                }
            });
        }
        const resetBtn = document.getElementById('reset-filters-btn');
        if (resetBtn) {
            resetBtn.addEventListener('click', () => {
                form.querySelectorAll('input[type="text"], input[type="search"], input[type="date"], input[name="classe"]').forEach((i) => (i.value = ''));
                form.querySelectorAll('select').forEach((s) => (s.value = s.querySelector('option').value));

                // Le statut est le seul filtre dont le defaut N'EST PAS la
                // premiere option. La liste s'ouvre sur « Validees », mais la
                // premiere entree du menu est « Tous statuts » : remettre le
                // select a sa premiere option envoyait donc status=all, et
                // « reinitialiser » ne rendait pas la vue de depart mais une
                // TROISIEME vue, plus large que celle qu'on avait en arrivant.
                const statut = form.querySelector('select[name="status"]');
                if (statut) statut.value = 'active';
                selects.forEach(syncFilterLabel);
                clearTimeout(lmdRefresh);
                for (const picker of form.querySelectorAll('input[name="mention"], input[name="parcours"]')) {
                    const root = picker.closest('[x-data]');
                    if (root && window.Alpine) window.Alpine.$data(root).reset();
                    picker.value = '';
                }

                document.getElementById('sort-input').value = 'created_at';
                document.getElementById('dir-input').value = 'desc';
                submitFilterForm();
            });
        }
    }

    // ====================================================================
    // KPIs cliquables
    // ====================================================================

    function updateKpiActiveState() {
        const currentStatus = new URL(window.location.href).searchParams.get('status') || 'active';
        document.querySelectorAll('#ii-kpis .ii-kpi').forEach((kpi) => {
            const filter = kpi.dataset.kpiFilter;
            kpi.classList.toggle('ii-kpi--active', filter === currentStatus);
        });
    }

    document.querySelectorAll('#ii-kpis .ii-kpi').forEach((kpi) => {
        kpi.addEventListener('click', () => {
            const filter = kpi.dataset.kpiFilter;
            const statusSelect = form ? form.querySelector('#status') : null;
            if (!statusSelect) return;
            // Reclick KPI actif = reset vers "all"
            const currentStatus = new URL(window.location.href).searchParams.get('status') || 'active';
            statusSelect.value = filter === currentStatus ? 'all' : filter;
            syncFilterLabel(statusSelect);
            submitFilterForm();
        });
    });

    // ====================================================================
    // Active filter chips
    // ====================================================================

    // « 2026-09-04 » ne se lit pas dans une pastille : on rend le format du pays.
    function formatDateFr(iso) {
        const parts = String(iso || '').split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : iso;
    }

    function updateActiveFilterChips() {
        const container = document.getElementById('ii-active-filters');
        if (!container || !form) return;
        container.innerHTML = '';
        const chips = [];
        const search = form.querySelector('#filter-search');
        if (search && search.value) {
            chips.push({ key: 'search', label: `Recherche : « ${search.value} »`, input: search });
        }
        const filterLabels = {
            filiere: 'Filière',
            niveau: 'Niveau',
            annee: 'Année',
            status: 'Statut',
            redoublant: 'Redoublant',
            classe: 'Classe',
        };
        Object.keys(filterLabels).forEach((key) => {
            if (key === 'filiere' && form.elements.systeme.value === 'LMD') return;
            const sel = form.querySelector(`#${key}`);
            if (!sel || !sel.value || (key === 'status' && sel.value === 'active')) return;
            if (key === 'annee' && !sel.value) return;
            const label = sel.options ? (sel.options[sel.selectedIndex]?.text || sel.value) : (sel.dataset.label || sel.value);
            chips.push({ key, label: `${filterLabels[key]} : ${label}`, input: sel });
        });

        const dateLabels = { date_debut: 'À partir du', date_fin: "Jusqu'au" };
        Object.keys(dateLabels).forEach((key) => {
            const input = form.querySelector(`#${key}`);
            if (!input || !input.value) return;
            chips.push({ key, label: `${dateLabels[key]} ${formatDateFr(input.value)}`, input });
        });

        chips.forEach((chip) => {
            const el = document.createElement('span');
            el.className = 'ii-chip-active';
            el.innerHTML = `<span>${chip.label}</span><button type="button" aria-label="Retirer"><i class="fas fa-times"></i></button>`;
            el.querySelector('button').addEventListener('click', () => {
                if (chip.key === 'status') {
                    chip.input.value = 'active';
                } else {
                    chip.input.value = '';
                }
                if (chip.input.tagName === 'SELECT') syncFilterLabel(chip.input);
                submitFilterForm();
            });
            container.appendChild(el);
        });
    }

    // ====================================================================
    // Sort columns (intercept link clicks, update hidden inputs, AJAX)
    // ====================================================================

    function bindSortLinks() {
        resultsContainer.querySelectorAll('.ii-sort-link').forEach((link) => {
            link.addEventListener('click', (e) => {
                e.preventDefault();
                const url = new URL(link.href);
                const newSort = url.searchParams.get('sort');
                const newDir = url.searchParams.get('dir');
                if (newSort) document.getElementById('sort-input').value = newSort;
                if (newDir) document.getElementById('dir-input').value = newDir;
                submitFilterForm();
            });
        });
    }

    // ====================================================================
    // Row click (JS delegation, skip if target is interactive)
    // ====================================================================

    resultsContainer.addEventListener('click', (e) => {
        const row = e.target.closest('tr.ii-row');
        if (!row) return;
        const href = row.dataset.rowHref;
        if (!href) return;
        if (e.target.closest('button, a, input, label, .dropdown, [data-no-row-click]')) return;
        // Middle-click = ouvre dans nouvel onglet
        if (e.button === 1 || e.ctrlKey || e.metaKey) {
            window.open(href, '_blank');
            return;
        }
        window.location.href = href;
    });

    // ====================================================================
    // Bulk selection
    // ====================================================================

    // Avec le defilement infini, « tout cocher » ne coche que ce qui est charge.
    // Comme une messagerie, la barre propose alors d'etendre la selection a tout
    // le filtre : les actions envoient `scope=filtre` et les parametres de la
    // liste (ceux du bas de liste, donc ceux qui ont rendu ce qu'on voit), et le
    // serveur recalcule la portee (SelectionDInscriptions).
    let porteeFiltre = false;

    function basDeListe() { return resultsContainer.querySelector('[data-liste-infinie]'); }
    function casesDeLaListe() { return resultsContainer.querySelectorAll('.inscription-checkbox'); }
    function casesCochees() { return resultsContainer.querySelectorAll('.inscription-checkbox:checked'); }
    function totalDuFiltre() {
        const bas = basDeListe();
        return bas && bas.dataset.total !== '' ? Number(bas.dataset.total) : null;
    }
    function paramsDeLaListe() { return new URLSearchParams((basDeListe() || {}).dataset?.query || ''); }

    function updateSelectionCount() {
        const count = porteeFiltre ? (totalDuFiltre() || 0) : casesCochees().length;
        const bar = document.getElementById('ii-bulk-bar');
        const span = document.getElementById('ii-selected-count');
        if (span) span.textContent = count.toLocaleString('fr-FR');
        if (bar) bar.classList.toggle('ii-bulk-bar--visible', count > 0);

        const toutes = casesDeLaListe();
        const toutCoche = toutes.length > 0 && casesCochees().length === toutes.length;
        const bas = basDeListe();
        const offre = document.getElementById('ii-etendre-filtre');
        const etendu = document.getElementById('ii-portee-filtre');
        // La recherche libre ne definit pas un ensemble : pas d'extension.
        const peutEtendre = toutCoche && !porteeFiltre && !!(bas && bas.dataset.pageSuivante)
            && !paramsDeLaListe().get('search') && totalDuFiltre() !== null;
        if (offre) {
            offre.hidden = !peutEtendre;
            if (peutEtendre) offre.textContent = 'Sélectionner les ' + totalDuFiltre().toLocaleString('fr-FR') + ' inscriptions du filtre';
        }
        if (etendu) etendu.hidden = !porteeFiltre;
    }

    function bindBulkSelection() {
        resultsContainer.addEventListener('change', (e) => {
            if (e.target.id === 'select-all-inscriptions') {
                porteeFiltre = false;
                casesDeLaListe().forEach((cb) => { cb.checked = e.target.checked; });
                updateSelectionCount();
                return;
            }
            if (!e.target.classList.contains('inscription-checkbox')) return;
            // Decocher une ligne revient a une selection explicite.
            porteeFiltre = false;
            const sa = document.getElementById('select-all-inscriptions');
            const toutes = casesDeLaListe();
            if (sa) sa.checked = toutes.length > 0 && casesCochees().length === toutes.length;
            updateSelectionCount();
        });

        // Lignes arrivees au defilement : cochees si tout le filtre est selectionne,
        // sinon la case « tout » ne dit plus vrai.
        resultsContainer.addEventListener('liste-infinie:ajout', (e) => {
            const sa = document.getElementById('select-all-inscriptions');
            (e.detail.lignes || []).forEach((ligne) => {
                const cb = ligne.querySelector && ligne.querySelector('.inscription-checkbox');
                if (cb) cb.checked = porteeFiltre;
            });
            if (sa && !porteeFiltre) sa.checked = false;
            updateSelectionCount();
        });

        const offre = document.getElementById('ii-etendre-filtre');
        if (offre) offre.addEventListener('click', () => {
            porteeFiltre = true;
            updateSelectionCount();
        });
        const annuler = document.getElementById('ii-annuler-portee');
        if (annuler) annuler.addEventListener('click', clearSelection);
    }

    /**
     * Ajoute la selection a une requete : les identifiants coches, ou le filtre.
     * @return {{filtre: boolean, ids: string[], n: number}}
     */
    function ajouterSelection(formData) {
        if (porteeFiltre) {
            formData.append('scope', 'filtre');
            paramsDeLaListe().forEach((v, k) => { if (k !== '_token') formData.append(k, v); });
            return { filtre: true, ids: [], n: totalDuFiltre() || 0 };
        }
        const ids = Array.from(casesCochees()).map((cb) => cb.value);
        ids.forEach((id) => formData.append('inscription_ids[]', id));
        return { filtre: false, ids, n: ids.length };
    }

    function selectionVide() {
        return !porteeFiltre && casesCochees().length === 0;
    }

    async function messageDErreur(r, defaut) {
        try { const j = await r.json(); return j.message || defaut; } catch (e) { return defaut; }
    }

    function clearSelection() {
        porteeFiltre = false;
        casesDeLaListe().forEach((cb) => (cb.checked = false));
        const sa = document.getElementById('select-all-inscriptions');
        if (sa) sa.checked = false;
        updateSelectionCount();
    }
    window.iiClearSelection = clearSelection;

    // ====================================================================
    // Bulk actions
    // ====================================================================

    // Apres une action sur tout le filtre, les lignes touchees ne sont pas
    // forcement chargees : on recharge la liste plutot que ligne par ligne.
    function rechargerLaListe() {
        return fetchResults(window.location.href, { pushState: false });
    }

    // Outils de la sélection, pour les actions vivant dans leur propre fichier
    // (inscriptions/redoublant.js).
    window.iiSelection = {
        ajouter: ajouterSelection, vide: selectionVide, effacer: clearSelection,
        recharger: rechargerLaListe, toast: showToast, erreur: messageDErreur,
    };

    window.iiBulkValider = async function () {
        if (selectionVide()) {
            showToast('Veuillez sélectionner au moins une inscription.', 'warning');
            return;
        }
        const formData = new URLSearchParams();
        formData.append('_token', CSRF_TOKEN);
        const sel = ajouterSelection(formData);
        // Une phrase, pas de HTML : `iiConfirm` rend son message en `textContent`.
        const ok = await window.iiConfirm({
            title: sel.filtre ? 'Valider tout le filtre' : 'Valider la sélection',
            message: `Valider ${sel.n.toLocaleString('fr-FR')} inscription(s) ? Seules celles qui ont un paiement validé ou une exonération explicite à 0 FCFA seront traitées ; les autres seront ignorées. Aucun paiement fictif ne sera créé.`,
            confirmLabel: 'Valider',
        });
        if (!ok) return;

        sel.ids.forEach((id) => setRowLoading(id, true));

        fetch(ROUTES.bulkValider, {
            method: 'POST',
            body: formData,
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin',
        })
            .then(r => window.iiLireReponseInscription(r, 'success'))
            .then((data) => {
                if (!data.success) {
                    showToast(data.message || 'Validation échouée.', 'error');
                    sel.ids.forEach((id) => setRowLoading(id, false));
                    return;
                }
                if (data.message) {
                    const hasProblems = data.inscriptions_problemes && Object.keys(data.inscriptions_problemes).length > 0;
                    showToast(data.message, hasProblems ? 'warning' : 'success');
                }
                const problems = data.inscriptions_problemes || {};
                Object.values(problems).forEach((p) => p?.message && showToast(p.message, 'warning'));
                if (sel.filtre) {
                    rechargerLaListe();
                } else {
                    rafraichirSelection(sel.ids, (id) => problems[id] ? 'reject' : 'validate');
                }
                clearSelection();
            })
            .catch((err) => {
                showToast(err.message || 'Erreur validation.', 'error');
                sel.ids.forEach((id) => setRowLoading(id, false));
            });
    };

    window.iiBulkAnnuler = function () {
        if (selectionVide()) {
            showToast('Veuillez sélectionner au moins une inscription.', 'warning');
            return;
        }
        const countEl = document.getElementById('ii-bulk-annuler-count');
        if (countEl) countEl.textContent = (porteeFiltre ? (totalDuFiltre() || 0) : casesCochees().length).toLocaleString('fr-FR');
        const motifEl = document.getElementById('ii-bulk-annuler-motif');
        if (motifEl) motifEl.value = '';
        const modalEl = document.getElementById('ii-modal-bulk-annuler');
        if (modalEl) bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    const bulkAnnulerForm = document.getElementById('ii-form-bulk-annuler');
    if (bulkAnnulerForm) {
        bulkAnnulerForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const motif = document.getElementById('ii-bulk-annuler-motif').value.trim();
            if (!motif || selectionVide()) return;

            const formData = new FormData();
            formData.append('_token', CSRF_TOKEN);
            formData.append('motif', motif);
            const sel = ajouterSelection(formData);

            sel.ids.forEach((id) => setRowLoading(id, true));
            const submitBtn = this.querySelector('button[type="submit"]');
            submitBtn.disabled = true;
            const origHTML = submitBtn.innerHTML;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Traitement...';

            fetch(ROUTES.bulkAnnuler, {
                method: 'POST',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            })
                .then(async (r) => {
                    if (!r.ok) throw new Error(await messageDErreur(r, 'Erreur lors de l\'annulation.'));
                    return r.json();
                })
                .then((data) => {
                    bootstrap.Modal.getInstance(document.getElementById('ii-modal-bulk-annuler')).hide();
                    if (data.success) {
                        showToast(data.message, data.error_count > 0 ? 'warning' : 'success');
                        if (sel.filtre) {
                            rechargerLaListe();
                        } else {
                            rafraichirSelection(data.processed_ids || sel.ids, (id) => data.errors?.[id] ? 'reject' : 'cancel');
                        }
                    } else {
                        showToast(data.message || 'Erreur annulation.', 'error');
                    }
                    clearSelection();
                })
                .catch((err) => {
                    debugError('[inscriptions] bulk-annuler:', err);
                    showToast(err.message || 'Erreur lors de l\'annulation.', 'error');
                    sel.ids.forEach((id) => setRowLoading(id, false));
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHTML;
                });
        });
    }

    window.iiBulkExporter = function () {
        if (selectionVide()) {
            showToast('Veuillez sélectionner au moins une inscription.', 'warning');
            return;
        }
        const formData = new FormData();
        formData.append('_token', CSRF_TOKEN);
        const sel = ajouterSelection(formData);
        // Formulaire POST invisible : le telechargement part du navigateur.
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = ROUTES.bulkExport;
        form.style.display = 'none';
        formData.forEach((valeur, cle) => {
            const input = document.createElement('input');
            input.name = cle;
            input.value = valeur;
            form.appendChild(input);
        });
        document.body.appendChild(form);
        form.submit();
        setTimeout(() => form.remove(), 1000);
        showToast(`Export CSV de ${sel.n.toLocaleString('fr-FR')} inscription(s)...`, 'info');
    };

    function rafraichirSelection(ids, action) {
        return window.iiRafraichirLignesEnSerie(ids, (id) => refreshLigne(id, action(id), false), (restants) => {
            restants.forEach((id) => setRowLoading(id, false));
            if (restants.length) showToast('Surcharge du serveur : certaines lignes restent à synchroniser. Changez de filtre après le rétablissement, sans répéter le traitement.', 'warning');
        });
    }

    function refreshLigne(inscriptionId, actionType = 'update', restaurerSelection = true) {
        const row = document.querySelector(`tr[data-inscription-id="${inscriptionId}"]`);
        if (!row) {
            debugWarn('[inscriptions] row not found for refresh:', inscriptionId);
            return;
        }
        const checkbox = row.querySelector('.inscription-checkbox');
        const wasChecked = restaurerSelection && Boolean(checkbox?.checked);

        setRowLoading(inscriptionId, true);

        return fetch(resolveRoute(ROUTES.refreshLigne, inscriptionId), {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then((r) => {
                if (!r.ok) throw Object.assign(new Error(`HTTP ${r.status}`), {status: r.status});
                return r.json();
            })
            .then((data) => {
                if (!data.success || !data.html) throw new Error('Réponse invalide');
                if (data.stats) updateKpisFromStats(data.stats);
                const template = document.createElement('template');
                template.innerHTML = data.html.trim();
                const newRow = template.content.querySelector(`tr[data-inscription-id="${inscriptionId}"]`)
                    || template.content.querySelector('tr[data-inscription-id]');
                if (!newRow) throw new Error('HTML sans tr valide');

                let updated = false;
                const applyUpdate = (highlightEl) => {
                    if (updated) return;
                    updated = true;
                    const highlightNode = highlightEl || row.querySelector('.inscription-row-highlight');
                    const preserveClasses = ['inscription-row-flash', 'reject', 'is-loading'].filter((c) =>
                        row.classList.contains(c)
                    );
                    row.setAttribute('class', newRow.getAttribute('class') || '');
                    preserveClasses.forEach((c) => row.classList.add(c));

                    Array.from(newRow.attributes).forEach((attr) => {
                        if (attr.name !== 'class') row.setAttribute(attr.name, attr.value);
                    });

                    const currentCells = Array.from(row.children).filter((c) => c !== highlightNode);
                    const newCells = Array.from(newRow.children).map((c) => c.cloneNode(true));

                    currentCells.forEach((cell, idx) => {
                        if (newCells[idx]) cell.replaceWith(newCells[idx]);
                        else cell.remove();
                    });
                    newCells.slice(currentCells.length).forEach((node) => {
                        if (highlightNode && highlightNode.parentNode === row) {
                            row.insertBefore(node, highlightNode);
                        } else {
                            row.appendChild(node);
                        }
                    });
                    if (highlightNode && highlightNode.parentNode !== row) row.appendChild(highlightNode);

                    if (wasChecked) {
                        const cb = row.querySelector('.inscription-checkbox');
                        if (cb) {
                            cb.checked = true;
                            cb.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }
                    setRowLoading(inscriptionId, false);
                    updateSelectionCount();
                };

                triggerRowHighlight(row, actionType, {
                    onStatusPassed: applyUpdate,
                });
                setTimeout(() => {
                    if (!updated) applyUpdate();
                }, HIGHLIGHT_DURATION + 150);
            })
            .catch((err) => {
                debugError('[inscriptions] refresh ligne error:', err);
                setRowLoading(inscriptionId, false);
                showToast(err.status === 429 ? 'Serveur surchargé : mise à jour de la ligne indisponible.' : 'Erreur lors de la mise à jour.', 'error');
                return err.status;
            });
    }
    window.refreshInscriptionLigne = refreshLigne;

    // ====================================================================
    // Modals globaux (annuler + delete) — data-id dynamique
    // ====================================================================

    const annulerModalEl = document.getElementById('ii-modal-annuler');
    if (annulerModalEl) {
        annulerModalEl.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;
            const id = trigger.dataset.inscriptionId;
            const name = trigger.dataset.studentName || '—';
            document.getElementById('ii-annuler-student-name').textContent = name;
            document.getElementById('ii-form-annuler').action = resolveRoute(ROUTES.annuler, id);
        });
    }

    const deleteModalEl = document.getElementById('ii-modal-delete');
    if (deleteModalEl) {
        deleteModalEl.addEventListener('show.bs.modal', (event) => {
            const trigger = event.relatedTarget;
            if (!trigger) return;
            const id = trigger.dataset.inscriptionId;
            const name = trigger.dataset.studentName || '—';
            document.getElementById('ii-delete-student-name').textContent = name;
            document.getElementById('ii-form-delete').action = resolveRoute(ROUTES.destroy, id);
        });
    }

    // ====================================================================
    // Actions rapides — modals valider paiement / changer classe / créer paiement
    // ====================================================================

    window.ouvrirModalValiderPaiement = function (inscriptionId) {
        fetch(resolveRoute(ROUTES.paiementEnAttente, inscriptionId))
            .then((r) => r.json())
            .then((data) => {
                if (!data.success || !data.paiement) {
                    showToast('Impossible de récupérer les informations du paiement.', 'error');
                    return;
                }
                const p = data.paiement;
                document.getElementById('valider_inscription_id').value = inscriptionId;
                document.getElementById('valider_paiement_id').value = p.id;
                document.getElementById('valider_montant').value = new Intl.NumberFormat('fr-FR').format(p.montant) + ' FCFA';
                document.getElementById('valider_mode').value = p.mode_paiement || 'N/A';
                document.getElementById('valider_reference').value = p.reference_paiement || 'N/A';
                document.getElementById('validerPaiementInfo').textContent = `Paiement de ${p.etudiant.nom} ${p.etudiant.prenoms}`;
                document.getElementById('formValiderPaiement').action = resolveRoute(ROUTES.validerPaiementRapide, p.id);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalValiderPaiement')).show();
            })
            .catch((err) => {
                debugError('[inscriptions] ouvrirModalValiderPaiement:', err);
                showToast('Erreur lors du chargement.', 'error');
            });
    };

    window.ouvrirModalChangerClasse = function (inscriptionId) {
        fetch(resolveRoute(ROUTES.classesAlternatives, inscriptionId))
            .then((r) => r.json())
            .then((data) => {
                if (!data.success) {
                    showToast(data.message || 'Erreur.', 'error');
                    return;
                }
                document.getElementById('changer_inscription_id').value = inscriptionId;
                document.getElementById('changer_ancienne_classe').value = data.classeActuelle.name;
                const select = document.getElementById('changer_nouvelle_classe');
                select.innerHTML = '<option value="">Sélectionnez une classe</option>';
                data.classesAlternatives.forEach((c) => {
                    const opt = document.createElement('option');
                    opt.value = c.id;
                    opt.textContent = c.is_available
                        ? `${c.name} (${c.places_disponibles}/${c.places_totales} places)`
                        : `${c.name} (COMPLET ${c.places_disponibles}/${c.places_totales})`;
                    opt.dataset.placesDisponibles = c.places_disponibles;
                    opt.dataset.isAvailable = c.is_available ? '1' : '0';
                    if (!c.is_available) opt.style.color = '#991b1b';
                    select.appendChild(opt);
                });

                select.onchange = function () {
                    const opt = this.options[this.selectedIndex];
                    const info = document.getElementById('classeDispoInfo');
                    const text = document.getElementById('classeDispoText');
                    if (!opt.value) {
                        info.style.display = 'none';
                        return;
                    }
                    const available = opt.dataset.isAvailable === '1';
                    info.style.display = 'flex';
                    text.textContent = available
                        ? `${opt.dataset.placesDisponibles} places disponibles`
                        : `Classe complète (${opt.dataset.placesDisponibles} places)`;
                };

                document.getElementById('formChangerClasse').action = resolveRoute(ROUTES.changerClasseRapide, inscriptionId);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalChangerClasse')).show();
            })
            .catch((err) => {
                debugError('[inscriptions] ouvrirModalChangerClasse:', err);
                showToast('Erreur lors du chargement.', 'error');
            });
    };

    window.ouvrirModalCreerPaiement = function (inscriptionId) {
        fetch(resolveRoute(ROUTES.inscriptionData, inscriptionId))
            .then((r) => r.json())
            .then((data) => {
                if (!data.success || !data.inscription) {
                    showToast('Impossible de récupérer les informations.', 'error');
                    return;
                }
                const ins = data.inscription;
                document.getElementById('creer_inscription_id').value = inscriptionId;
                document.getElementById('creer_etudiant_id').value = ins.etudiant_id;
                document.getElementById('creer_annee_id').value = ins.annee_universitaire_id;
                document.getElementById('creerPaiementInfo').textContent =
                    `Créer un paiement pour ${ins.etudiant.nom} ${ins.etudiant.prenoms}`;
                document.getElementById('formCreerPaiement').action = resolveRoute(ROUTES.validerAvecPaiement, inscriptionId);
                reinitialiserMontantPaiement();
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalCreerPaiement')).show();
                window.KlassciPaymentIntent.check(document.getElementById('formCreerPaiement'), inscriptionId);
            })
            .catch((err) => {
                debugError('[inscriptions] ouvrirModalCreerPaiement:', err);
                showToast('Erreur lors du chargement.', 'error');
            });
    };

    // ====================================================================
    // Garde-fou du montant : ce qu'on encaisse ne peut pas dépasser ce qui
    // reste dû sur la catégorie choisie.
    //
    // Le serveur refuse déjà le dépassement, mais l'interdire avant la
    // saisie évite au caissier de remplir tout le formulaire pour se faire
    // renvoyer. Même mécanique que la fiche d'inscription : on demande le
    // reste dû, on pré-remplit avec, on le pose en `max`, et on annonce la
    // borne au lieu de la laisser deviner.
    // ====================================================================

    const MSG_MONTANT = {
        info: (titre, detail) => `
            <div class="alert alert-info mb-0 py-2 px-3">
                <i class="fas fa-info-circle me-1"></i><strong>${titre}</strong>
                ${detail ? `<br><small class="text-muted">${detail}</small>` : ''}
            </div>`,
        erreur: (titre, detail) => `
            <div class="alert alert-danger mb-0 py-2 px-3">
                <i class="fas fa-times-circle me-1"></i><strong>${titre}</strong>
                ${detail ? `<br><small>${detail}</small>` : ''}
            </div>`,
    };

    const formaterFcfa = (montant) => Number(montant).toLocaleString('fr-FR') + ' FCFA';

    function reinitialiserMontantPaiement() {
        const montant = document.getElementById('creer_montant');
        const message = document.getElementById('creer_montant_message');
        const categorie = document.getElementById('creer_categorie');
        if (categorie) categorie.value = '';
        if (montant) {
            montant.value = '';
            montant.removeAttribute('max');
            montant.setCustomValidity('');
            montant.setAttribute('disabled', 'disabled');
            montant.placeholder = "Choisissez d'abord une catégorie";
        }
        if (message) {
            message.style.display = 'none';
            message.innerHTML = '';
        }
    }

    function bloquerMontant(message, titre, detail) {
        const montant = document.getElementById('creer_montant');
        if (montant) {
            montant.value = '';
            montant.removeAttribute('max');
            montant.setCustomValidity('');
            montant.setAttribute('disabled', 'disabled');
        }
        if (message) {
            message.style.display = 'block';
            message.innerHTML = MSG_MONTANT.erreur(titre, detail);
        }
    }

    function chargerResteDu() {
        const categorie = document.getElementById('creer_categorie');
        const montant = document.getElementById('creer_montant');
        const message = document.getElementById('creer_montant_message');
        const inscriptionId = document.getElementById('creer_inscription_id')?.value;
        if (!categorie || !montant) return;

        if (!categorie.value || !inscriptionId) {
            reinitialiserMontantPaiement();
            return;
        }

        const url = resolveRoute(ROUTES.montantRestant, inscriptionId)
            .replace(':category', String(categorie.value));

        montant.setAttribute('disabled', 'disabled');
        montant.placeholder = 'Vérification du reste à payer…';

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
            .then((r) => r.json().then((corps) => ({ ok: r.ok, corps })))
            .then(({ corps }) => {
                if (!corps.success || !corps.is_subscribed) {
                    bloquerMontant(
                        message,
                        'Ce frais ne peut pas être encaissé ici',
                        corps.message || "L'étudiant n'est pas souscrit à cette catégorie de frais."
                    );
                    return;
                }

                const reste = Number(corps.montant_restant) || 0;

                if (reste <= 0) {
                    bloquerMontant(
                        message,
                        'Ce frais est déjà soldé',
                        `Total : ${formaterFcfa(corps.montant_total)} · Déjà payé : ${formaterFcfa(corps.montant_paye)}`
                    );
                    return;
                }

                montant.removeAttribute('disabled');
                montant.placeholder = 'Ex: 50000';
                montant.setAttribute('max', String(reste));
                montant.value = reste;
                montant.setCustomValidity('');

                if (message) {
                    message.style.display = 'block';
                    message.innerHTML = MSG_MONTANT.info(
                        `Montant maximum : ${formaterFcfa(reste)}`,
                        `Total : ${formaterFcfa(corps.montant_total)} · Déjà payé : ${formaterFcfa(corps.montant_paye)}`
                    );
                }
            })
            .catch((err) => {
                debugError('[inscriptions] chargerResteDu:', err);
                bloquerMontant(
                    message,
                    'Reste à payer indisponible',
                    'Impossible de vérifier le montant. Réessayez dans un instant.'
                );
            });
    }

    (function brancherGardeFouMontant() {
        const categorie = document.getElementById('creer_categorie');
        const montant = document.getElementById('creer_montant');
        const formulaire = document.getElementById('formCreerPaiement');
        if (!categorie || !montant) return;

        categorie.addEventListener('change', chargerResteDu);

        // Un champ desactive ne part pas dans le FormData et n'est pas
        // soumis a `required` : sans ce garde, un frais solde partirait avec
        // un montant vide. Attache avant le handler generique de soumission,
        // qu'il court-circuite.
        if (formulaire) {
            formulaire.addEventListener('submit', function (e) {
                if (montant.disabled) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    showToast(
                        categorie.value
                            ? "Ce frais ne peut pas être encaissé : voyez le message au-dessus du montant."
                            : 'Choisissez une catégorie de frais.',
                        'error'
                    );
                }
            });
        }

        // Le `max` seul n'empêche pas la saisie : il n'agit qu'à la
        // soumission, et sans message. On dit pourquoi, tout de suite.
        montant.addEventListener('input', function () {
            const plafond = Number(this.getAttribute('max'));
            if (!plafond) return;
            const saisi = parseFloat(this.value) || 0;
            this.setCustomValidity(
                saisi > plafond ? `Le montant ne peut pas dépasser ${formaterFcfa(plafond)}.` : ''
            );
            this.reportValidity();
        });
    })();

    // ====================================================================
    // Handlers génériques pour les 3 modals action rapide (submit AJAX)
    // ====================================================================

    function bindQuickActionForm(formId, modalId, actionType = 'update') {
        const formEl = document.getElementById(formId);
        const modalEl = document.getElementById(modalId);
        if (!formEl || !modalEl) return;
        let submitting = false;

        formEl.addEventListener('submit', function (e) {
            e.preventDefault();
            if (submitting) return false;
            submitting = true;

            const submitBtn = this.querySelector('button[type="submit"]');
            const originalHTML = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Traitement...';

            const inscriptionId =
                this.querySelector('[name="inscription_id"]')?.value
                || this.querySelector('input[type="hidden"]')?.value;

            const payment = formId === 'formCreerPaiement';
            const body = new FormData(this);
            const request = payment
                ? window.KlassciPaymentIntent.send(this, inscriptionId, this.action, body)
                : fetch(this.action, {
                    method: 'POST', body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                }).then((r) => r.json());
            request.then((data) => {
                    if (!data) return;
                    if (data.success || (payment && data.paiement_id)) {
                        bootstrap.Modal.getInstance(modalEl)?.hide();
                        if (inscriptionId) refreshLigne(inscriptionId, actionType);
                        const message = payment ? window.KlassciPaymentIntent.message(data) : data.message;
                        if (message) showToast(message, data.success ? 'success' : 'warning');
                    } else {
                        showToast(data.message || 'Erreur.', 'error');
                    }
                })
                .catch((err) => {
                    debugError('[inscriptions] quick action:', err);
                    showToast(payment ? 'Vérifiez le reçu dans le dossier.' : 'Erreur lors de la soumission.', 'error');
                })
                .finally(() => {
                    submitting = false;
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalHTML;
                });
        });
    }

    bindQuickActionForm('formValiderPaiement', 'modalValiderPaiement', 'validate');
    bindQuickActionForm('formChangerClasse', 'modalChangerClasse', 'update');
    bindQuickActionForm('formCreerPaiement', 'modalCreerPaiement', 'update');

    // ====================================================================
    // Valider button (PUT form submit inline)
    // ====================================================================

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.valider-btn');
        if (!btn) return;
        e.preventDefault();
        const id = btn.dataset.id;
        if (!id) return;
        const form = document.getElementById(`valider-form-${id}`);
        if (!form || btn.disabled) return;
        btn.disabled = true;
        const success = await window.iiSoumettreValidationInscription(
            form,
            btn.dataset.previewUrl,
            () => refreshLigne(id, 'validate')
        );
        if (!success) refreshLigne(id, 'reject');
        btn.disabled = false;
    });

    // ====================================================================
    // popstate : restaurer la vue sur back/forward
    // ====================================================================

    if (window.history && window.history.replaceState) {
        window.history.replaceState({ url: window.location.href }, '', window.location.href);
    }
    window.addEventListener('popstate', (event) => {
        const targetUrl = (event.state && event.state.url) || window.location.href;
        fetchResults(targetUrl, { pushState: false });
    });

    // ====================================================================
    // Init
    // ====================================================================

    bindBulkSelection();
    bindSortLinks();
    updateActiveFilterChips();
    updateKpiActiveState();

    // ====================================================================
    // Dropdown overflow fix — libere l'overflow de la table-wrap
    // quand un dropdown kebab de la table est ouvert, sinon le menu
    // est clippe par overflow: hidden / overflow-x: auto.
    // ====================================================================

    document.addEventListener('show.bs.dropdown', (event) => {
        const dropdown = event.target.closest('.dropdown');
        if (!dropdown) return;
        // N'affecter que les kebabs dans le resultats-card
        const card = document.querySelector('.ii-results-card');
        const wrap = document.querySelector('.ii-table-wrap');
        if (!card || !wrap || !wrap.contains(dropdown)) return;
        card.classList.add('ii-has-open-dropdown');
        wrap.classList.add('ii-has-open-dropdown');
    });

    document.addEventListener('hide.bs.dropdown', (event) => {
        const dropdown = event.target.closest('.dropdown');
        if (!dropdown) return;
        const card = document.querySelector('.ii-results-card');
        const wrap = document.querySelector('.ii-table-wrap');
        if (!card || !wrap) return;
        // Apres un petit delai, retirer la classe (laisse le temps a BS5 de finir l'animation)
        setTimeout(() => {
            if (!wrap.querySelector('.dropdown.show')) {
                card.classList.remove('ii-has-open-dropdown');
                wrap.classList.remove('ii-has-open-dropdown');
            }
        }, 150);
    });

    window.iiBulkFraisManquants = function () {
        if (selectionVide()) {
            showToast('Veuillez sélectionner au moins une inscription.', 'warning');
            return;
        }
        const formData = new FormData();
        formData.append('_token', CSRF_TOKEN);
        const sel = ajouterSelection(formData);
        if (window.KlassciRegenererFrais) {
            window.KlassciRegenererFrais.open({
                previewUrl: ROUTES.fraisManquantsPreview,
                applyUrl: ROUTES.fraisManquantsApply,
                formData: formData,
                onDone: function (data) {
                    showToast(data.message || 'Frais régénérés.', 'success');
                    if (sel.filtre) rechargerLaListe();
                    else rafraichirSelection(sel.ids, () => 'validate');
                    clearSelection();
                },
            });
            return;
        }
        showToast('Module de régénération indisponible.', 'error');
    };

    debugLog('[inscriptions] index.js initialized');
})();
