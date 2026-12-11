(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('apsRetryModal');
        if (!el || !window.bootstrap) return;
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        const get = id => document.getElementById(id);
        const recipient = get('aps-retry-recipient'), state = get('aps-retry-state');
        const result = get('aps-retry-result'), submit = get('aps-retry-submit');
        const check = get('aps-retry-confirmation'), wrap = get('aps-retry-confirmation-wrap');
        const feedback = get('aps-retry-feedback');
        const confirmationLabel = get('aps-retry-confirmation-label');
        const toolbar = get('aps-retry-batch-toolbar'), batchOpen = get('aps-retry-batch-open');
        const batchClear = get('aps-retry-batch-clear'), batchCount = get('aps-retry-batch-count');
        let selected = null, action = null, token = null, reading = null, posting = false, seq = 0, feedbackTimer;
        const picks = new Map();
        const batchLabels = {reserved:'Demande enregistrée',duplicate:'Déjà enregistrée',ineligible:'Non éligible',quota:'Quota atteint',changed:'Contexte modifié',unavailable:'Service indisponible',not_processed:'Non traitée'};
        function updatePicks() {
            if (!toolbar) return;
            batchCount.textContent = picks.size + ' / 2 destinataires sélectionnés';
            batchOpen.disabled = posting || picks.size === 0 || !window.crypto?.randomUUID;
            batchClear.disabled = posting || picks.size === 0;
        }
        function clearPicks() {
            for (const input of picks.values()) input.checked = false;
            picks.clear();
            updatePicks();
        }
        function openBatch() {
            if (posting || !picks.size || !window.crypto?.randomUUID) return;
            reading?.abort(); ++seq;
            const rows = Array.from(picks.values()).map(input => ({id:input.dataset.id,email:input.dataset.email,request_token:window.crypto.randomUUID()}));
            if (rows.some(row => !/^[1-9][0-9]*$/.test(row.id))) return;
            selected = batchOpen;
            action = {url:batchOpen.dataset.url,batch:rows};
            token = null; check.checked = false;
            confirmationLabel.textContent = 'Je confirme la demande pour ces destinataires uniquement.';
            recipient.textContent = rows.map(row => row.email).join('\n');
            state.textContent = 'Sélection explicite : ' + rows.length + ' adresse(s).';
            result.textContent = 'Chaque dossier sera vérifié séparément. Un résultat peut être partiel.';
            wrap.hidden = false;
            submit.textContent = 'Confirmer les relances';
            ready();
            modal.show(batchOpen);
        }
        if (toolbar) {
            toolbar.style.removeProperty('display');
            updatePicks();
            document.addEventListener('change', event => {
                const input = event.target;
                if (!input.matches?.('[data-aps-retry-pick]')) return;
                if (posting || (input.checked && !picks.has(input.dataset.id) && picks.size >= 2)) {
                    input.checked = picks.has(input.dataset.id);
                    batchCount.textContent = posting ? 'Demande en cours.' : 'Maximum : 2 destinataires. Désélectionnez une adresse.';
                    return;
                }
                if (input.checked) picks.set(input.dataset.id,input);
                else picks.delete(input.dataset.id);
                updatePicks();
            });
            batchOpen.addEventListener('click',openBatch);
            batchClear.addEventListener('click',clearPicks);
            document.addEventListener('aps:relance-liste-remplacee',() => {
                clearPicks();
                if (!posting && action?.batch) {
                    action = null; check.checked = false; wrap.hidden = true; ready();
                    result.textContent = 'La liste a changé. Fermez puis sélectionnez de nouveau les adresses.';
                }
            });
        }
        const labels = {failed:'Échec', reserved:'Réservé', submitted:'Soumis', delayed:'Retardé', delivered:'Délivré', awaiting_dispatch:'À confirmer', pending:'En attente', processing:'En cours', retrying:'Nouvel essai'};
        function ready() { submit.disabled = posting || !action || !check.checked; }
        function notify(message) {
            feedback.textContent = message;
            feedback.hidden = false;
            clearTimeout(feedbackTimer);
            feedbackTimer = setTimeout(() => { feedback.hidden = true; }, 8000);
        }
        async function diagnose(trigger) {
            if (posting) return;
            reading?.abort();
            const generation = ++seq;
            const controller = new AbortController();
            reading = controller;
            selected = trigger;
            confirmationLabel.textContent = 'Je confirme la demande pour ce destinataire uniquement.';
            action = null;
            token = null;
            check.checked = false;
            wrap.hidden = true;
            ready();
            result.textContent = '';
            recipient.textContent = trigger.dataset.email;
            state.textContent = 'Vérification du dossier…';
            modal.show(trigger);
            try {
                const response = await fetch(trigger.dataset.diagnostic, {
                    credentials:'same-origin', headers:{Accept:'application/json'}, signal:controller.signal, cache:'no-store'
                });
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                if (generation !== seq || controller.signal.aborted) return;
                state.textContent = labels[data.statut] || 'État inconnu';
                if (data.tentative) state.textContent += ' · Tentative : ' + (labels[data.tentative.statut] || 'À vérifier');
                if (!data.service_disponible) result.textContent = 'Service de relance indisponible.';
                else if (data.suppression_locale) result.textContent = 'Adresse bloquée : aucune relance.';
                else if (data.tentative?.recuperation_candidate && data.tentative.recovery_url) {
                    action = {url:data.tentative.recovery_url, recovery:true};
                    submit.textContent = 'Confirmer la récupération';
                } else if (data.candidat_local && !data.tentative && window.crypto?.randomUUID) {
                    action = {url:trigger.dataset.relance, recovery:false};
                    token = window.crypto.randomUUID();
                    submit.textContent = 'Confirmer la relance';
                } else result.textContent = 'Aucune nouvelle relance disponible. Consultez le suivi.';
                if (action) wrap.hidden = false;
                ready();
            } catch (error) {
                if (generation !== seq || controller.signal.aborted) return;
                state.textContent = 'Diagnostic indisponible.';
                result.textContent = 'Fermez puis réessayez le diagnostic. Aucun envoi demandé.';
            }
        }
        document.addEventListener('click', event => {
            const trigger = event.target.closest('[data-aps-retry]');
            if (trigger) diagnose(trigger);
        });
        check.addEventListener('change', ready);
        el.addEventListener('hide.bs.modal', event => { if (posting) event.preventDefault(); });
        el.addEventListener('hidden.bs.modal', () => {
            ++seq; reading?.abort(); action = null; token = null; ready();
            if (selected?.isConnected) selected.focus();
            selected = null;
        });
        submit.addEventListener('click', async () => {
            if (posting || !action || !check.checked) return;
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
            if (!csrf) { result.textContent = 'Session indisponible. Reconnectez-vous.'; return; }
            posting = true; ready(); updatePicks(); check.disabled = true;
            result.textContent = 'Enregistrement de la demande…';
            const payload = {confirmation:true};
            const batch = action.batch;
            if (batch) payload.livraisons = batch.map(({id,request_token}) => ({id,request_token}));
            else if (!action.recovery) payload.request_token = token;
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 45000);
            try {
                const response = await fetch(action.url, {
                    method:'POST', credentials:'same-origin', signal:controller.signal,
                    headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf},
                    body:JSON.stringify(payload)
                });
                const data = await response.json();
                if (batch && response.ok) {
                    const rows = data.resultats;
                    if (!Array.isArray(rows) || rows.length !== batch.length || data.emission_confirmee !== false
                        || rows.some((row,i) => String(row.livraison_id) !== batch[i].id
                            || !Object.hasOwn(batchLabels,row.resultat))) throw new Error('Invalid batch result');
                    result.textContent = rows.map((row,i) => batch[i].email + ' : ' + batchLabels[row.resultat]).join('\n')
                        + '\nAucune livraison confirmée. Consultez le diagnostic avant une nouvelle demande.';
                    state.textContent = 'Résultats des demandes';
                    clearPicks();
                    document.dispatchEvent(new Event('aps:relance-confirmee'));
                } else if (response.ok && !batch && ['reserved','recovered','duplicate'].includes(data.resultat)) {
                    notify(data.resultat === 'duplicate' ? 'Demande déjà enregistrée. Livraison non confirmée.' : 'Demande enregistrée. Livraison non confirmée.');
                    posting = false;
                    modal.hide();
                    document.dispatchEvent(new Event('aps:relance-confirmee'));
                } else {
                    const messages = {403:'Permission insuffisante.',404:'Livraison introuvable.',409:'Le contexte a changé.',419:'Session expirée.',422:'Relance non éligible.',429:'Limite atteinte.',503:'Service indisponible.'};
                    result.textContent = (messages[response.status] || 'Résultat non confirmé.') + ' Fermez et consultez de nouveau le diagnostic.';
                }
            } catch (_) {
                result.textContent = 'Résultat incertain. Aucun nouvel envoi automatique. Consultez de nouveau le diagnostic avant toute autre action.';
            } finally {
                clearTimeout(timeout);
                posting = false; action = null; check.checked = false; check.disabled = false; wrap.hidden = true; ready();
                if (batch) clearPicks(); else updatePicks();
            }
        });
    });
})();
