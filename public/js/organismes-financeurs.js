(() => {
    const root = document.getElementById('of-catalogue');
    if (!root) return;
    const filters = root.querySelector('[data-of-filter]');
    const results = root.querySelector('[data-of-results]');
    const status = root.querySelector('[data-of-status]');
    let controller = null, serial = 0, mutating = false, timer = null;
    const message = (text, error = false) => {
        status.textContent = text;
        status.className = text ? (error ? 'alert alert-danger mb-2' : 'alert alert-info mb-2') : 'mb-2';
    };
    const filterUrl = () => {
        const url = new URL(filters.action);
        url.search = new URLSearchParams(new FormData(filters)).toString();
        return url;
    };
    const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
        if (entries.some(e => e.isIntersecting) && !controller && !mutating) {
            const next = results.querySelector('[data-of-next]');
            if (next) load(next.href, true);
        }
    }, {rootMargin: '0px 0px 120px 0px'}) : null;
    const observe = () => {
        observer?.disconnect();
        const next = results.querySelector('[data-of-next]');
        if (next) observer?.observe(next);
    };
    async function load(url, append = false) {
        if (append && controller) return;
        controller?.abort();
        const current = new AbortController();
        controller = current;
        const ticket = ++serial;
        observer?.disconnect();
        results.setAttribute('aria-busy', 'true');
        message('Chargement…');
        try {
            const res = await fetch(url, {headers: {'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}, signal:current.signal});
            if (!res.ok || res.redirected) throw Error('Impossible de charger le catalogue. Réessayez.');
            const parsed = new DOMParser().parseFromString(await res.text(), 'text/html');
            const rows = parsed.querySelector('[data-of-rows]');
            const page = parsed.querySelector('[data-of-pagination]');
            if (!rows || !page) throw Error('Réponse inattendue. Réessayez.');
            if (ticket !== serial) return;
            if (append) {
                const target = results.querySelector('[data-of-rows]');
                const ids = new Set([...target.querySelectorAll('[data-of-id]')].map(e => e.dataset.ofId));
                for (const row of rows.querySelectorAll('[data-of-id]')) if (!ids.has(row.dataset.ofId)) target.append(row);
                results.querySelector('[data-of-pagination]').replaceWith(page);
            } else {
                results.replaceChildren(rows, page);
                history.replaceState(null, '', url);
            }
            message('');
            controller = null;
            observe();
            return true;
        } catch (e) {
            if (e.name !== 'AbortError' && ticket === serial) message(e.message || 'Erreur réseau. Réessayez.', true);
            return false;
        } finally {
            if (ticket === serial) {
                controller = null;
                results.setAttribute('aria-busy', 'false');
            }
        }
    }
    filters.addEventListener('submit', e => {
        e.preventDefault(); clearTimeout(timer); if (!mutating) load(filterUrl());
    });
    filters.addEventListener('input', e => {
        if (!['q', 'categorie'].includes(e.target.name)) return;
        clearTimeout(timer); if (!mutating) timer = setTimeout(() => load(filterUrl()), 300);
    });
    filters.addEventListener('change', e => {
        if (e.target.name !== 'actif') return;
        clearTimeout(timer); if (!mutating) load(filterUrl());
    });
    results.addEventListener('click', e => {
        const next = e.target.closest('[data-of-next]');
        if (next) { e.preventDefault(); if (!mutating) load(next.href, true); }
    });
    root.addEventListener('submit', async e => {
        const form = e.target.closest('[data-of-mutation]');
        if (!form) return;
        e.preventDefault();
        if (mutating) return;
        mutating = true;
        clearTimeout(timer);
        controller?.abort();
        ++serial;
        controller = null;
        observer?.disconnect();
        results.setAttribute('aria-busy', 'false');
        const buttons = [...root.querySelectorAll('[data-of-mutation] button[type="submit"]')];
        buttons.forEach(b => b.disabled = true);
        message('Enregistrement…');
        try {
            const res = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});
            const data = await res.json();
            if (!res.ok) throw Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Enregistrement refusé.');
            if (!form.querySelector('[name="_method"]')) form.reset();
            if (await load(filterUrl())) {
                message(data.message || 'Enregistré.');
            } else {
                message('Enregistrement effectué, mais la liste n’a pas pu être actualisée. Relancez le filtre sans ressaisir.', true);
            }
        } catch(e) {
            message(e.message || 'Erreur réseau. Réessayez.', true);
        } finally {
            mutating = false;
            buttons.forEach(b => b.disabled = false);
            observe();
        }
    });
    // Le code suit le nom tant que personne ne l'a retouché.
    const code = root.querySelector('#of-code');
    const nom = root.querySelector('#of-new-nom');
    if (code && nom) {
        let propose = '';
        nom.addEventListener('input', () => {
            if (code.value !== propose) return;
            code.value = propose = nom.value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
                .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 80).replace(/_+$/, '');
        });
    }
    observe();
})();
