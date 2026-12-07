(() => {
    const root = document.getElementById('of-catalogue');
    if (!root) return;
    const filters = root.querySelector('[data-of-filter]');
    const results = root.querySelector('[data-of-results]');
    const status = root.querySelector('[data-of-status]');
    let controller = null, serial = 0, mutating = false, timer = null;
    let effacer = null;
    const message = (text, error = false) => {
        clearTimeout(effacer);
        status.textContent = text;
        status.classList.toggle('ofi-message--erreur', error);
        if (text) effacer = setTimeout(() => { status.textContent = ''; }, error ? 8000 : 3500);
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
            controller = null;
            observe();
        } catch (e) {
            if (e.name !== 'AbortError' && ticket === serial) message(e.message || 'Erreur réseau. Réessayez.', true);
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

    // Fenêtres : une par geste, remplies depuis la fiche de la carte.
    const fenetre = nom => root.querySelector(`[data-of-dialog="${nom}"]`);
    const dans = (dialog, nom) => dialog.querySelector(`[data-of-${nom}]`);
    let propose = '';
    const gestes = {
        creer: () => remplirFiche(null),
        modifier: fiche => remplirFiche(fiche),
        statut: fiche => {
            const dialog = fenetre('statut');
            preparer(dialog, 'PATCH', fiche.id);
            dialog.querySelector('[name="is_active"]').value = fiche.is_active ? '0' : '1';
            dans(dialog, 'titre').textContent = `${fiche.is_active ? 'Archiver' : 'Réactiver'} ${fiche.nom} ?`;
            dans(dialog, 'texte').textContent = fiche.is_active
                ? 'Il ne sera plus proposé à la caisse. Ses versements et ses reçus restent inchangés.'
                : 'Il sera de nouveau proposé à la caisse.';
            dans(dialog, 'valider').textContent = fiche.is_active ? 'Archiver' : 'Réactiver';
            return dialog;
        },
        voir: fiche => {
            const dialog = fenetre('voir');
            dans(dialog, 'titre').textContent = fiche.nom;
            dialog.querySelectorAll('[data-of-champ]').forEach(e => { e.textContent = fiche[e.dataset.ofChamp] || '—'; });
            return dialog;
        },
    };
    function preparer(dialog, methode, id) {
        const form = dialog.querySelector('form');
        form.reset();
        form.dataset.methode = methode;
        form.action = id ? form.dataset.modification.replace(/\/0(?=\/|$)/, `/${id}`) : form.dataset.creation;
        dans(dialog, 'erreur').hidden = true;
        return form;
    }
    function remplirFiche(fiche) {
        const dialog = fenetre('fiche');
        // Fermée par erreur, la fenêtre garde sa saisie ; « Annuler » et le succès l'effacent.
        const cle = String(fiche?.id ?? 'nouveau');
        if (dialog.dataset.brouillon === cle) return dialog;
        dialog.dataset.brouillon = cle;
        const form = preparer(dialog, fiche ? 'PUT' : 'POST', fiche?.id);
        propose = '';
        for (const champ of form.querySelectorAll('.ofi-corps [name]')) champ.value = fiche?.[champ.name] ?? '';
        form.elements.code.disabled = !!fiche;
        dans(dialog, 'plus').open = !!fiche && ['responsable', 'telephone', 'email', 'adresse', 'observations'].some(c => fiche[c]);
        dans(dialog, 'titre').textContent = fiche ? `Modifier ${fiche.nom}` : 'Nouvel organisme';
        dans(dialog, 'valider').textContent = fiche ? 'Enregistrer' : 'Créer';
        return dialog;
    }
    root.addEventListener('click', e => {
        const bouton = e.target.closest('[data-of-ouvrir]');
        if (bouton) {
            const carte = bouton.closest('[data-of-fiche]');
            const dialog = gestes[bouton.dataset.ofOuvrir](carte ? JSON.parse(carte.dataset.ofFiche) : null);
            clearTimeout(timer);
            dialog.showModal();
            history.pushState({ofi: true}, '');
            dialog.querySelector('#ofi-nom')?.focus();
        }
        const fond = e.target.matches('[data-of-dialog]') && !e.target.querySelector('form');
        if ((e.target.closest('[data-of-fermer]') || fond) && !mutating) {
            const dialog = e.target.closest('dialog');
            if (e.target.closest('[data-of-annuler]')) delete dialog.dataset.brouillon;
            dialog.close();
        }
    });
    // Retour du téléphone : ferme la fenêtre, ne quitte pas la page.
    window.addEventListener('popstate', () => {
        if (mutating) history.pushState({ofi: true}, '');
        else root.querySelector('dialog[open]')?.close();
    });
    root.addEventListener('close', () => { if (history.state?.ofi) history.back(); }, true);
    root.addEventListener('cancel', e => { if (mutating) e.preventDefault(); }, true);

    function placerCarte(html) {
        const carte = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-of-id]');
        const ancienne = results.querySelector(`[data-of-id="${carte.dataset.ofId}"]`);
        const filtre = new FormData(filters).get('actif');
        const visible = !filtre || (filtre === '1') === JSON.parse(carte.dataset.ofFiche).is_active;
        if (ancienne) visible ? ancienne.replaceWith(carte) : ancienne.remove();
        else if (visible) results.querySelector('[data-of-rows]').prepend(carte);
        const total = results.querySelector('[data-of-total]');
        total.textContent = Number(total.textContent) + (visible ? 1 : 0) - (ancienne ? 1 : 0);
        results.querySelector('[data-of-vide]').hidden = Number(total.textContent) > 0;
        const fiche = fenetre('fiche');
        if (fiche?.dataset.brouillon === carte.dataset.ofId) delete fiche.dataset.brouillon;
        // Une ligne de moins décale les pages suivantes : on repart de la première.
        if (ancienne && !visible && results.querySelector('[data-of-next]')) load(filterUrl());
        if (visible) carte.querySelector('[data-of-ouvrir]').focus({preventScroll: !!ancienne});
    }
    root.addEventListener('submit', async e => {
        const form = e.target.closest('[data-of-form]');
        if (!form) return;
        e.preventDefault();
        if (mutating) return;
        mutating = true;
        clearTimeout(timer);
        const dialog = form.closest('dialog');
        const erreur = dans(dialog, 'erreur');
        const boutons = form.querySelectorAll('button');
        const corps = new FormData(form);
        if (form.dataset.methode !== 'POST') corps.append('_method', form.dataset.methode);
        erreur.hidden = true;
        boutons.forEach(b => { b.disabled = true; });
        try {
            const res = await fetch(form.action, {method:'POST', body:corps, headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.html) throw Error(Object.values(data.errors || {}).flat().join(' ') || data.message || 'Enregistrement refusé. Réessayez.');
            delete dialog.dataset.brouillon;
            dialog.close();
            placerCarte(data.html);
            message(data.message);
        } catch (err) {
            erreur.textContent = err instanceof TypeError ? 'Connexion interrompue. Réessayez.' : err.message;
            erreur.hidden = false;
            erreur.scrollIntoView({block: 'nearest'});
        } finally {
            mutating = false;
            boutons.forEach(b => { b.disabled = false; });
            observe();
        }
    });
    // Le code suit le nom tant que personne ne l'a retouché.
    root.querySelector('#ofi-nom')?.addEventListener('input', e => {
        const code = e.target.form.elements.code;
        if (code.disabled || code.value !== propose) return;
        code.value = propose = e.target.value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
            .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 80).replace(/_+$/, '');
    });
    observe();
})();
