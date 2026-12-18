<div class="dip-card d-print-none" id="registre-apercu" hidden>
    <div class="dip-line">
        <strong>Comparaison avec la pièce signée</strong>
        <div class="dip-actions">
            <a href="#" target="_blank" rel="noopener" data-original>Ouvrir dans un onglet</a>
            <button type="button" class="dip-btn secondary" data-fermer>Fermer</button>
        </div>
    </div>
    <p role="status" aria-live="polite"></p>
    <div data-contenu></div>
</div>
@push('scripts')
<script>
(() => {
    const lien = document.querySelector('[data-registre-preuve]');
    const panneau = document.getElementById('registre-apercu');
    if (!lien || !panneau || !window.fetch || !window.AbortController) return;
    const contenu = panneau.querySelector('[data-contenu]');
    const etat = panneau.querySelector('[role="status"]');
    const fermer = panneau.querySelector('[data-fermer]');
    panneau.querySelector('[data-original]').href = lien.href;
    let fichier, requete;
    const vider = () => {
        requete?.abort();
        contenu.replaceChildren();
        if (fichier) URL.revokeObjectURL(fichier);
        fichier = null;
        panneau.hidden = true;
        lien.setAttribute('aria-expanded', 'false');
    };
    fermer.addEventListener('click', () => { vider(); lien.focus(); });
    window.addEventListener('pagehide', vider);
    lien.addEventListener('click', async e => {
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        e.preventDefault();
        if (!panneau.hidden) { vider(); return; }
        requete = new AbortController();
        const signal = requete.signal;
        lien.setAttribute('aria-expanded', 'true');
        panneau.hidden = false;
        fermer.focus();
        etat.textContent = 'Vérification du justificatif…';
        try {
            const reponse = await fetch(lien.href, {signal, cache:'no-store'});
            if (!reponse.ok || reponse.redirected) throw new Error();
            const piece = await reponse.blob();
            if (signal.aborted) return;
            if (!['application/pdf', 'image/jpeg', 'image/png'].includes(piece.type)) throw new Error();
            fichier = URL.createObjectURL(piece);
            const pdf = piece.type === 'application/pdf';
            const vue = document.createElement(pdf ? 'iframe' : 'img');
            vue.title = 'Justificatif privé du dossier';
            vue.alt = vue.title;
            vue.style.cssText = 'width:100%;max-height:72vh;object-fit:contain;border:0';
            if (pdf) vue.style.height = '68vh';
            vue.src = fichier + (pdf ? lien.hash : '');
            contenu.replaceChildren(vue);
            etat.textContent = '';
        } catch (erreur) {
            if (!signal.aborted) etat.textContent = 'Aperçu indisponible. Vérifiez la pièce et les droits avant de valider.';
        }
    });
})();
</script>
@endpush
