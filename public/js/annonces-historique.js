(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', () => {
        const get = id => document.getElementById(id);
        const el = get('apsHistoryModal');
        if (!el || !window.bootstrap) return;
        const modal = bootstrap.Modal.getOrCreateInstance(el);
        const attempts = get('aps-history-attempts'), events = get('aps-history-events');
        const more = get('aps-history-more'), eventMore = get('aps-history-events-more');
        const status = get('aps-history-status'), retry = get('aps-history-retry');
        const eventPanel = get('aps-history-events-panel');
        let trigger = null, selected = null, next = null, eventNext = null, request = null, retryRead = null;
        const labels = {failed:'Échec', reserved:'Réservée', queued:'En file', submitted:'Soumise', delayed:'Retardée', delivered:'Délivrée', awaiting_dispatch:'À confirmer', pending:'En attente', processing:'En cours', retrying:'Nouvel essai'};
        const eventLabels = {prior_failure_verified:'Échec précédent vérifié',reserved:'Réservation',enqueued:'Mise en file',recovery_enqueued:'Reprise de la file',dispatch_boundary:'Frontière de soumission',historical_suppression:'Suppression historique'};
        const positive = value => Number.isSafeInteger(Number(value)) && Number(value) > 0;
        const label = (map,key) => Object.hasOwn(map,key) ? map[key] : String(key || 'État inconnu');
        function controls() {
            more.hidden = next === null;
            eventMore.hidden = eventNext === null || selected === null;
            more.disabled = eventMore.disabled = retry.disabled = request !== null;
        }
        function cancel() {
            const old = request; request = null;
            old?.abort();
        }
        function reset() {
            cancel(); selected = next = eventNext = retryRead = null;
            attempts.replaceChildren(); events.replaceChildren(); eventPanel.hidden = true;
            retry.hidden = true; status.textContent = ''; controls();
        }
        function panel(title, details) {
            const card = document.createElement('div');
            card.className = 'aps-retry-panel';
            const heading = document.createElement('strong');
            heading.textContent = title; card.append(heading);
            for (const text of details.filter(Boolean)) {
                const line = document.createElement('small'); line.textContent = text; card.append(line);
            }
            return card;
        }
        function attemptCard(row) {
            const card = panel('Tentative n° ' + row.attempt_number + ' · ' + label(labels,row.status), [
                row.created_at && 'Enregistrée : ' + row.created_at,
                row.proof_checked_at && 'Preuve vérifiée : ' + row.proof_checked_at,
                row.dispatch_started_at && 'Frontière de soumission : ' + row.dispatch_started_at,
                row.submitted_at && 'Soumise : ' + row.submitted_at,
                row.provider_delayed_at && 'Retard : ' + row.provider_delayed_at,
                row.failed_at && 'Échec : ' + row.failed_at,
                row.delivered_at && 'Remise confirmée : ' + row.delivered_at,
                row.error_code && 'Motif : ' + row.error_code
            ]);
            const button = document.createElement('button');
            button.type = 'button'; button.className = 'aps-retry-action mt-2';
            button.textContent = 'Voir les événements';
            button.setAttribute('aria-label','Voir les événements de la tentative ' + row.attempt_number);
            button.addEventListener('click', () => openEvents(row)); card.append(button);
            return card;
        }
        function eventCard(row) {
            return panel(label(eventLabels,row.event), [
                row.created_at && 'Enregistré : ' + row.created_at,
                row.occurred_at && 'Date fournisseur : ' + row.occurred_at,
                row.detail_code && 'Détail : ' + row.detail_code
            ]);
        }
        async function read(kind, cursor = null) {
            if (!trigger || request) return;
            const base = kind === 'tentatives' ? trigger.dataset.history
                : trigger.dataset.events.replace('/ATTEMPT/', '/' + selected.id + '/');
            const url = new URL(base, window.location.href);
            if (url.origin !== window.location.origin) return;
            if (cursor !== null) url.searchParams.set('apres',String(cursor));
            const controller = new AbortController(); request = controller;
            retry.hidden = true; retryRead = null; controls();
            status.textContent = 'Chargement du journal…';
            const timeout = setTimeout(() => controller.abort(),15000);
            try {
                const response = await fetch(url.toString(), {credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal:controller.signal});
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                if (request !== controller || controller.signal.aborted) return;
                const rows = data[kind], key = kind === 'tentatives' ? 'attempt_number' : 'id';
                if (!Array.isArray(rows) || rows.length > 25 || rows.some((row,i) => !row || !positive(row.id) || !positive(row[key])
                    || Number(row[key]) <= Number(i ? rows[i-1][key] : cursor || 0))
                    || (data.apres !== null && (!positive(data.apres) || !rows.length || Number(data.apres) !== Number(rows[rows.length-1][key])))) throw new Error('Invalid page');
                if (kind === 'tentatives') {
                    attempts.append(...rows.map(attemptCard)); next = data.apres;
                } else {
                    events.append(...rows.map(eventCard)); eventNext = data.apres;
                }
                status.textContent = rows.length ? (data.apres === null ? 'Fin du journal disponible.' : 'D’autres résultats sont disponibles.')
                    : 'Aucun enregistrement supplémentaire dans le journal local.';
            } catch (_) {
                if (request !== controller) return;
                status.textContent = 'Lecture indisponible. Aucune modification effectuée.';
                retryRead = () => read(kind,cursor); retry.hidden = false;
            } finally {
                clearTimeout(timeout);
                if (request === controller) { request = null; controls(); }
            }
        }
        function openEvents(row) {
            if (!trigger) return;
            if (selected?.id === row.id) return;
            cancel(); selected = row; eventNext = null; events.replaceChildren();
            eventPanel.hidden = false;
            get('aps-history-event-number').textContent = '· tentative n° ' + row.attempt_number;
            read('evenements');
        }
        document.addEventListener('click', event => {
            const button = event.target.closest?.('[data-aps-history]');
            if (!button) return;
            reset(); trigger = button;
            get('aps-history-email').textContent = button.dataset.email;
            modal.show(button); read('tentatives');
        });
        more.addEventListener('click', () => { if (next !== null) read('tentatives',next); });
        eventMore.addEventListener('click', () => { if (eventNext !== null) read('evenements',eventNext); });
        retry.addEventListener('click', () => retryRead?.());
        el.addEventListener('hidden.bs.modal', () => {
            const previous = trigger; trigger = null; reset();
            if (previous?.isConnected) previous.focus();
        });
    });
})();
