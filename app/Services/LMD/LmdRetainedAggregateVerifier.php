<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPLMDResultatUE;
use LogicException;
use stdClass;

/**
 * Vérifie l'arithmétique des agrégats sur les ECUE EFFECTIFS conservés.
 * Ne prouve ni la provenance des notes brutes ni les réglages de génération.
 * Aucune lecture de la maquette actuelle, aucune écriture, aucune requête.
 */
final class LmdRetainedAggregateVerifier
{
    private function __construct(
        private readonly array $unites,
        private readonly LmdUeAcquisitionPolicy $acquisition,
    ) {}

    /**
     * Une ancienne référence ne portant aucun coefficient ne permet pas
     * ce contrôle. Une référence partielle, en revanche, est incohérente.
     */
    public static function depuisReference(stdClass $contenu): ?self
    {
        $unites = [];
        $ids = [];
        $absents = 0;
        foreach ($contenu->subjects as $matiere) {
            $parametres = $matiere->reference_lmd ?? null;
            if ($parametres === null) {
                $absents++;
                continue;
            }
            $id = $matiere->id ?? null;
            $ue = $parametres->ue_id ?? null;
            $credit = $parametres->credit_ue ?? null;
            $coefficient = $parametres->coefficient_ecue ?? null;
            if (! is_int($id) || $id <= 0 || isset($ids[$id])
                || ! is_int($ue) || $ue <= 0 || ! is_int($credit) || $credit < 0
                || ! is_numeric($coefficient) || ! is_finite((float) $coefficient) || (float) $coefficient < 0
                || (isset($unites[$ue]) && $unites[$ue]['credit'] !== $credit)) {
                throw new LogicException('Coefficients ou crédits incohérents dans la maquette LMD conservée.');
            }
            $ids[$id] = true;
            $unites[$ue]['credit'] = $credit;
            $unites[$ue]['ecues'][$id] = (float) $coefficient;
        }
        if ($absents === count($contenu->subjects)) {
            return null;
        }
        if ($absents > 0 || $unites === []) {
            throw new LogicException('Maquette LMD conservée partielle : vérification des agrégats impossible.');
        }
        foreach ($unites as &$ue) {
            ksort($ue['ecues'], SORT_NUMERIC);
            if (array_sum($ue['ecues']) <= 0) {
                throw new LogicException('Une UE conservée ne possède aucun coefficient positif.');
            }
        }
        unset($ue);
        ksort($unites, SORT_NUMERIC);
        try {
            $acquisition = LmdUeAcquisitionPolicy::depuisReference((array) $contenu->regles_observees);
        } catch (\RuntimeException $e) {
            throw new LogicException('Règles d’acquisition conservées incomplètes.', 0, $e);
        }

        return new self($unites, $acquisition);
    }

    public function recalculer(array $ecues): array
    {
        $notes = [];
        foreach ($ecues as $ecue) {
            $id = $ecue['matiere_id'];
            $note = $ecue['note'];
            if (array_key_exists($id, $notes) || ! is_numeric($note)
                || ! is_finite((float) $note) || $note < 0 || $note > 20) {
                throw new LogicException('Note ECUE manquante, dupliquée ou invalide.');
            }
            $notes[$id] = (float) $note;
        }
        $resultats = [];
        $points = 0.0;
        $credits = 0;
        $nombre = 0;
        foreach ($this->unites as $id => $ue) {
            $somme = 0.0;
            $poids = 0.0;
            foreach ($ue['ecues'] as $matiere => $coefficient) {
                if (! array_key_exists($matiere, $notes)) {
                    throw new LogicException('ECUE de la maquette conservée absent.');
                }
                $somme += $notes[$matiere] * $coefficient;
                $poids += $coefficient;
                $nombre++;
            }
            // Même arrondi par UE avant pondération que LMDBulletinService.
            $moyenne = round($somme / $poids, 2);
            $resultats[$id] = ['moyenne' => $moyenne, 'credit' => $ue['credit']];
            $points += $moyenne * $ue['credit'];
            $credits += $ue['credit'];
        }
        if ($nombre !== count($notes) || $credits <= 0) {
            throw new LogicException('Couverture ou crédits de la maquette conservée incohérents.');
        }
        $moyenne = round($points / $credits, 2);
        $obtenus = 0;
        foreach ($resultats as $ue) {
            if (in_array($this->acquisition->statut($ue['moyenne'], $moyenne), [
                ESBTPLMDResultatUE::STATUT_AQ, ESBTPLMDResultatUE::STATUT_APC,
            ], true)) {
                $obtenus += $ue['credit'];
            }
        }

        return ['schema' => 1, 'source' => 'retained_effective_ecue_arithmetic',
            'moyenne' => $moyenne, 'credits_obtenus' => $obtenus, 'credits_attendus' => $credits];
    }

    public function verifier(array $ecues, object $bulletin): array
    {
        $calcul = $this->recalculer($ecues);
        if (! AgregatDeLaPeriode::moyennesConcordent(
            $bulletin->moyenne_generale === null ? null : (float) $bulletin->moyenne_generale, $calcul['moyenne']
        ) || $bulletin->credits_capitalises === null || $bulletin->credits_totaux === null
            || (int) $bulletin->credits_capitalises !== $calcul['credits_obtenus']
            || (int) $bulletin->credits_totaux !== $calcul['credits_attendus']) {
            throw new LogicException('Les agrégats du bulletin divergent des notes effectives et de la maquette conservée.');
        }

        return $calcul;
    }
}
