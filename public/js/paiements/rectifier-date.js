window.rectificationDate = () => ({
    affichage: '', jour: '', origine: '', envoi: false, erreur: '', succes: '',
    init() {
        this.affichage = document.getElementById('ps-date-effective').textContent.trim();
        this.origine = this.jour = this.affichage.split('/').reverse().join('-');
    },
    async enregistrer() {
        if (this.envoi || this.origine === this.jour) return;
        const formulaire = this.$refs.fiche.querySelector('form');
        const data = new FormData(formulaire);
        data.set('origine', this.origine);
        this.erreur = this.succes = '';
        this.envoi = true;
        try {
            const res = await fetch(formulaire.action, {
                method: 'POST', body: data, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            const reponse = await res.json();
            if (!res.ok) throw new Error(Object.values(reponse.errors || {}).flat()[0] || reponse.message);
            this.affichage = reponse.date;
            document.getElementById('ps-date-effective').textContent = reponse.date;
            this.origine = this.jour;
            formulaire.reset();
            this.jour = this.origine;
            this.succes = 'Date corrigée au ' + reponse.date;
            this.$refs.fiche.close();
        } catch (e) {
            this.erreur = e.message || 'Vérifiez la date avant de renouveler la saisie.';
        } finally {
            this.envoi = false;
        }
    }
});
