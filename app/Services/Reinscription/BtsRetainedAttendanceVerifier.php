<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Support\Attendance\AttendanceNoteRule;
use stdClass;

/** Concordance des compteurs enregistrés, pas des événements de présence sources. */
final class BtsRetainedAttendanceVerifier
{
    public function verifier(stdClass $reference, mixed $justifiees, mixed $nonJustifiees, mixed $note, float $moyenneBrute): array
    {
        $refus = static fn (string $motif): array => [
            'concordance' => false, 'motif' => $motif, 'note_rejouee' => null, 'moyenne_avec_assiduite' => null,
        ];
        $politique = $reference->regles_observees->assiduite ?? null;
        if (($reference->schema ?? null) !== 1 || ! $politique instanceof stdClass
            || ! is_bool($politique->active ?? null) || ! ($politique->bareme ?? null) instanceof stdClass) {
            return $refus('politique_assiduite_non_conservee');
        }

        $bareme = json_decode(json_encode($politique->bareme, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        if (AttendanceNoteRule::validationErrors($bareme) !== []) {
            return $refus('bareme_assiduite_invalide');
        }
        if (! self::nombreValide($note) || ! self::nombreValide($justifiees) || ! self::nombreValide($nonJustifiees)
            || (float) $justifiees < 0 || (float) $nonJustifiees < 0
            || ! is_finite($moyenneBrute) || $moyenneBrute < 0 || $moyenneBrute > 20) {
            return $refus('compteurs_ou_note_assiduite_invalides');
        }

        $attendue = $politique->active
            ? AttendanceNoteRule::fromArray($bareme)->resolve((float) $justifiees, (float) $nonJustifiees)
            : 0.0;
        if (! is_finite($attendue) || round($attendue, 2) !== round((float) $note, 2)) {
            return $refus('note_assiduite_divergente');
        }

        return [
            'concordance' => true, 'motif' => null, 'note_rejouee' => round($attendue, 2),
            // Comme le bulletin enregistré : addition des deux valeurs stockées,
            // sans borner artificiellement à 20 ni produire une décision.
            'moyenne_avec_assiduite' => round($moyenneBrute + round($attendue, 2), 2),
        ];
    }

    private static function nombreValide(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }
}
