/* Actualise les formulaires d'authentification sans réveiller les onglets masqués. */
(function () {
    'use strict';
    const url = document.currentScript.dataset.url;
    const intervalle = 30 * 60 * 1000;
    const delaiMax = 5000;
    let derniereTentative = Date.now();
    let enCours = null;
    let soumission = null;
    let reprise = null;

    function estDue() {
        return Date.now() - derniereTentative >= intervalle;
    }

    function actualiser() {
        if (enCours) return enCours;
        if (!estDue()) return Promise.resolve();
        derniereTentative = Date.now();
        const controle = new AbortController();
        const echeance = setTimeout(() => controle.abort(), delaiMax);
        enCours = fetch(url, {
            signal: controle.signal,
            headers: {Accept: 'application/json'},
            credentials: 'same-origin',
            cache: 'no-store',
        }).then(async function (response) {
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (typeof data.token !== 'string' || !data.token) throw new Error('Jeton absent');
            document.querySelectorAll('input[name="_token"]').forEach(function (input) {
                input.value = data.token;
            });
            const meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.setAttribute('content', data.token);
        }).catch(function (error) {
            // Pas de relance en boucle, notamment après un 429. Le formulaire
            // garde son jeton précédent et la validation serveur reste active.
            console.warn('Actualisation du formulaire indisponible', error.message);
        }).finally(function () {
            clearTimeout(echeance);
            enCours = null;
        });
        return enCours;
    }

    function siVisible() {
        if (document.visibilityState === 'visible' && estDue()) actualiser();
    }

    setInterval(siVisible, intervalle);
    document.addEventListener('visibilitychange', siVisible);
    window.addEventListener('pageshow', siVisible);

    // Une soumission explicite peut arriver juste après le retour à l'onglet.
    // Attendre le GET déjà lancé avant le premier POST, jamais rejouer un POST.
    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (reprise === form || !form.querySelector('input[name="_token"]')) return;
        if (soumission) {
            event.preventDefault();
            return;
        }
        if (!enCours && !estDue()) return;
        event.preventDefault();
        soumission = form;
        const submitter = event.submitter;
        actualiser().then(function () {
            if (!form.isConnected) return;
            reprise = form;
            try {
                if (submitter && submitter.form === form) form.requestSubmit(submitter);
                else form.requestSubmit();
            } finally {
                reprise = null;
            }
        }).finally(function () {
            soumission = null;
        });
    }, true);
})();
