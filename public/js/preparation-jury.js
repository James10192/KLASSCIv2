(() => {
    const dialog = document.getElementById('prj-dialog');
    if (!dialog) return;
    document.body.append(dialog);
    const form = dialog.querySelector('form');
    const liste = dialog.querySelector('[data-prj-liste]');
    const etat = dialog.querySelector('[data-prj-etat]');
    const recherche = dialog.querySelector('#prj-recherche');
    const tout = dialog.querySelector('[data-prj-tout]');
    const annee = form.elements.annee_universitaire_id;
    const boutons = [...dialog.querySelectorAll('[data-prj-format]')];
    let chargee = null, ticket = 0, occupe = false;

    const cases = () => [...liste.querySelectorAll('input[type=checkbox]')];
    const visibles = () => cases().filter(c => !c.disabled && !c.closest('[data-prj-classe]').hidden);
    const dire = (texte, erreur = false) => { etat.textContent = texte; etat.classList.toggle('prj-etat--erreur', erreur); };
    const actualiser = () => {
        const n = cases().filter(c => c.checked).length;
        boutons.forEach(b => { b.disabled = occupe || n === 0; });
        tout.hidden = visibles().length < 2;
        tout.textContent = visibles().every(c => c.checked) ? 'Tout décocher' : 'Tout cocher';
        if (!occupe) dire(n ? n + (n > 1 ? ' semestres choisis.' : ' semestre choisi.') : '');
    };
    const message = async (reponse, defaut) => {
        const corps = await reponse.json().catch(() => ({}));
        return Object.values(corps.errors || {})[0]?.[0] || corps.message || defaut;
    };

    async function charger() {
        const numero = ++ticket;
        if (recherche && chargee !== annee.value) recherche.value = '';
        chargee = annee.value;
        liste.textContent = 'Chargement…';
        actualiser();
        try {
            const params = new URLSearchParams({annee_universitaire_id: chargee});
            if (dialog.dataset.classe) {
                params.set('classe_id', dialog.dataset.classe);
                params.set('semestre', dialog.dataset.semestre);
            }
            const reponse = await fetch(dialog.dataset.url + '?' + params, {headers: {Accept: 'application/json'}});
            if (!reponse.ok) throw Error(await message(reponse, 'Impossible de charger les classes. Réessayez.'));
            const html = await reponse.text();
            if (numero !== ticket) return;
            liste.innerHTML = html;
            if (recherche) filtrer();
            else actualiser();
        } catch (e) {
            if (numero !== ticket) return;
            chargee = null;
            liste.textContent = '';
            actualiser();
            dire(e.message, true);
        }
    }
    function filtrer() {
        const mots = recherche.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
        liste.querySelectorAll('[data-prj-classe]').forEach(l => { l.hidden = !mots.every(m => l.dataset.prjClasse.includes(m)); });
        actualiser();
    }
    async function telecharger(format) {
        occupe = true;
        actualiser();
        dire('Préparation du document…');
        let fin = ['', false];
        try {
            const reponse = await fetch(dialog.dataset.url + '/' + format + '?' + new URLSearchParams(new FormData(form)), {headers: {Accept: 'application/json'}});
            if (!reponse.ok) throw Error(await message(reponse, 'Le document n’a pas pu être préparé. Réessayez.'));
            const nom = /filename="?([^";]+)/.exec(reponse.headers.get('Content-Disposition') || '')?.[1] || 'preparation-jury';
            const lien = document.createElement('a');
            lien.href = URL.createObjectURL(await reponse.blob());
            lien.download = nom;
            lien.click();
            setTimeout(() => URL.revokeObjectURL(lien.href), 60000);
            fin = ['Document téléchargé.', false];
        } catch (e) { fin = [e.message, true]; }
        occupe = false;
        actualiser();
        dire(...fin);
    }

    document.addEventListener('click', e => {
        const bouton = e.target.closest('[data-prj-ouvrir]');
        if (!bouton) return;
        // Seul le registre est remplacé en AJAX. Le dialogue reste dans le body.
        const registre = bouton.dataset.prjOuvrir;
        if (registre && !dialog.dataset.classe && registre !== annee.value) {
            annee.value = registre;
            annee.dispatchEvent(new Event('change')); // Synchronise au-select et recharge une seule fois.
        }
        dialog.showModal();
        history.pushState({prj: true}, '');
        if (dialog.dataset.classe || chargee !== annee.value) charger();
    });
    dialog.querySelector('[data-prj-fermer]').addEventListener('click', () => dialog.close());
    // Le bouton Retour du téléphone ferme la fenêtre, il ne quitte pas la page.
    window.addEventListener('popstate', () => { if (dialog.open) dialog.close(); });
    dialog.addEventListener('close', () => { if (history.state?.prj) history.back(); });
    form.addEventListener('submit', e => e.preventDefault());
    annee.addEventListener('change', () => { if (chargee !== annee.value) charger(); });
    liste.addEventListener('change', actualiser);
    recherche?.addEventListener('input', filtrer);
    tout.addEventListener('click', () => {
        const cocher = !visibles().every(c => c.checked);
        visibles().forEach(c => { c.checked = cocher; });
        actualiser();
    });
    boutons.forEach(b => b.addEventListener('click', () => telecharger(b.dataset.prjFormat)));
})();
