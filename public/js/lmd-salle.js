// Seul un identifiant aléatoire de fenêtre reste dans l’onglet. La salle lit
// toujours les données sur sa route authentifiée et ne reçoit aucun dossier ici.
window.salleJury = function () {
    const key = 'lmd.salle';
    const available = () => typeof BroadcastChannel === 'function' && !!window.crypto?.randomUUID;
    const stored = () => {
        try { return available() && sessionStorage.getItem(key); } catch { return null; }
    };
    function signal(id, jury, callback) {
        if (!id || !available()) return false;
        let channel;
        try {
            channel = new BroadcastChannel('jury-' + id);
            const nonce = crypto.randomUUID();
            const finish = ok => {
                clearTimeout(timer);
                channel.close();
                callback(ok);
            };
            const timer = setTimeout(() => finish(false), 6500);
            channel.onmessage = ({ data }) => {
                if (data?.nonce === nonce && data.type === 'accuse') finish(true);
            };
            channel.postMessage({ type:'salle', jury, nonce });
            return true;
        } catch {
            channel?.close();
            return false;
        }
    }
    return {
        canLink: available(), connected: !!stored(), notice: '',
        prepare(link, url) {
            link.href = url + '/salle';
            try {
                if (!available()) return;
                const token = crypto.randomUUID();
                sessionStorage.setItem(key, token);
                link.href += '#' + token;
                this.connected = true;
                this.notice = '';
            } catch { /* L’ouverture classique reste disponible. */ }
        },
        attach() {
            this.run(async () => {
                const data = await this.request('projeter', { mode:'pause' });
                this.etat.version = data.version;
                this.notice = 'Connexion à l’écran de salle…';
                const ok = await new Promise(resolve => {
                    if (!signal(stored(), this.etat.jury_id, resolve)) resolve(false);
                });
                this.notice = ok
                    ? 'Écran relié et en pause.'
                    : 'Écran non confirmé. Vérifiez la fenêtre de salle ou ouvrez-en une nouvelle.';
            });
        },
        leaveRoom() {
            this.ask('Arrêter la projection et choisir une autre classe ? Les saisies non enregistrées seront perdues.', () =>
                this.run(async () => {
                    const data = await this.request('projeter', { mode:'stop' });
                    this.etat.version = data.version;
                    this.etat.pilote = null;
                    // Changement de périmètre académique après arrêt confirmé par le serveur.
                    this.message = 'Projection arrêtée. Retour à la liste des jurys…';
                    await new Promise(resolve => {
                        if (!signal(stored(), null, resolve)) resolve(false);
                    });
                    window.location.assign(this.base);
                }));
        }
    };
};
