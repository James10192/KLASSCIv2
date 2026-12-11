<div id="aps-retry-feedback" class="position-fixed bottom-0 end-0 m-3 p-3 bg-white border rounded shadow" style="z-index:1080;max-width:min(420px,calc(100vw - 2rem));" role="status" aria-live="polite" hidden></div>
<div class="modal fade aps-modal aps-retry-modal" id="apsRetryModal" tabindex="-1" aria-labelledby="apsRetryTitle" aria-describedby="apsRetryNotice" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <span class="aps-modal-title" id="apsRetryTitle"><i class="fas fa-envelope-open-text" aria-hidden="true"></i> Diagnostic de relance</span>
                    <span class="aps-modal-sub">Vérification sécurisée MailPulse</span>
                </div>
                <button type="button" class="aps-modal-close" data-bs-dismiss="modal" aria-label="Fermer"><i class="fas fa-times" aria-hidden="true"></i></button>
            </div>
            <div class="modal-body">
                <div class="aps-retry-panel mb-3"><small>Destinataire(s)</small><strong id="aps-retry-recipient" style="white-space:pre-line;overflow-wrap:anywhere"></strong></div>
                <div class="aps-retry-panel mb-3"><small>État et historique local</small><div id="aps-retry-state" role="status" aria-live="polite">Chargement…</div></div>
                <p class="small text-muted mb-3" id="apsRetryNotice">Le diagnostic local ne garantit pas la non-soumission. Une nouvelle preuve MailPulse est obligatoire avant toute émission. Aucun rebond ou message livré ne sera relancé automatiquement.</p>
                <div class="form-check" id="aps-retry-confirmation-wrap" hidden>
                    <input type="checkbox" class="form-check-input" id="aps-retry-confirmation">
                    <label id="aps-retry-confirmation-label" class="form-check-label" for="aps-retry-confirmation">Je confirme la demande pour ce destinataire uniquement.</label>
                </div>
                <p id="aps-retry-result" class="small mt-3 mb-0" style="white-space:pre-line;overflow-wrap:anywhere" role="status" aria-live="polite"></p>
            </div>
            <div class="modal-footer">
                <button type="button" class="aps-btn--ghost" data-bs-dismiss="modal">Fermer</button>
                <button type="button" id="aps-retry-submit" class="aps-retry-primary" disabled>Confirmer la demande</button>
            </div>
        </div>
    </div>
</div>
