<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use Illuminate\Support\Facades\DB;
use LogicException;

/** Rapprochement avec les décisions de dispense actives, pas une certification historique. */
final class BtsRetainedDispenseEvidence
{
    public function lire(array $semestre): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }

        $decisions = DB::table('esbtp_dispenses')
            ->where('etudiant_id', $semestre['etudiant_id'])
            ->where('annee_universitaire_id', $semestre['annee_universitaire_id'])
            ->whereNull('deleted_at')->whereNull('revoquee_le')
            ->orderBy('id')->limit(501)->lockForUpdate()
            ->get(['id', 'matiere_id', 'periode', 'motif', 'accordee_par', 'accordee_le']);
        $rapport = ['concordance' => false, 'dispenses_rapprochees' => 0,
            'anomalies' => [], 'provenance_historique_verifiee' => false];
        if ($decisions->count() > 500) {
            $rapport['anomalies'][] = 'volume_dispenses_excessif';

            return $rapport;
        }

        $matieres = collect($semestre['lignes'])->keyBy('matiere_id');
        $parMatiere = [];
        foreach ($decisions as $decision) {
            $id = (int) $decision->matiere_id;
            // Une dispense annuelle peut viser une matière de l'autre
            // semestre du parcours. Ne pas en inventer une ligne ici.
            if (! $matieres->has($id)) {
                continue;
            }
            if (! in_array($decision->periode, [null, 'semestre1', 'semestre2'], true)) {
                $rapport['anomalies'][] = 'periode_dispense_invalide';

                continue;
            }
            if ($decision->periode === null || $decision->periode === $semestre['periode']) {
                $parMatiere[$id][] = $decision;
            }
        }

        foreach ($matieres as $id => $ligne) {
            $actives = $parMatiere[$id] ?? [];
            if (count($actives) > 1) {
                $rapport['anomalies'][] = 'dispenses_actives_ambigues';

                continue;
            }
            if ($ligne->statut !== 'dispense') {
                if ($actives !== [] || $ligne->dispense_id !== null || $ligne->motif_dispense !== null) {
                    $rapport['anomalies'][] = 'dispense_non_appliquee_ou_metadonnees_residuelles';
                }

                continue;
            }
            $decision = $actives[0] ?? null;
            if ($decision === null) {
                $rapport['anomalies'][] = 'dispense_active_absente';

                continue;
            }
            if ((int) $ligne->dispense_id !== (int) $decision->id
                || ! is_string($decision->motif) || trim($decision->motif) === ''
                || $ligne->motif_dispense !== $decision->motif
                || (int) $decision->accordee_par <= 0 || $decision->accordee_le === null) {
                $rapport['anomalies'][] = 'preuve_dispense_divergente_ou_incomplete';

                continue;
            }
            $rapport['dispenses_rapprochees']++;
        }
        $rapport['anomalies'] = array_values(array_unique($rapport['anomalies']));
        $rapport['concordance'] = $rapport['anomalies'] === [];

        return $rapport;
    }
}
