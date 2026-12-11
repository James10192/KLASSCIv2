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
            ->orderBy('id')->lockForUpdate()->get(['id', 'etudiant_id', 'classe_id', 'annee_universitaire_id', 'matiere_id', 'periode', 'moyenne', 'coefficient', 'archived_at']);

        if ($lignes->every(fn ($ligne) => $ligne->archived_at === null)) {
            return 0;
        }

        $groupes = $lignes->groupBy(fn ($ligne) => $ligne->matiere_id.'|'.$this->periodes->normalize($ligne->periode));
        $ids = [];
        $parId = $lignes->keyBy('id');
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
            $nombre = ESBTPResultat::withoutGlobalScope('not_archived')
                ->whereIn('id', $lot)->whereNotNull('archived_at')->update(['archived_at' => null]);
            if ($nombre !== count($lot)) {
                throw new \RuntimeException('Restauration partielle des résultats : transaction annulée.');
            }
            $restaures += $nombre;
            $traces = [];
            foreach ($lot as $id) {
                $ligne = $parId->get($id);
                $traces[] = TraceSaisieMoyenne::mutation($ligne, TraceSaisieMoyenne::etat($ligne),
                    'restauree', 'restauration_classe', \Illuminate\Support\Facades\Auth::id());
            }
            TraceSaisieMoyenne::enregistrer($traces);
        }

        return $restaures;
    }
}
