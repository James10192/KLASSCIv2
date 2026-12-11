<?php

declare(strict_types=1);

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class LmdDecisionProjectionService
{
    public function publish(ESBTPLMDJury $jury, ?int $actorId): int
    {
        return DB::transaction(function () use ($jury, $actorId): int {
            $locked = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);
            $decisions = $locked->decisions()->orderBy('id')->lockForUpdate()->get([
                'id', 'etudiant_id', 'bulletin_id', 'decision',
            ]);
            $idsComplets = $decisions->pluck('bulletin_id');
            if ($idsComplets->containsStrict(null) || $idsComplets->unique()->count() !== $idsComplets->count()) {
                throw new RuntimeException('Les décisions doivent référencer des bulletins distincts du périmètre.');
            }
            $projected = 0;
            $now = now();
            foreach ($decisions->sortBy('bulletin_id')->chunk(100) as $lot) {
                $ids = $lot->pluck('bulletin_id');
                $bulletins = ESBTPLMDBulletin::query()->forJury($locked)->whereIn('id', $ids)
                    ->orderBy('id')->lockForUpdate()->get(['id', 'etudiant_id', 'decision_deliberation', 'is_published'])
                    ->keyBy('id');
                $aModifier = [];
                foreach ($lot as $decision) {
                    $bulletin = $bulletins->get($decision->bulletin_id);
                    if (! $bulletin || (int) $bulletin->etudiant_id !== (int) $decision->etudiant_id
                        || ! in_array($decision->decision, ESBTPLMDJuryDecision::DECISIONS, true)) {
                        throw new RuntimeException("Le bulletin de l'étudiant {$decision->etudiant_id} est introuvable ou incohérent.");
                    }
                    if (! $bulletin->is_published || $bulletin->decision_deliberation !== $decision->decision) {
                        $aModifier[$decision->decision][] = $bulletin->id;
                    }
                    $projected++;
                }
                // Les lignes ont été vérifiées et verrouillées : aucune requête
                // d'UPDATE n'est nécessaire pour une projection déjà conforme.
                foreach ($aModifier as $code => $bulletinIds) {
                    $updated = ESBTPLMDBulletin::query()->forJury($locked)->whereIn('id', $bulletinIds)->update([
                        'decision_deliberation' => $code, 'is_published' => true,
                        'updated_by' => $actorId, 'updated_at' => $now,
                    ]);
                    if ($updated !== count($bulletinIds)) {
                        throw new RuntimeException('La projection des décisions a changé pendant la publication.');
                    }
                }
            }

            return $projected;
        }, 3);
    }
}
