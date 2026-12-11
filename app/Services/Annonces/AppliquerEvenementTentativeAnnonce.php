<?php

namespace App\Services\Annonces;

use Illuminate\Support\Facades\DB;

/** Called only after the controller validates the signed standard envelope. */
final class AppliquerEvenementTentativeAnnonce
{
    private const ACTIFS = ['awaiting_dispatch', 'submitted', 'delayed'];
    private const SUPPRESSIONS = ['bounced', 'complained', 'suppressed'];

    public function appliquer(array $event): bool
    {
        $org = (string) config('services.mailpulse.external_organization_id', '');
        $tenant = (string) config('app.tenant_code', 'default');
        if (! filter_var(config('services.mailpulse.announcement_retry_reconcile_enabled'), FILTER_VALIDATE_BOOLEAN)
            || $org === '' || ! hash_equals($org, $event['organization_id'])
            || ! $this->identifiant($event['event_id']) || ! $this->identifiant($event['message_id'])) {
            return false;
        }
        $ref = ReferenceCourrielAnnonce::extraireTentative($event['external_reference'], $tenant);
        $date = $this->date($event['occurred_at']);
        if ($ref === null && SuppressionCourrielAnnonce::estCodeSuppression($event['state'])) {
            $v2 = ReferenceCourrielAnnonce::extraire($event['external_reference'], $tenant);
            if ($v2 && $v2['v2']) {
                $ref = $v2 + ['tentative' => 1];
            }
        }
        if ($ref === null || $date === null) {
            return false;
        }

        return DB::transaction(function () use ($ref, $event, $tenant, $date): bool {
            // Same relative lock order as GET and worker.
            $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $ref['livraison_id'])
                ->where('annonce_id', $ref['annonce_id'])->lockForUpdate()->first();
            $essai = DB::table('esbtp_annonce_email_attempts')->where('external_reference', $event['external_reference'])
                ->lockForUpdate()->first();
            $key = base64_decode((string) config('services.mailpulse.announcement_attempt_key', ''), true);
            $keyId = (string) config('services.mailpulse.announcement_attempt_key_id', '');
            $email = strtolower(trim($event['recipient_email']));
            if (! $essai || (int) $essai->annonce_id !== $ref['annonce_id']
                || (int) $essai->delivery_id !== $ref['livraison_id']
                || (int) $essai->attempt_number !== $ref['tentative']
                || ($ref['tentative'] >= 2 && ($essai->dispatch_started_at === null || $date < $essai->dispatch_started_at))
                || $key === false || strlen($key) !== 32 || $keyId === '' || $essai->recipient_key_id !== $keyId
                || ! is_string($essai->recipient_fingerprint)
                || ! hash_equals($essai->recipient_fingerprint, RelanceCourrielsAnnonce::empreinte(
                    $tenant, $ref['annonce_id'], $ref['livraison_id'], $email, $key
                ))) {
                return false;
            }
            $suppression = SuppressionCourrielAnnonce::estCodeSuppression($event['state']);
            $courante = $ref['tentative'] >= 2 && $ligne
                && $ligne->mailpulse_request_id === $event['external_reference']
                && strtolower(trim($ligne->email)) === $email;
            if (! $courante) {
                // Only safety signals for an exact, already known message are
                // accepted on historical snapshots. No parent mutation.
                if (! $suppression || $essai->provider_message_id === null
                    || $essai->provider_message_id !== $event['message_id']) {
                    return false;
                }

                return $this->conserverSuppression($essai, $event, $email, $tenant, $key, $date);
            }
            if ((int) $essai->live_annonce_id !== $ref['annonce_id']
                || (int) $essai->live_delivery_id !== $ref['livraison_id']
                || $essai->status !== $ligne->status
                || $essai->provider_message_id !== $ligne->mailpulse_message_id
                || ($essai->provider_message_id !== null && $essai->provider_message_id !== $event['message_id'])
                || $essai->delivered_at !== $ligne->provider_delivered_at
                || $essai->failed_at !== $ligne->provider_failed_at
                || $essai->submitted_at !== $ligne->submitted_at
                || $essai->provider_delayed_at !== $ligne->provider_delayed_at) {
                return false;
            }
            if (DB::table('esbtp_annonce_email_attempt_events')->where('attempt_id', $essai->id)
                ->where('provider_event_id', $event['event_id'])->exists()) {
                return true;
            }
            $state = $event['state'];
            $active = in_array($essai->status, self::ACTIFS, true);
            $correction = [];
            if ($active && $state === 'delivered') {
                $correction = ['status' => 'delivered', 'delivered_at' => $date, 'error_code' => null];
            } elseif ($active && $state === 'delivery_delayed'
                && ($essai->provider_delayed_at === null || $date > $essai->provider_delayed_at)) {
                $correction = ['status' => 'delayed', 'provider_delayed_at' => $date, 'error_code' => null];
            } elseif (($active && $state === 'failed')
                || (in_array($state, self::SUPPRESSIONS, true)
                    && ($active || $essai->status === 'delivered'
                        || ($essai->status === 'failed' && ! SuppressionCourrielAnnonce::estCodeSuppression($essai->error_code))))) {
                // A complaint/bounce/suppression is safety evidence, even after
                // delivery. Keep delivered_at intact and block future sending.
                $correction = ['status' => 'failed', 'failed_at' => $date, 'error_code' => $state];
            }
            if ($correction === []) {
                return $suppression && $essai->provider_message_id === $event['message_id']
                    ? $this->conserverSuppression($essai, $event, $email, $tenant, $key, $date)
                    : true; // stale/no-op, no audit amplification
            }
            $now = now();
            $correction['provider_message_id'] = $event['message_id'];
            $parent = [];
            foreach (['status' => 'status', 'delivered_at' => 'provider_delivered_at',
                'provider_delayed_at' => 'provider_delayed_at', 'failed_at' => 'provider_failed_at',
                'error_code' => 'error_code', 'provider_message_id' => 'mailpulse_message_id'] as $source => $dest) {
                if (array_key_exists($source, $correction)) {
                    $parent[$dest] = $correction[$source];
                }
            }
            $preuveSuppression = $suppression ? [
                'suppression_fingerprint' => SuppressionCourrielAnnonce::empreinteSuppression($email, $tenant, $key),
            ] : [];
            DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)->update($correction + $preuveSuppression + [
                'reconcile_due_at' => in_array($correction['status'], self::ACTIFS, true) ? $now->copy()->addMinutes(5) : null,
                'updated_at' => $now,
            ]);
            DB::table('esbtp_annonce_email_deliveries')->where('id', $ligne->id)->update($parent + ['updated_at' => $now]);
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                'attempt_id' => $essai->id, 'event' => 'webhook_'.$state,
                'provider_event_id' => $event['event_id'], 'occurred_at' => $date,
                'detail_code' => $correction['error_code'] ?? null, 'created_at' => $now,
            ]);

            return true;
        }, 3);
    }

    private function conserverSuppression(object $essai, array $event, string $email, string $tenant, string $key, string $date): bool
    {
        if (DB::table('esbtp_annonce_email_attempt_events')->where('attempt_id', $essai->id)
            ->where('provider_event_id', $event['event_id'])->exists()) {
            return true;
        }
        $empreinte = SuppressionCourrielAnnonce::empreinteSuppression($email, $tenant, $key);
        if ($essai->suppression_fingerprint !== null) {
            return hash_equals($essai->suppression_fingerprint, $empreinte);
        }
        DB::table('esbtp_annonce_email_attempts')->where('id', $essai->id)
            ->update(['suppression_fingerprint' => $empreinte]);
        DB::table('esbtp_annonce_email_attempt_events')->insert([
            'attempt_id' => $essai->id, 'event' => 'historical_suppression',
            'provider_event_id' => $event['event_id'], 'occurred_at' => $date,
            'detail_code' => $event['state'], 'created_at' => now(),
        ]);

        return true;
    }

    private function identifiant(mixed $value): bool
    {
        return is_string($value) && $value !== '' && strlen($value) <= 191 && ! preg_match('/[\x00-\x20\x7f]/', $value);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($value);
            $errors = \DateTimeImmutable::getLastErrors();
            if (($errors !== false && ($errors['warning_count'] || $errors['error_count']))
                || $date->getTimestamp() > now()->addMinutes(5)->timestamp) {
                return null;
            }

            return $date->setTimezone(new \DateTimeZone(config('app.timezone', 'UTC')))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            return null;
        }
    }
}
