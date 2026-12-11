<?php

declare(strict_types=1);

namespace App\Domain\Notes;

use App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer;
use App\Models\ESBTPResultat;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/** Restaure les résultats non ambigus, sans arbitrer une moyenne historique. */
final class RestaurationResultats
{
    public function __construct(private readonly AcademicPeriodNormalizer $periodes) {}

    /** L'appelant détient le verrou étudiant avant toute autre écriture. */
    public function restaurer(int $etudiantId, int $classeId, int $anneeId): int
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Restauration hors transaction interdite.');
        }

        $lignes = ESBTPResultat::withoutGlobalScope('not_archived')
            ->where('etudiant_id', $etudiantId)->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeId)
            ->orderBy('id')->lockForUpdate()->get(['id', 'matiere_id', 'periode', 'archived_at']);

        if ($lignes->every(fn ($ligne) => $ligne->archived_at === null)) {
            return 0;
        }

        $groupes = $lignes->groupBy(fn ($ligne) => $ligne->matiere_id.'|'.$this->periodes->normalize($ligne->periode));
        $ids = [];
        foreach ($groupes as $groupe) {
            $archives = $groupe->filter(fn ($ligne) => $ligne->archived_at !== null);
            if ($archives->isEmpty()) {
                continue;
            }
            if ($groupe->count() !== 1) {
                throw new InvalidArgumentException('Résultats historiques en conflit : vérifiez les moyennes de cette classe avant le changement. Aucune moyenne choisie.');
            }
            $ids[] = (int) $archives->first()->id;
        }

        $restaures = 0;
        foreach (array_chunk($ids, 100) as $lot) {
            $restaures += ESBTPResultat::withoutGlobalScope('not_archived')
                ->whereIn('id', $lot)->whereNotNull('archived_at')->update(['archived_at' => null]);
        }

        return $restaures;
    }
}
