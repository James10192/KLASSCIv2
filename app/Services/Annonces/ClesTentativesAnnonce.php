<?php

namespace App\Services\Annonces;

/**
 * Bounded, per-instance HMAC key ring. Never log key material or fall back
 * to APP_KEY. Old versions verify existing identities only.
 */
final class ClesTentativesAnnonce
{
    /** @return array<string,string>|null null means malformed, [] means not configured */
    public static function registre(): ?array
    {
        $id = (string) config('services.mailpulse.announcement_attempt_key_id', '');
        $encoded = (string) config('services.mailpulse.announcement_attempt_key', '');
        $raw = config('services.mailpulse.announcement_attempt_previous_keys', '{}');
        if (! is_string($raw) || strlen($raw) > 1024) {
            return null;
        }
        $previous = json_decode($raw);
        if (! $previous instanceof \stdClass || count((array) $previous) > 4) {
            return null;
        }
        if ($id === '' && $encoded === '' && (array) $previous === []) {
            return [];
        }
        $keys = [];
        $seen = [];
        foreach ([[$id, $encoded], ...array_map(fn ($k, $v) => [(string) $k, $v], array_keys((array) $previous), array_values((array) $previous))] as [$version, $value]) {
            if (! preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $version) || ! is_string($value)
                || isset($seen[strtolower($version)])) {
                return null;
            }
            $key = base64_decode($value, true);
            if ($key === false || strlen($key) !== 32 || base64_encode($key) !== $value || in_array($key, $keys, true)) {
                return null;
            }
            $keys[$version] = $key;
            $seen[strtolower($version)] = true;
        }

        return $keys;
    }

    public static function pourVersion(?string $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        return self::registre()[$id] ?? null;
    }

    /** @return array{id:string,key:string}|null */
    public static function active(): ?array
    {
        $id = (string) config('services.mailpulse.announcement_attempt_key_id', '');
        $key = self::pourVersion($id);

        return $key === null ? null : ['id' => $id, 'key' => $key];
    }
}
