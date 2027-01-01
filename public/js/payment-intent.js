/* Une référence de tentative par opérateur et inscription, commune aux écrans de caisse.
 * Aucune donnée de l'étudiant ni aucun montant dans le stockage du navigateur. */
(() => {
    'use strict';
    const retry = new Map();
    const checking = new Set();
    const pending = new Map();

    function key(container, id) {
        const user = container.closest('[data-payment-user]').dataset.paymentUser;
        return `klassci:versement:${user}:${id}`;
    }

    function dialog(container, title, message, action, callback) {
        const modal = container.closest('.modal');
        const parent = modal?.classList.contains('show') ? modal : document.body;
        parent.querySelector('dialog[data-payment-intent]')?.remove();
        const box = document.createElement('dialog');
        box.dataset.paymentIntent = '';
        box.className = 'border-0 rounded-4 shadow p-4 bg-white';
        // Le reset du thème supprime les marges natives de <dialog>.
        Object.assign(box.style, {
            position: 'fixed', inset: '0', margin: 'auto', width: 'min(28rem, 92vw)',
            height: 'fit-content', maxHeight: '90dvh', overflowY: 'auto',
        });
        box.setAttribute('aria-label', title);
        const heading = document.createElement('h3');
        heading.className = 'fs-5 fw-bold text-primary mb-2';
        heading.textContent = title;
        const body = document.createElement('p');
        body.className = 'text-break mb-3';
        body.textContent = message;
        const actions = document.createElement('div');
        actions.className = 'd-flex flex-wrap justify-content-end gap-2';
        function button(label, style, handler) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn py-2 btn-' + style;
            btn.textContent = label;
            btn.onclick = () => {
                box.close();
                handler?.();
            };
            actions.append(btn);
        }
        button('Fermer', 'outline-secondary');
        if (action) button(action, 'primary', callback);
        box.append(heading, body, actions);
        // Échap ferme la confirmation avant la fenêtre Bootstrap qui la contient.
        box.onkeydown = event => {
            if (event.key === 'Escape') event.stopPropagation();
        };
        box.onclose = () => box.remove();
        parent.append(box);
        box.showModal();
    }

    function unavailable(container) {
        dialog(container, 'Enregistrement suspendu',
            'Le navigateur ne peut pas conserver la référence de ce versement. Vérifiez que le stockage du site est autorisé.');
    }

    function finish(id, data, refused = false) {
        const storageKey = pending.get(String(id));
        pending.delete(String(id));
        if (!storageKey || (!data?.paiement_id && !data?.paiement?.id && !refused)) return;
        // Une réponse 422 à la reprise ne dit rien du premier POST encore en vol.
        if (refused && retry.has(storageKey)) {
            retry.delete(storageKey);
            return;
        }
        retry.delete(storageKey);
        sessionStorage.removeItem(storageKey);
    }

    function message(data) {
        const receipt = data.numero_recu ? ` Reçu ${data.numero_recu}.` : '';
        const status = data.paiement_status === 'en_attente' ? ' En attente de validation.' : '';
        return (data.message || 'Versement enregistré.')
            + (data.numero_recu && data.message?.includes(data.numero_recu) ? '' : receipt)
            + (/en attente/i.test(data.message) ? '' : status);
    }

    function conflict(container, id, token, data) {
        const storageKey = pending.get(String(id));
        pending.delete(String(id));
        retry.delete(storageKey);
        dialog(container, 'Vérifiez le journal de caisse',
            data.message || 'Cette référence correspond à une autre opération ou à un reçu retiré.',
            'Nouveau versement après contrôle', () => {
                const storageKey = key(container, id);
                if (sessionStorage.getItem(storageKey) === token) sessionStorage.removeItem(storageKey);
            });
    }

    async function check(container, id) {
        if (!id) return;
        let storageKey, token;
        try {
            storageKey = key(container, id);
            token = sessionStorage.getItem(storageKey);
        } catch {
            unavailable(container);
            return;
        }
        if (!token || checking.has(storageKey) || pending.has(String(id))) return;
        checking.add(storageKey);
        try {
            const base = container.closest('[data-payment-url]').dataset.paymentUrl;
            const response = await fetch(`${base}/${id}/versements/${token}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store',
                signal: AbortSignal.timeout?.(15000)
            });
            const data = await response.json();
            if (sessionStorage.getItem(storageKey) !== token) return;
            if (response.ok && data.success && data.paiement_id) {
                dialog(container, 'Versement déjà enregistré',
                    `Inscription n° ${id}. ${message(data)} Choisissez « Nouveau versement » uniquement si vous avez reçu une autre somme.`,
                    'Nouveau versement', () => {
                        if (sessionStorage.getItem(storageKey) === token) sessionStorage.removeItem(storageKey);
                    });
            } else if (response.status === 409) {
                conflict(container, id, token, data);
            } else if (response.status === 404 && !response.redirected) {
                dialog(container, 'Aucun reçu retrouvé',
                    `Inscription n° ${id}. Vérifiez les informations du versement initial. La prochaine soumission conservera la même référence pour éviter un doublon.`,
                    'Reprendre la saisie', () => retry.set(storageKey, token));
            } else {
                throw new Error('Statut inconnu');
            }
        } catch {
            dialog(container, 'Confirmation en attente',
                'Impossible de vérifier le versement. Rétablissez la connexion avant de poursuivre.',
                'Vérifier à nouveau', () => check(container, id));
        } finally {
            checking.delete(storageKey);
        }
    }

    async function begin(container, id) {
        if (!id || pending.has(String(id))) return null;
        try {
            const storageKey = key(container, id);
            const token = sessionStorage.getItem(storageKey);
            if (checking.has(storageKey)) return null;
            if (token && retry.get(storageKey) !== token) {
                await check(container, id);
                return null;
            }
            const intent = token || crypto.randomUUID();
            sessionStorage.setItem(storageKey, intent);
            pending.set(String(id), storageKey);
            return intent;
        } catch {
            unavailable(container);
            return null;
        }
    }

    function uncertain(container, id) {
        const storageKey = pending.get(String(id));
        pending.delete(String(id));
        retry.delete(storageKey);
        dialog(container, 'Réponse du serveur interrompue',
            `Inscription n° ${id}. Ce versement a peut-être été enregistré. Vérifiez la présence du reçu avant de poursuivre.`,
            'Vérifier le versement', () => check(container, id));
    }

    async function send(container, id, url, body, mobile = null) {
        const token = await begin(container, id);
        if (!token) return null;
        if (mobile) body.submission_token = token;
        else body.set('submission_token', token);
        try {
            const response = await fetch(url, {
                method: 'POST', body: mobile ? JSON.stringify(body) : body,
                headers: mobile?.headers || { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout?.(45000)
            });
            const data = await response.json();
            if (data?.paiement_id && (response.ok || response.status === 400)) {
                finish(id, data);
                return data;
            }
            if (response.status === 409) {
                conflict(container, id, token, data);
                return null;
            }
            if ([403, 419, 422].includes(response.status)) {
                finish(id, data, true);
                if (mobile) {
                    mobile.onError(response.status, data);
                    return null;
                }
                const errors = Object.values(data.errors || {}).flat();
                dialog(container, 'Versement refusé', errors.join(' ') || data.message || 'Vérifiez les champs.');
                return null;
            }
        } catch {
            // Un délai dépassé ou une réponse HTML ne dit rien du résultat comptable.
        }
        uncertain(container, id);
        return null;
    }

    window.KlassciPaymentIntent = { check, send, message };
})();
