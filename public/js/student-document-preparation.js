document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('preparationDocumentModal');
    const root = modal || document.querySelector('[data-document-page]');
    if (!root || (modal && !window.bootstrap)) return;
    const contenu = root.querySelector('[data-preparation-content]');
    const message = root.querySelector('[data-preparation-message]');
    const lien = root.querySelector('[data-preparation-lien]');
    const retry = root.querySelector('[data-preparation-retry]');
    const skeleton = '<div class="kd-skeleton" aria-hidden="true"><div class="kd-skeleton-head"><span></span><span></span></div><span class="kd-skeleton-tabs"></span><span class="kd-skeleton-line"></span><div class="kd-skeleton-grid"><span></span><span></span></div><div class="kd-skeleton-actions"><span></span><span></span></div></div>';
    let courant = modal ? null : location.href;
    let last = contenu.querySelector('[data-selection]')?.dataset.selection;
    let opener;
    let pending;
    let generation = 0;
    let envoi = false;
    let intent = 'prepare';
    const afficher = (texte, erreur = false) => {
        message.className = texte ? 'alert ' + (erreur ? 'alert-warning' : 'alert-info') : '';
        message.textContent = texte;
    };
    const charger = async (url, confirmation = '', focus = '') => {
        const id = ++generation;
        courant = url;
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        const timer = setTimeout(() => controller.abort(), 20000);
        if (lien) lien.href = url;
        if (retry) retry.hidden = true;
        contenu.setAttribute('aria-busy', 'true');
        contenu.innerHTML = skeleton;
        afficher('Vérification du dossier…');
        const adresse = new URL(url, window.location.href);
        const fragment = Boolean(modal) || root.dataset.fragment === '1';
        if (fragment) adresse.searchParams.set('integre', '1');
        try {
            const r = await fetch(adresse, {signal: controller.signal, credentials: 'same-origin', cache: 'no-store', headers: {'Accept': fragment ? 'application/json' : 'text/html', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!r.ok || r.redirected) {
                const detail = fragment && !r.redirected ? await r.json().catch(() => ({})) : {};
                throw new Error(detail.message || 'Préparation indisponible ou accès refusé.');
            }
            const html = fragment ? (await r.json()).html
                : new DOMParser().parseFromString(await r.text(), 'text/html')
                    .querySelector('[data-document-page] [data-preparation-content]')?.innerHTML;
            if (typeof html !== 'string') throw new Error('Réponse invalide.');
            if (id !== generation) return;
            contenu.innerHTML = html;
            const selected = contenu.querySelector('[data-selection]')?.dataset.selection;
            if (selected) {
                last = selected;
                adresse.searchParams.set('inscription_id', last);
            }
            adresse.searchParams.delete('integre');
            courant = adresse.href;
            if (lien) lien.href = courant;
            if (!modal) history.replaceState(history.state, '', courant);
            const target = [...contenu.querySelectorAll('[data-context]')].find(a => a.dataset.context === focus);
            const action = intent !== 'prepare' ? contenu.querySelector('a[data-pdf-action="' + intent + '"]') : null;
            (target || action || (intent !== 'prepare' ? contenu.querySelector('[data-document-status]') : null))?.focus({preventScroll:true});
            afficher(confirmation);
        } catch (e) {
            if (id === generation) {
                contenu.replaceChildren();
                afficher(e.name === 'AbortError' ? 'La vérification a expiré. Réessayez.' : (e.message || 'Préparation indisponible.'), true);
                if (retry) retry.hidden = false;
            }
        } finally {
            clearTimeout(timer);
            if (id === generation) contenu.removeAttribute('aria-busy');
        }
    };
    retry?.addEventListener('click', () => { if (courant && !envoi) charger(courant); });
    contenu.addEventListener('change', e => {
        if (!e.target.matches('[data-kd-inscription]') || envoi) return;
        const lienChoisi = [...contenu.querySelectorAll('a.kd-card')].find(
            a => a.dataset.context === 'ligne-' + e.target.value
        );
        if (lienChoisi) charger(lienChoisi.href, '', lienChoisi.dataset.context);
    });
    contenu.addEventListener('click', e => {
        const a = e.target.closest('a[data-context]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (envoi) return;
        const url = new URL(a.href);
        if (last && a.dataset.context === 'attestation') url.searchParams.set('inscription_id', last);
        charger(url.href, '', a.dataset.context);
    });
    if (modal) document.querySelectorAll('[data-preparation-document]').forEach(a => a.addEventListener('click', e => {
        if (envoi || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        opener = a;
        intent = a.dataset.pdfIntent || 'prepare';
        const toggle = a.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
        if (toggle) bootstrap.Dropdown.getInstance(toggle)?.hide();
        bootstrap.Modal.getOrCreateInstance(modal).show();
        const url = new URL(a.href);
        if (last && a.dataset.preparationDocument === 'attestation') url.searchParams.set('inscription_id', last);
        charger(url.href);
    }));
    modal?.addEventListener('hidden.bs.modal', () => {
        generation++;
        pending?.abort();
        contenu.removeAttribute('aria-busy');
        opener?.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]')?.focus();
        courant = null;
        intent = 'prepare';
        if (retry) retry.hidden = true;
        contenu.replaceChildren();
        afficher('');
    });
    contenu.addEventListener('submit', async e => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        e.preventDefault();
        if (envoi || !courant) return;
        const id = generation;
        const url = courant;
        envoi = true;
        const boutons = [...form.querySelectorAll('button[type="submit"]')];
        boutons.forEach(b => b.disabled = true);
        try {
            const r = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, body: new FormData(form)});
            const data = await r.json();
            if (!r.ok || r.redirected) throw new Error(data.message || 'Enregistrement refusé.');
            if (id === generation) await charger(url, data.message || 'Enregistré.');
        } catch (e) {
            if (id === generation) afficher(e instanceof SyntaxError ? "Réponse inattendue. Vérifiez votre session." : e.message || 'Enregistrement indisponible.', true);
        } finally {
            envoi = false;
            boutons.forEach(b => b.disabled = false);
        }
    });
});
