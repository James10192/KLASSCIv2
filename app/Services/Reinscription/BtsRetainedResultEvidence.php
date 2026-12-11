<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Rapprochement avec les résultats actifs actuels, sans prouver leur provenance. */
final class BtsRetainedResultEvidence
{
    public function __construct(private readonly AcademicPeriodNormalizer $periodes) {}

    public function lire(array $semestre): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }

        $resultats = DB::table('esbtp_resultats')
            ->where('etudiant_id', $semestre['etudiant_id'])->where('classe_id', $semestre['classe_id'])
            ->where('annee_universitaire_id', $semestre['annee_universitaire_id'])
            ->whereNull('archived_at')->whereNull('deleted_at')
            ->orderBy('id')->limit(501)->lockForUpdate()
            ->get(['id', 'matiere_id', 'periode', 'moyenne', 'coefficient']);
        $rapport = ['concordance' => false, 'rapproches' => 0, 'anomalies' => [], 'provenance_verifiee' => false];
        if ($resultats->count() > 500) {
            $rapport['anomalies'][] = 'volume_resultats_excessif';

            return $rapport;
        }

        $parMatiere = [];
        foreach ($resultats as $resultat) {
            try {
                $periode = $this->periodes->normalize($resultat->periode);
            } catch (\InvalidArgumentException|\TypeError) {
                $rapport['anomalies'][] = 'periode_resultat_illisible';

                continue;
            }
            if ($periode !== $semestre['periode']) {
                continue;
            }
            if ($resultat->periode !== $periode) {
                $rapport['anomalies'][] = 'periode_resultat_non_canonique';
            }
            $parMatiere[(int) $resultat->matiere_id][] = $resultat;
        }

        foreach ($semestre['lignes'] as $ligne) {
            $id = (int) $ligne->matiere_id;
            $sources = $parMatiere[$id] ?? [];
            unset($parMatiere[$id]);
            if ($ligne->statut === 'dispense') {
                if ($sources !== []) {
                    $rapport['anomalies'][] = 'resultat_actif_sur_dispense';
                }

                continue;
            }
            if (count($sources) !== 1) {
                $rapport['anomalies'][] = $sources === [] ? 'resultat_actif_manquant' : 'resultat_actif_ambigu';

                continue;
            }
            $source = $sources[0];
            if (! self::nombre($source->moyenne) || ! self::nombre($source->coefficient)
                || (float) $source->moyenne < 0 || (float) $source->moyenne > 20
                || round((float) $source->moyenne, 2) !== round((float) $ligne->moyenne, 2)
                || (float) $source->coefficient !== (float) $ligne->coefficient) {
                $rapport['anomalies'][] = 'resultat_actif_divergent';

                continue;
            }
            $rapport['rapproches']++;
        }
        if ($parMatiere !== []) {
            $rapport['anomalies'][] = 'resultat_actif_hors_bulletin';
        }
        $rapport['anomalies'] = array_values(array_unique($rapport['anomalies']));
        $rapport['concordance'] = $rapport['anomalies'] === [];

        return $rapport;
    }

    private static function nombre(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }
}
