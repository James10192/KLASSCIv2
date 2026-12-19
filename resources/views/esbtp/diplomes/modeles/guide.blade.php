<dialog id="dm-guide" aria-labelledby="dm-guide-title">
    <h2 id="dm-guide-title">Préparer un modèle</h2>
    <div aria-live="polite" aria-atomic="true">
        <p class="dm-muted" data-progress></p>
        <div data-content></div>
    </div>
    <div class="dm-actions">
        <button type="button" class="btn-acasi secondary" data-close>Quitter</button>
        <button type="button" class="btn-acasi secondary" data-prev>Retour</button>
        <button type="button" class="btn-acasi primary" data-next>Suivant</button>
    </div>
</dialog>
<script>
(() => {
    const root = document.getElementById('dm-root');
    const dialog = root.querySelector('#dm-guide');
    const progress = dialog.querySelector('[data-progress]');
    const content = dialog.querySelector('[data-content]');
    const prev = dialog.querySelector('[data-prev]');
    const next = dialog.querySelector('[data-next]');
    const steps = [
        ['.dm-tabs', 'Choisir le document', 'Sélectionnez une attestation ou le procès-verbal. Enregistrez vos modifications avant de changer de modèle.'],
        ['.dm-identity', 'Vérifier l’établissement', 'Vérifiez le nom et les couleurs. « Reprendre les paramètres » rétablit les valeurs de votre établissement.'],
        ['#dm-form [name="config[titre]"]', 'Renseigner les textes', 'Adaptez le titre et les mentions. Complétez les champs marqués d’un astérisque avant publication.'],
        ['#dm-form [name="config[signataire]"]', 'Contrôler la signature', 'Vérifiez le nom et la fonction du signataire ainsi que les images du document.'],
        ['#dm-form .dm-actions', 'Enregistrer la version', 'Enregistrez un brouillon pour le reprendre plus tard ou choisissez « Enregistrer et prévisualiser » pour examiner le PDF.'],
        ['#dm-preview h2', 'Relire le PDF', 'Contrôlez les marges, les textes et la signature sur les données fictives de l’aperçu.'],
        ['#dm-view [name="simulation"]', 'Tester le CEV', 'Scannez le QR du PDF de simulation. Ce contrôle fictif ne certifie aucun diplôme.'],
        ['#dm-publish', 'Publier le modèle', 'Confirmez la publication uniquement après relecture. Les originaux déjà émis restent inchangés.'],
        ['#dm-history', 'Retrouver une version', 'Ouvrez un brouillon ou enregistrez une copie d’une ancienne publication pour la modifier.'],
    ];
    let active, route, index;
    const clear = () => active?.classList.remove('dm-highlight');
    const describe = ([,title,text]) => {
        const heading = document.createElement('strong');
        const body = document.createElement('p');
        heading.textContent = title;
        body.textContent = text;
        content.append(heading, body);
    };
    function show(i) {
        clear();
        index = i;
        active = root.querySelector(route[i][0]);
        if (!active) return dialog.close();
        content.replaceChildren();
        describe(route[i]);
        progress.textContent = 'Étape ' + (i + 1) + ' sur ' + route.length;
        prev.disabled = i === 0;
        next.textContent = i + 1 === route.length ? 'Terminer' : 'Suivant';
        active.classList.add('dm-highlight');
        active.scrollIntoView({block:'center',behavior:'instant'});
        if (prev.disabled) next.focus({preventScroll:true});
    }
    root.querySelector('[data-page-tour-open]').onclick = () => {
        const history = root.querySelector('#dm-history');
        if (history && !history.querySelector('.dm-version')) {
            const demo = document.createElement('div');
            demo.dataset.tourDemo = '';
            demo.textContent = 'Exemple du guide · Version 1 · Brouillon';
            history.append(demo);
        }
        route = steps.filter(([selector]) => root.querySelector(selector)?.getClientRects().length);
        dialog.classList.add('dm-tour');
        progress.hidden = prev.hidden = next.hidden = false;
        dialog.showModal();
        if (route.length) show(0);
        else dialog.close();
    };
    root.querySelector('[data-page-help-open]').onclick = () => {
        content.replaceChildren();
        steps.filter(([selector]) => root.querySelector(selector)?.getClientRects().length).forEach(describe);
        progress.hidden = prev.hidden = next.hidden = true;
        dialog.showModal();
        dialog.scrollTop = 0;
    };
    prev.onclick = () => show(index - 1);
    next.onclick = () => index + 1 === route.length ? dialog.close() : show(index + 1);
    dialog.querySelector('[data-close]').onclick = () => dialog.close();
    dialog.onclose = () => {
        clear();
        dialog.classList.remove('dm-tour');
        root.querySelector('[data-tour-demo]')?.remove();
    };
})();
</script>
