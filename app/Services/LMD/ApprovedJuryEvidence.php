<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use App\Models\ESBTPLMDJury;
use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;

/** Empreinte des ECUE réellement consommés par la décision, pas des notes brutes. */
final class ApprovedJuryEvidence
{
    /** Une cohorte ne peut combiner une politique approuvée et une politique inconnue. */
    public static function selection(Collection $decisions): ?array
    {
        // Tant que la garde annuelle dédiée n'est pas raccordée, aucun PV ou
        // rectification semestrielle ne peut traiter une preuve annuelle comme courante.
        if ($decisions->contains(fn ($d) => ($d->academic_calculation_proof['source'] ?? null) === ApprovedAnnualJuryEvidence::SOURCE)) {
            throw new \LogicException('La garde officielle annuelle doit vérifier les deux références avant émission ou rectification.');
        }
        $approuvees = $decisions->filter(fn ($d) => ($d->academic_calculation_proof['source'] ?? null) === 'approved_jury_policy');
        if ($approuvees->isEmpty()) {
            return null;
        }
        if ($approuvees->count() !== $decisions->count()) {
            throw new \LogicException('Le jury mélange des décisions avec et sans référence approuvée.');
        }

        $selection = null;
        foreach ($approuvees as $decision) {
            $trace = $decision->academic_calculation_proof;
            $reference = (int) ($trace['reference_id'] ?? 0);
            $approval = (int) ($trace['approval_id'] ?? 0);
            $empreinte = $trace['empreinte'] ?? null;
            if ($reference <= 0 || $approval <= 0 || ! is_string($empreinte) || ! preg_match('/^[a-f0-9]{64}$/D', $empreinte)) {
                throw new \LogicException('La référence approuvée du jury est incomplète.');
            }
            $candidate = ['reference_id' => $reference, 'approval_id' => $approval, 'empreinte' => $empreinte];
            if ($selection !== null && $selection !== $candidate) {
                throw new \LogicException('Le jury mélange plusieurs références ou approbations.');
            }
            $selection = $candidate;
        }

        return $selection;
    }

    /** Le verrou du jury et de ses décisions précède toujours celui du référentiel. */
    public static function politique(ESBTPLMDJury $jury, array $selection): array
    {
        if (! $jury->classe_id || ! $jury->semestre) {
            throw new \LogicException('Une référence unique exige un jury de classe semestriel.');
        }

        return app(AcademicReferenceApprovals::class)->politiquePourCalcul(
            $selection['reference_id'], $selection['approval_id'], $selection['empreinte'],
            (int) $jury->classe_id, (int) $jury->annee_universitaire_id,
            'semestre'.$jury->semestre, 'jury_lmd'
        );
    }

    public static function ecues(Collection $notes, LMDBulletinService $bulletins): array
    {
        return $notes->map(fn ($note) => [
            'matiere_id' => (int) $note->matiere_id,
            'note' => $bulletins->noteEffectiveECUE($note),
        ])->sortBy('matiere_id')->values()->all();
    }

    public static function empreinte(array $ecues): string
    {
        return hash('sha256', 'jury-ecues-v1:'.json_encode($ecues, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }
}
