<?php

namespace App\Jobs\Annonces;

use App\Mail\Transport\CadenceMailPulse;
use App\Models\ESBTPAnnonce;
use App\Services\Annonces\CourrielAnnonce;
use App\Services\Annonces\ClesTentativesAnnonce;
use App\Services\Annonces\ReferenceCourrielAnnonce;
use App\Services\Annonces\RelanceCourrielsAnnonce;
use App\Services\Annonces\SuppressionCourrielAnnonce;
use App\Services\MailPulse\MailPulseClient;
use App\Services\MailPulse\MailPulseStatutsMessages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dormant v3 worker: internal SQL producer only, no public caller.
 * One irreversible frontier, never replay after it.
 */
final class EnvoyerTentativeAnnonceCourriel implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;
    public array $backoff = [60, 180, 600];

    public function __construct(public int $tentativeId, public int $generation = 0) {}

    public function handle(MailPulseClient $client, CadenceMailPulse $cadence, MailPulseStatutsMessages $statuts): void
    {
        if (! $this->autorise()) {
            return;
        }
        $tenant = (string) config('app.tenant_code', 'default');
        $essai = DB::table('esbtp_annonce_email_attempts')->where('id', $this->tentativeId)->first();
        if (! $essai || ! $this->identiteValide($essai, $tenant)) {
            return;
        }
        $annonce = ESBTPAnnonce::find($essai->annonce_id);
        $ligne = $this->livraison($essai)->first();
        if (! $this->contexteValide($annonce, $ligne, $essai, $tenant)) {
            return;
        }
        $precedent = $this->precedent($essai)->first();
        if (! $this->precedentValide($precedent, $essai, $ligne)) {
            return;
        }
        $email = strtolower(trim((string) $ligne->email));
        if (SuppressionCourrielAnnonce::estBloquee($email)) {
            return;
        }

        // Rendering and GET happen before SQL locks. No network under locks.
        $charge = app(CourrielAnnonce::class)->chargePourMailPulse(
            $annonce, $email, $essai->external_reference, $client, $essai->previous_reference
        );
        $debutPreuve = hrtime(true);
        $preuve = $statuts->lireParReference($essai->previous_reference, $tenant);
        $datePreuve = now();
        if (! RelanceCourrielsAnnonce::preuveValide($preuve, $ligne, $email)) {
            return;
        }
        $attente = $cadence->attenteAvantEnvoi();
        if ($attente !== null) {
            $this->release(max(60, $attente));
            return;
        }

        $pris = DB::transaction(function () use ($annonce, $ligne, $essai, $tenant, $email, $datePreuve, $debutPreuve): bool {
            // Same lock order as reservation: announcement, delivery, attempts.
            $actuelle = ESBTPAnnonce::query()->whereKey($annonce->id)->lockForUpdate()->first();
            $courante = $this->livraison($essai)->lockForUpdate()->first();
            $avant = $this->precedent($essai)->lockForUpdate()->first();
            $tentative = DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)->lockForUpdate()->first();
            if (! $this->autorise() || ! $tentative || ! $this->identiteValide($tentative, $tenant)
                || ! $this->contexteValide($actuelle, $courante, $tentative, $tenant)
                || ! $this->precedentValide($avant, $tentative, $courante)
                || $tentative->external_reference !== $essai->external_reference
                || $tentative->previous_reference !== $essai->previous_reference
                || $courante->email !== $ligne->email
                || $courante->mailpulse_message_id !== $ligne->mailpulse_message_id
                || $courante->error_code !== $ligne->error_code
                || $courante->updated_at !== $ligne->updated_at
                || $actuelle->getRawOriginal('updated_at') !== $annonce->getRawOriginal('updated_at')
                || $actuelle->titre !== $annonce->titre || $actuelle->contenu !== $annonce->contenu
                || SuppressionCourrielAnnonce::estBloquee($email)
                || ! RelanceCourrielsAnnonce::preuveRecente($debutPreuve)) {
                return false;
            }
            $now = now();
            DB::table('esbtp_annonce_email_attempts')->where('id', $tentative->id)->update([
                'status' => 'awaiting_dispatch', 'dispatch_started_at' => $now,
                'reconcile_due_at' => $now,
                'error_code' => 'submission_outcome_unknown', 'updated_at' => $now,
            ]);
            DB::table('esbtp_annonce_email_deliveries')->where('id', $courante->id)->update([
                'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
                'mailpulse_request_id' => $tentative->external_reference, 'mailpulse_message_id' => null,
                'provider_failed_at' => null, 'processing_at' => null, 'dispatch_state' => null,
                'attempts' => DB::raw('attempts + 1'), 'updated_at' => $now,
            ]);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                'attempt_id' => $tentative->id, 'event' => 'dispatch_boundary',
                'detail_code' => $avant->error_code, 'occurred_at' => $datePreuve, 'created_at' => $now,
            ]);

            return true;
        }, 3);

        if (! $pris) {
            return;
        }
        // All outcomes, even 429, remain awaiting_dispatch until the exact
        // v3 GET reconciles them. No response from POST alone authorizes replay.
        try {
            $client->sendEmailMessage($charge, $essai->external_reference);
        } catch (Throwable $exception) {
            Log::warning('Annonce : resultat v3 incertain', ['attempt_id' => $this->tentativeId]);
        }
    }

    private function autorise(): bool
    {
        $connexion = config('queue.connections.database.connection');

        return filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN)
            && filter_var(config('services.mailpulse.announcement_retry_dispatch_enabled'), FILTER_VALIDATE_BOOLEAN)
            && config('queue.default') === 'database'
            && (! $connexion || $connexion === DB::getDefaultConnection());
    }

    private function identiteValide(object $essai, string $tenant): bool
    {
        $reference = ReferenceCourrielAnnonce::tentative($tenant, (int) $essai->annonce_id, (int) $essai->delivery_id, 2);
        $precedente = ReferenceCourrielAnnonce::nouvelle($tenant, (int) $essai->annonce_id, (int) $essai->delivery_id);

        return $reference !== null && $precedente !== null
            && (int) $essai->attempt_number === 2 && $essai->status === 'reserved'
            && (int) $essai->queue_generation === $this->generation
            && $essai->external_reference === $reference && $essai->previous_reference === $precedente
            && (int) $essai->live_annonce_id === (int) $essai->annonce_id
            && (int) $essai->live_delivery_id === (int) $essai->delivery_id
            && $essai->dispatch_started_at === null && $essai->provider_message_id === null
            && $essai->submitted_at === null && $essai->delivered_at === null
            && $essai->provider_delayed_at === null && $essai->failed_at === null;
    }

    private function contexteValide(?ESBTPAnnonce $annonce, ?object $ligne, object $essai, string $tenant): bool
    {
        $key = ClesTentativesAnnonce::pourVersion($essai->recipient_key_id);
        if (! $annonce || ! $annonce->isActive() || ! $annonce->email_notification_enabled
            || ! $ligne || ! RelanceCourrielsAnnonce::eligible($ligne, $essai->previous_reference)
            || $key === null || ! is_string($essai->recipient_fingerprint)) {
            return false;
        }
        $email = strtolower(trim((string) $ligne->email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && hash_equals($essai->recipient_fingerprint, RelanceCourrielsAnnonce::empreinte(
                $tenant, (int) $essai->annonce_id, (int) $essai->delivery_id, $email, $key
            ));
    }

    private function precedentValide(?object $avant, object $essai, object $ligne): bool
    {
        return $avant !== null && $avant->status === 'failed'
            && $avant->external_reference === $essai->previous_reference
            && (int) $avant->annonce_id === (int) $essai->annonce_id
            && (int) $avant->live_annonce_id === (int) $essai->annonce_id
            && (int) $avant->live_delivery_id === (int) $essai->delivery_id
            && $avant->provider_message_id === $ligne->mailpulse_message_id
            && $avant->proof_code === $ligne->error_code && $avant->error_code === $ligne->error_code
            && $avant->proof_checked_at !== null
            && $avant->recipient_fingerprint === $essai->recipient_fingerprint
            && $avant->recipient_key_id === $essai->recipient_key_id
            && $avant->submitted_at === null && $avant->delivered_at === null
            && $avant->provider_delayed_at === null;
    }

    private function livraison(object $essai): \Illuminate\Database\Query\Builder
    {
        return DB::table('esbtp_annonce_email_deliveries')
            ->where('id', $essai->delivery_id)->where('annonce_id', $essai->annonce_id);
    }

    private function precedent(object $essai): \Illuminate\Database\Query\Builder
    {
        return DB::table('esbtp_annonce_email_attempts')
            ->where('delivery_id', $essai->delivery_id)->where('attempt_number', 1);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Annonce : job v3 en echec, etat conserve', [
            'attempt_id' => $this->tentativeId, 'exception_type' => get_class($exception),
        ]);
    }
}
