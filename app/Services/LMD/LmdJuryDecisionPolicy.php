<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Services\AppreciationScaleService;
use InvalidArgumentException;
use RuntimeException;

/** Décision pure partagée entre jury courant et simulation historique. */
final class LmdJuryDecisionPolicy
{
    private function __construct(
        private readonly float $validation,
        private readonly float $eliminatoire,
        private readonly array $bareme,
    ) {}

    public static function depuisReference(array $regles): self
    {
        foreach (['validation', 'eliminatoire'] as $cle) {
            if (! self::noteValide($regles[$cle] ?? null)) {
                throw new RuntimeException('Seuil de jury conservé absent ou invalide : '.$cle);
            }
        }
        $bareme = $regles['bareme_mentions'] ?? null;
        if (! is_array($bareme) || ! array_is_list($bareme) || $bareme === [] || count($bareme) > 200) {
            throw new RuntimeException('Barème des mentions conservé absent ou invalide.');
        }
        foreach ($bareme as $ligne) {
            if (! is_array($ligne) || ! self::noteValide($ligne['min'] ?? null)
                || ! self::noteValide($ligne['max'] ?? null) || $ligne['min'] > $ligne['max']
                || ! is_string($ligne['label'] ?? null) || trim($ligne['label']) === ''
                || ! is_string($ligne['slug'] ?? null) || trim($ligne['slug']) === '') {
                throw new RuntimeException('Ligne du barème conservé invalide.');
            }
        }
        usort($bareme, static fn (array $a, array $b): int => $a['min'] <=> $b['min']);
        foreach ($bareme as $i => $ligne) {
            if ($i > 0 && $ligne['min'] <= $bareme[$i - 1]['max']) {
                throw new RuntimeException('Barème des mentions conservé ambigu.');
            }
        }

        return new self((float) $regles['validation'], (float) $regles['eliminatoire'], $bareme);
    }

    /** Paramètres issus du contenu déjà vérifié, jamais des réglages courants. */
    public function parametres(): array
    {
        return ['validation' => $this->validation, 'eliminatoire' => $this->eliminatoire, 'bareme' => $this->bareme];
    }

    private static function noteValide(mixed $note): bool
    {
        return is_numeric($note) && is_finite((float) $note) && (float) $note >= 0 && (float) $note <= 20;
    }

    /** Agrégats vérifiés fournis explicitement, sans prétendre reconstruire les notes. */
    public function simuler(?float $moyenne, ?int $creditsObtenus, ?int $creditsAttendus, ?float $minimumEcue): array
    {
        foreach ([$moyenne, $minimumEcue] as $note) {
            if ($note !== null && ! self::noteValide($note)) {
                throw new InvalidArgumentException('Moyenne ou note ECUE hors de 0 à 20.');
            }
        }
        if (($creditsObtenus !== null && $creditsObtenus < 0)
            || ($creditsAttendus !== null && $creditsAttendus <= 0)) {
            throw new InvalidArgumentException('Crédits obtenus positifs ou nuls et crédits attendus strictement positifs requis.');
        }

        $raison = match (true) {
            $moyenne === null => 'Moyenne non calculée.',
            $creditsObtenus === null || $creditsAttendus === null => 'Crédits manquants.',
            $this->eliminatoire > 0 && $minimumEcue === null => 'Minimum ECUE retenu inconnu.',
            default => null,
        };
        $decision = $mention = null;
        $raisons = [];
        if ($raison !== null) {
            $raisons[] = $raison;
        } else {
            [$decision, $raisons] = self::trancher($moyenne, true, $creditsObtenus, $creditsAttendus,
                $this->eliminatoire > 0 && $minimumEcue < $this->eliminatoire, $this->validation);
            if ($decision === 'admis') {
                $mention = self::mentionCanonique(AppreciationScaleService::classificationDansBareme($moyenne, $this->bareme)['slug']);
            }
        }

        return [
            'decision_proposee' => $decision, 'mention' => $mention, 'raisons' => $raisons,
            'source' => 'simulation_reference_explicite',
        ];
    }

    public static function trancher(
        ?float $moyenne,
        bool $creditsDisponibles,
        ?int $creditsObtenus,
        ?int $creditsAttendus,
        bool $hasEliminatoire,
        float $seuilValidation,
    ): array {
        if ($moyenne === null) {
            return ['defere', ['Moyenne non calculee']];
        }

        if (! $creditsDisponibles) {
            return ['defere', ['Credits manquants sur bulletin']];
        }

        if ($hasEliminatoire) {
            return ['ajourne', ['Note eliminatoire detectee']];
        }

        if ($moyenne >= $seuilValidation && $creditsObtenus >= $creditsAttendus) {
            return ['admis', [sprintf(
                'Moyenne %.2f >= %.2f, credits %d/%d',
                $moyenne, $seuilValidation, $creditsObtenus, $creditsAttendus
            )]];
        }

        if ($moyenne >= $seuilValidation) {
            return ['admis_sous_condition', [sprintf(
                'Moyenne %.2f OK mais credits %d/%d insuffisants',
                $moyenne, $creditsObtenus, $creditsAttendus
            )]];
        }

        return ['admission_rattrapage', [sprintf(
            'Moyenne %.2f < %.2f, eligible 2e session',
            $moyenne, $seuilValidation
        )]];
    }

    public static function mentionCanonique(string $slug): ?string
    {
        return match (true) {
            $slug === 'excellent' => 'excellent',
            $slug === 'tres-bien' => 'tres_bien',
            $slug === 'bien' => 'bien',
            $slug === 'assez-bien' => 'assez_bien',
            $slug === 'passable' => 'passable',
            default => null,
        };
    }

}
