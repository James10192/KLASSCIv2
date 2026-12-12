<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPEvaluation;
use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Lecture groupée des sources normales, limitée au périmètre des bulletins tracés. */
final class LmdGenerationSourceFreshness
{
    /** Même représentation pour la génération et la lecture de contrôle. */
    public static function projection(int $noteId, int $evaluationId, string $type, mixed $valeur,
        bool $absent, mixed $bareme, mixed $coefficient): array
    {
        $numerique = is_numeric($valeur);
        return [
            'note_id' => $noteId, 'evaluation_id' => $evaluationId, 'type' => $type,
            'valeur' => $numerique ? (float) $valeur : null,
            'absent' => $absent, 'comptee' => $absent || $numerique,
            'bareme_effectif' => (float) ($bareme ?: 20),
            'coefficient_effectif' => (float) ($coefficient ?: 1),
        ];
    }

    /**
     * Une lecture de verrouillage par groupe classe/année/semestre (lot appelant <=100).
     * Même filtre que notesDuSemestreParEcue : notes actives, évaluation terminée
     * non supprimée, année et alias de période. Aucun chargement des commentaires.
     * La concurrence avec tous les writers et les insertions reste à qualifier.
     */
    public static function charger(Collection $bulletins, array $matieres, LMDBulletinService $service): array
    {
        $traces = $bulletins->filter(static function ($bulletin): bool {
            $trace = $bulletin->generation_proof;
            if (($trace['schema'] ?? null) !== 2) {
                return false;
            }
            foreach ($trace['unites'] ?? [] as $ue) {
                foreach ($ue['ecues'] ?? [] as $ecue) {
                    if (is_array($ecue['session_normale'] ?? null)) {
                        return true;
                    }
                }
            }
            return false;
        });
        if ($traces->isEmpty() || $matieres === []) {
            return [];
        }
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Lecture des sources LMD hors transaction.');
        }
        $resultat = [];
        foreach ($traces->groupBy(fn ($b) => $b->classe_id.':'.$b->annee_universitaire_id.':'.$b->semestre) as $groupe) {
            $scope = $groupe->first();
            $lignes = DB::table('esbtp_notes as n')
                ->join('esbtp_evaluations as e', 'e.id', '=', 'n.evaluation_id')
                ->where('n.classe_id', $scope->classe_id)
                ->whereIn('n.etudiant_id', $groupe->pluck('etudiant_id')->unique()->values())
                ->whereIn('n.matiere_id', $matieres)
                ->whereNull('n.deleted_at')->whereNull('n.archived_at')->whereNull('e.deleted_at')
                ->where('e.annee_universitaire_id', $scope->annee_universitaire_id)
                ->whereIn('e.periode', $service->getPeriodeVariants((int) $scope->semestre))
                ->where('e.status', ESBTPEvaluation::STATUS_COMPLETED)
                ->orderBy('n.id')->sharedLock()
                ->get(['n.id', 'n.etudiant_id', 'n.matiere_id', 'n.evaluation_id', 'n.note', 'n.is_absent',
                    'e.type', 'e.bareme', 'e.coefficient']);
            $parEtudiant = [];
            foreach ($lignes as $ligne) {
                $parEtudiant[$ligne->etudiant_id][$ligne->matiere_id][] = self::projection(
                    (int) $ligne->id, (int) $ligne->evaluation_id, (string) $ligne->type,
                    $ligne->note, (bool) $ligne->is_absent, $ligne->bareme, $ligne->coefficient
                );
            }
            foreach ($groupe as $bulletin) {
                $resultat[$bulletin->id] = $parEtudiant[$bulletin->etudiant_id] ?? [];
            }
        }
        return $resultat;
    }

    /**
     * JSON SQL peut décoder 0.0 en entier 0, mais jamais assimiler null à 0.
     * Les types non numériques et les clés sont comparés strictement ; seuls
     * les nombres JSON finis peuvent changer de représentation int/float.
     */
    private static function memesSources(array $figees, array $actuelles): bool
    {
        if (! array_is_list($figees) || ! array_is_list($actuelles) || count($figees) !== count($actuelles)) {
            return false;
        }
        $numeriques = ['valeur', 'bareme_effectif', 'coefficient_effectif'];
        foreach ($actuelles as $index => $actuelle) {
            $figee = $figees[$index];
            if (! is_array($figee) || count($figee) !== count($actuelle)) {
                return false;
            }
            foreach ($actuelle as $cle => $valeur) {
                if (! array_key_exists($cle, $figee)) {
                    return false;
                }
                $ancienne = $figee[$cle];
                if (in_array($cle, $numeriques, true) && $ancienne !== null && $valeur !== null) {
                    if ((! is_int($ancienne) && ! is_float($ancienne)) || (! is_int($valeur) && ! is_float($valeur))
                        || ! is_finite((float) $ancienne) || ! is_finite((float) $valeur)
                        || (float) $ancienne !== (float) $valeur) {
                        return false;
                    }
                } elseif ($ancienne !== $valeur) {
                    return false;
                }
            }
        }
        return true;
    }

    /** Compare valeurs et identité, pas seulement une moyenne qui pourrait rester identique. */
    public static function verifier(array $trace, ?array $actuelles): array
    {
        if (($trace['schema'] ?? null) !== 2 || $actuelles === null) {
            return ['status' => 'unavailable', 'ecue_count' => 0];
        }
        $nombre = 0;
        $partielle = false;
        foreach ($trace['unites'] ?? [] as $ue) {
            $partielle = $partielle || $ue['historique_conserve'] || $ue['ecues'] === [];
            foreach ($ue['ecues'] as $ecue) {
                $figees = $ecue['session_normale']['notes'] ?? null;
                if (! is_array($figees)) {
                    $partielle = true;
                    continue;
                }
                $notes = $actuelles[(int) $ecue['matiere_id']] ?? [];
                if (! self::memesSources($figees, $notes)) {
                    throw new LogicException('Les notes sources normales LMD ont changé depuis la génération.');
                }
                $nombre++;
            }
        }
        return ['status' => $nombre === 0 ? 'unavailable' : ($partielle ? 'partial' : 'current_sources_match'),
            'ecue_count' => $nombre];
    }
}
