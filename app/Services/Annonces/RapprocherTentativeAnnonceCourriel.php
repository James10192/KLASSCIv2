<?php

namespace App\Services\Annonces;

use App\Services\MailPulse\MailPulseStatutsMessages;
use App\Services\MailPulse\RefusMailPulse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reconcile one v3 attempt by exact reference, never by POST.
 * Bounded read-only provider integration, independently gated from dispatch.
 */
final class RapprocherTentativeAnnonceCourriel
{
    private const ACTIFS = ['awaiting_dispatch', 'submitted', 'delayed'];

    public function __construct(private readonly MailPulseStatutsMessages $statuts) {}

    /**
     * At most 60 due attempts, ordered by polling deadline. The flag is
     * deliberately independent of the send flags: stopping new sends must
     * not prevent reconciliation of already submitted messages.
     */
    public function candidats(int $max): \Illuminate\Support\Collection
    {
        if (! $this->actif()) {
            return collect();
        }

        return DB::table('esbtp_annonce_email_attempts')
            ->whereIn('status', self::ACTIFS)
            ->where('dispatch_started_at', '>=', now()->subDays(30))
            ->where('reconcile_due_at', '<=', now())
            ->orderBy('reconcile_due_at')->orderBy('id')
            ->limit(max(1, min(60, $max)))
            ->get(['id', 'status', 'reconcile_due_at']);
    }

    public function actif(): bool
    {
        return filter_var(config('services.mailpulse.announcement_retry_reconcile_enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * A local CAS rotates the polling slot BEFORE the GET. It never grants
     * permission to send or changes business timestamps/audit. A crash or
     * overlapping cron will leave a bounded five-minute polling delay.
     */
    public function rapprocherPlanifie(object $candidat): string
    {
        if (! $this->actif()) {
            return 'invalid';
        }
        $pris = DB::table('esbtp_annonce_email_attempts')->where('id', $candidat->id)
            ->where('status', $candidat->status)->whereIn('status', self::ACTIFS)
            ->where('reconcile_due_at', $candidat->reconcile_due_at)
            ->where('reconcile_due_at', '<=', now())
            ->where('dispatch_started_at', '>=', now()->subDays(30))
            ->update(['reconcile_due_at' => now()->addMinutes(5)]);

        return $pris === 1 ? $this->rapprocher((int) $candidat->id) : 'conflict';
    }

    /** @return string changed|unchanged|invalid|introuvable|error|conflict|provider refusal code */
    public function rapprocher(int $id): string
    {
        $tenant = (string) config('app.tenant_code', 'default');
        $essai = DB::table('esbtp_annonce_email_attempts')->where('id', $id)->first();
        if (! $essai || ! $this->identite($essai, $tenant)) {
            return 'invalid';
        }
        $ligne = $this->livraison($essai)->first();
        if (! $this->contexte($essai, $ligne, $tenant)) {
            return 'invalid';
        }
        $etat = $this->statuts->lireParReference($essai->external_reference, $tenant);
        if (is_string($etat)) {
            return $etat === 'introuvable' || RefusMailPulse::bloquant($etat) ? $etat : 'error';
        }
        $messageId = $etat['id'] ?? null;
        if (! is_string($messageId) || $messageId === '' || strlen($messageId) > 191
            || preg_match('/[\x00-\x20\x7f]/', $messageId)
            || ($etat['recipient'] ?? null) !== strtolower(trim($ligne->email))
            || ($essai->provider_message_id !== null && $essai->provider_message_id !== $messageId)) {
            return 'invalid';
        }
        $correction = $this->transition($essai, $etat, $messageId);
        if ($correction === null) {
            return 'invalid';
        }
        if ($correction === []) {
            return 'unchanged';
        }

        return DB::transaction(function () use ($essai, $ligne, $tenant, $correction): string {
            // Same relative lock order as the sender: delivery before attempt.
            // No remote call and no rendering under these locks.
            $courante = $this->livraison($essai)->lockForUpdate()->first();
            $tentative = DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)->lockForUpdate()->first();
            if (! $tentative || ! $this->identite($tentative, $tenant)
                || ! $this->contexte($tentative, $courante, $tenant)
                || (array) $tentative !== (array) $essai || (array) $courante !== (array) $ligne) {
                return 'conflict';
            }
            $now = now();
            $parent = [];
            foreach ([
                'status' => 'status', 'provider_message_id' => 'mailpulse_message_id',
                'error_code' => 'error_code', 'submitted_at' => 'submitted_at',
                'failed_at' => 'provider_failed_at', 'delivered_at' => 'provider_delivered_at',
                'provider_delayed_at' => 'provider_delayed_at',
            ] as $source => $destination) {
                if (array_key_exists($source, $correction)) {
                    $parent[$destination] = $correction[$source];
                }
            }
            $preuveSuppression = [];
            if (SuppressionCourrielAnnonce::estCodeSuppression($correction['error_code'] ?? null)) {
                $key = base64_decode((string) config('services.mailpulse.announcement_attempt_key', ''), true);
                $preuveSuppression['suppression_fingerprint'] = SuppressionCourrielAnnonce::empreinteSuppression($courante->email, $tenant, $key);
            }
            $poll = in_array($correction['status'] ?? $essai->status, self::ACTIFS, true)
                ? [] : ['reconcile_due_at' => null];
            DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)
                ->update($correction + $preuveSuppression + $poll + ['updated_at' => $now]);
            $this->livraison($essai)->update($parent + ['updated_at' => $now]);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                'attempt_id' => $essai->id, 'event' => 'reconciled_'.($correction['status'] ?? $essai->status),
                'detail_code' => $correction['error_code'] ?? null, 'created_at' => $now,
            ]);

            return 'changed';
        }, 3);
    }

    private function identite(object $essai, string $tenant): bool
    {
        $ref = ReferenceCourrielAnnonce::tentative($tenant, (int) $essai->annonce_id, (int) $essai->delivery_id, (int) $essai->attempt_number);

        return $ref !== null && $essai->external_reference === $ref
            && (int) $essai->live_annonce_id === (int) $essai->annonce_id
            && (int) $essai->live_delivery_id === (int) $essai->delivery_id
            && $essai->dispatch_started_at !== null
            && in_array($essai->status, self::ACTIFS, true)
            && $essai->delivered_at === null && $essai->failed_at === null;
    }

    private function contexte(object $essai, ?object $ligne, string $tenant): bool
    {
        $key = base64_decode((string) config('services.mailpulse.announcement_attempt_key', ''), true);
        $keyId = (string) config('services.mailpulse.announcement_attempt_key_id', '');
        if (! $ligne || $key === false || strlen($key) !== 32 || $keyId === ''
            || $essai->recipient_key_id !== $keyId || ! is_string($essai->recipient_fingerprint)
            || $ligne->mailpulse_request_id !== $essai->external_reference
            || $ligne->status !== $essai->status || $ligne->mailpulse_message_id !== $essai->provider_message_id
            || $ligne->submitted_at !== $essai->submitted_at
            || $ligne->provider_delayed_at !== $essai->provider_delayed_at
            || $ligne->provider_delivered_at !== null || $ligne->provider_failed_at !== null) {
            return false;
        }
        $email = strtolower(trim((string) $ligne->email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && hash_equals($essai->recipient_fingerprint, RelanceCourrielsAnnonce::empreinte(
                $tenant, (int) $essai->annonce_id, (int) $essai->delivery_id, $email, $key
            ));
    }

    private function transition(object $essai, array $etat, string $messageId): ?array
    {
        $status = $etat['status'] ?? null;
        $dateRemise = $this->date($etat['delivered_at'] ?? null);
        $correction = ['provider_message_id' => $messageId];
        if (in_array($status, ['delivered', 'read'], true)) {
            if ($dateRemise === null) {
                return null;
            }
            $correction += ['status' => 'delivered', 'delivered_at' => $dateRemise, 'error_code' => null];
        } elseif (($etat['delivered_at'] ?? null) !== null) {
            return null; // contradictory evidence, not an inferred delivery
        } elseif (in_array($status, ['failed', 'cancelled', 'template_required'], true)) {
            $code = $etat['error_code'] ?? null;
            $correction += ['status' => 'failed', 'failed_at' => now(),
                'error_code' => mb_substr(is_string($code) && $code !== '' ? $code : $status, 0, 64)];
            // Proof for a future retry must be independently re-read; do not grant it here.
        } elseif (in_array($status, ['queued', 'processing', 'retrying', 'submission_unknown', 'sent', 'reconciled', 'duplicate_confirmed'], true)) {
            $retard = $essai->provider_delayed_at;
            foreach (array_slice(is_array($etat['delivery_delays'] ?? null) ? $etat['delivery_delays'] : [], 0, 20) as $event) {
                $date = $this->date(is_array($event) ? ($event['occurred_at'] ?? null) : null);
                if ($date !== null && ($retard === null || $date > $retard)) {
                    $retard = $date;
                }
            }
            if ($retard !== null) {
                $correction += ['status' => 'delayed', 'provider_delayed_at' => $retard, 'error_code' => null];
            } elseif ($status === 'sent' && $essai->status === 'awaiting_dispatch') {
                $correction += ['status' => 'submitted', 'submitted_at' => now(), 'error_code' => null];
            }
        } else {
            return null;
        }

        // Repeated snapshots do not write or generate another audit event.
        return array_filter($correction, fn ($value, $field) => $essai->{$field} !== $value, ARRAY_FILTER_USE_BOTH);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }

    private function livraison(object $essai): \Illuminate\Database\Query\Builder
    {
        return DB::table('esbtp_annonce_email_deliveries')->where('id', $essai->delivery_id)
            ->where('annonce_id', $essai->annonce_id);
    }
}
