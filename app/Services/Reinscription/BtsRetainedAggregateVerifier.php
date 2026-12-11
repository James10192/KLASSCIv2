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
        $regles = $reference->regles_observees ?? null;
        $mode = $regles->mode_moyenne ?? null;
        if (($reference->schema ?? null) !== 1
            || ! in_array($mode, ['ponderee', 'blocs'], true)
            || ! is_array($reference->subjects ?? null) || $reference->subjects === []) {
            return $refus('reference_non_prise_en_charge');
        }

        $coefficients = [];
        $blocs = [];
        $poidsBlocs = [];
        if ($mode === 'blocs') {
            $poidsBlocs = [
                'generale' => $regles->coef_bloc_general ?? null,
                'technologique_professionnelle' => $regles->coef_bloc_professionnel ?? null,
            ];
            foreach ($poidsBlocs as $poidsBloc) {
                if (! self::nombreValide($poidsBloc) || (float) $poidsBloc < 0) {
                    return $refus('poids_blocs_invalides');
                }
            }
        }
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
            if ($mode === 'blocs') {
                $bloc = $matiere->reference_bts->bloc_classe_explicite ?? null;
                if (! is_string($bloc) || ! array_key_exists($bloc, $poidsBlocs)) {
                    return $refus('classification_blocs_non_conservee');
                }
                $blocs[$id] = $bloc;
            }
        }

        $vues = [];
        $points = 0.0;
        $poids = 0.0;
        $pointsParBloc = [];
        $poidsParBloc = [];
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
            if ($mode === 'blocs') {
                $bloc = $blocs[$id];
                $pointsParBloc[$bloc] = ($pointsParBloc[$bloc] ?? 0.0) + (float) $note * $coefficients[$id];
                $poidsParBloc[$bloc] = ($poidsParBloc[$bloc] ?? 0.0) + $coefficients[$id];
            }
        }
        if (count($vues) !== count($coefficients) || $poids <= 0 || ! self::noteValide($moyenneBrute)) {
            return $refus('couverture_ou_moyenne_incomplete');
        }

        $moyenne = $points / $poids;
        if ($mode === 'blocs') {
            $somme = 0.0;
            $poidsActifs = 0.0;
            foreach ($poidsBlocs as $bloc => $poidsBloc) {
                if (($poidsParBloc[$bloc] ?? 0.0) <= 0 || (float) $poidsBloc <= 0) {
                    continue;
                }
                $somme += ($pointsParBloc[$bloc] / $poidsParBloc[$bloc]) * (float) $poidsBloc;
                $poidsActifs += (float) $poidsBloc;
            }
            // Même repli pondéré que BulletinService si aucun bloc exploitable.
            if ($poidsActifs > 0) {
                $moyenne = $somme / $poidsActifs;
            }
        }
        if (! self::noteValide($moyenne)) {
            return $refus('moyenne_rejouee_invalide');
        }
        $rejouee = round($moyenne, 2);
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
