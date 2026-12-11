<?php

namespace App\Services\Annonces;

use App\Models\ESBTPAnnonce;
use App\Jobs\Annonces\EnvoyerTentativeAnnonceCourriel;
use Illuminate\Support\Facades\Bus;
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
            ]);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                ['attempt_id' => $initial, 'event' => 'prior_failure_verified',
                    'detail_code' => $courant->error_code, 'actor_id' => $acteurId, 'created_at' => $maintenant],
                ['attempt_id' => $nouveau, 'event' => 'reserved',
                    'detail_code' => null, 'actor_id' => $acteurId, 'created_at' => $maintenant],
            ]);

            if ($enfiler) {
                // Synchronous insertion into the database queue, not synchronous
                // job execution. No deferred dispatch after the SQL commit.
                $jobId = Bus::dispatch((new EnvoyerTentativeAnnonceCourriel($nouveau))
                    ->onConnection('database')->onQueue('annonces')->beforeCommit());
                if (! is_int($jobId) && ! (is_string($jobId) && ctype_digit($jobId))) {
                    throw new \RuntimeException('Insertion du job de relance non confirmée.');
                }
                DB::table('esbtp_annonce_email_attempt_events')->insert([
                    'attempt_id' => $nouveau, 'event' => 'enqueued',
                    'actor_id' => $acteurId, 'created_at' => $maintenant,
                ]);
            }

            return 'reserved';
        }, 3);
    }

    private function fileAutorisee(): bool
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
