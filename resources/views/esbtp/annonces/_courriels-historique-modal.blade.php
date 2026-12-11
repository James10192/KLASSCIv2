<div class="modal fade aps-modal aps-retry-modal" id="apsHistoryModal" tabindex="-1" aria-labelledby="apsHistoryTitle" aria-describedby="apsHistoryNotice" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <span class="aps-modal-title" id="apsHistoryTitle"><i class="fas fa-history" aria-hidden="true"></i> Historique des courriels</span>
                    <span class="aps-modal-sub">Journal local · lecture seule</span>
                </div>
                <button type="button" class="aps-modal-close" data-bs-dismiss="modal" aria-label="Fermer"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
                <div class="aps-retry-panel mb-3"><small>Destinataire</small><strong id="aps-history-email"></strong></div>
                <p id="apsHistoryNotice" class="small text-muted">Journal partiel : les anciens envois non journalisés ne sont pas reconstruits. Les événements sont présentés dans leur ordre d'enregistrement, sans nouvelle vérification MailPulse.</p>
                <section aria-labelledby="apsHistoryAttemptsTitle" class="mb-3">
                    <h3 id="apsHistoryAttemptsTitle" class="h6">Tentatives</h3>
                    <div id="aps-history-attempts" class="d-grid gap-2"></div>
                    <button id="aps-history-more" type="button" class="aps-retry-action mt-2" hidden>Charger plus de tentatives</button>
                </section>
                <section id="aps-history-events-panel" aria-labelledby="apsHistoryEventsTitle" hidden>
                    <h3 id="apsHistoryEventsTitle" class="h6">Événements <span id="aps-history-event-number"></span></h3>
                    <div id="aps-history-events" class="d-grid gap-2"></div>
                    <button id="aps-history-events-more" type="button" class="aps-retry-action mt-2" hidden>Charger plus d'événements</button>
                </section>
                <p id="aps-history-status" role="status" aria-live="polite" class="small mt-3 mb-0"></p>
                <button id="aps-history-retry" type="button" class="aps-retry-action mt-2" hidden>Réessayer la lecture</button>
            </div>
            <div class="modal-footer">
                <button type="button" class="aps-btn--ghost" data-bs-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>
