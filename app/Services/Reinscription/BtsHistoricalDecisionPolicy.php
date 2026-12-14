<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Models\ESBTPRegleAcademique;
use App\Services\BtsBulletinPolicy;
use InvalidArgumentException;
use RuntimeException;

/** Simulation d'une politique observée, sans lecture des réglages actuels. */
final class BtsHistoricalDecisionPolicy
{
    private function __construct(private readonly array $conseil, private readonly ?ESBTPRegleAcademique $regle) {}

    public static function depuisReference(array $regles): self
    {
        $c = $regles['conseil_bts'] ?? null;
        if (! is_array($c) || ! in_array($c['niveau'] ?? null, [1, 2], true)
            || ! in_array($c['source'] ?? null, ['annual', 'semestre2', BtsBulletinPolicy::SOURCE_BOTH], true)
            || ! is_bool($c['inclure_s1_tronc_commun'] ?? null)
            || ! in_array($c['mode'] ?? null, $c['niveau'] === 1 ? ['manual', 'threshold'] : ['manual', 'fixed'], true)) {
            throw new RuntimeException('Politique de conseil BTS conservée absente ou invalide.');
        }
        foreach (['semester1', 'semester2'] as $cle) {
            $p = $c['poids'][$cle] ?? null;
            if (! is_numeric($p) || ! is_finite((float) $p) || (float) $p < 0) {
                throw new RuntimeException('Poids annuel BTS conservé invalide.');
            }
            $c['poids'][$cle] = (float) $p;
        }
        if ($c['poids']['semester1'] + $c['poids']['semester2'] <= 0) {
            throw new RuntimeException('Poids annuels BTS conservés nuls.');
        }
        if ($c['mode'] === 'threshold' && (! self::noteValide($c['seuil'] ?? null)
            || trim((string) ($c['texte_sous_seuil'] ?? '')) === '' || trim((string) ($c['texte_au_seuil'] ?? '')) === '')) {
            throw new RuntimeException('Conseil au seuil conservé incomplet.');
        }
        if ($c['mode'] === 'fixed' && trim((string) ($c['texte_fixe'] ?? '')) === '') {
            throw new RuntimeException('Texte fixe conservé absent.');
        }
        $r = $regles['regle_passage_configuree'] ?? null;
        $regle = null;
        if ($r !== null) {
            if (! is_array($r) || ! self::noteValide($r['moyenne_passage'] ?? null)
                || ! self::noteValide($r['moyenne_rattrapage'] ?? null)
                || (float) $r['moyenne_rattrapage'] > (float) $r['moyenne_passage']
                || ! is_int($r['max_matieres_rattrapage'] ?? null) || $r['max_matieres_rattrapage'] < 0
                || ($r['actif'] ?? null) !== true) {
                throw new RuntimeException('Règle de passage BTS conservée invalide.');
            }
            $regle = new ESBTPRegleAcademique($r);
        }

        return new self($c, $regle);
    }

    private static function noteValide(mixed $note): bool
    {
        return is_numeric($note) && is_finite((float) $note) && (float) $note >= 0 && (float) $note <= 20;
    }

    public function simuler(?float $s1, ?float $s2, bool $oriente, ?int $echecs = null): array
    {
        if (($s1 !== null && ! self::noteValide($s1)) || ($s2 !== null && ! self::noteValide($s2))
            || ($echecs !== null && ($echecs < 0 || $echecs > 500))) {
            throw new InvalidArgumentException('Moyennes sur 20 et nombre d’échecs de 0 à 500 requis.');
        }
        $c = $this->conseil;
        $annuelle = $oriente && ! $c['inclure_s1_tronc_commun']
            ? $s2 : BtsBulletinPolicy::weightedAnnualAverage($s1, $s2, $c['poids']);
        $moyenne = BtsBulletinPolicy::decisionAverage($c['source'], $s2, $annuelle);
        $prefixe = "bulletin_bts{$c['niveau']}_council_";
        $texte = BtsBulletinPolicy::councilDecision(true, $c['niveau'], 'semestre2', $moyenne, [
            $prefixe.'mode' => $c['mode'], $prefixe.'threshold' => $c['seuil'] ?? null,
            $prefixe.'below_text' => $c['texte_sous_seuil'] ?? null,
            $prefixe.'at_or_above_text' => $c['texte_au_seuil'] ?? null,
            $prefixe.'fixed_text' => $c['texte_fixe'] ?? null,
        ]);
        $decision = null;
        if ($this->regle !== null && $echecs !== null) {
            $decision = $moyenne === null ? 'a_verifier'
                : ($c['mode'] === 'threshold' && $moyenne < (float) $c['seuil'] ? 'redoublement'
                    : DecisionSurNotes::determinerDecisionPourNombre($moyenne, $echecs, $this->regle));
        }

        return [
            'moyenne_annuelle' => $annuelle, 'moyenne_decision' => $moyenne,
            'source_conseil' => $c['source'], 'mode_conseil' => $c['mode'],
            'conseil_automatique' => $texte, 'decision_reinscription_simulee' => $decision,
            'seuil_matieres_echouees' => $this->regle === null ? null : (float) $this->regle->moyenne_passage,
            'source' => 'simulation_reference_explicite',
        ];
    }
}
