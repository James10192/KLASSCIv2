document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('preparationDocumentModal');
    if (!modal || !window.bootstrap) return;
    const contenu = modal.querySelector('[data-preparation-content]');
    const message = modal.querySelector('[data-preparation-message]');
    const lien = modal.querySelector('[data-preparation-lien]');
    let courant = null;
    let generation = 0;
    let envoi = false;
    const afficher = (texte, erreur = false) => {
        message.className = texte ? 'alert ' + (erreur ? 'alert-warning' : 'alert-info') : '';
        message.textContent = texte;
    };
    const charger = async (url, confirmation = '') => {
        const id = ++generation;
        courant = url;
        lien.href = url;
        contenu.replaceChildren();
        afficher('Chargement de la préparation…');
        const adresse = new URL(url, window.location.href);
        adresse.searchParams.set('integre', '1');
        try {
            const r = await fetch(adresse, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}});
            if (!r.ok || r.redirected) throw new Error('Préparation indisponible ou accès refusé.');
            const data = await r.json();
            if (typeof data.html !== 'string') throw new Error('Réponse invalide.');
            if (id !== generation) return;
            contenu.innerHTML = data.html;
            afficher(confirmation);
        } catch (e) {
            if (id === generation) afficher('Préparation indisponible. Vous pouvez ouvrir la page dédiée.', true);
        }
    };
    document.querySelectorAll('[data-preparation-document]').forEach(a => a.addEventListener('click', e => {
        if (envoi || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        bootstrap.Modal.getOrCreateInstance(modal).show();
        charger(a.href);
    }));
    modal.addEventListener('hidden.bs.modal', () => {
        generation++;
        courant = null;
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
            if (id === generation) afficher(e.message || 'Enregistrement indisponible.', true);
        } finally {
            envoi = false;
            boutons.forEach(b => b.disabled = false);
        }
    });
});
