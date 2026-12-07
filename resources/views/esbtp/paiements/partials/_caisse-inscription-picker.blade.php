window.caisseInscriptionPicker = function () {
    const url = @json(route('esbtp.api.caisse.inscriptions'));
    // Une seule lecture en vol. Annuler fetch ne garantit pas l'arrêt du SQL
    // déjà lancé sur LWS : attendre la réponse et ne garder que le dernier filtre.
    let enCours = false;
    let attente = false;
    let timer = null;
    let detruit = false;
    let controleur = null;
    let media = null;
    let activation = null;
    let initialise = false;
    return {
        q: '',
        filiereId: '',
        niveauId: '',
        rechercheAnciens: false,
        chargement: false,
        erreur: '',
        rows: [],
        selectedId: null,
        etudiantId: '',
        init() {
            // La bascule CSS du shell est à 991,98 px. Sans shell, le
            // formulaire bureau reste le seul écran, quelle que soit la taille.
            if (this.$root.closest('.m-only-desktop')) {
                media = window.matchMedia('(max-width: 991.98px)');
            }
            activation = () => {
                if (detruit || initialise || media?.matches) return;
                initialise = true;
                media?.removeEventListener('change', activation);
                this.charger();
            };
            if (media?.matches) {
                media.addEventListener('change', activation);
            } else {
                activation();
            }
        },
        initiales(nom) {
            return String(nom || '')
                .split(/\s+/)
                .filter(Boolean)
                .slice(0, 2)
                .map(function (mot) { return mot.charAt(0); })
                .join('')
                .toUpperCase();
        },
        changerPortee(anciennes) {
            if (this.rechercheAnciens === anciennes) return;
            this.rechercheAnciens = anciennes;
            this.selectedId = null;
            this.etudiantId = '';
            window.caisseRequestedInscriptionId = null;
            const input = document.getElementById('etudiant_id');
            if (input) { input.value = ''; $(input).trigger('change'); }
            this.charger();
        },
        cleRecherche() {
            const params = new URLSearchParams();
            if (this.q.trim()) params.set('q', this.q.trim());
            if (this.filiereId) params.set('filiere_id', this.filiereId);
            if (this.niveauId) params.set('niveau_id', this.niveauId);
            if (this.rechercheAnciens) params.set('anciennes', '1');
            return params.toString();
        },
        planifier(valeur) {
            this.q = valeur;
            this.rows = [];
            this.erreur = '';
            this.chargement = true;
            clearTimeout(timer);
            attente = false;
            timer = setTimeout(() => {
                timer = null;
                this.charger();
            }, 350);
        },
        destroy() {
            detruit = true;
            if (activation) media?.removeEventListener('change', activation);
            clearTimeout(timer);
            attente = false;
            // Annulation seulement à la destruction du composant.
            controleur?.abort();
        },
        async charger() {
            if (detruit || (media?.matches && !initialise)) return;
            clearTimeout(timer);
            timer = null;
            this.erreur = '';
            this.chargement = true;
            this.rows = [];
            if (enCours) {
                attente = true;
                return;
            }
            enCours = true;
            try {
                do {
                    attente = false;
                    const cle = this.cleRecherche();
                    controleur = new AbortController();
                    const response = await fetch(url + '?' + cle, {
                        credentials: 'same-origin',
                        signal: controleur.signal,
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                    });
                    if (!response.ok) {
                        const error = new Error('HTTP ' + response.status);
                        error.status = response.status;
                        throw error;
                    }
                    const payload = await response.json();
                    if (!Array.isArray(payload.results)) throw new Error('Réponse invalide');
                    if (detruit) return;
                    if (cle === this.cleRecherche()) {
                        // Même filtre redemandé : la réponse en cours suffit.
                        clearTimeout(timer);
                        timer = null;
                        attente = false;
                        this.rows = payload.results;
                    }
                } while (attente && !detruit);
            } catch (error) {
                if (detruit) return;
                clearTimeout(timer);
                timer = null;
                attente = false; // Ne pas amplifier un 429 par une relance automatique.
                this.rows = [];
                this.erreur = error.status === 429
                    ? 'Serveur temporairement surchargé. Réessayez dans quelques instants.'
                    : 'Recherche indisponible. Réessayez sans modifier votre paiement.';
                debugWarn('Liste inscriptions indisponible', error);
            } finally {
                enCours = false;
                controleur = null;
                if (!detruit) this.chargement = timer !== null;
            }
        },
        choisir(row) {
            if (this.chargement || this.erreur || !this.rows.some(item => item.id === row.id)) return;
            this.selectedId = row.id;
            // Cette inscription précise doit être conservée par le chargeur,
            // sans rebasculer automatiquement sur la nouvelle année.
            window.caisseRequestedInscriptionId = row.id;
            this.etudiantId = String(row.etudiant_id);
            const input = document.getElementById('etudiant_id');
            if (input) {
                input.value = this.etudiantId;
                $(input).trigger('change');
            }
        }
    };
};
