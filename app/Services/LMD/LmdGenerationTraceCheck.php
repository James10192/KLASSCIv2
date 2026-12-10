<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use LogicException;

/**
 * Concordance de la trace de génération avec les agrégats et ECUE effectifs
 * déjà chargés sous verrou. Ni certification de référence ni fraîcheur des
 * notes brutes : ces contrôles sont distincts. Aucun SQL.
 */
final class LmdGenerationTraceCheck
{
    public static function verifier(ESBTPLMDBulletin $bulletin, array $ecues, ?LmdRetainedAggregateVerifier $reference = null, ?array $sourcesActuelles = null): ?array
    {
        $trace = $bulletin->generation_proof;
        if ($trace === null) {
            return null;
        }

        if (! is_array($trace) || ! in_array($trace['schema'] ?? null, [1, 2], true)
            || ($trace['source'] ?? null) !== 'generation_lmd_agregats_effectifs') {
            throw new LogicException('Trace de génération LMD invalide.');
        }

        foreach (['bulletin_id' => $bulletin->id, 'etudiant_id' => $bulletin->etudiant_id,
            'classe_id' => $bulletin->classe_id, 'annee_universitaire_id' => $bulletin->annee_universitaire_id,
            'semestre' => $bulletin->semestre] as $cle => $valeur) {
            if (! isset($trace[$cle]) || (int) $trace[$cle] !== (int) $valeur) {
                throw new LogicException('Trace de génération LMD hors périmètre.');
            }
        }

        if (! array_key_exists('moyenne', $trace)
            || ! self::memeNote($trace['moyenne'], $bulletin->moyenne_generale)
            || ! isset($trace['credits_obtenus'], $trace['credits_attendus'])
            || (int) $trace['credits_obtenus'] !== (int) $bulletin->credits_capitalises
            || (int) $trace['credits_attendus'] !== (int) $bulletin->credits_totaux
            || ! is_array($trace['unites'] ?? null)) {
            throw new LogicException('Trace de génération LMD divergente des agrégats.');
        }

        $actuelles = [];
        foreach ($ecues as $ecue) {
            $id = (int) $ecue['matiere_id'];
            if (array_key_exists($id, $actuelles)) {
                throw new LogicException('ECUE courant dupliqué.');
            }
            $actuelles[$id] = $ecue['note'];
        }

        $retenues = [];
        $partielle = $trace['unites'] === [];
        foreach ($trace['unites'] as $ue) {
            if (! is_array($ue) || ! is_array($ue['ecues'] ?? null)
                || ! is_bool($ue['historique_conserve'] ?? null)) {
                throw new LogicException('Trace de génération LMD incomplète ou invalide.');
            }
            $partielle = $partielle || $ue['historique_conserve'] || $ue['ecues'] === [];
            foreach ($ue['ecues'] as $ecue) {
                $id = (int) ($ecue['matiere_id'] ?? 0);
                if ($id <= 0 || array_key_exists($id, $retenues)
                    || ! array_key_exists('note_effective', $ecue)
                    || ! array_key_exists($id, $actuelles)
                    || ! self::memeNote($ecue['note_effective'], $actuelles[$id])) {
                    throw new LogicException('Trace de génération LMD divergente des ECUE effectifs.');
                }
                $retenues[$id] = true;
            }
        }
        if (! $partielle && count($retenues) !== count($actuelles)) {
            throw new LogicException('Trace de génération LMD : couverture ECUE divergente.');
        }

        return [
            'schema' => 1,
            'status' => $partielle ? 'partial' : 'effective_aggregates_match',
            'trace_digest' => hash('sha256', json_encode(self::canonicaliser($trace), JSON_THROW_ON_ERROR)),
            'evaluation_replay' => LmdGenerationEvaluationReplay::verifier($trace),
            'normal_source_freshness' => LmdGenerationSourceFreshness::verifier($trace, $sourcesActuelles),
            'reference_parameters' => $partielle || $reference === null
                ? ['status' => 'unavailable', 'differences' => []]
                : $reference->comparerParametresGeneration($trace),
        ];
    }

    private static function memeNote(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        return is_numeric($a) && is_numeric($b) && is_finite((float) $a) && is_finite((float) $b)
            && abs((float) $a - (float) $b) < 0.00001;
    }

    private static function canonicaliser(array $valeur): array
    {
        if (! array_is_list($valeur)) {
            ksort($valeur, SORT_STRING);
        }
        foreach ($valeur as $cle => $item) {
            if (is_array($item)) {
                $valeur[$cle] = self::canonicaliser($item);
            }
        }
        return $valeur;
    }
}
