/* La caisse de l'établissement conserve la référence, même après un changement
 * de poste. Seul le choix explicite de l'opérateur reste dans le formulaire. */
(() => {
    'use strict';
    const contexts = new WeakMap();
    const pending = new Set();

    function dialog(container, title, message, action, callback, receiptUrl = null, secondary = null) {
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
        body.style.whiteSpace = 'pre-line';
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
        if (receiptUrl) {
            const link = document.createElement('a');
            link.className = 'btn py-2 btn-primary';
            link.textContent = 'Ouvrir le reçu PDF';
            link.href = receiptUrl;
            link.target = '_blank';
            link.rel = 'noopener';
            actions.append(link);
        }
        if (secondary) button('Vérifier à nouveau', 'outline-primary', secondary);
        if (action) button(action, receiptUrl ? 'outline-primary' : 'primary', callback);
        box.append(heading, body, actions);
        // Échap ferme la confirmation avant la fenêtre Bootstrap qui la contient.
        box.onkeydown = event => {
            if (event.key === 'Escape') event.stopPropagation();
        };
        box.onclose = () => box.remove();
        parent.append(box);
        box.showModal();
    }

    function message(data) {
        const receipt = data.numero_recu ? ` Reçu ${data.numero_recu}.` : '';
        const status = data.paiement_status === 'en_attente' ? ' En attente de validation.' : '';
        return (data.message || 'Versement enregistré.')
            + (data.numero_recu && data.message?.includes(data.numero_recu) ? '' : receipt)
            + (/en attente/i.test(data.message) ? '' : status);
    }

    // GET consulte uniquement. POST réserve une référence, sans encaisser.
    // La comparaison côté serveur tranche si un autre poste nous a devancés.
    async function intent(container, id, reserve = false, previous = null) {
        const base = container.closest('[data-payment-url]').dataset.paymentUrl;
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        const options = { headers, cache: 'no-store', signal: AbortSignal.timeout?.(15000) };
        if (reserve) {
            options.method = 'POST';
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = document.querySelector?.('meta[name="csrf-token"]')?.content || '';
            options.body = JSON.stringify({ submission_token: previous });
        }
        const response = await fetch(`${base}/${id}/versements`, options);
        const data = await response.json();
        if (!response.ok || !data.success || (data.state !== 'empty' && !data.submission_token)) {
            throw new Error('Vérification indisponible');
        }
        return data;
    }

    function present(container, context, data, readOnly = false) {
        const {id} = context;
        const reference = `Inscription n° ${id}.`;
        const verify = () => check(container, id, readOnly);
        // Ce choix ne déclenche jamais de paiement : il vaut pour le prochain clic
        // sur le bouton de soumission du formulaire de cette seule inscription.
        const confirm = readOnly ? null : () => {
            context.confirmation = { state: data.state, submission_token: data.submission_token };
        };
        if (data.state === 'recorded') {
            const amount = data.montant != null ? Number(data.montant).toLocaleString('fr-FR') + ' F CFA' : '';
            const payment = [amount, data.frais, data.mode_paiement].filter(Boolean).join(' · ');
            const status = data.paiement_status === 'validé' ? 'Validé' : 'En attente de validation';
            const receipt = data.numero_recu ? 'Reçu ' + data.numero_recu : 'Versement';
            const details = [receipt + ' · ' + status, payment, data.saisi_le && 'Saisi le ' + data.saisi_le, reference].filter(Boolean).join('\n');
            const advice = readOnly ? '' : '\n\nChoisissez « Nouveau versement » uniquement si vous avez reçu une autre somme.';
            dialog(container, 'Versement déjà enregistré',
                details + advice,
                confirm && 'Nouveau versement', confirm, data.recu_url);
        } else if (data.state === 'reserved') {
            dialog(container, 'Versement à vérifier',
                `${reference} Le premier envoi peut encore être en cours. Vérifiez à nouveau avant de reprendre la saisie du même versement. Sa référence sera conservée.`,
                readOnly ? 'Vérifier à nouveau' : 'Reprendre la saisie', readOnly ? verify : confirm, null, !readOnly && verify);
        } else if (data.state === 'withdrawn') {
            dialog(container, 'Reçu retiré',
                `${reference} Vérifiez le journal de caisse avec le comptable avant toute nouvelle saisie.`,
                confirm && 'Nouveau versement après contrôle', confirm);
        } else if (data.state === 'empty') {
            if (readOnly) {
                dialog(container, 'Aucun reçu retrouvé',
                    `${reference} Aucun versement associé à votre compte ici. Après une coupure, vérifiez le journal de caisse avant de saisir un paiement.`,
                    'Vérifier à nouveau', verify);
            }
        } else {
            throw new Error('État inconnu');
        }
    }

    function unavailable(container, id, readOnly) {
        dialog(container, 'Confirmation en attente',
            `Inscription n° ${id}. Impossible de vérifier le versement. Rétablissez la connexion avant de poursuivre.`,
            'Vérifier à nouveau', () => check(container, id, readOnly));
    }

    async function check(container, id, readOnly = false) {
        const context = { id: String(id), checking: true };
        if (!id || pending.has(context.id)) return;
        contexts.set(container, context);
        try {
            const data = await intent(container, id);
            if (contexts.get(container) === context) present(container, context, data, readOnly);
        } catch {
            if (contexts.get(container) === context) unavailable(container, id, readOnly);
        } finally {
            context.checking = false;
        }
    }

    async function begin(container, context) {
        const { id, confirmation } = context;
        delete context.confirmation;
        const resume = confirmation?.state === 'reserved';
        const data = await intent(container, id, !resume, confirmation?.submission_token);
        if (contexts.get(container) !== context) return null;
        if (resume ? data.state === 'reserved' && data.submission_token === confirmation.submission_token
                   : data.state === 'created') {
            return data.submission_token;
        }
        present(container, context, data);
        return null;
    }

    async function send(container, id, url, body, mobile = null) {
        if (!id || pending.has(String(id))) return null;
        const context = contexts.get(container) || { id: String(id) };
        if (context.checking || context.id !== String(id)) return null;
        contexts.set(container, context);
        pending.add(context.id);
        try {
            const token = await begin(container, context);
            if (!token) return null;
            if (mobile) body.submission_token = token;
            else body.set('submission_token', token);
            const response = await fetch(url, {
                method: 'POST', body: mobile ? JSON.stringify(body) : body,
                headers: mobile?.headers || { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: AbortSignal.timeout?.(45000)
            });
            const data = await response.json();
            if (data?.paiement_id && (response.ok || response.status === 400)) return data;
            if (response.status === 409) {
                dialog(container, 'Vérifiez le journal de caisse',
                    data.message || 'Cette référence correspond à une autre opération ou à un reçu retiré.',
                    'Vérifier le versement', () => check(container, id));
                return null;
            }
            if ([403, 419, 422].includes(response.status)) {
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
        } finally {
            pending.delete(context.id);
        }
        dialog(container, 'Réponse du serveur interrompue',
            `Inscription n° ${id}. Ce versement a peut-être été enregistré. Vérifiez la présence du reçu avant de poursuivre.`,
            'Vérifier le versement', () => check(container, id));
        return null;
    }

    document.addEventListener?.('click', event => {
        const button = event.target.closest('[data-retrieve-receipt]');
        if (button) check(button, button.dataset.retrieveReceipt, true);
    });
    window.KlassciPaymentIntent = { check, send, message };
})();
