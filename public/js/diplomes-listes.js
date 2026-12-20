(() => {
    const box = document.querySelector('[data-dip-results]');
    if (!box) return;
    const filter = document.querySelector('[data-dip-filter]');
    const clear = filter?.querySelector('[data-reg-clear]');
    function choisirEtat(value) {
        // RadioNodeList.value ignore la chaîne vide de « Tous » dans Chromium.
        const radios = Array.from(filter.elements.statut);
        (radios.find(radio => radio.value === value) || radios[0]).checked = true;
    }
    const lot = document.querySelector('[data-dip-lot]');
    const filters = () => new URLSearchParams(new FormData(filter)).toString();
    let applied = lot ? filters() : null;
    const status = document.createElement('p');
    status.setAttribute('role','status');
    box.before(status);
    let request, saving = false;
    const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
        if (!request && !saving && entries.some(e => e.isIntersecting)) more();
    }) : null;
    const watch = () => {
        observer?.disconnect();
        const link = box.querySelector('[data-dip-next]');
        if (link) observer?.observe(link);
    };
    function more() {
        const link = box.querySelector('[data-dip-next]');
        if (link && !request && !saving) load(link.href, true);
    }
    async function load(url, append = false) {
        request?.abort();
        const active = request = new AbortController();
        status.textContent = 'Chargement…';
        box.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch(url, {headers:{'X-Requested-With':'XMLHttpRequest'}, signal:active.signal});
            if (!res.ok || res.redirected) throw Error();
            const html = await res.text();
            if (active !== request) return;
            if (append) box.querySelector('[data-dip-next]')?.remove();
            else {
                box.replaceChildren();
                history.replaceState(null,'',url);
                if (lot) applied = new URL(url, location.origin).searchParams.toString();
                const link = document.querySelector('[data-dip-lot-link]');
                if (link) link.search = location.search;
            }
            box.insertAdjacentHTML('beforeend', html);
            status.textContent = '';
            watch();
        } catch (e) {
            if (active === request && !append && clear) {
                const params = new URLSearchParams(location.search);
                choisirEtat(params.get('statut') || '');
                filter.elements.q.value = params.get('q') || '';
            }
            if (active === request) status.textContent = 'Chargement impossible. Réessayez ou actualisez la page.';
        } finally {
            if (active === request) { request = null; box.removeAttribute('aria-busy'); }
        }
    }
    clear?.addEventListener('click', () => {
        choisirEtat('');
        filter.elements.q.value = '';
        filter.requestSubmit();
        filter.elements.q.focus();
    });
    filter?.addEventListener('change', event => {
        if (event.target.matches('input[type="radio"][name="statut"]')) filter.requestSubmit();
    });
    filter?.addEventListener('submit', e => {
        e.preventDefault();
        if (!saving) load(location.pathname+'?'+filters());
    });
    box.addEventListener('click', e => {
        if (e.target.closest('[data-dip-next]')) { e.preventDefault(); more(); }
    });
    document.addEventListener('submit', async e => {
        const form = e.target;
        if (!form.matches('[data-dip-lot],[data-dip-reply]')) return;
        e.preventDefault();
        if (saving || request) return;
        if (lot && filters() !== applied) {
            status.textContent = 'Actualisez la liste après avoir modifié les filtres.'; return;
        }
        saving = true;
        const button = form.querySelector('button');
        button.disabled = true;
        status.textContent = 'Traitement…';
        try {
            const res = await fetch(form.action, {method:'POST', body:new FormData(form), headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});
            const data = await res.json();
            if (!res.ok || res.redirected) {
                status.textContent = Object.values(data.errors || {}).flat().join(' ') || 'Opération refusée. Vérifiez votre dossier.';
                return;
            }
            if (lot) {
                const recap = document.querySelector('[data-dip-recap]');
                recap.hidden = false;
                recap.replaceChildren();
                for (const [id,msg] of Object.entries(data.resultats)) {
                    const line = document.createElement('p');
                    line.textContent = 'Dossier n° '+id+' — '+msg;
                    recap.append(line);
                }
                recap.scrollIntoView({block:'nearest'});
                await load(location.pathname+'?'+applied);
            } else {
                const row = form.closest('article');
                row.outerHTML = data.html;
                status.textContent = 'Suivi mis à jour.';
            }
        } catch { status.textContent = 'Réponse indisponible. Vérifiez le suivi avant de réessayer.'; }
        finally { saving = false; button.disabled = false; }
    });
    document.addEventListener('diplomes:actualiser',watch);
    document.addEventListener('diplomes:journal-charge',watch);
    watch();
})();
