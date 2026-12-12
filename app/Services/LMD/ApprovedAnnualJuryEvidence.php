<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPClasse;
use App\Models\ESBTPLMDJury;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Calcul annuel explicite : aucun repli sur les réglages courants. */
final class ApprovedAnnualJuryEvidence
{
    public const SOURCE = 'approved_annual_jury_policy';

    public static function pourPersistance(array $calcul, array $references, LmdJuryDecisionPolicy $politique): array
    {
        $parametres = $politique->parametres();
        return $calcul + [
            'bulletin_id' => $calcul['sources'][count($calcul['sources']) - 1]['bulletin']['id'],
            'raisons' => ['Période annuelle : moyenne pondérée par les crédits des deux semestres.'],
            'academic_calculation_proof' => [
                'schema' => 1, 'source' => self::SOURCE, 'references' => $references,
                'validation_threshold' => $parametres['validation'], 'eliminatory_grade' => $parametres['eliminatoire'],
                'minimum_ecue' => $calcul['minimum_ecue'],
                'eliminatory_detected' => $parametres['eliminatoire'] > 0 && $calcul['minimum_ecue'] < $parametres['eliminatoire'],
                'source_bulletins' => array_column($calcul['sources'], 'bulletin'),
                'semester_evidence' => $calcul['sources'], 'bulletin_generation_verified' => ($calcul['bulletin_generation_verified'] ?? false) === true,
            ],
        ];
    }

    /** Aucune cohorte mixte et aucune sélection implicite. */
    public static function selection(Collection $decisions): ?array
    {
        $annuelles = $decisions->filter(fn ($d) => ($d->academic_calculation_proof['source'] ?? null) === self::SOURCE);
        if ($annuelles->isEmpty()) {
            return null;
        }
        if ($annuelles->count() !== $decisions->count()) {
            throw new LogicException('Le jury mélange des décisions annuelles approuvées et d’autres origines.');
        }
        $selection = null;
        foreach ($annuelles as $decision) {
            $references = $decision->academic_calculation_proof['references'] ?? null;
            if (! is_array($references) || ! array_is_list($references) || count($references) !== 2
                || ($selection !== null && $selection != $references)) {
                throw new LogicException('Références annuelles absentes ou divergentes.');
            }
            $selection = $references;
        }
        return $selection;
    }

    public static function semestres(ESBTPLMDJury $jury): array
    {
        if ($jury->semestre !== null || ! $jury->classe_id) {
            throw new LogicException('La revue annuelle exige un jury de classe annuel.');
        }
        // Le garde PV charge les libellés en stdClass ; ne pas les écraser.
        $classe = $jury->relationLoaded('classe') && $jury->getRelation('classe') instanceof ESBTPClasse
            ? $jury->getRelation('classe') : $jury->classe()->without(['filiere', 'annee'])->with('niveau')->first();
        if (! $classe || ! $classe->isLMD() || $classe->niveau?->anneeCoherenteAvecSonCycle() !== true
            || (int) $classe->annee_universitaire_id !== (int) $jury->annee_universitaire_id
            || ($jury->parcours_id !== null && (int) $jury->parcours_id !== (int) $classe->parcours_id)) {
            throw new LogicException('Périmètre annuel LMD incohérent.');
        }
        return $classe->getSemestresLMD();
    }

    public static function charger(ESBTPLMDJury $jury, array $selections): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La revue annuelle exige une transaction.');
        }
        $semestres = self::semestres($jury);
        if (! array_is_list($selections) || count($selections) !== count($semestres)) {
            throw new LogicException('Une référence approuvée est requise pour chaque semestre attendu.');
        }
        $parSemestre = [];
        $ids = [];
        foreach ($selections as $selection) {
            if (! is_array($selection) || ! is_int($selection['semestre'] ?? null)
                || ! in_array($selection['semestre'], $semestres, true) || isset($parSemestre[$selection['semestre']])
                || ! is_int($selection['reference_id'] ?? null) || $selection['reference_id'] <= 0
                || isset($ids[$selection['reference_id']])
                || ! is_int($selection['approval_id'] ?? null) || $selection['approval_id'] <= 0
                || ! is_string($selection['empreinte'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $selection['empreinte'])) {
                throw new LogicException('Sélection annuelle de références invalide ou dupliquée.');
            }
            $ids[$selection['reference_id']] = true;
            $parSemestre[$selection['semestre']] = $selection;
        }

        // Ordre global des verrous de référence, indépendant de l'ordre envoyé.
        uasort($parSemestre, fn ($a, $b) => $a['reference_id'] <=> $b['reference_id']);
        $preuves = [];
        foreach ($parSemestre as $semestre => $selection) {
            $sem = clone $jury;
            $sem->semestre = $semestre;
            $preuves[$semestre] = ApprovedJuryEvidence::politique($sem, $selection);
            if (LmdRetainedAggregateVerifier::depuisReference($preuves[$semestre]['reference']['contenu']) === null) {
                throw new LogicException('Maquette annuelle conservée incomplète : agrégats non vérifiables.');
            }
        }
        ksort($preuves, SORT_NUMERIC);
        $politique = self::politiqueCommune(array_map(fn ($p) => $p['politique'], $preuves));
        return ['semestres' => $semestres, 'preuves' => $preuves, 'politique' => $politique];
    }

    /** Les règles d'acquisition peuvent varier par semestre ; le jury annuel doit avoir une politique unique. */
    public static function politiqueCommune(array $politiques): LmdJuryDecisionPolicy
    {
        if (count($politiques) !== 2) {
            throw new LogicException('Deux politiques semestrielles sont requises.');
        }
        $premiere = reset($politiques);
        $normaliser = static function (LmdJuryDecisionPolicy $politique): array {
            $p = $politique->parametres();
            $p['bareme'] = array_map(static fn ($ligne) => [
                'min' => (float) $ligne['min'], 'max' => (float) $ligne['max'],
                'label' => $ligne['label'], 'slug' => $ligne['slug'],
            ], $p['bareme']);
            return $p;
        };
        foreach ($politiques as $politique) {
            if ($normaliser($politique) !== $normaliser($premiere)) {
                throw new LogicException('Les politiques de décision semestrielles divergent : une politique annuelle explicite est nécessaire.');
            }
        }
        return $premiere;
    }

    /** Combine des preuves semestrielles déjà vérifiées, jamais une moyenne brute fournie par le client. */
    public static function composer(array $calculs, array $semestres, LmdJuryDecisionPolicy $politique): array
    {
        if (array_keys($calculs) !== $semestres || count($semestres) !== 2) {
            throw new LogicException('Les deux semestres attendus doivent être présents.');
        }
        $bulletins = [];
        $sources = [];
        $minimum = null;
        foreach ($calculs as $semestre => $calcul) {
            $preuve = $calcul['academic_calculation_proof'] ?? [];
            $source = $preuve['source_bulletins'][0] ?? [];
            if (($preuve['source'] ?? null) !== 'approved_jury_policy' || count($preuve['source_bulletins'] ?? []) !== 1
                || ($source['semestre'] ?? null) !== $semestre || ! isset($preuve['aggregate_verification'])
                || ! isset($preuve['minimum_ecue']) || ! is_numeric($preuve['minimum_ecue'])
                || ! is_finite((float) $preuve['minimum_ecue']) || $preuve['minimum_ecue'] < 0 || $preuve['minimum_ecue'] > 20) {
                throw new LogicException('Preuve semestrielle annuelle incomplète.');
            }
            $bulletins[] = (object) ['moyenne_generale' => $source['moyenne'],
                'credits_totaux' => $source['credits_attendus'], 'credits_capitalises' => $source['credits_obtenus']];
            $minimum = $minimum === null ? (float) $preuve['minimum_ecue'] : min($minimum, (float) $preuve['minimum_ecue']);
            $sources[] = ['semestre' => $semestre, 'reference_id' => $preuve['reference_id'],
                'approval_id' => $preuve['approval_id'], 'empreinte' => $preuve['empreinte'],
                'bulletin' => $source, 'ecue_count' => $preuve['ecue_count'], 'ecue_digest' => $preuve['ecue_digest'],
                'aggregate_verification' => $preuve['aggregate_verification'],
                'generation_trace_check' => $preuve['generation_trace_check'] ?? null];
            // Conserver la forme des anciennes preuves non certifiées.
            if (($preuve['bulletin_generation_verified'] ?? false) === true) {
                $sources[count($sources) - 1]['bulletin_generation_verified'] = true;
            }
        }
        $moyenne = AgregatDeLaPeriode::moyenne($bulletins);
        $obtenus = AgregatDeLaPeriode::creditsObtenus($bulletins);
        $attendus = AgregatDeLaPeriode::creditsAttendus($bulletins);
        $simulation = $politique->simuler($moyenne, $obtenus, $attendus, $minimum);
        if ($simulation['decision_proposee'] === null) {
            throw new LogicException('Dossier annuel incomplet.');
        }
        return ['moyenne' => $moyenne, 'credits_obtenus' => $obtenus, 'credits_attendus' => $attendus,
            'minimum_ecue' => $minimum, 'decision_auto' => $simulation['decision_proposee'], 'mention' => $simulation['mention'],
            'sources' => $sources, 'bulletin_generation_verified' => collect($sources)->every(fn ($s) => ($s['bulletin_generation_verified'] ?? false) === true)];
    }
}
