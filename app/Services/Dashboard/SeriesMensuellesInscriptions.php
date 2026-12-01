<?php

namespace App\Services\Dashboard;

use App\Models\ESBTPInscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Séries de lecture du dashboard : aucun cache ni recalcul des règles métier. */
final class SeriesMensuellesInscriptions
{
    public function pour(?int $anneeId): array
    {
        $maintenant = now();
        // Conserver exactement les mois et libellés du graphique existant.
        $mois = collect(range(11, 0))->map(fn (int $recul) => $maintenant->copy()->subMonths($recul));
        $base = ESBTPInscription::query()->when($anneeId !== null, fn ($q) => $q->where('annee_universitaire_id', $anneeId));

        $validees = $this->compterParMois((clone $base)->where('workflow_step', 'etudiant_cree'), 'date_validation', $mois);
        $creeEs = $this->compterParMois(clone $base, 'created_at', $mois);
        $attentes = $this->stocksEnAttente(clone $base, $mois);

        return $mois->map(function (Carbon $date, int $index) use ($validees, $creeEs, $attentes) {
            $cle = $date->format('Y-n');

            return [
                'month' => $date->format('M'),
                'year' => $date->format('Y'),
                'students' => $validees[$cle] ?? 0,
                'inscriptions' => $creeEs[$cle] ?? 0,
                'pending_payments' => (int) $attentes->{'m'.$index},
            ];
        })->all();
    }

    /** Les intervalles bornent la lecture, les fonctions SQL servent au regroupement seulement. */
    private function compterParMois(Builder $query, string $colonne, Collection $mois): array
    {
        return $query
            ->where($colonne, '>=', $mois->first()->copy()->startOfMonth())
            ->where($colonne, '<', $mois->last()->copy()->startOfMonth()->addMonth())
            ->selectRaw("YEAR($colonne) AS annee, MONTH($colonne) AS mois, COUNT(*) AS total")
            ->groupByRaw("YEAR($colonne), MONTH($colonne)")
            ->toBase()->get()
            ->mapWithKeys(fn ($ligne) => [$ligne->annee.'-'.$ligne->mois => (int) $ligne->total])
            ->all();
    }

    /** Stock historique selon l'état ACTUEL des paiements, comme le graphique d'origine. */
    private function stocksEnAttente(Builder $query, Collection $mois): object
    {
        $query->where('created_at', '<=', $mois->last()->copy()->endOfMonth())
            ->where(function ($q) {
                $q->whereDoesntHave('paiements')
                    ->orWhereHas('paiements', fn ($p) => $p->where('status', 'en_attente'), '>', 0)
                    ->whereDoesntHave('paiements', fn ($p) => $p->whereIn('status', ['validé', 'validated', 'payé', 'paid']));
            });

        foreach ($mois as $index => $date) {
            $query->selectRaw("COUNT(CASE WHEN created_at <= ? THEN 1 END) AS m$index", [$date->copy()->endOfMonth()]);
        }

        return $query->toBase()->first();
    }
}
