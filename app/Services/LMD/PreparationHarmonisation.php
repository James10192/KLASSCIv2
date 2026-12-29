<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDJury;
use App\Services\JuryDeliberationService;

final class PreparationHarmonisation
{
    /** Informations de préparation uniquement. Les contrôles sous verrou restent obligatoires. */
    public function bilan(ESBTPLMDJury $jury, array $dossiers): array
    {
        $bilan = ['incomplets' => 0, 'sans_bulletin' => 0, 'eliminatoires' => 0, 'publies' => [], 'quorum' => null];
        $attendus = $jury->semestre ? [(int) $jury->semestre] : $jury->classe->getSemestresLMD();
        foreach ($dossiers as $dossier) {
            $bilan['incomplets'] += (int) ($dossier['moyenne'] === null);
            $bilan['sans_bulletin'] += (int) (bool) array_diff($attendus, array_keys($dossier['semestres']));
            $bilan['eliminatoires'] += (int) $dossier['eliminatoire'];
            foreach ($dossier['semestres_publies'] as $semestre) {
                $bilan['publies'][$semestre] = (int) $semestre;
            }
        }
        sort($bilan['publies']);
        if (! $jury->isLocked() && auth()->user()->can('lmd.jury.view')) {
            $quorum = app(JuryDeliberationService::class)->verifierQuorum($jury);
            $bilan['quorum'] = array_intersect_key($quorum, array_flip(['ok', 'present', 'min', 'has_president', 'assesseurs_count', 'assesseurs_min']));
        }

        return $bilan;
    }
}
