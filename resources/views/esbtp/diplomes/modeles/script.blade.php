<script>
(() => {
    const zone = document.getElementById('dm-workspace');
    const resultat = document.getElementById('dm-result');
    const trouver = selecteur => zone.querySelector(selecteur);
    let occupe = false, modifie = false, fichier = null, observateur, suiteEnCours;
    const dire = (message, erreur = false) => {
        resultat.textContent = message;
        resultat.toggleAttribute('data-error', erreur);
        if (erreur) resultat.scrollIntoView({block: 'nearest'});
    };
    async function charger(url, formulaire = null) {
        const options = {
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            cache: 'no-store'
        };
        if (formulaire) {
            options.method = 'POST';
            options.body = new FormData(formulaire);
        }
        const reponse = await fetch(url, options);
        if (!reponse.ok || reponse.redirected) {
            const detail = await reponse.json().catch(() => ({}));
            throw new Error(Object.values(detail.errors || {}).flat().join('\n') || detail.message || 'Opération impossible. Vérifiez la session et réessayez.');
        }
        return reponse;
    }
    async function executer(action) {
        if (occupe) return;
        occupe = true;
        zone.setAttribute('aria-busy', 'true');
        zone.inert = true;
        try { await action(); }
        catch (e) { dire(e.message || 'Erreur de chargement.', true); }
        finally {
            occupe = false;
            zone.inert = false;
            zone.removeAttribute('aria-busy');
        }
    }
    function confirmer(question, libelle, action) {
        const carte = trouver('#dm-confirm');
        const origine = document.activeElement;
        trouver('#dm-question').textContent = question;
        trouver('#dm-accept').textContent = libelle;
        trouver('#dm-accept').onclick = () => { carte.hidden = true; action(); };
        trouver('#dm-cancel').onclick = () => { carte.hidden = true; origine?.focus(); };
        carte.hidden = false;
        carte.scrollIntoView({block: 'nearest'});
        trouver('#dm-cancel').focus({preventScroll: true});
    }
    function invalider() {
        trouver('#dm-confirm').hidden = true;
        modifie = true;
        zone.querySelectorAll('#dm-view button, #dm-publish button').forEach(b => b.disabled = true);
        trouver('#dm-frame').hidden = true;
        if (trouver('#dm-open')) trouver('#dm-open').hidden = true;
        trouver('#dm-empty').hidden = false;
        trouver('#dm-empty').textContent = 'Enregistrez les modifications avant de vérifier le nouvel aperçu.';
    }
    async function suite() {
        const bouton = trouver('#dm-more');
        if (!bouton || suiteEnCours || occupe) return;
        suiteEnCours = true;
        bouton.textContent = 'Chargement…';
        try {
            const donnees = await (await charger(bouton.dataset.url)).json();
            if (!bouton.isConnected) return;
            trouver('#dm-history').insertAdjacentHTML('beforeend', donnees.html);
            if (donnees.suite) {
                bouton.dataset.url = donnees.suite;
                bouton.textContent = 'Charger plus';
            } else bouton.remove();
        } catch (e) {
            observateur?.disconnect();
            bouton.textContent = 'Réessayer le chargement';
            dire(e.message, true);
        } finally { suiteEnCours = false; }
    }
    function suivreHistorique() {
        observateur?.disconnect();
        if (trouver('#dm-more') && 'IntersectionObserver' in window) {
            observateur = new IntersectionObserver(entries => {
                if (entries[0].isIntersecting) suite();
            });
            observateur.observe(trouver('#dm-more'));
        }
    }
    function liberer() {
        if (fichier) URL.revokeObjectURL(fichier);
        fichier = null;
    }
    async function ouvrir(url) {
        const html = await (await charger(url)).text();
        liberer();
        zone.innerHTML = html;
        modifie = false;
        history.replaceState(null, '', url);
        suivreHistorique();
    }
    async function apercu() {
        const formulaire = trouver('#dm-view');
        dire('Génération du brouillon…');
        const reponse = await charger(formulaire.action, formulaire);
        if (!reponse.headers.get('content-type')?.includes('application/pdf')) throw new Error('Aperçu PDF indisponible.');
        liberer();
        fichier = URL.createObjectURL(await reponse.blob());
        const cadre = trouver('#dm-frame'), lien = trouver('#dm-open');
        cadre.src = lien.href = fichier;
        cadre.hidden = lien.hidden = false;
        trouver('#dm-empty').hidden = true;
        if (trouver('#dm-publish')) trouver('#dm-publish button').disabled = false;
        dire('Aperçu prêt. Vérifiez le rendu avant toute publication.');
        trouver('#dm-preview').scrollIntoView({block: 'nearest'});
    }
    zone.addEventListener('input', event => {
        if (event.target.closest('#dm-form')) invalider();
    });
    zone.addEventListener('click', event => {
        const appliquer = event.target.closest('[data-dm-apply]');
        if (appliquer) {
            const form = appliquer.form;
            const selection = form.elements.namedItem('config[style]').selectedOptions[0];
            const preset = JSON.parse(selection.dataset.dmPreset);
            confirmer('Remplacer le titre, l’introduction, la mise en page, les couleurs et les champs visibles par le préréglage « ' + selection.textContent + ' » ?', 'Appliquer', () => {
                for (const [cle, valeur] of Object.entries(preset)) {
                    if (cle === 'champs') {
                        form.querySelectorAll('input[name="config[champs][]"]').forEach(champ => {
                            champ.checked = valeur.includes(champ.value);
                        });
                    } else {
                        form.elements.namedItem('config[' + cle + ']').value = valeur ?? '';
                    }
                }
                invalider();
                dire('Préréglage appliqué. Enregistrez et prévisualisez pour vérifier le résultat.');
                appliquer.focus();
            });
            return;
        }
        const lien = event.target.closest('[data-dm-link]'), bouton = event.target.closest('[data-dm-move]');
        if (lien && !event.ctrlKey && !event.metaKey) {
            event.preventDefault();
            const afficher = () => executer(async () => {
                dire('Chargement du modèle…');
                await ouvrir(lien.href);
                dire('');
                zone.scrollIntoView({block: 'start'});
            });
            if (modifie) confirmer('Quitter cette version sans enregistrer les modifications ?', 'Quitter sans enregistrer', afficher);
            else afficher();
        } else if (event.target.closest('#dm-more')) {
            event.preventDefault();
            suite();
        } else if (bouton) {
            const ligne = bouton.closest('.dm-order');
            const haut = bouton.dataset.dmMove === '-1';
            if (haut) ligne.previousElementSibling?.before(ligne);
            else ligne.nextElementSibling?.after(ligne);
            zone.querySelectorAll('.dm-order').forEach(element => {
                element.querySelector('[data-dm-move="-1"]').disabled = !element.previousElementSibling;
                element.querySelector('[data-dm-move="1"]').disabled = !element.nextElementSibling;
            });
            invalider();
        }
    });
    zone.addEventListener('submit', event => {
        event.preventDefault();
        const formulaire = event.target, publier = formulaire.id === 'dm-publish';
        const envoyer = () => executer(async () => {
            if (formulaire.id === 'dm-view') return apercu();
            dire(publier ? 'Publication…' : 'Enregistrement…');
            const donnees = await (await charger(formulaire.action, formulaire)).json();
            await ouvrir(donnees.url);
            if (!publier && event.submitter?.value === 'voir') await apercu();
            else dire('Version ' + donnees.version + (publier ? ' publiée.' : ' enregistrée en brouillon.'));
        });
        if (publier) confirmer('Utiliser cette version pour les prochains documents ?', 'Confirmer la publication', envoyer);
        else envoyer();
    });
    suivreHistorique();
    window.addEventListener('pagehide', liberer);
})();
</script>
