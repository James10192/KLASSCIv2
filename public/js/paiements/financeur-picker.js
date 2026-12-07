/* Choix de l'organisme financeur (composant Blade financeur-select).
 *
 * Tout passe par délégation sur le document : le composant marche aussi dans
 * une modale déplacée en fin de page ou un fragment injecté après coup. Il
 * suffit qu'il partage le formulaire du champ de mode. La liste d'une modale
 * n'est lue qu'à son ouverture : une page de paiements en contient une par ligne. */
(() => {
    'use strict';
    if (window.__financeurPicker) return;
    window.__financeurPicker = true;

    const MODES = '[name="mode_paiement"], [name="mab_mode"], [name="psm_mode"]';
    const PORTEE = 'form, [data-mab-cfg]';
    const LIMITE = 30;
    const etats = new WeakMap();

    const etatDe = root => {
        if (!etats.has(root)) etats.set(root, { tour: 0, minuterie: null });
        return etats.get(root);
    };
    const selectDe = root => root.querySelector('select');
    const dire = (root, texte) => { root.querySelector('[data-financeur-status]').textContent = texte; };

    async function charger(root) {
        const etat = etatDe(root);
        const tour = ++etat.tour;
        const select = selectDe(root);
        const recherche = root.querySelector('[data-financeur-search]');
        const choisi = select.value || root.dataset.selected || '';
        const url = new URL(root.dataset.url, window.location.origin);
        if (recherche.value.trim()) url.searchParams.set('q', recherche.value.trim());
        if (/^[1-9]\d*$/.test(choisi)) url.searchParams.set('selected', choisi);
        dire(root, 'Recherche…');
        try {
            const reponse = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!reponse.ok) throw new Error('refus');
            const { results = [] } = await reponse.json();
            if (tour !== etat.tour) return;

            const options = results.map(r => new Option(String(r.label), String(r.id)));
            // Un versement déjà rattaché garde son organisme, même archivé.
            if (choisi && choisi === root.dataset.selected && root.dataset.nom && !results.some(r => String(r.id) === choisi)) {
                options.unshift(new Option(root.dataset.nom, choisi));
            }
            const vide = new Option('Sélectionner un organisme', '');
            vide.dataset.placeholder = '1';
            select.replaceChildren(vide, ...options);
            select.value = options.some(o => o.value === choisi) ? choisi : '';
            select.dispatchEvent(new Event('change', { bubbles: true }));
            // La recherche serveur n'apparaît que si la première page déborde.
            if (results.length >= LIMITE) recherche.hidden = false;
            dire(root, options.length ? '' : 'Aucun organisme actif trouvé. Ajoutez-le dans le catalogue des organismes financeurs.');
        } catch (e) {
            if (tour === etat.tour) dire(root, 'Liste indisponible. Changez de mode puis revenez pour réessayer.');
        }
    }

    function basculer(root, actif) {
        if (root.hidden === !actif) return;
        root.hidden = !actif;
        if (actif) {
            charger(root);
            return;
        }
        etatDe(root).tour++;
        const select = selectDe(root);
        select.value = '';
        select.dispatchEvent(new Event('change', { bubbles: true }));
        dire(root, '');
    }

    function suivre(champ) {
        const portee = champ.closest(PORTEE);
        const root = portee && portee.querySelector('[data-financeur-picker]');
        if (root) basculer(root, (champ.dataset.canon || champ.value) === 'prise_en_charge');
    }

    document.addEventListener('change', event => {
        if (!event.target.matches || !event.target.matches(MODES)) return;
        suivre(event.target);
        // Sur téléphone, le bouton d'encaissement cachait le champ qui vient d'apparaître.
        event.target.closest(PORTEE)?.querySelector('[data-financeur-picker]:not([hidden])')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    });

    document.addEventListener('input', event => {
        const root = event.target.matches && event.target.matches('[data-financeur-search]')
            && event.target.closest('[data-financeur-picker]');
        if (!root) return;
        const etat = etatDe(root);
        clearTimeout(etat.minuterie);
        etat.minuterie = setTimeout(() => charger(root), 250);
    });

    // En capture : avant les envois AJAX et les verrous anti double clic.
    document.addEventListener('submit', event => {
        const root = event.target.querySelector && event.target.querySelector('[data-financeur-picker]:not([hidden])');
        if (!root || selectDe(root).value || selectDe(root).matches(':disabled')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        dire(root, 'Sélectionnez un organisme financeur.');
        root.querySelector('.au-select-trigger')?.focus();
    }, true);

    const relire = zone => zone.querySelectorAll(MODES).forEach(champ => {
        if (champ.type !== 'radio' || champ.checked) suivre(champ);
    });
    document.addEventListener('show.bs.modal', event => relire(event.target));
    // Feuilles mobiles : leur contenu n'existe qu'une fois Alpine passé.
    window.addEventListener('m-sheet:open', () => setTimeout(() => document.querySelectorAll('.m-sheet').forEach(relire), 50));

    const initialiser = () => document.querySelectorAll('form, [data-mab-cfg]').forEach(zone => {
        if (!zone.closest('.modal, .m-sheet')) relire(zone);
    });
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialiser, { once: true });
    else initialiser();
})();
