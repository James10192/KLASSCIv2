(() => {
    'use strict';
    function mount(root) {
        const select = root.querySelector('select');
        const search = root.querySelector('[data-financeur-search]');
        const status = root.querySelector('[data-financeur-status]');
        const desktop = root.closest('[data-financeur-desktop]');
        const mode = desktop ? document.getElementById('mode_paiement') : null;
        let active = false, timer = null, controller = null, generation = 0;
        let restore = root.dataset.selected || '';
        function cancel() {
            clearTimeout(timer);
            controller?.abort();
            generation++;
        }
        async function load() {
            cancel();
            if (!active) return;
            const seq = generation;
            controller = new AbortController();
            const selected = select.value || restore;
            const url = new URL(root.dataset.url, window.location.origin);
            url.searchParams.set('q', search.value.trim());
            if (/^[1-9]\d*$/.test(selected)) url.searchParams.set('selected', selected);
            status.textContent = 'Recherche…';
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Recherche refusée');
                const data = await response.json();
                if (seq !== generation || !active) return;
                const options = [new Option('Sélectionner un organisme', '')];
                options[0].dataset.placeholder = '1';
                for (const item of data.results || []) {
                    options.push(new Option(String(item.label), String(item.id)));
                }
                select.replaceChildren(...options);
                select.value = selected;
                if (select.selectedIndex < 0) select.value = '';
                restore = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = options.length === 1 ? 'Aucun organisme actif trouvé.' : 'Sélectionnez un résultat (30 par recherche maximum).';
            } catch (e) {
                if (seq === generation && active && e.name !== 'AbortError') {
                    status.textContent = 'Recherche indisponible. Modifiez la recherche pour réessayer.';
                }
            }
        }
        function setActive(next) {
            if (active === next) return;
            active = next;
            if (desktop) desktop.hidden = !next;
            select.disabled = !next;
            if (next) {
                load();
            } else {
                cancel();
                restore = '';
                search.value = '';
                select.value = '';
                select.dispatchEvent(new Event('change', { bubbles: true }));
                status.textContent = '';
            }
        }
        search.addEventListener('input', () => {
            cancel();
            if (active) timer = setTimeout(load, 250);
        });
        if (desktop) {
            mode.addEventListener('change', () => setActive(mode.value === 'prise_en_charge'));
            mode.closest('form').addEventListener('submit', event => {
                if (active && !select.value) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    status.textContent = 'Sélectionnez un organisme financeur.';
                    search.focus();
                }
            }, true);
            setActive(mode.value === 'prise_en_charge');
        } else {
            root.closest('[data-mab-cfg]').addEventListener('change', event => {
                if (event.target.name === 'mab_mode') setActive(event.target.dataset.canon === 'prise_en_charge');
            });
            select.disabled = true;
        }
    }
    function init() { document.querySelectorAll('[data-financeur-picker]').forEach(mount); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
