<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPEvaluation;
use Illuminate\Support\Collection;
use LogicException;

/** Rejeu pur des notes figées dans une trace V2, sans relire les notes actuelles. */
final class LmdGenerationEvaluationReplay
{
    public static function verifier(array $trace, ?Collection $resultats = null): array
    {
        if (($trace['schema'] ?? null) !== 2) {
            return ['status' => 'unavailable', 'ecue_count' => 0];
        }
        $nombre = 0;
        $incomplet = false;
        $parMatiere = $resultats?->keyBy('matiere_id');
        foreach ($trace['unites'] as $ue) {
            if ($ue['historique_conserve'] || $ue['ecues'] === []) {
                $incomplet = true;
            }
            foreach ($ue['ecues'] as $ecue) {
                $session = $ecue['session_normale'] ?? null;
                if (! is_array($session) || ! array_key_exists('rattrapage', $ecue)) {
                    $incomplet = true;
                    continue;
                }
                $normale = self::session($session);
                if ($parMatiere !== null) {
                    $resultat = $parMatiere->get($ecue['matiere_id']);
                    if (! $resultat || ! array_key_exists('moyenne', $resultat->getAttributes())
                        || ! self::concorde($normale, $resultat->moyenne)) {
                        throw new LogicException('Le rejeu LMD diverge de la moyenne de session normale enregistrée.');
                    }
                }
                $rattrapage = $ecue['rattrapage'];
                $finale = $normale;
                if ($rattrapage !== null) {
                    if (! is_array($rattrapage) || ! self::nombre($rattrapage['note'] ?? null)
                        || ! is_bool($rattrapage['remplacement'] ?? null)
                        || ! array_key_exists('note_finale', $rattrapage)) {
                        throw new LogicException('Trace de rattrapage LMD invalide.');
                    }
                    $note = (float) $rattrapage['note'];
                    $finale = $rattrapage['remplacement'] || $normale === null ? $note : max($normale, $note);
                    if (! self::concorde($finale, $rattrapage['note_finale'])) {
                        throw new LogicException('Le rejeu du rattrapage LMD diverge de la trace.');
                    }
                }
                if (! self::concorde($finale, $ecue['note_effective'] ?? null)) {
                    throw new LogicException('Le rejeu des évaluations LMD diverge de la note effective.');
                }
                $nombre++;
            }
        }

        return ['status' => $nombre === 0 ? 'unavailable' : ($incomplet ? 'partial' : 'replay_match'), 'ecue_count' => $nombre];
    }

    public static function session(array $session): ?float
    {
        $mode = $session['mode'] ?? null;
        $notes = $session['notes'] ?? null;
        if (! is_array($notes) || ! array_key_exists('ponderation', $session)
            || ! in_array($mode, ['aucune_evaluation', 'coefficients', 'cc_examen', 'repli_coefficients'], true)) {
            throw new LogicException('Trace des évaluations LMD invalide.');
        }
        $poids = $session['ponderation'];
        if ($mode === 'aucune_evaluation') {
            if ($notes !== [] || $poids !== null) {
                throw new LogicException('Trace LMD incohérente pour une session sans évaluation.');
            }
            return null;
        }
        $totaux = ['cc' => [0.0, 0.0], 'examen' => [0.0, 0.0]];
        $ids = [];
        foreach ($notes as $note) {
            if (! is_array($note) || ! is_int($note['note_id'] ?? null) || $note['note_id'] <= 0
                || isset($ids[$note['note_id']]) || ! is_int($note['evaluation_id'] ?? null) || $note['evaluation_id'] <= 0
                || ! is_string($note['type'] ?? null) || ! array_key_exists('valeur', $note)
                || ! is_bool($note['absent'] ?? null) || ! is_bool($note['comptee'] ?? null)
                || ($note['valeur'] !== null && ! self::nombre($note['valeur']))
                || ! self::nombre($note['bareme_effectif'] ?? null) || $note['bareme_effectif'] <= 0
                || ! self::nombre($note['coefficient_effectif'] ?? null) || $note['coefficient_effectif'] <= 0
                || $note['comptee'] !== ($note['absent'] || $note['valeur'] !== null)) {
                throw new LogicException('Note source LMD invalide ou dupliquée dans la trace.');
            }
            $ids[$note['note_id']] = true;
            if (! $note['comptee']) {
                continue;
            }
            $partie = $note['type'] === ESBTPEvaluation::TYPE_EXAMEN ? 'examen' : 'cc';
            $coefficient = (float) $note['coefficient_effectif'];
            $normalisee = $note['absent'] ? 0.0 : (float) $note['valeur'] / (float) $note['bareme_effectif'] * 20;
            $totaux[$partie][0] += $normalisee * $coefficient;
            $totaux[$partie][1] += $coefficient;
        }
        // Répartir le supplément sur la composante indiquée, sans récrire
        // les notes du professeur (toujours comparables aux sources réelles).
        foreach ($session['harmonisations'] ?? [] as $ajustement) {
            $cibles = $ajustement['notes'] ?? [];
            $points = $ajustement['points'] ?? null;
            if (! is_array($cibles) || ! array_is_list($cibles) || ! $cibles
                || ! self::nombre($points) || $points <= 0 || $points > 20
                || round((float) $points, 2) !== (float) $points) {
                throw new LogicException('Ajustement du jury invalide.');
            }
            $compte = 0;
            foreach ($notes as $note) {
                if (! in_array($note['note_id'], $cibles, true)) {
                    continue;
                }
                if ($note['absent'] || ! $note['comptee']) {
                    throw new LogicException('Une absence ou une note manquante ne peut pas être harmonisée.');
                }
                $partie = $note['type'] === ESBTPEvaluation::TYPE_EXAMEN ? 'examen' : 'cc';
                $totaux[$partie][0] += $points * $note['coefficient_effectif'];
                $compte++;
            }
            if ($compte !== count($cibles)) {
                throw new LogicException('Les notes harmonisées ont changé. Revoir le dossier.');
            }
        }
        $coeff = $totaux['cc'][1] + $totaux['examen'][1];
        $simple = $coeff > 0 ? round(($totaux['cc'][0] + $totaux['examen'][0]) / $coeff, 2) : null;
        if ($mode === 'coefficients') {
            if ($poids !== null) {
                throw new LogicException('Pondération inattendue dans la trace LMD.');
            }
            return $simple;
        }
        if (! is_array($poids) || ! self::nombre($poids['cc'] ?? null) || ! self::nombre($poids['examen'] ?? null)
            || $poids['cc'] < 0 || $poids['examen'] < 0) {
            throw new LogicException('Pondération LMD tracée invalide.');
        }
        if ($simple === null) {
            if ($mode === 'repli_coefficients') {
                throw new LogicException('Repli de pondération LMD incohérent.');
            }
            return null;
        }
        $numerateur = 0.0;
        $denominateur = 0.0;
        foreach ($totaux as $partie => [$points, $coefficients]) {
            if ($coefficients > 0) {
                $numerateur += $points / $coefficients * (float) $poids[$partie];
                $denominateur += (float) $poids[$partie];
            }
        }
        if (($denominateur <= 0) !== ($mode === 'repli_coefficients')) {
            throw new LogicException('Mode de pondération LMD divergent de la trace.');
        }
        return $denominateur > 0 ? round($numerateur / $denominateur, 2) : $simple;
    }

    private static function nombre(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }

    private static function concorde(?float $attendue, mixed $observee): bool
    {
        return $attendue === null ? $observee === null
            : self::nombre($observee) && abs($attendue - (float) $observee) < 0.00001;
    }
}
