<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Models\ESBTPResultatMatiere;
use stdClass;

/**
 * Concordance arithmétique des lignes enregistrées avec une maquette conservée.
 * Ne certifie ni les notes sources, ni l'assiduité, ni une décision officielle.
 * Aucun accès SQL : le consommateur doit fournir les lignes du bulletin exact.
 */
final class BtsRetainedAggregateVerifier
{
    /** @param iterable<object> $lignes Lignes actives brutes du bulletin (sans cast de coefficient). */
    public function verifier(stdClass $reference, iterable $lignes, mixed $moyenneBrute): array
    {
        $refus = static fn (string $motif): array => [
            'concordance' => false, 'motif' => $motif, 'moyenne_rejouee' => null,
        ];
        if (($reference->schema ?? null) !== 1
            || ($reference->regles_observees->mode_moyenne ?? null) !== 'ponderee'
            || ! is_array($reference->subjects ?? null) || $reference->subjects === []) {
            return $refus('reference_non_prise_en_charge');
        }

        $coefficients = [];
        foreach ($reference->subjects as $matiere) {
            $id = $matiere->id ?? null;
            $coef = $matiere->reference_bts->coefficient_classe ?? null;
            // Le repli à l'autre semestre ne suffit pas comme preuve du coefficient.
            if (! is_int($id) || $id < 1 || isset($coefficients[$id])
                || ! in_array($matiere->reference_bts->origine ?? null, ['classe', 'filiere_semestre'], true)
                || ! self::nombreValide($coef) || (float) $coef <= 0) {
                return $refus('coefficient_ou_maquette_invalide');
            }
            $coefficients[$id] = (float) $coef;
        }

        $vues = [];
        $points = 0.0;
        $poids = 0.0;
        foreach ($lignes as $ligne) {
            $id = filter_var($ligne->matiere_id ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false || ! isset($coefficients[$id]) || isset($vues[$id])) {
                return $refus('matiere_hors_maquette_ou_dupliquee');
            }
            $vues[$id] = true;
            if (! self::nombreValide($ligne->coefficient ?? null)
                || (float) $ligne->coefficient !== $coefficients[$id]) {
                return $refus('coefficient_divergent');
            }
            $note = $ligne->moyenne ?? null;
            $statut = $ligne->statut ?? null;
            if ($statut === ESBTPResultatMatiere::STATUT_DISPENSE && $note === null) {
                continue;
            }
            if ($statut !== ESBTPResultatMatiere::STATUT_NOTE || ! self::noteValide($note)) {
                return $refus('note_manquante_ou_etat_invalide');
            }
            $points += (float) $note * $coefficients[$id];
            $poids += $coefficients[$id];
        }
        if (count($vues) !== count($coefficients) || $poids <= 0 || ! self::noteValide($moyenneBrute)) {
            return $refus('couverture_ou_moyenne_incomplete');
        }

        $rejouee = round($points / $poids, 2);
        if ($rejouee !== round((float) $moyenneBrute, 2)) {
            return $refus('moyenne_brute_divergente');
        }

        return ['concordance' => true, 'motif' => null, 'moyenne_rejouee' => $rejouee];
    }

    private static function nombreValide(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }

    private static function noteValide(mixed $valeur): bool
    {
        return self::nombreValide($valeur) && (float) $valeur >= 0 && (float) $valeur <= 20;
    }
}
