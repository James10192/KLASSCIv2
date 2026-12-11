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
        private readonly array $regles,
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

        return new self($unites, $acquisition, (array) $contenu->regles_observees);
    }

    /**
     * Compare les paramètres déclarés par la génération à la référence conservée.
     * Ne certifie ni l'exécution sous référence ni la fraîcheur des notes brutes.
     * Les divergences sont documentées, pas transformées en preuve d'approbation.
     */
    public function comparerParametresGeneration(array $trace): array
    {
        if (($trace['schema'] ?? null) !== 2
            || ! array_key_exists('ponderation', $this->regles)
            || ! is_bool($this->regles['rattrapage_replace'] ?? null)) {
            return ['status' => 'unavailable', 'differences' => []];
        }
        $poids = $this->regles['ponderation'] === null ? null : (array) $this->regles['ponderation'];
        if ($poids !== null && (! is_numeric($poids['cc'] ?? null) || ! is_numeric($poids['examen'] ?? null)
            || ! is_finite((float) $poids['cc']) || ! is_finite((float) $poids['examen'])
            || $poids['cc'] < 0 || $poids['examen'] < 0)) {
            return ['status' => 'unavailable', 'differences' => []];
        }
        $diff = [];
        $incomplet = false;
        $acquisition = $trace['acquisition'] ?? null;
        if (! is_array($acquisition) || ! isset($acquisition['validation'], $acquisition['minimum_inter_ue'])
            || ! is_bool($acquisition['compensation_inter_ue'] ?? null)) {
            $incomplet = true;
        } else {
            $attendue = $this->acquisition->parametres();
            if (! self::memeNombre($acquisition['validation'], $attendue['validation'])
                || ! self::memeNombre($acquisition['minimum_inter_ue'], $attendue['minimum_inter_ue'])
                || $acquisition['compensation_inter_ue'] !== $attendue['compensation_inter_ue']) {
                $diff['acquisition'] = true;
            }
        }
        $vues = [];
        foreach ($trace['unites'] ?? [] as $ue) {
            $id = (int) ($ue['ue_id'] ?? 0);
            if (! isset($this->unites[$id]) || isset($vues[$id])) {
                $diff['composition'] = true;
                continue;
            }
            $vues[$id] = true;
            $attendue = $this->unites[$id];
            if (! self::memeNombre($ue['credit'] ?? null, $attendue['credit'])) {
                $diff['credits_ue'] = true;
            }
            $matieres = [];
            foreach ($ue['ecues'] ?? [] as $ecue) {
                $matiere = (int) ($ecue['matiere_id'] ?? 0);
                if (! array_key_exists($matiere, $attendue['ecues']) || isset($matieres[$matiere])) {
                    $diff['composition'] = true;
                    continue;
                }
                $matieres[$matiere] = true;
                if (! self::memeNombre($ecue['coefficient'] ?? null, $attendue['ecues'][$matiere])) {
                    $diff['coefficients_ecue'] = true;
                }
                $session = $ecue['session_normale'] ?? null;
                $mode = $session['mode'] ?? null;
                if (! is_array($session) || ! in_array($mode, ['coefficients', 'cc_examen', 'repli_coefficients'], true)) {
                    $incomplet = true;
                } elseif ($poids === null) {
                    if ($mode !== 'coefficients' || ($session['ponderation'] ?? null) !== null) {
                        $diff['ponderation'] = true;
                    }
                } elseif (! in_array($mode, ['cc_examen', 'repli_coefficients'], true)
                    || ! self::memeNombre($session['ponderation']['cc'] ?? null, $poids['cc'])
                    || ! self::memeNombre($session['ponderation']['examen'] ?? null, $poids['examen'])) {
                    $diff['ponderation'] = true;
                }
                if (! array_key_exists('rattrapage', $ecue)) {
                    $incomplet = true;
                } elseif ($ecue['rattrapage'] !== null
                    && ($ecue['rattrapage']['remplacement'] ?? null) !== $this->regles['rattrapage_replace']) {
                    $diff['rattrapage'] = true;
                }
            }
            if (count($matieres) !== count($attendue['ecues'])) {
                $diff['composition'] = true;
            }
        }
        if (count($vues) !== count($this->unites)) {
            $diff['composition'] = true;
        }
        $differences = array_keys($diff);
        sort($differences, SORT_STRING);
        return ['status' => $differences !== [] ? 'different' : ($incomplet ? 'unavailable' : 'parameters_match'),
            'differences' => $differences];
    }

    private static function memeNombre(mixed $a, mixed $b): bool
    {
        return is_numeric($a) && is_numeric($b) && is_finite((float) $a) && is_finite((float) $b)
            && abs((float) $a - (float) $b) < 0.00001;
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
