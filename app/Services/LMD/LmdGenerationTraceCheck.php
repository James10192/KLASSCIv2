<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Concordance de la trace de génération avec les agrégats et ECUE effectifs
 * déjà chargés sous verrou. Ni certification de référence ni fraîcheur des
 * notes brutes : ces contrôles sont distincts. Aucun SQL.
 */
final class LmdGenerationTraceCheck
{
    public static function verifier(ESBTPLMDBulletin $bulletin, array $ecues, ?LmdRetainedAggregateVerifier $reference = null, ?array $sourcesActuelles = null, ?Collection $resultatsCourants = null): ?array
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
            if (! is_int($trace[$cle] ?? null) || $trace[$cle] <= 0 || $valeur === null
                || $trace[$cle] !== (int) $valeur) {
                throw new LogicException('Trace de génération LMD hors périmètre.');
            }
        }

        if (! array_key_exists('moyenne', $trace)
            || ! self::memeNote($trace['moyenne'], $bulletin->moyenne_generale)
            || ! is_int($trace['credits_obtenus'] ?? null) || ! is_int($trace['credits_attendus'] ?? null)
            || $bulletin->credits_capitalises === null || $bulletin->credits_totaux === null
            || $trace['credits_obtenus'] < 0 || $trace['credits_attendus'] < 0
            || $trace['credits_obtenus'] > $trace['credits_attendus']
            || $trace['credits_obtenus'] !== (int) $bulletin->credits_capitalises
            || $trace['credits_attendus'] !== (int) $bulletin->credits_totaux
            || ! is_array($trace['unites'] ?? null) || ! array_is_list($trace['unites'])) {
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
            if (! is_array($ue) || ! is_array($ue['ecues'] ?? null) || ! array_is_list($ue['ecues'])
                || ! is_bool($ue['historique_conserve'] ?? null)) {
                throw new LogicException('Trace de génération LMD incomplète ou invalide.');
            }
            $partielle = $partielle || $ue['historique_conserve'] || $ue['ecues'] === [];
            foreach ($ue['ecues'] as $ecue) {
                if (! is_array($ecue) || ! is_int($ecue['matiere_id'] ?? null)) {
                    throw new LogicException('Trace de génération LMD : ECUE invalide.');
                }
                $id = $ecue['matiere_id'];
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
            'evaluation_replay' => LmdGenerationEvaluationReplay::verifier($trace, $resultatsCourants),
            'normal_source_freshness' => LmdGenerationSourceFreshness::verifier($trace, $sourcesActuelles),
            'retake_source_freshness' => self::verifierRattrapage($trace, $resultatsCourants),
            'reference_parameters' => $partielle || $reference === null
                ? ['status' => 'unavailable', 'differences' => []]
                : $reference->comparerParametresGeneration($trace),
        ];
    }

    /** Critère strict de génération : aucun contrôle partiel ni ancien schéma. */
    public static function concordanceComplete(?array $controle, int $effectif): bool
    {
        if ($controle === null || $effectif <= 0
            || ($controle['status'] ?? null) !== 'effective_aggregates_match'
            || ($controle['reference_parameters']['status'] ?? null) !== 'parameters_match') {
            return false;
        }
        foreach (['evaluation_replay' => 'replay_match', 'normal_source_freshness' => 'current_sources_match',
            'retake_source_freshness' => 'current_sources_match'] as $cle => $statut) {
            if (($controle[$cle]['status'] ?? null) !== $statut
                || ($controle[$cle]['ecue_count'] ?? null) !== $effectif) {
                return false;
            }
        }

        return true;
    }

    /** La concordance seule ne constitue jamais une preuve de génération sous référence. Aucun SQL. */
    public static function referenceGenerationVerifiee(ESBTPLMDBulletin $bulletin, ?array $controle, ?array $agregats, array $reference, int $effectif): bool
    {
        $trace = $bulletin->generation_proof;
        if (($trace['reference_verified'] ?? false) !== true) {
            return false;
        }
        $marque = $trace['reference_generation'] ?? null;
        if (! is_array($marque) || ($marque['scope'] ?? null) !== 'effective_grades_and_credits'
            || ! is_int($marque['reference_id'] ?? null) || ! is_int($marque['approval_id'] ?? null)
            || $marque['reference_id'] <= 0 || $marque['approval_id'] <= 0
            || ! is_string($marque['empreinte'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $marque['empreinte'])
            || ! is_array($marque['aggregate_verification'] ?? null)) {
            throw new LogicException('Marque de génération LMD sous référence invalide.');
        }
        if ($marque['reference_id'] !== $reference['reference']['id'] || $marque['approval_id'] !== $reference['approval_id']
            || ! hash_equals($marque['empreinte'], $reference['empreinte'])) {
            // Une autre référence ne reçoit pas rétroactivement la preuve du générateur.
            return false;
        }
        if (! self::concordanceComplete($controle, $effectif) || $agregats === null
            || $marque['aggregate_verification'] != $agregats) {
            throw new LogicException('La marque de génération LMD ne concorde plus avec la référence.');
        }

        return true;
    }

    /** Compare la seconde session même quand la meilleure note reste inchangée. */
    private static function verifierRattrapage(array $trace, ?Collection $resultats): array
    {
        if (($trace['schema'] ?? null) !== 2 || $resultats === null) {
            return ['status' => 'unavailable', 'ecue_count' => 0];
        }
        $parMatiere = $resultats->keyBy('matiere_id');
        $nombre = 0;
        $partielle = false;
        foreach ($trace['unites'] as $ue) {
            $partielle = $partielle || $ue['historique_conserve'] || $ue['ecues'] === [];
            foreach ($ue['ecues'] as $ecue) {
                if (! array_key_exists('rattrapage', $ecue)) {
                    $partielle = true;
                    continue;
                }
                $resultat = $parMatiere->get($ecue['matiere_id']);
                if (! $resultat || array_diff(['note_rattrapage', 'note_session_normale', 'note_finale', 'moyenne'], array_keys($resultat->getAttributes())) !== []) {
                    throw new LogicException('Sources de seconde session LMD non chargées.');
                }
                $rattrapage = $ecue['rattrapage'];
                if ($rattrapage !== null && (! is_array($rattrapage)
                    || ! isset($rattrapage['note']) || ! array_key_exists('note_finale', $rattrapage))) {
                    throw new LogicException('Trace de seconde session LMD invalide.');
                }
                if (! self::memeNote($rattrapage['note'] ?? null, $resultat->note_rattrapage)
                    || ! self::memeNote($rattrapage['note_finale'] ?? null, $resultat->note_finale)
                    || ($rattrapage !== null && ! self::memeNote($resultat->moyenne, $resultat->note_session_normale))) {
                    throw new LogicException('Les sources de seconde session LMD ont changé depuis la génération.');
                }
                $nombre++;
            }
        }
        return ['status' => $nombre === 0 ? 'unavailable' : ($partielle ? 'partial' : 'current_sources_match'), 'ecue_count' => $nombre];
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
