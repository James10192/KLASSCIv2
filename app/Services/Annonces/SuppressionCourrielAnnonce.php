<?php

namespace App\Services\Annonces;

use App\Services\Emails\AnalyseurEmail;
use Illuminate\Support\Facades\DB;

/**
 * Blocage local conservateur pour les adresses ayant déjà produit un signal
 * terminal de rebond, de plainte ou de suppression sur cette instance.
 *
 * Ne remplace PAS la consultation des suppressions fournisseur : l'absence
 * d'antécédent dans KLASSCI n'est jamais une preuve d'acceptabilité.
 */
final class SuppressionCourrielAnnonce
{
    private const CODES = [
        'email_bounced', 'email_complained', 'email_suppressed',
        'bounced', 'complained', 'suppressed',
    ];

    /** Domaine fabrique par KLASSCI, d'apres la liste centrale `DomainesSuspects`. */
    public static function estFactice(string $email): bool
    {
        $arobase = strrpos($email, '@');

        return $arobase !== false && app(AnalyseurEmail::class)
            ->estFactice(mb_strtolower(trim(substr($email, $arobase + 1))));
    }

    public static function estBloquee(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || self::estFactice($email)) {
            return true;
        }

        return DB::table('esbtp_annonce_email_deliveries')
            ->where('email', $email)
            ->where('status', 'failed')
            ->whereIn('error_code', self::CODES)
            ->exists() || isset(self::historiquesBloquees([$email])[$email]);
    }

    public static function estCodeSuppression(?string $code): bool
    {
        return in_array($code, self::CODES, true);
    }

    /** Domain-separated, tenant-local fingerprint; only stored on suppression evidence. */
    public static function empreinteSuppression(string $email, string $tenant, string $key): string
    {
        return hash_hmac('sha256', implode("\0", ['announcement-suppression-v1', $tenant, strtolower(trim($email))]), $key);
    }

    /** @return array<string, true> */
    public static function historiquesBloquees(array $emails): array
    {
        $keys = ClesTentativesAnnonce::registre();
        $tenant = (string) config('app.tenant_code', 'default');
        if ($keys === null) {
            throw new \RuntimeException('Registre de clés annonces invalide.');
        }
        // Never interpret a missing historical key as an unblocked address.
        // Fail the operation, not the recipient: do not manufacture a bounce.
        $inconnues = DB::table('esbtp_annonce_email_attempts')->whereNotNull('suppression_fingerprint')
            ->where(function ($query) use ($keys): void {
                $query->whereNull('recipient_key_id')->orWhereNotIn('recipient_key_id', array_keys($keys));
            })->exists();
        if ($inconnues || ($keys !== [] && ReferenceCourrielAnnonce::nouvelle($tenant, 1, 1) === null)) {
            throw new \RuntimeException('Vérification des suppressions annonces indisponible.');
        }
        $bloquees = [];
        foreach (array_chunk(array_unique($emails), 200) as $lot) {
            foreach ($keys as $keyId => $key) {
                $parEmpreinte = [];
                foreach ($lot as $email) {
                    $parEmpreinte[self::empreinteSuppression($email, $tenant, $key)] = strtolower(trim($email));
                }
                $empreintes = DB::table('esbtp_annonce_email_attempts')
                    ->where('recipient_key_id', (string) $keyId)->whereIn('suppression_fingerprint', array_keys($parEmpreinte))
                    ->distinct()->pluck('suppression_fingerprint');
                foreach ($empreintes as $empreinte) {
                    $bloquees[$parEmpreinte[$empreinte]] = true;
                }
            }
        }

        return $bloquees;
    }

    /** @return array<string, true> */
    public static function adressesBloquees(): array
    {
        $bloquees = [];
        DB::table('esbtp_annonce_email_deliveries')
            ->where('status', 'failed')
            ->whereIn('error_code', self::CODES)
            ->select('id', 'email')
            ->orderBy('id')
            ->chunkById(500, function ($lignes) use (&$bloquees): void {
                foreach ($lignes as $ligne) {
                    $bloquees[strtolower(trim((string) $ligne->email))] = true;
                }
            });

        return $bloquees;
    }
}
