(() => {
    'use strict';
    const headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const money = new Intl.NumberFormat('fr-FR');
    const date = new Intl.DateTimeFormat('fr-FR');

    async function json(url, options = {}) {
        const response = await fetch(url, { ...options, headers, cache: 'no-store' });
        const data = await response.json();
        if (!response.ok) {
            throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Opération refusée.');
        }
        return data;
    }

    document.addEventListener('click', event => {
        const btn = event.target.closest('[data-remboursement]');
        if (!btn) return;
        event.preventDefault();
        window.dispatchEvent(new CustomEvent('ouvrir-remboursement', { detail: btn.dataset }));
    });

    window.dialogueRemboursement = () => ({
        recus: [], source: '', jour: '', auj: '', montant: '', categorie: '', frais: '', plafond: 0, calcul: null,
        confirmer: false, remis: false, chargement: false, envoi: false, erreur: '', piece: '',
        destinataire: '', mode: '', bilan: '', requete: null,
        get recu() { return this.recus.find(r => String(r.id) === String(this.source)); },
        argent(n) { return money.format(n) + ' FCFA'; },
        afficherDate(jour) { return jour ? date.format(new Date(jour + 'T12:00:00')) : ''; },

        async ouvrir(info) {
            if (this.envoi) return;
            this.requete?.abort();
            const controle = new AbortController();
            this.requete = controle;
            this.$root.querySelector('form').reset();
            this.$root.querySelector('[name=mode_paiement]')?.dispatchEvent(new Event('change', {bubbles: true}));
            this.bilan = this.mode = this.destinataire = '';
            this.categorie = info.frais;
            this.frais = info.libelle;
            this.piece = this.source = this.erreur = this.montant = '';
            this.confirmer = this.remis = false;
            this.recus = [];
            this.calcul = null;
            this.chargement = true;
            this.$root.showModal();
            this.$root.scrollTop = 0;
            try {
                const s = await json(info.remboursement, { signal: controle.signal });
                if (controle.signal.aborted) return;
                this.auj = this.jour = s.aujourdhui;
                this.recus = s.recus;
                this.calcul = s;
                this.plafond = s.plafond;
                if (!s.recus.length) this.erreur = s.plafond > 0
                    ? 'Aucun reçu admissible pour ce frais.'
                    : 'Aucun montant remboursable après vérification du dossier. Actualisez la fiche.';
                if (s.recus.length === 1) {
                    this.source = String(s.recus[0].id);
                    this.montant = s.recus[0].maximum;
                }
            } catch (e) {
                if (!controle.signal.aborted) this.erreur = e.message;
            } finally {
                if (!controle.signal.aborted) this.chargement = false;
            }
        },

        async soumettre() {
            if (this.envoi || this.piece || !this.recu) return;
            const form = this.$root.querySelector('form');
            const data = new FormData(form);
            this.erreur = '';
            if (!data.get('mode_paiement')) {
                this.erreur = 'Choisissez le moyen utilisé pour rendre l’argent.';
                return;
            }
            if (!this.confirmer) {
                this.destinataire = data.get('beneficiaire');
                this.mode = form.querySelector('[name=mode_paiement]').selectedOptions[0].textContent;
                this.confirmer = true;
                this.$nextTick(() => this.$root.querySelector('[name=remise_confirmee]').focus());
                this.$root.scrollTop = 0;
                return;
            }
            if (!this.remis) return;
            this.envoi = true;
            try {
                const resultat = await json(form.action, {method: 'POST', body: data});
                this.piece = resultat.decharge;
                this.bilan = 'Remboursement enregistré · ' + resultat.numero + '. Plafond restant pour ce frais : ' + this.argent(resultat.reste) + '.';
                window.dispatchEvent(new CustomEvent('toast', {detail: {type: 'success', message: this.bilan}}));
                await window.actualiserApresRemboursement();
            } catch (e) {
                if (!this.piece) {
                    this.erreur = e.message;
                    this.confirmer = this.remis = false;
                    this.$nextTick(() => this.$root.querySelector('[role=alert]')?.focus());
                } else {
                    this.erreur = 'Décharge enregistrée. La fiche n’a pas pu être actualisée. Ne ressaisissez pas la remise.';
                }
            } finally {
                this.envoi = false;
                this.$root.scrollTop = 0;
            }
        }
    });
})();
