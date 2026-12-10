<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Helpers\SettingsHelper;
use App\Services\AppreciationScaleService;
use Closure;

final class LmdAcademicRuleProfile
{
    public const RATTRAPAGE_SCOPE_ECUE = 'ecue';

    public const RATTRAPAGE_SCOPE_UE = 'ue';

    /**
     * L'école applique-t-elle la pondération contrôle continu / examen à la
     * moyenne d'un ECUE ? Désactivé par défaut : avant ce réglage, la moyenne
     * était celle de toutes les évaluations, et l'activer change les moyennes.
     * ESBTP Abidjan l'active (fiches 40 % CC + 60 % test final, octobre 2026).
     */
    public const REGLAGE_PONDERATION_ACTIVE = 'lmd_ponderation_cc_examen';

    /** Les deux cases de compensation de l'onglet LMD des paramètres. */
    public const REGLAGE_COMPENSATION_INTER_UE = 'lmd_compensation_inter_ue';

    public const REGLAGE_COMPENSATION_INTER_UE_MINIMUM = 'lmd_compensation_inter_ue_minimum';

    public const REGLAGE_COMPENSATION_INTRA_UE = 'lmd_compensation_intra_ue';

    private Closure $resolver;

    /** @param null|Closure(string, mixed): mixed $resolver */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? static fn (string $key, mixed $default = null): mixed => SettingsHelper::get($key, $default);
    }

    /** Les trois paramètres effectifs lus une seule fois par calcul. */
    public function politiqueAcquisitionUE(): LmdUeAcquisitionPolicy
    {
        return new LmdUeAcquisitionPolicy(
            $this->validationThreshold(),
            $this->interUeCompensationEnabled(),
            $this->interUeCompensationMinimum(),
        );
    }

    public function validationThreshold(): float
    {
        return (float) $this->first(['lmd_validation_threshold', 'lmd_seuil_validation_ecue'], 10);
    }

    public function eliminatoryGrade(): float
    {
        return (float) $this->first(['lmd_note_eliminatoire'], 0);
    }

    public function interUeCompensationEnabled(): bool
    {
        return $this->toBool($this->first([self::REGLAGE_COMPENSATION_INTER_UE, 'lmd_compensation_enabled'], true));
    }

    /**
     * Plancher propre à l'UE pour autoriser une acquisition par compensation.
     *
     * 0 conserve le comportement historique : toute UE sous le seuil direct peut
     * être compensée si la moyenne générale du semestre atteint le seuil.
     * Une école peut par exemple fixer 8 pour laisser une UE à 7,5 en NAQ.
     */
    public function interUeCompensationMinimum(): float
    {
        $value = (float) $this->first([self::REGLAGE_COMPENSATION_INTER_UE_MINIMUM], 0);

        return max(0.0, min(20.0, $value));
    }

    /**
     * Compensation entre ECUE d'une meme UE.
     *
     * Lecture en cascade : la cle canonique est `lmd_compensation_intra_ue` (celle que
     * l'ecran de reglages ecrit). `lmd_intra_ue_compensation` est l'ancienne cle, encore
     * lue pour les etablissements qui l'ont deja renseignee en base.
     */
    public function intraUeCompensationEnabled(): bool
    {
        return $this->toBool($this->first([self::REGLAGE_COMPENSATION_INTRA_UE, 'lmd_intra_ue_compensation'], true));
    }

    /**
     * Ponderation du controle continu, en pourcentage. N'entre dans la moyenne
     * d'un ECUE que si l'ecole l'a activee (ponderationAppliquee()).
     */
    public function continuousAssessmentWeight(): float
    {
        return (float) $this->first(['lmd_cc_weight'], 40);
    }

    /**
     * Ponderation de l'examen terminal, en pourcentage. Meme reserve que
     * continuousAssessmentWeight().
     */
    public function finalExamWeight(): float
    {
        return (float) $this->first(['lmd_exam_weight'], 60);
    }

    public function ponderationAppliquee(): bool
    {
        return $this->toBool($this->first([self::REGLAGE_PONDERATION_ACTIVE], false));
    }

    /**
     * La pondération telle qu'un document officiel la grave : la règle en vigueur
     * à la production du document, null quand l'école ne l'applique pas. Comme
     * les règles de compensation, elle est relue à ce moment-là : régénérer les
     * bulletins avant le PV ou le relevé après avoir changé la case.
     *
     * @return array{cc: float, examen: float}|null
     */
    public function ponderationGravee(): ?array
    {
        return $this->ponderationAppliquee()
            ? ['cc' => $this->continuousAssessmentWeight(), 'examen' => $this->finalExamWeight()]
            : null;
    }

    /**
     * Portee du rattrapage : `ecue` (seuls les ECUE rates) ou `ue` (toute UE non acquise).
     */
    public function rattrapageScope(): string
    {
        $scope = mb_strtolower(trim((string) $this->first(['lmd_rattrapage_scope'], self::RATTRAPAGE_SCOPE_ECUE)));

        return in_array($scope, [self::RATTRAPAGE_SCOPE_ECUE, self::RATTRAPAGE_SCOPE_UE], true)
            ? $scope
            : self::RATTRAPAGE_SCOPE_ECUE;
    }

    /** @return array{passable: float, assez_bien: float, bien: float, tres_bien: float, excellent: float} */
    public function mentionThresholds(): array
    {
        return [
            'passable' => (float) $this->first(['lmd_mention_p_threshold'], 10),
            'assez_bien' => (float) $this->first(['lmd_mention_ab_threshold'], 12),
            'bien' => (float) $this->first(['lmd_mention_b_threshold'], 14),
            'tres_bien' => (float) $this->first(['lmd_mention_tb_threshold'], 16),
            'excellent' => (float) $this->first(['lmd_mention_excellent_threshold'], 18),
        ];
    }

    public function mentionFor(?float $average): ?string
    {
        if ($average === null) {
            return null;
        }

        $classification = (new AppreciationScaleService($this->resolver))->classificationFor($average, 'lmd', '');

        return match ($classification['slug']) {
            'excellent' => 'excellent',
            'tres-bien' => 'tres_bien',
            'bien' => 'bien',
            'assez-bien' => 'assez_bien',
            'passable' => 'passable',
            default => null,
        };
    }

    /**
     * Credits attendus par semestre.
     *
     * Le reglage d'instance prime : chaque etablissement fixe son propre volume.
     * Le fichier de configuration versionne ne sert que de dernier recours.
     */
    public function expectedCreditsPerSemester(): int
    {
        $configured = $this->first(['lmd_credits_per_semester'], null);

        if (is_numeric($configured) && (int) $configured > 0) {
            return (int) $configured;
        }

        return (int) config('academic_pilotage.lmd.expected_credits_per_semester', 30);
    }

    /**
     * Total de credits attendu pour un cycle diplomant (norme UEMOA : 180 / 120).
     */
    public function diplomaCreditTotal(string $cycle): int
    {
        return match (mb_strtolower(trim($cycle))) {
            'licence' => (int) $this->first(['lmd_credits_licence_total'], 180),
            'master' => (int) $this->first(['lmd_credits_master_total'], 120),
            default => 0,
        };
    }

    private function first(array $keys, mixed $default): mixed
    {
        foreach ($keys as $key) {
            $value = ($this->resolver)($key, null);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $default;
    }

    private function toBool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false;
    }
}

