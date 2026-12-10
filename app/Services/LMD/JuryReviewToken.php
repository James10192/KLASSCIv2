<?php

declare(strict_types=1);

namespace App\Services\LMD;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/** Jeton de revue authentifié, lié au compte et au jury, valable 10 minutes. */
final class JuryReviewToken
{
    public static function creer(int $juryId, int $acteurId, array $revue, string $usage = 'calcul', ?int $documentId = null): string
    {
        return Crypt::encryptString(json_encode([
            'schema' => 1, 'jury' => $juryId, 'acteur' => $acteurId,
            'usage' => $usage, 'document_id' => $documentId,
            'expire' => now()->addMinutes(10)->timestamp,
            'selection' => $revue['selection'], 'empreinte_revue' => $revue['empreinte_revue'],
            'projection' => $revue['projection'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    public static function lire(string $jeton, int $juryId, int $acteurId, string $usage = 'calcul', ?int $documentId = null): array
    {
        try {
            $data = json_decode(Crypt::decryptString($jeton), true, 32, JSON_THROW_ON_ERROR);
        } catch (DecryptException | \JsonException) {
            abort(409, 'Jeton de revue invalide. Recommencez la revue.');
        }

        abort_unless(is_array($data) && ($data['schema'] ?? null) === 1
            && ($data['jury'] ?? null) === $juryId && ($data['acteur'] ?? null) === $acteurId
            && ($data['usage'] ?? 'calcul') === $usage && ($data['document_id'] ?? null) === $documentId
            && is_int($data['expire'] ?? null) && $data['expire'] > now()->timestamp
            && is_array($data['selection'] ?? null)
            && is_string($data['empreinte_revue'] ?? null), 409, 'Revue expirée ou hors périmètre. Recommencez la revue.');

        return $data;
    }
}
