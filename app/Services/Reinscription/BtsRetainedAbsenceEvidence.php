<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Models\ESBTPAnneeUniversitaire;
use App\Services\ESBTP\ESBTPAbsenceService;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Concordance des compteurs avec les sources actuelles, sans certifier l'historique. */
final class BtsRetainedAbsenceEvidence
{
    public function __construct(private readonly ESBTPAbsenceService $absences) {}

    public function lire(array $semestre, bool $classeCommune): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }
        $rapport = ['concordance' => false, 'motif' => null, 'source' => null,
            'fenetre' => 'annee_actuelle', 'provenance_historique_verifiee' => false];
        $annee = ESBTPAnneeUniversitaire::query()->whereKey($semestre['annee_universitaire_id'])
            ->lockForUpdate()->first(['id', 'start_date', 'end_date']);
        if (! $annee || ! $annee->start_date || ! $annee->end_date || $annee->start_date->gt($annee->end_date)) {
            return array_replace($rapport, ['motif' => 'fenetre_absences_invalide']);
        }
        try {
            $totaux = $this->absences->totauxPourAudit(
                $semestre['etudiant_id'], $semestre['classe_id'], $annee->id, $semestre['periode'],
                $annee->start_date->toDateString(), $annee->end_date->toDateString()
            );
        } catch (\InvalidArgumentException|\ValueError $exception) {
            // Ne pas publier une exception contenant des données source.
            return array_replace($rapport, ['motif' => $exception instanceof \ValueError
                ? 'donnees_absences_invalides' : $exception->getMessage()]);
        }
        $rapport['source'] = $totaux['has_global'] ? 'manuel_global' : 'seances_et_manuel_matiere';
        if ($totaux['ventilation_semestre']) {
            $rapport['fenetre'] = 'emploi_du_temps_lie';
        }
        foreach (['justifiees', 'non_justifiees'] as $cle) {
            $stocke = $semestre['compteurs_absences'][$cle] ?? null;
            $actuel = $totaux[$cle] ?? null;
            if (! is_numeric($stocke) || ! is_numeric($actuel) || ! is_finite((float) $stocke)
                || ! is_finite((float) $actuel) || (float) $stocke < 0 || (float) $actuel < 0
                || round((float) $stocke, 2) !== round((float) $actuel, 2)) {
                return array_replace($rapport, ['motif' => 'compteurs_absences_divergents']);
            }
        }
        if ($classeCommune && ! $totaux['ventilation_semestre'] && $totaux['heures_seances'] > 0) {
            // Repli historique : ne pas certifier une répartition inventée.
            return array_replace($rapport, ['motif' => 'seances_non_ventilees_par_semestre']);
        }
        $rapport['concordance'] = true;

        return $rapport;
    }
}
