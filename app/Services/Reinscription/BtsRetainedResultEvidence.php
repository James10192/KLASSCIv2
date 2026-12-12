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
        $rapproches = [];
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
            $rapproches[] = $source;
        }
        if ($parMatiere !== []) {
            $rapport['anomalies'][] = 'resultat_actif_hors_bulletin';
        }
        $rapport['anomalies'] = array_values(array_unique($rapport['anomalies']));
        $rapport['concordance'] = $rapport['anomalies'] === [];
        $rapport['diagnostic_traces'] = $this->diagnosticTraces($semestre, $rapproches);

        return $rapport;
    }

    /**
     * Dernier événement parmi les chemins instrumentés. Une trace
     * candidate n'est jamais une preuve de provenance : autres writers,
     * purge du journal et SQL direct restent des limites.
     */
    private function diagnosticTraces(array $semestre, array $sources): array
    {
        $rapport = ['candidates_manuelles' => 0, 'derniers_recalculs' => 0, 'dernieres_mutations' => 0,
            'non_concluantes' => count($sources), 'volume_excessif' => false,
            'couverture_writers_complete' => false];
        if ($sources === []) {
            return $rapport;
        }
        $ids = array_map(fn ($source) => (int) $source->id, $sources);
        $traces = DB::table('audits')
            ->where('auditable_type', \App\Models\ESBTPResultat::class)
            ->whereIn('auditable_id', $ids)
            ->whereIn('event', ['bts_saisie_manuelle', 'bts_recalcul_resultat', 'bts_mutation_resultat'])
            ->orderByDesc('id')->limit(2001)->lockForUpdate()
            ->get(['id', 'auditable_id', 'event', 'user_id', 'old_values', 'new_values']);
        if ($traces->count() > 2000) {
            $rapport['volume_excessif'] = true;

            return $rapport;
        }
        $dernieres = $traces->groupBy('auditable_id');
        foreach ($sources as $source) {
            $trace = $dernieres->get($source->id, collect())->first();
            if (! $trace) {
                continue;
            }
            try {
                $avant = json_decode($trace->old_values ?? '', true, 512, JSON_THROW_ON_ERROR);
                $apres = json_decode($trace->new_values ?? '', true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                continue;
            }
            if (! is_array($avant) || ! is_array($apres) || ($apres['schema'] ?? null) !== 1
                || ($apres['etudiant_id'] ?? null) !== (int) $semestre['etudiant_id']
                || ($apres['classe_id'] ?? null) !== (int) $semestre['classe_id']
                || ($apres['annee_universitaire_id'] ?? null) !== (int) $semestre['annee_universitaire_id']
                || ($apres['matiere_id'] ?? null) !== (int) $source->matiere_id
                || ($apres['periode'] ?? null) !== $semestre['periode']
                || ! self::nombre($apres['moyenne'] ?? null) || ! self::nombre($apres['coefficient'] ?? null)
                || (float) $apres['moyenne'] !== (float) $source->moyenne
                || (float) $apres['coefficient'] !== (float) $source->coefficient) {
                continue;
            }
            if ($trace->event === 'bts_recalcul_resultat'
                && ($apres['action'] ?? null) === 'recalculee' && ($apres['canal'] ?? null) === 'recalcul') {
                $rapport['derniers_recalculs']++;
                $rapport['non_concluantes']--;
            } elseif ($trace->event === 'bts_mutation_resultat'
                && in_array($apres['canal'] ?? null, ['generation_bulletin', 'restauration_classe', 'archivage_classe'], true)
                && in_array($apres['action'] ?? null, ['creee', 'modifiee', 'restauree', 'archivee'], true)) {
                $rapport['dernieres_mutations']++;
                // Une mutation concordante invalide la candidate manuelle,
                // mais ne prouve pas l'origine de la valeur.
            } elseif ($trace->event === 'bts_saisie_manuelle' && (int) $trace->user_id > 0
                && in_array($apres['canal'] ?? null, ['cli', 'assistant', 'web_individuel', 'web_groupe'], true)
                && in_array($apres['action'] ?? null, ['creee', 'modifiee'], true)
                && array_key_exists('moyenne', $avant)
                && ($avant['moyenne'] === null || (self::nombre($avant['moyenne'])
                    && (float) $avant['moyenne'] !== (float) $apres['moyenne']))) {
                // Une modification du coefficient seul ne prouve pas la note.
                $rapport['candidates_manuelles']++;
                $rapport['non_concluantes']--;
            }
        }

        return $rapport;
    }

    private static function nombre(mixed $valeur): bool
    {
        return is_numeric($valeur) && is_finite((float) $valeur);
    }
}
