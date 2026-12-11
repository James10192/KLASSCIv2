<?php

namespace App\Jobs\Annonces;

use App\Mail\Transport\CadenceMailPulse;
use App\Models\ESBTPAnnonce;
use App\Models\Setting;
use App\Services\Annonces\ReferenceCourrielAnnonce;
use App\Services\Annonces\SuppressionCourrielAnnonce;
use App\Services\MailPulse\MailPulseClient;
use App\Services\MailPulse\RefusMailPulse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Un message, une adresse et une cle d'idempotence stable SANS fenetre horaire.
 *
 * La soumission MailPulse ne prouve jamais la livraison dans la boite du destinataire.
 * Un refus passager est relache dans la MEME queue, sans outbox parallele.
 */
class EnvoyerAnnonceCourriel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;
    public array $backoff = [60, 180, 600];

    public function __construct(public int $deliveryId)
    {
    }

    public function handle(MailPulseClient $client, CadenceMailPulse $cadence): void
    {
        $ligne = ReferenceCourrielAnnonce::livraisonsHistoriques()->where('id', $this->deliveryId)->first();
        if (! $ligne || $ligne->submitted_at !== null || in_array($ligne->status, ['submitted', 'awaiting_dispatch', 'failed'], true)) {
            return;
        }

        $annonce = ESBTPAnnonce::find($ligne->annonce_id);
        if (! $annonce || ! $annonce->is_published || ! $annonce->email_notification_enabled
            || $annonce->date_publication->isFuture() || $annonce->isExpired()) {
            return;
        }

        // A default/absent tenant code would make the idempotency reference
        // ambiguous across schools using a shared MailPulse organization.
        // Fail closed BEFORE any HTTP call: no provider failure is asserted.
        $tenant = (string) config('app.tenant_code', 'default');
        if ($tenant === 'default' || ! preg_match('/^[a-z0-9][a-z0-9_-]{1,62}$/D', $tenant)) {
            ReferenceCourrielAnnonce::livraisonsHistoriques()
                ->where('id', $this->deliveryId)
                ->whereIn('status', ['pending', 'retrying'])
                ->whereNull('submitted_at')
                ->update([
                    'status' => 'awaiting_dispatch',
                    'error_code' => 'tenant_unconfigured',
                    'updated_at' => now(),
                ]);
            Log::warning('Annonce : tenant manquant, aucun email soumis', [
                'livraison_id' => $this->deliveryId,
            ]);
            return;
        }

        // A retry from the old rail must retain its LEGACY key; only truly
        // untouched rows get the new school-qualified reference.
        $reference = ReferenceCourrielAnnonce::pourEnvoi($ligne, $tenant);
        if ($reference === null) {
            ReferenceCourrielAnnonce::livraisonsHistoriques()
                ->where('id', $this->deliveryId)
                ->whereIn('status', ['pending', 'retrying'])
                ->whereNull('submitted_at')
                ->update([
                    'status' => 'awaiting_dispatch',
                    'error_code' => 'invalid_dispatch_contract',
                    'updated_at' => now(),
                ]);

            return; // A mismatching previously pinned v2 key is never sent.
        }

        if ($this->bloquerAdresseSupprimee($ligne)) {
            return;
        }

        // Un seul worker prend la ligne; la prochaine relance est permise depuis retrying.
        $pris = ReferenceCourrielAnnonce::livraisonsHistoriques()
            ->where('id', $this->deliveryId)
            ->whereIn('status', ['pending', 'retrying'])
            ->where('annonce_id', $ligne->annonce_id)
            ->where('email', $ligne->email)
            ->where('mailpulse_request_id', $ligne->mailpulse_request_id)
            ->whereNull('mailpulse_message_id')
            ->whereNull('submitted_at')
            ->update([
                'status' => 'processing', 'processing_at' => now(),
                // Persist this key even when local pacing defers the HTTP call.
                'mailpulse_request_id' => $reference,
                'attempts' => DB::raw('attempts + 1'), 'updated_at' => now(),
            ]);
        if ($pris !== 1) {
            return;
        }

        // After crossing the HTTP boundary, a lost response cannot prove non-delivery.
        $soumissionCommencee = false;
        try {
            $attente = $cadence->attenteAvantEnvoi();
            if ($attente !== null) {
                $this->reporter($attente, 'local_rate_limit');
                return;
            }

            $ecole = (string) Setting::get('school_name', config('app.name'));
            $contenu = trim(html_entity_decode(strip_tags((string) $annonce->contenu), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $texte = $annonce->titre."\n\n".$contenu."\n\nConsultez l'annonce dans votre espace étudiant : "
                .route('esbtp.mes-annonces.index')."\n\n".$ecole;

            $metadata = array_filter([
                'source' => 'klassci',
                'workflow_event' => 'announcement_email',
                'external_tenant_id' => (string) config('app.tenant_code', ''),
                'subject' => 'Annonce - '.$annonce->titre,
                'sender_email' => $client->getSetting('mailpulse_sender_email', 'sender_email', ''),
                'sender_name' => $client->getSetting('mailpulse_sender_name', 'sender_name', 'KLASSCI'),
                'external_reference' => $reference,
            ], fn ($v) => $v !== '');

            // Même HTML que l'aperçu KLASSCI ; le texte reste un fallback.
            $html = app(\App\Services\Annonces\CourrielAnnonce::class)
                ->htmlPourMailPulse($annonce, $metadata);
            if ($html !== null) {
                $metadata['email_html'] = $html;
            }

            // Commit the uncertain state BEFORE the HTTP boundary. If a worker
            // dies between the provider call and its response, the next queue
            // execution MUST NOT resend; a read-only lookup will reconcile it.
            // Also prevents a suspended worker from sending after a stale
            // processing lease was quarantined by the scheduler.
            $frontiere = ReferenceCourrielAnnonce::livraisonsHistoriques()
                ->where('id', $this->deliveryId)
                ->where('status', 'processing')
                ->where('annonce_id', $ligne->annonce_id)
                ->where('email', $ligne->email)
                ->where('mailpulse_request_id', $reference)
                ->whereNull('submitted_at')
                ->whereNull('mailpulse_message_id')
                ->update([
                    'status' => 'awaiting_dispatch',
                    'error_code' => 'submission_outcome_unknown',
                    'mailpulse_request_id' => $reference,
                    'processing_at' => null,
                    'updated_at' => now(),
                ]);
            if ($frontiere !== 1) {
                // A recipient/reference edit while composing invalidates this
                // worker's snapshot. Quarantine the stale lease immediately,
                // rather than waiting for a later scheduled cleanup. Nothing
                // has crossed the HTTP boundary yet; no provider failure claim.
                ReferenceCourrielAnnonce::livraisonsHistoriques()
                    ->where('id', $this->deliveryId)
                    ->where('status', 'processing')
                    ->whereNull('submitted_at')
                    ->whereNull('mailpulse_message_id')
                    ->update([
                        'status' => 'awaiting_dispatch',
                        'error_code' => 'pre_submission_context_changed',
                        'processing_at' => null,
                        'updated_at' => now(),
                    ]);

                return; // a terminal webhook or another worker always wins
            }

            $soumissionCommencee = true;
            $resultat = $client->sendEmailMessage([
                'channel' => 'email',
                'recipient' => ['type' => 'email', 'value' => $ligne->email],
                'content' => ['type' => 'text', 'text' => $texte],
                'metadata' => $metadata,
            ], $reference);

            if (! $resultat->ok) {
                // Timeout/5xx or an unusable successful response may have accepted
                // the message. Do not blindly retry; reconcile the stable key first.
                if (in_array($resultat->status, ['connection_failed', 'request_timeout', 'provider_unavailable', 'invalid_dispatch_contract'], true)) {
                    $this->statut('awaiting_dispatch', [
                        'error_code' => 'submission_outcome_unknown',
                        // The pinned idempotency key must never be overwritten with an HTTP request ID.
                        'mailpulse_message_id' => $resultat->id,
                    ]);
                    Log::warning('Annonce : soumission MailPulse indeterminee, relance bloquee', [
                        'annonce_id' => $annonce->id, 'livraison_id' => $ligne->id,
                        'statut' => $resultat->status,
                    ]);
                    return;
                }
                if (in_array($resultat->status, RefusMailPulse::CONFIGURATION, true)) {
                    // A disabled connector, missing credentials or exhausted
                    // quota is not proof of a provider delivery failure.
                    // Do not release an endless job storm or claim a bounce.
                    $this->statut('awaiting_dispatch', [
                        'error_code' => $resultat->status,
                        // The pinned idempotency key must never be overwritten with an HTTP request ID.
                    ]);
                    return;
                }
                if (in_array($resultat->status, RefusMailPulse::PASSAGERS, true)) {
                    $this->reporter($resultat->retryAfter ?? 60, $resultat->status);
                    return;
                }

                // Correlate the terminal response to this exact submission.
                // An obsolete response must not overwrite a changed recipient,
                // reference, attempt or a concurrent reconciliation result.
                $idMessage = $resultat->dispatchState === 'failed' && $resultat->httpStatus === 422
                    && is_string($resultat->id) && $resultat->id !== ''
                    && strlen($resultat->id) <= 191 && trim($resultat->id) === $resultat->id
                    && ! preg_match('/[\x00-\x20\x7f]/', $resultat->id)
                    ? $resultat->id : null;
                $code = substr((string) ($resultat->errorCode ?: $resultat->status), 0, 64);
                $preuveManquante = $idMessage === null && in_array($code, [
                    'template_not_configured', 'channel_not_configured', 'email_sender_not_configured',
                ], true);
                ReferenceCourrielAnnonce::livraisonsHistoriques()
                    ->where('id', $this->deliveryId)
                    ->where('annonce_id', $ligne->annonce_id)
                    ->where('email', $ligne->email)
                    ->where('mailpulse_request_id', $reference)
                    ->where('attempts', (int) $ligne->attempts + 1)
                    ->where('status', 'awaiting_dispatch')
                    ->where('error_code', 'submission_outcome_unknown')
                    ->whereNull('mailpulse_message_id')
                    ->whereNull('submitted_at')
                    ->whereNull('provider_delivered_at')
                    ->whereNull('provider_delayed_at')
                    ->whereNull('provider_failed_at')
                    ->update([
                        'status' => $preuveManquante ? 'awaiting_dispatch' : 'failed',
                        'error_code' => $preuveManquante ? 'submission_outcome_unknown' : $code,
                        'mailpulse_message_id' => $idMessage,
                        'provider_failed_at' => $preuveManquante ? null : now(),
                        'processing_at' => null,
                        'updated_at' => now(),
                    ]);
                Log::warning('Annonce : MailPulse a refuse un courriel', [
                    'annonce_id' => $annonce->id, 'livraison_id' => $ligne->id,
                    'statut' => $resultat->status, 'http' => $resultat->httpStatus,
                ]);
                return;
            }

            // Even an accepted response needs a durable message ID for tracking.
            $accepteAvecId = $resultat->isDispatchAccepted() && is_string($resultat->id)
                && trim($resultat->id) !== '';
            $etat = $accepteAvecId ? 'submitted' : 'awaiting_dispatch';
            $this->statut($etat, [
                'error_code' => $accepteAvecId ? null : 'submission_outcome_unknown',
                'mailpulse_message_id' => $resultat->id,
                // Retain the original school-qualified/legacy idempotency key.
                'dispatch_state' => $resultat->dispatchState,
                'submitted_at' => $accepteAvecId ? now() : null,
            ]);
        } catch (Throwable $e) {
            if ($soumissionCommencee) {
                // Includes unexpected HTTP-client exceptions and failures while
                // recording a successful response: do not send again on next job.
                $this->statut('awaiting_dispatch', [
                    'error_code' => 'submission_outcome_unknown',
                    'mailpulse_request_id' => $reference,
                ]);
                Log::warning('Annonce : resultat HTTP indetermine, reemission interdite', [
                    'livraison_id' => $this->deliveryId,
                ]);
                return;
            }
            $this->statut('retrying', ['error_code' => 'pre_submission_exception']);
            throw $e; // no HTTP submission has started; queue backoff applies
        }
    }

    /**
     * Les signaux terminaux de délivrabilité de cette instance interdisent
     * une nouvelle soumission, même sur une annonce différente.
     * La liste de suppression fournisseur doit rester un garde additionnel.
     */
    private function bloquerAdresseSupprimee(object $ligne): bool
    {
        if (! SuppressionCourrielAnnonce::estBloquee((string) $ligne->email)) {
            return false;
        }
        ReferenceCourrielAnnonce::livraisonsHistoriques()
            ->where('id', $this->deliveryId)
            ->whereIn('status', ['pending', 'retrying'])
            ->whereNull('submitted_at')
            ->whereNull('mailpulse_message_id')
            ->whereNull('provider_delivered_at')
            ->update([
                'status' => 'failed',
                'error_code' => 'suppressed_by_history',
                'processing_at' => null,
                'updated_at' => now(),
            ]);
        Log::notice('Annonce : adresse bloquee par historique local de delivrabilite', [
            'livraison_id' => $this->deliveryId,
        ]);

        return true;
    }

    private function reporter(int $attente, string $code): void
    {
        $this->statut('retrying', ['error_code' => $code]);
        $this->release(max(60, $attente));
    }

    private function statut(string $statut, array $attributs = []): void
    {
        ReferenceCourrielAnnonce::livraisonsHistoriques()->where('id', $this->deliveryId)
            ->whereIn('status', ['processing', 'retrying', 'awaiting_dispatch'])
            ->whereNull('submitted_at')
            ->whereNull('provider_delivered_at')
            ->update($attributs + [
                'status' => $statut,
                'processing_at' => null,
                'updated_at' => now(),
            ]);
    }

    public function failed(Throwable $exception): void
    {
        ReferenceCourrielAnnonce::livraisonsHistoriques()->where('id', $this->deliveryId)
            ->whereIn('status', ['processing', 'retrying'])
            ->update([
                // A local timeout / exhausted worker cannot prove that the
                // upstream provider did not accept the email. Quarantine it
                // until reconciliation, never offer it for blind resending.
                'status' => 'awaiting_dispatch',
                'error_code' => 'queue_outcome_unknown',
                'processing_at' => null,
                'updated_at' => now(),
            ]);
    }
}
