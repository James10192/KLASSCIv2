<?php

namespace App\Services\Annonces;

use App\Models\ESBTPAnnonce;
use App\Jobs\Annonces\EnvoyerTentativeAnnonceCourriel;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Queue\DatabaseQueue;
use App\Services\MailPulse\MailPulseStatutsMessages;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Internal preparation of the first explicit v3 retry (#1758).
 * No route, parent status change or transport POST is performed. The explicit
 * programmer entry point adds the SQL job in the same transaction.
 * A future authorized caller must enforce effective permissions and quota.
 */
final class RelanceCourrielsAnnonce
{
    private const REFUS_AVANT_FOURNISSEUR = [
        'template_not_configured', 'channel_not_configured', 'email_sender_not_configured',
    ];

    public function __construct(private readonly MailPulseStatutsMessages $mailpulse) {}

    /** @return string reserved|duplicate|unavailable|ineligible|changed */
    public function reserver(int $annonceId, int $deliveryId, int $acteurId, string $token): string
    {
        return $this->preparer($annonceId, $deliveryId, $acteurId, $token, false);
    }

    /** Internal only. Caller must enforce effective permission and quota. */
    public function programmer(int $annonceId, int $deliveryId, int $acteurId, string $token): string
    {
        return $this->preparer($annonceId, $deliveryId, $acteurId, $token, true);
    }

    private function preparer(int $annonceId, int $deliveryId, int $acteurId, string $token, bool $enfiler): string
    {
        if (! filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN)
            || config('queue.default') !== 'database'
            || ($enfiler && ! $this->fileAutorisee())
            || $acteurId < 1 || ! Str::isUuid($token)) {
            return 'unavailable';
        }
        $token = strtolower($token);
        $tenant = (string) config('app.tenant_code', 'default');
        $precedente = ReferenceCourrielAnnonce::nouvelle($tenant, $annonceId, $deliveryId);
        $reference = ReferenceCourrielAnnonce::tentative($tenant, $annonceId, $deliveryId, 2);
        $active = ClesTentativesAnnonce::active();
        if ($precedente === null || $reference === null || $active === null) {
            return 'unavailable';
        }
        $keyId = $active['id'];
        $key = $active['key'];

        $annonce = ESBTPAnnonce::find($annonceId, ['id', 'is_published', 'date_publication', 'date_expiration', 'email_notification_enabled']);
        if (! $annonce || ! $annonce->isActive() || ! $annonce->email_notification_enabled) {
            return 'ineligible';
        }

        $ligne = $this->livraison($annonceId, $deliveryId)->first();
        if (! $ligne || ! self::eligible($ligne, $precedente)) {
            return 'ineligible';
        }
        // Avoid remote reads on repeated requests. The authoritative check is under lock.
        $dernier = $this->dernier($deliveryId)->first();
        if ($dernier) {
            return $this->doublon($dernier, $acteurId, $token);
        }

        $email = strtolower(trim((string) $ligne->email));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || SuppressionCourrielAnnonce::estBloquee($email)) {
            return 'ineligible';
        }

        // Never hold a SQL lock during the remote read.
        $debutPreuve = hrtime(true);
        $preuve = $this->mailpulse->lireParReference($precedente, $tenant);
        $datePreuve = now();
        if (is_string($preuve) && $preuve !== 'introuvable') {
            // A provider/configuration/contract failure must stop further batch admissions.
            return 'unavailable';
        }
        if (! self::preuveValide($preuve, $ligne, $email)) {
            return 'ineligible';
        }

        // Scoped fingerprint: no clear address or cross-campaign address identifier.
        $empreinte = self::empreinte($tenant, $annonceId, $deliveryId, $email, $key);

        return DB::transaction(function () use ($annonceId, $deliveryId, $acteurId, $token, $ligne, $precedente, $reference, $email, $empreinte, $keyId, $key, $datePreuve, $debutPreuve, $enfiler): string {
            // One lock order: announcement, delivery, attempt, local SQL job.
            // No HTTP or external queue backend inside the transaction.
            $annonce = ESBTPAnnonce::query()->select(['id', 'is_published', 'date_publication', 'date_expiration', 'email_notification_enabled'])
                ->whereKey($annonceId)->lockForUpdate()->first();
            if (! $annonce || ! $annonce->isActive() || ! $annonce->email_notification_enabled) {
                return 'changed';
            }
            $courant = $this->livraison($annonceId, $deliveryId)->lockForUpdate()->first();
            if (! $courant || ! self::eligible($courant, $precedente)
                || $courant->email !== $ligne->email
                || $courant->mailpulse_message_id !== $ligne->mailpulse_message_id
                || $courant->error_code !== $ligne->error_code
                || $courant->provider_failed_at !== $ligne->provider_failed_at
                || $courant->updated_at !== $ligne->updated_at) {
                return 'changed';
            }
            $dernier = $this->dernier($deliveryId)->lockForUpdate()->first();
            if ($dernier) {
                return $this->doublon($dernier, $acteurId, $token);
            }
            $active = ClesTentativesAnnonce::active();
            if (! filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN)
                || config('queue.default') !== 'database'
                || ($enfiler && ! $this->fileAutorisee())
                || $active === null || $active['id'] !== $keyId || ! hash_equals($key, $active['key'])
                || SuppressionCourrielAnnonce::estBloquee($email)
                || ! self::preuveRecente($debutPreuve)) {
                return 'changed';
            }

            // The announcement row serializes admissions for this campaign.
            // Use a current, bounded locking read, not an older MVCC snapshot.
            if ($enfiler && ! $this->quotaDisponible($annonceId)) {
                return 'quota';
            }
            $maintenant = now();
            $commun = [
                'annonce_id' => $annonceId, 'delivery_id' => $deliveryId,
                'live_annonce_id' => $annonceId, 'live_delivery_id' => $deliveryId,
                'recipient_fingerprint' => $empreinte, 'recipient_key_id' => $keyId,
                'created_at' => $maintenant, 'updated_at' => $maintenant,
            ];
            $initial = DB::table('esbtp_annonce_email_attempts')->insertGetId($commun + [
                'attempt_number' => 1, 'external_reference' => $precedente,
                'status' => 'failed', 'provider_message_id' => $courant->mailpulse_message_id,
                'error_code' => $courant->error_code, 'failed_at' => $courant->provider_failed_at,
                'proof_code' => $courant->error_code, 'proof_checked_at' => $datePreuve,
            ]);
            $nouveau = DB::table('esbtp_annonce_email_attempts')->insertGetId($commun + [
                'attempt_number' => 2, 'external_reference' => $reference,
                'previous_reference' => $precedente, 'status' => 'reserved',
                'requested_by' => $acteurId, 'request_token' => $token,
                'queue_generation' => $enfiler ? 1 : 0,
            ]);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                ['attempt_id' => $initial, 'event' => 'prior_failure_verified',
                    'detail_code' => $courant->error_code, 'actor_id' => $acteurId, 'created_at' => $maintenant],
                ['attempt_id' => $nouveau, 'event' => 'reserved',
                    'detail_code' => null, 'actor_id' => $acteurId, 'created_at' => $maintenant],
            ]);

            if ($enfiler) {
                $this->enfiler($nouveau, 1);
                DB::table('esbtp_annonce_email_attempt_events')->insert([
                    'attempt_id' => $nouveau, 'event' => 'enqueued',
                    'actor_id' => $acteurId, 'created_at' => $maintenant,
                ]);
            }

            return 'reserved';
        }, 3);
    }

    /**
     * Explicit, single-attempt recovery. Never infer provider non-submission
     * from a missing SQL job ID. Caller must authorize the actor and quota.
     * A new generation fences even a still-running old queue job.
     */
    public function recuperer(int $annonceId, int $deliveryId, int $tentativeId, int $acteurId): string
    {
        if ($acteurId < 1 || ! $this->fileAutorisee()
            || ! filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN)) {
            return 'unavailable';
        }
        $tenant = (string) config('app.tenant_code', 'default');
        $ref = ReferenceCourrielAnnonce::tentative($tenant, $annonceId, $deliveryId, 2);
        $precedente = ReferenceCourrielAnnonce::nouvelle($tenant, $annonceId, $deliveryId);
        if ($ref === null || $precedente === null) {
            return 'ineligible';
        }

        return DB::transaction(function () use ($annonceId, $deliveryId, $tentativeId, $acteurId, $tenant, $ref, $precedente): string {
            $annonce = ESBTPAnnonce::query()->whereKey($annonceId)->lockForUpdate()->first();
            $ligne = $this->livraison($annonceId, $deliveryId)->lockForUpdate()->first();
            $avant = DB::table('esbtp_annonce_email_attempts')->where('delivery_id', $deliveryId)
                ->where('attempt_number', 1)->lockForUpdate()->first();
            $essai = DB::table('esbtp_annonce_email_attempts')->where('id', $tentativeId)
                ->where('annonce_id', $annonceId)->where('delivery_id', $deliveryId)->lockForUpdate()->first();
            if (! $this->fileAutorisee()
                || ! filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN)
                || ! $annonce || ! $annonce->isActive() || ! $annonce->email_notification_enabled
                || ! $ligne || ! self::eligible($ligne, $precedente)
                || ! $essai || ! $avant || (int) $essai->requested_by !== $acteurId
                || (int) $essai->attempt_number !== 2 || $essai->status !== 'reserved'
                || ! in_array((int) $essai->queue_generation, [0, 1], true)
                || $essai->external_reference !== $ref || $essai->previous_reference !== $precedente
                || (int) $essai->live_annonce_id !== $annonceId || (int) $essai->live_delivery_id !== $deliveryId
                || $essai->dispatch_started_at !== null || $essai->provider_message_id !== null
                || $essai->submitted_at !== null || $essai->failed_at !== null
                || $essai->delivered_at !== null || $essai->provider_delayed_at !== null
                || $essai->updated_at === null || $essai->updated_at > now()->subHours(2)->format('Y-m-d H:i:s')
                || $avant->status !== 'failed' || $avant->external_reference !== $precedente
                || (int) $avant->annonce_id !== $annonceId
                || (int) $avant->live_annonce_id !== $annonceId || (int) $avant->live_delivery_id !== $deliveryId
                || $avant->provider_message_id !== $ligne->mailpulse_message_id
                || $avant->proof_code !== $ligne->error_code || $avant->error_code !== $ligne->error_code
                || $avant->proof_checked_at === null || $avant->submitted_at !== null
                || $avant->delivered_at !== null || $avant->provider_delayed_at !== null
                || $avant->recipient_key_id !== $essai->recipient_key_id
                || $avant->recipient_fingerprint !== $essai->recipient_fingerprint) {
                return 'ineligible';
            }
            $key = ClesTentativesAnnonce::pourVersion($essai->recipient_key_id);
            $email = strtolower(trim($ligne->email));
            if ($key === null || ! is_string($essai->recipient_fingerprint)
                || ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || ! hash_equals($essai->recipient_fingerprint, self::empreinte($tenant, $annonceId, $deliveryId, $email, $key))
                || SuppressionCourrielAnnonce::estBloquee($email)) {
                return 'ineligible';
            }
            // At most ONE explicit recovery, even for a reservation-only row.
            // The worker still needs fresh provider proof before any POST.
            $now = now();
            DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)->update([
                'queue_generation' => 2, 'updated_at' => $now,
            ]);
            $this->enfiler($tentativeId, 2);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                'attempt_id' => $tentativeId, 'event' => 'recovery_enqueued',
                'actor_id' => $acteurId, 'created_at' => $now,
            ]);

            return 'recovered';
        }, 3);
    }

    private function enfiler(int $id, int $generation): void
    {
        $queue = Queue::connection('database');
        if (! $queue instanceof DatabaseQueue || $queue->getDatabase() !== DB::connection()
            || DB::transactionLevel() < 1) {
            throw new \RuntimeException('Connexion SQL effective de relance incompatible.');
        }
        $jobId = Bus::dispatch((new EnvoyerTentativeAnnonceCourriel($id, $generation))
            ->onConnection('database')->onQueue('annonces')->beforeCommit());
        if ((! is_int($jobId) && ! (is_string($jobId) && ctype_digit($jobId))) || (int) $jobId < 1) {
            throw new \RuntimeException('Insertion du job de relance non confirmée.');
        }
    }

    private function quotaDisponible(int $annonceId): bool
    {
        $limite = max(1, min(60, (int) config('services.mailpulse.announcement_retry_campaign_hourly_limit', 10)));

        return DB::table('esbtp_annonce_email_attempts')->where('annonce_id', $annonceId)
            ->where('attempt_number', 2)->where('created_at', '>=', now()->subHour())
            ->orderBy('created_at')->orderBy('id')->limit($limite)
            ->lockForUpdate()->get(['id'])->count() < $limite;
    }

    public function fileAutorisee(): bool
    {
        $connexion = config('queue.connections.database.connection');

        return filter_var(config('services.mailpulse.announcement_retry_enqueue_enabled'), FILTER_VALIDATE_BOOLEAN)
            && filter_var(config('services.mailpulse.announcement_retry_dispatch_enabled'), FILTER_VALIDATE_BOOLEAN)
            && filter_var(config('services.mailpulse.announcement_retry_reconcile_enabled'), FILTER_VALIDATE_BOOLEAN)
            && config('queue.default') === 'database'
            && config('queue.connections.database.driver') === 'database'
            && config('queue.connections.database.table') === 'jobs'
            && config('queue.connections.database.after_commit') === false
            && (! $connexion || $connexion === DB::getDefaultConnection());
    }

    private function livraison(int $annonceId, int $deliveryId): \Illuminate\Database\Query\Builder
    {
        return DB::table('esbtp_annonce_email_deliveries')
            ->where('annonce_id', $annonceId)->where('id', $deliveryId)
            ->select(['id', 'email', 'status', 'error_code', 'mailpulse_request_id',
                'mailpulse_message_id', 'provider_failed_at', 'provider_delivered_at',
                'provider_delayed_at', 'submitted_at', 'updated_at']);
    }

    private function dernier(int $deliveryId): \Illuminate\Database\Query\Builder
    {
        return DB::table('esbtp_annonce_email_attempts')->where('delivery_id', $deliveryId)
            ->orderByDesc('attempt_number')->select(['id', 'requested_by', 'request_token']);
    }

    public static function empreinte(string $tenant, int $annonceId, int $deliveryId, string $email, string $key): string
    {
        return hash_hmac('sha256', implode("\0", ['announcement-email-v1', $tenant, $annonceId, $deliveryId, $email]), $key);
    }

    public static function preuveRecente(int $debut): bool
    {
        $age = hrtime(true) - $debut;

        return $age >= 0 && $age <= 30_000_000_000;
    }

    public static function preuveValide(array|string $preuve, object $ligne, string $email): bool
    {
        return is_array($preuve)
            && ($preuve['pre_dispatch_failure'] ?? null) === true
            && ($preuve['status'] ?? null) === 'failed'
            && ($preuve['id'] ?? null) === $ligne->mailpulse_message_id
            && ($preuve['recipient'] ?? null) === $email
            && ($preuve['error_code'] ?? null) === $ligne->error_code
            && ($preuve['delivered_at'] ?? null) === null
            && empty($preuve['delivery_delays']);
    }

    public static function eligible(object $ligne, string $precedente): bool
    {
        return $ligne->status === 'failed'
            && in_array($ligne->error_code, self::REFUS_AVANT_FOURNISSEUR, true)
            && $ligne->mailpulse_request_id === $precedente
            && is_string($ligne->mailpulse_message_id) && trim($ligne->mailpulse_message_id) !== ''
            && $ligne->provider_delivered_at === null && $ligne->provider_delayed_at === null
            && $ligne->submitted_at === null;
    }

    private function doublon(object $dernier, int $acteurId, string $token): string
    {
        return (int) $dernier->requested_by === $acteurId && $dernier->request_token === $token
            ? 'duplicate' : 'ineligible';
    }
}
