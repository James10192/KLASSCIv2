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

    /**
     * Archive les seules lignes actives du dossier. L'appelant détient
     * déjà le verrou étudiant et la transaction du changement de classe.
     */
    public function archiver(int $etudiantId, int $classeId, int $anneeId, \DateTimeInterface $instant): int
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Archivage hors transaction interdit.');
        }

        $total = 0;
        ESBTPResultat::query()
            ->where('etudiant_id', $etudiantId)->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeId)
            ->lockForUpdate()
            ->select(['id', 'etudiant_id', 'classe_id', 'annee_universitaire_id', 'matiere_id', 'periode', 'moyenne', 'coefficient'])
            ->chunkById(100, function ($lignes) use ($instant, &$total): void {
                $nombre = ESBTPResultat::query()->whereIn('id', $lignes->pluck('id'))
                    ->update(['archived_at' => $instant]);
                if ($nombre !== $lignes->count()) {
                    throw new \RuntimeException('Archivage partiel des résultats : transaction annulée.');
                }
                $traces = [];
                foreach ($lignes as $ligne) {
                    $traces[] = TraceSaisieMoyenne::mutation($ligne, TraceSaisieMoyenne::etat($ligne),
                        'archivee', 'archivage_classe', \Illuminate\Support\Facades\Auth::id());
                }
                TraceSaisieMoyenne::enregistrer($traces);
                $total += $nombre;
            });

        return $total;
    }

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
