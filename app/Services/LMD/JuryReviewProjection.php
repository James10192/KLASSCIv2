<?php

declare(strict_types=1);

namespace App\Services\LMD;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Contracts\Encryption\DecryptException;

/**
 * Projection éphémère, chiffrée au repos, de la revue déjà calculée.
 * Aucun nouveau calcul de la cohorte lors de la navigation.
 * Le jeton authentifié reste la seule autorisation de lecture.
 */
final class JuryReviewProjection
{
    private const TAILLE = 25;

    public static function conserver(array $lignes): string
    {
        $id = bin2hex(random_bytes(24));
        $expire = now()->addMinutes(10);
        $pages = array_chunk($lignes, self::TAILLE);
        foreach ($pages as $index => $page) {
            if (! Cache::put(self::cle($id, $index + 1), Crypt::encryptString(json_encode([
                'page' => $index + 1, 'total' => count($lignes), 'lignes' => $page,
            ], JSON_THROW_ON_ERROR)), $expire)) {
                throw new \RuntimeException('Le stockage temporaire de revue est indisponible.');
            }
        }

        return $id;
    }

    public static function page(?string $id, int $page): array
    {
        abort_unless(is_string($id) && preg_match('/^[a-f0-9]{48}$/D', $id) && $page >= 1, 409, 'Revue indisponible. Recommencez la revue.');
        $chiffre = Cache::get(self::cle($id, $page));
        abort_unless(is_string($chiffre), 409, 'Revue expirée ou indisponible. Recommencez la revue.');
        try {
            $data = json_decode(Crypt::decryptString($chiffre), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException) {
            abort(409, 'Revue indisponible. Recommencez la revue.');
        }
        abort_unless(is_array($data) && ($data['page'] ?? null) === $page, 409);

        return $data + ['suivant' => $page * self::TAILLE < $data['total'] ? $page + 1 : null];
    }

    private static function cle(string $id, int $page): string
    {
        return 'jury-review-projection:v1:'.$id.':'.$page;
    }
}
