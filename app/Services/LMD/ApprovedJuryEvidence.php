<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;

/** Empreinte des ECUE réellement consommés par la décision, pas des notes brutes. */
final class ApprovedJuryEvidence
{
    public static function ecues(Collection $notes, LMDBulletinService $bulletins): array
    {
        return $notes->map(fn ($note) => [
            'matiere_id' => (int) $note->matiere_id,
            'note' => $bulletins->noteEffectiveECUE($note),
        ])->sortBy('matiere_id')->values()->all();
    }

    public static function empreinte(array $ecues): string
    {
        return hash('sha256', 'jury-ecues-v1:'.json_encode($ecues, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }
}
