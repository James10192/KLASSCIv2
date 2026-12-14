<?php

namespace App\Services;

/**
 * Règles de bulletin BTS configurables par tenant.
 *
 * Les clés de réglages restent volontairement séparées par année BTS afin
 * qu'une école puisse appliquer ses décisions sans affecter les autres.
 */
final class BtsBulletinPolicy
{
    public const SOURCE_BOTH = 'both';

    private const SETTING_DEFINITIONS = [
        'bulletin_bts1_semester1_weight' => ['value' => '1', 'type' => 'float', 'description' => 'Coefficient BTS 1 Semestre 1', 'validation_rules' => ['nullable', 'numeric', 'min:0']],
        'bulletin_bts1_semester2_weight' => ['value' => '2', 'type' => 'float', 'description' => 'Coefficient BTS 1 Semestre 2', 'validation_rules' => ['nullable', 'numeric', 'min:0']],
        'bulletin_bts2_semester1_weight' => ['value' => '1', 'type' => 'float', 'description' => 'Coefficient BTS 2 Semestre 1', 'validation_rules' => ['nullable', 'numeric', 'min:0']],
        'bulletin_bts2_semester2_weight' => ['value' => '1', 'type' => 'float', 'description' => 'Coefficient BTS 2 Semestre 2', 'validation_rules' => ['nullable', 'numeric', 'min:0']],
        'bulletin_bts1_council_mode' => ['value' => 'manual', 'type' => 'string', 'description' => 'Mode de décision BTS 1', 'validation_rules' => ['nullable', 'in:manual,threshold']],
        // Le passage en 2e année se décide sur l'ANNÉE, pas sur le seul
        // semestre 2 : un étudiant qui s'effondre au second semestre après un
        // premier solide n'est pas dans la même situation que celui qui n'a
        // jamais suivi, et le bulletin qui annonce « Redouble » imprime juste
        // au-dessus une moyenne annuelle au-dessus du seuil. Le réglage reste,
        // une école peut décider autrement ; c'est le défaut qui change.
        //
        // CE CHANGEMENT DE DÉFAUT EST UNE DÉCISION, PRISE EXPLICITEMENT.
        // Une revue l'a signalé comme un changement de comportement de
        // production embarqué dans une branche de correctif : sur une instance
        // en mode `threshold` qui n'a PAS de ligne en base pour cette clé, un
        // bulletin BTS 1 semestre 2 déjà imprimé et remis à une famille peut
        // passer de « Redouble la classe » à « Admis(e) en 2e Année BTS » à la
        // prochaine régénération. Le signalement est juste. Le fondateur a été
        // consulté (septembre 2026) et a tranché : on garde `annual`.
        //
        // ET LE PARC A ÉTÉ RELEVÉ, plutôt que le risque assumé à l'aveugle :
        // le seul tenant en `threshold` (esbtp-abidjan) porte la clé EN BASE à
        // `semestre2`, et une valeur en base l'emporte sur ce défaut ; le seul
        // tenant sans la clé (ephrata) est en `manual`, où elle n'est jamais
        // lue. Aucun bulletin déjà imprimé ne change. Le nouveau défaut ne vaut
        // donc que pour une instance future en `threshold` sans réglage posé.
        // Ne pas le rebasculer sans redemander au fondateur.
        'bulletin_bts1_council_average_source' => ['value' => 'annual', 'type' => 'string', 'description' => 'Moyenne de décision BTS 1', 'validation_rules' => ['nullable', 'in:semestre2,annual,both']],
        'bulletin_bts1_council_threshold' => ['value' => '10', 'type' => 'float', 'description' => 'Seuil de décision BTS 1', 'validation_rules' => ['required_if:bulletin_bts1_council_mode,threshold', 'nullable', 'numeric', 'between:0,20']],
        'bulletin_bts1_council_below_text' => ['value' => 'Redouble la classe', 'type' => 'string', 'description' => 'Décision BTS 1 sous le seuil', 'validation_rules' => ['required_if:bulletin_bts1_council_mode,threshold', 'nullable', 'string', 'max:191']],
        'bulletin_bts1_council_at_or_above_text' => ['value' => 'Admis(e) en 2e Année BTS', 'type' => 'string', 'description' => 'Décision BTS 1 au seuil ou au-dessus', 'validation_rules' => ['required_if:bulletin_bts1_council_mode,threshold', 'nullable', 'string', 'max:191']],
        'bulletin_bts1_s1_council_title' => ['value' => 'Décision du conseil de classe', 'type' => 'string', 'description' => 'Titre du conseil BTS 1 semestre 1', 'validation_rules' => ['nullable', 'string', 'max:191']],
        'bulletin_bts2_council_mode' => ['value' => 'manual', 'type' => 'string', 'description' => 'Mode de décision BTS 2', 'validation_rules' => ['nullable', 'in:manual,fixed']],
        // BTS 2 n'a pas de mode « seuil » aujourd'hui (`in:manual,fixed`), donc
        // cette cle n'est lue par personne. Elle est declaree quand meme : sans
        // elle, `defaultFor()` rendait `null` et c'est un litteral 'annual'
        // ecrit dans deux appelants qui repondait — un reglage que l'ecole ne
        // voit nulle part et ne peut pas changer. Le jour ou « seuil » s'ouvre
        // a BTS 2, la decision se prendra sur ce qui est ecrit ici, pas sur un
        // repli cache. Elle n'est pas encore a l'ecran, faute de mode qui la
        // consulte ; l'y mettre afficherait un choix sans effet.
        'bulletin_bts2_council_average_source' => ['value' => 'annual', 'type' => 'string', 'description' => 'Moyenne de décision BTS 2', 'validation_rules' => ['nullable', 'in:semestre2,annual,both']],
        'bulletin_bts2_council_fixed_text' => ['value' => "Redouble en cas d'échec à l'examen du BTS", 'type' => 'string', 'description' => 'Décision fixe BTS 2', 'validation_rules' => ['required_if:bulletin_bts2_council_mode,fixed', 'nullable', 'string', 'max:191']],
    ];

    public static function settingDefinitions(): array
    {
        return self::SETTING_DEFINITIONS;
    }

    /**
     * Le defaut d'un reglage, lu la ou il est declare.
     *
     * `bulletin_bts1_council_average_source` etait replie sur « semestre2 »
     * dans cinq fichiers a la fois — ce service, deux controleurs, deux vues.
     * Changer le defaut en un seul endroit n'aurait donc rien change : les
     * quatre autres copies auraient continue a repondre l'ancienne valeur.
     */
    public static function defaultFor(string $key): ?string
    {
        $definition = self::SETTING_DEFINITIONS[$key] ?? null;

        return $definition === null ? null : (string) $definition['value'];
    }

    public static function defaultSettings(): array
    {
        return array_map(
            fn (array $definition) => $definition['value'],
            self::SETTING_DEFINITIONS
        );
    }

    public static function validationRules(): array
    {
        return array_map(
            fn (array $definition) => $definition['validation_rules'],
            self::SETTING_DEFINITIONS
        );
    }

    public static function readSettings(callable $reader): array
    {
        $settings = [];
        foreach (self::defaultSettings() as $key => $default) {
            $settings[$key] = $reader($key, $default);
        }

        return $settings;
    }

    public static function effectiveSettings(array $input, callable $reader): array
    {
        $settings = [];
        foreach (self::defaultSettings() as $key => $default) {
            $settings[$key] = array_key_exists($key, $input)
                ? $input[$key]
                : $reader($key, $default);
        }

        return $settings;
    }

    public static function invalidWeightPairYears(array $settings): array
    {
        $invalidYears = [];
        foreach ([1, 2] as $year) {
            $semester1Key = "bulletin_bts{$year}_semester1_weight";
            $semester2Key = "bulletin_bts{$year}_semester2_weight";
            if (
                trim((string) ($settings[$semester1Key] ?? '')) !== ''
                && trim((string) ($settings[$semester2Key] ?? '')) !== ''
                && ((float) $settings[$semester1Key] + (float) $settings[$semester2Key]) <= 0
            ) {
                $invalidYears[] = $year;
            }
        }

        return $invalidYears;
    }

    public static function annualWeights(
        bool $isBts,
        ?int $levelYear,
        array $settings,
        array $fallback,
    ): array {
        if (! $isBts || ! in_array($levelYear, [1, 2], true)) {
            return $fallback;
        }

        $prefix = "bulletin_bts{$levelYear}_";
        $semester1 = self::nonNegativeWeight($settings[$prefix . 'semester1_weight'] ?? null, $fallback['semester1']);
        $semester2 = self::nonNegativeWeight($settings[$prefix . 'semester2_weight'] ?? null, $fallback['semester2']);

        if ($semester1 + $semester2 <= 0) {
            return $fallback;
        }

        return ['semester1' => $semester1, 'semester2' => $semester2];
    }

    public static function councilDecision(
        bool $isBts,
        ?int $levelYear,
        string $period,
        ?float $annualAverage,
        array $settings,
    ): ?string {
        if (! self::usesCouncilPolicy($isBts, $levelYear, $period)) {
            return null;
        }

        $prefix = "bulletin_bts{$levelYear}_council_";
        $mode = $settings[$prefix . 'mode'] ?? 'manual';

        if ($mode === 'fixed') {
            return self::textOrNull($settings[$prefix . 'fixed_text'] ?? null);
        }

        if ($mode !== 'threshold' || $annualAverage === null) {
            return null;
        }

        $threshold = (float) ($settings[$prefix . 'threshold'] ?? 10);
        $key = $annualAverage >= $threshold ? 'at_or_above_text' : 'below_text';

        return self::textOrNull($settings[$prefix . $key] ?? null);
    }

    public static function usesCouncilPolicy(bool $isBts, ?int $levelYear, string $period): bool
    {
        return $isBts && in_array($levelYear, [1, 2], true) && $period === 'semestre2';
    }

    /**
     * Ce qui s'imprime, entre la decision calculee et celle saisie a la main.
     *
     * Les trois premiers parametres — systeme, annee, periode — ont disparu :
     * ils ne servaient qu'a rendre '' quand la politique s'appliquait sans
     * repondre, ce qui etait precisement le defaut.
     */
    public static function displayCouncilDecision(
        ?string $configuredDecision,
        mixed $storedDecision,
        bool $automaticRequired = false,
    ): ?string {
        // La politique prime quand elle repond. Quand elle ne repond pas —
        // mode manuel, ou moyenne de decision indisponible — c'est la decision
        // saisie a la main qui tient. Rendre '' dans ce cas effacait de
        // l'ecran, puis de la base, ce qu'un humain avait ecrit : en mode
        // manuel, qui est le DEFAUT, regenerer un bulletin de semestre 2
        // suffisait a perdre la decision du conseil.
        // Mode seuil : une ancienne décision enregistrée ne doit pas masquer
        // l'absence d'une moyenne requise (ex. annuelle encore indisponible).
        if ($automaticRequired) {
            return $configuredDecision;
        }

        return $configuredDecision ?? self::textOrNull($storedDecision);
    }

    /**
     * La moyenne sur laquelle le conseil tranche, pour ce niveau.
     *
     * Rend TOUJOURS une valeur declaree. Les deux appelants composaient la cle
     * eux-memes et retombaient sur un litteral `'annual'` quand le registre ne
     * repondait pas — c'est-a-dire pour tout niveau sans cle declaree, dont
     * `null` (classe sans niveau). Ce repli etait invisible et incontrolable :
     * `decisionAverage()` prend un `string` non nullable, donc un `null` y
     * devient `''` par coercition, `'' !== 'annual'`, et la decision se prenait
     * en silence sur le semestre 2 — l'inverse de ce qui est livre.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function councilAverageSource(?int $levelYear, array $settings): string
    {
        $cle = "bulletin_bts{$levelYear}_council_average_source";
        $valeur = $settings[$cle] ?? self::defaultFor($cle);

        // Un niveau hors BTS 1 / BTS 2 n'a pas de cle declaree, et une ligne
        // vidée en base rend ''. Dans les deux cas on nomme le comportement
        // plutot que de le laisser tomber du cote du semestre 2 par accident.
        return is_string($valeur) && in_array($valeur, ['annual', 'semestre2', self::SOURCE_BOTH], true)
            ? $valeur : 'annual';
    }

    /** Arithmétique commune au bulletin et à la simulation historique. */
    public static function weightedAnnualAverage(?float $semester1, ?float $semester2, array $weights): ?float
    {
        if ($semester1 === null || $semester2 === null) {
            return null;
        }

        $total = $weights['semester1'] + $weights['semester2'];
        if ($total <= 0) {
            return null;
        }

        return (($semester1 * $weights['semester1']) + ($semester2 * $weights['semester2'])) / $total;
    }

    public static function decisionAverage(string $source, ?float $semester2Average, ?float $annualAverage): ?float
    {
        return match ($source) {
            'semestre2' => $semester2Average,
            self::SOURCE_BOTH => $semester2Average !== null && $annualAverage !== null
                ? min($semester2Average, $annualAverage)
                : null,
            default => $annualAverage,
        };
    }

    private static function nonNegativeWeight(mixed $value, float $fallback): float
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        return max(0.0, (float) $value);
    }

    private static function textOrNull(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
