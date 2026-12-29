// Les catalogues ne contiennent que les classes de l'année autorisées par le serveur.
window.juryIndex = function (classes) {
    let parcours, requete = 0;
    const lire = (form, nom) => form.elements.namedItem(nom)?.value || '';

    // Le composant au-select observe la liste native. Le changement local non
    // bouillonnant synchronise son libellé sans relancer une requête de filtre.
    function choisir(select, valeur) {
        if (!select) return;
        select.value = valeur || '';
        if (select.selectedIndex < 0) select.value = '';
        select.dispatchEvent(new Event('change'));
    }

    function remplacer(select, options, valeur) {
        select.replaceChildren(select.options[0], ...options.map(o => new Option(o.name, o.id)));
        choisir(select, valeur);
    }

    return {
        annee: null, chargement: false, erreurListe: '', erreur: '', envoi: false, classeRequise: false,

        init() {
            this.$nextTick(() => {
                const form = this.$refs.filtres;
                this.annee = lire(form, 'annee_universitaire_id');
                parcours = Array.from(form.elements.parcours_id.options).slice(1)
                    .map(o => ({id: o.value, name: o.text}));
                this.cascade(form);
                const url = new URL(location.href);
                if (url.searchParams.get('nouveau') === '1' && this.$refs.creation) {
                    url.searchParams.delete('nouveau');
                    history.replaceState(history.state, '', url);
                    this.ouvrir();
                }
            });
        },

        cascade(form, source = form) {
            const dep = lire(source, 'departement_id');
            const parcoursId = lire(source, 'parcours_id');
            const classeId = lire(source, 'classe_id');
            const disponibles = classes.filter(c => !dep || String(c.departement) === dep);
            const ids = new Set(disponibles.map(c => String(c.parcours)));
            remplacer(form.elements.parcours_id, dep ? parcours.filter(p => ids.has(p.id)) : parcours, parcoursId);
            const p = lire(form, 'parcours_id');
            const liste = disponibles.filter(c => !p || String(c.parcours) === p);
            remplacer(form.elements.classe_id, liste, classeId);
            const creation = form === this.$refs.creation;
            if (creation) this.classeRequise = !!dep && !lire(form, 'classe_id');
            form.querySelector('[data-juy-info]').textContent = !liste.length
                ? 'Aucune classe pour cette sélection cette année. Modifiez les filtres.'
                : creation && this.classeRequise ? 'Choisissez une classe pour ce département.'
                : liste.length === 1 ? '1 classe disponible' : liste.length + ' classes disponibles';
        },

        filtrer(event) {
            const nom = event.target.name;
            if (!nom) return;
            if (nom === 'annee_universitaire_id') {
                this.actualiser();
                return;
            }
            this.cascade(this.$refs.filtres);
            this.actualiser();
        },

        reinitialiser() {
            const form = this.$refs.filtres;
            for (const nom of ['departement_id', 'parcours_id', 'classe_id', 'semestre']) {
                choisir(form.elements.namedItem(nom), '');
            }
            this.cascade(form);
            this.actualiser();
        },

        async actualiser() {
            const numero = ++requete;
            const form = this.$refs.filtres;
            const url = new URL(form.action);
            const autreAnnee = lire(form, 'annee_universitaire_id') !== this.annee;
            for (const [nom, valeur] of new FormData(form)) {
                if (autreAnnee && nom !== 'annee_universitaire_id') continue;
                if (valeur) url.searchParams.set(nom, valeur);
            }
            this.chargement = true;
            this.erreurListe = '';
            try {
                const reponse = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
                if (!reponse.ok || reponse.redirected) throw new Error();
                const page = new DOMParser().parseFromString(await reponse.text(), 'text/html');
                if (numero !== requete) return;
                if (autreAnnee) {
                    // Le changement d'année remplace simultanément catalogue, formulaire et compteurs.
                    const registre = page.querySelector('[data-juy-registre]');
                    if (!registre) throw new Error();
                    history.replaceState(history.state, '', url);
                    this.$root.replaceWith(registre);
                    return;
                }
                const liste = page.querySelector('.juy-card');
                const compteurs = page.querySelector('.juy-kpis');
                if (!liste || !compteurs) throw new Error();
                this.$root.querySelector('.juy-card').replaceWith(liste);
                this.$root.querySelector('.juy-kpis').replaceWith(compteurs);
                history.replaceState(history.state, '', url);
            } catch {
                if (numero === requete) this.erreurListe = 'Impossible de charger les jurys. Vérifiez votre connexion.';
            } finally {
                if (numero === requete) this.chargement = false;
            }
        },

        ouvrir() {
            const form = this.$refs.creation;
            this.erreur = '';
            for (const nom of ['departement_id', 'semestre']) {
                choisir(form.elements.namedItem(nom), lire(this.$refs.filtres, nom));
            }
            this.cascade(form, this.$refs.filtres);
            this.$refs.dialogue.showModal();
        },

        modifierCreation(event) {
            this.erreur = '';
            if (['departement_id', 'parcours_id', 'classe_id'].includes(event.target.name)) {
                this.cascade(this.$refs.creation);
            }
        },

        async creer() {
            if (this.envoi || this.classeRequise) return;
            this.envoi = true;
            this.erreur = '';
            const form = this.$refs.creation;
            try {
                const reponse = await fetch(form.action, {
                    method: 'POST', body: new FormData(form), headers: {Accept: 'application/json'}
                });
                const donnees = await reponse.json();
                if (reponse.ok && donnees.redirect) {
                    location.assign(donnees.redirect);
                    return;
                }
                this.erreur = reponse.status === 422 && donnees.errors
                    ? Object.values(donnees.errors).flat().join(' ')
                    : 'Création refusée. Vérifiez votre session et vos autorisations.';
            } catch {
                this.erreur = 'Création non confirmée. Vérifiez la liste des jurys avant de réessayer.';
            }
            this.envoi = false;
        }
    };
};
