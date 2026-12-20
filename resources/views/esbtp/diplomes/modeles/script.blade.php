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
    async function charger(url, formulaire = null, simulation = false) {
        const options = {
            headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'},
            cache: 'no-store'
        };
        if (formulaire) {
            options.method = 'POST';
            options.body = new FormData(formulaire);
            if (simulation) options.body.set('simulation', '1');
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
    function renseigner(champ, valeur) {
        champ.value = valeur ?? '';
        if (champ.tagName === 'SELECT') champ.dispatchEvent(new Event('change', {bubbles:true}));
    }
    function synchroniserLogo() {
        const modele = trouver('.dm-letterhead img');
        if (!modele) return;
        const champs = trouver('#dm-form').elements;
        modele.hidden = !champs.import_logo?.checked || Boolean(champs.logo?.files?.length);
        if (!modele.hidden && !modele.hasAttribute('src')) modele.src = trouver('.dm-school-logo').src;
    }
    synchroniserLogo();
    function invalider() {
        trouver('#dm-confirm').hidden = true;
        modifie = true;
        if (trouver('#dm-simulation')) trouver('#dm-simulation').hidden = true;
        zone.querySelectorAll('#dm-view button, #dm-publish button').forEach(b => b.disabled = true);
        trouver('#dm-frame').hidden = true;
        if (trouver('#dm-open')) trouver('#dm-open').hidden = true;
        trouver('#dm-empty').hidden = false;
        const champs = trouver('#dm-form').elements;
        zone.querySelectorAll('[data-dm-text]').forEach(texte => {
            const valeur = champs.namedItem('config[' + texte.dataset.dmText + ']').value;
            if (texte.textContent !== valeur) texte.textContent = valeur;
        });
        const format = champs.namedItem('config[format]');
        const orientation = champs.namedItem('config[orientation]');
        const feuille = trouver('.dm-sheet');
        feuille.dataset.format = format.value;
        feuille.dataset.border = champs.namedItem('config[bordure]').value;
        trouver('.dm-letterhead').dataset.position = champs.namedItem('config[position_logo]').value;
        synchroniserLogo();
        feuille.dataset.orientation = orientation.value;
        trouver('#dm-paper').textContent = [format, orientation].map(champ => champ.selectedOptions[0].textContent).join(' · ');
        trouver('#dm-hint').textContent = 'Enregistrez les modifications avant de vérifier le nouvel aperçu.';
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
    let documentPdf = null;
    function liberer() {
        documentPdf?.destroy();
        documentPdf = null;
        if (fichier) URL.revokeObjectURL(fichier);
        fichier = null;
    }
    async function ouvrir(url) {
        const html = await (await charger(url)).text();
        liberer();
        zone.innerHTML = html;
        synchroniserLogo();
        modifie = false;
        history.replaceState(null, '', url);
        suivreHistorique();
    }
    async function afficherPage(numero) {
        const page = await documentPdf.getPage(numero);
        const canvas = trouver('#dm-frame canvas');
        const viewport = page.getViewport({scale: 2});
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({canvasContext: canvas.getContext('2d'), viewport}).promise;
        page.cleanup();
        const total = documentPdf.numPages;
        trouver('#dm-page').textContent = numero + ' / ' + total;
        for (const [id, cible] of [['#dm-prev',numero-1],['#dm-next',numero+1]]) {
            const bouton = trouver(id);
            bouton.hidden = total === 1;
            bouton.disabled = cible < 1 || cible > total;
            bouton.onclick = () => executer(() => afficherPage(cible));
        }
        const agrandir = trouver('#dm-expand');
        agrandir.hidden = !document.fullscreenEnabled;
        agrandir.onclick = () => document.fullscreenElement ? document.exitFullscreen() : trouver('#dm-frame').requestFullscreen();
        trouver('#dm-frame').scrollTop = 0;
    }
    async function apercu(simulation = false) {
        const test = trouver('#dm-simulation');
        if (test) test.hidden = true;
        const formulaire = trouver('#dm-view');
        dire('Génération du brouillon…');
        const reponse = await charger(formulaire.action, formulaire, simulation);
        if (!reponse.headers.get('content-type')?.includes('application/pdf')) throw new Error('Aperçu PDF indisponible.');
        liberer();
        const pdf = await reponse.blob();
        fichier = URL.createObjectURL(pdf);
        const cadre = trouver('#dm-frame'), lien = trouver('#dm-open');
        lien.href = fichier;
        lien.hidden = false;
        cadre.hidden = true;
        const vide = trouver('#dm-hint');
        trouver('#dm-empty').hidden = false;
        vide.hidden = false;
        vide.textContent = 'Rendu du PDF…';
        try {
            const base = @json(asset('vendor/pdfjs-4.10.38')) + '/';
            const pdfjs = await import(base + 'pdf.min.js');
            pdfjs.GlobalWorkerOptions.workerSrc = base + 'pdf.worker.min.js';
            documentPdf = await pdfjs.getDocument({
                data: await pdf.arrayBuffer(), isEvalSupported: false
            }).promise;
            await afficherPage(1);
        } catch (e) {
            vide.textContent = 'Lecteur indisponible. Téléchargez le PDF pour le consulter.';
            throw new Error(vide.textContent);
        }
        cadre.hidden = false;
        trouver('#dm-empty').hidden = true;
        if (trouver('#dm-publish')) trouver('#dm-publish button').disabled = simulation;
        if (test && simulation && reponse.headers.get('X-Simulation-Cev')) {
            test.href = reponse.headers.get('X-Simulation-Cev');
            test.hidden = false;
        }
        dire('Aperçu prêt. Vérifiez le rendu avant toute publication.');
        trouver('#dm-preview').scrollIntoView({block: 'nearest'});
    }
    zone.addEventListener('input', event => {
        if (event.target.closest('#dm-form')) {
            const champ = event.target;
            const choix = /^(import|retirer)_(logo|signature)$/.exec(champ.name);
            if (choix && champ.checked) {
                const autre = champ.form.elements.namedItem((choix[1] === 'import' ? 'retirer_' : 'import_') + choix[2]);
                if (autre) autre.checked = false;
            }
            invalider();
        }
    });
    zone.addEventListener('click', event => {
        const raccourci = event.target.closest('[data-dm-jump]');
        if (raccourci) {
            const cible = trouver('#' + raccourci.dataset.dmJump);
            if (cible.closest('details')) cible.closest('details').open = true;
            cible.scrollIntoView({block:'start'});
            cible.focus({preventScroll:true});
            return;
        }
        const identite = event.target.closest('[data-dm-identity]');
        if (identite) {
            const form = identite.form;
            confirmer('Reprendre le nom, le sous-titre, les couleurs, le logo disponible, les coordonnées du signataire et le filigrane de l’établissement ? Les fichiers de signature restent inchangés.', 'Reprendre', () => {
                for (const [cle, valeur] of Object.entries(JSON.parse(identite.dataset.dmIdentity))) {
                    const champ = form.elements.namedItem('config[' + cle + ']');
                    if (champ) renseigner(champ, valeur);
                }
                if (form.elements.import_logo) {
                    form.elements.import_logo.checked = true;
                    if (form.elements.retirer_logo) form.elements.retirer_logo.checked = false;
                }
                invalider();
                dire('Paramètres repris. Vérifiez le brouillon avant publication.');
                identite.focus();
            });
            return;
        }
        const appliquer = event.target.closest('[data-dm-apply]');
        if (appliquer) {
            const form = appliquer.form;
            const selection = form.elements.namedItem('config[style]').selectedOptions[0];
            const preset = JSON.parse(appliquer.dataset.dmPresets)[selection.value];
            confirmer('Remplacer le titre, l’introduction, la mise en page et les champs visibles par le préréglage « ' + selection.textContent + ' » ?', 'Appliquer', () => {
                for (const [cle, valeur] of Object.entries(preset)) {
                    if (cle === 'champs') {
                        form.querySelectorAll('input[name="config[champs][]"]').forEach(champ => {
                            champ.checked = valeur.includes(champ.value);
                        });
                    } else {
                        renseigner(form.elements.namedItem('config[' + cle + ']'), valeur);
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
                zone.querySelector('.dm-tabs [aria-current]')?.focus({preventScroll: true});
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
            if (formulaire.id === 'dm-view') return apercu(event.submitter?.name === 'simulation');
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
