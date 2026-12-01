<?php

namespace App\Domain\Comptabilite\TableauDeBord;

use App\Models\ESBTPPaiement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/** Les quatre périodes de comparaison du dashboard, en un seul SELECT. */
final class EncaissementsParPeriode
{
    /** @return array{countValidatedToday:int,totalValidatedToday:float,totalPaidYesterday:float,totalPaidMonth:float,totalPaidPrevMonthToDate:float} */
    public function pour(Builder $portee): array
    {
        // Date de paiement, et non de validation ni de création du versement.
        $jour = Carbon::today();
        $demain = $jour->copy()->addDay();
        $hier = $jour->copy()->subDay();
        $precedent = $jour->copy()->subMonthNoOverflow();
        $debutPrecedent = $precedent->copy()->startOfMonth();

        $periodes = [
            'totalValidatedToday' => [$jour, $demain],
            'totalPaidYesterday' => [$hier, $jour],
            'totalPaidMonth' => [$jour->copy()->startOfMonth(), $demain],
            'totalPaidPrevMonthToDate' => [$debutPrecedent, $precedent->copy()->addDay()],
        ];

        $query = (clone $portee)->valides()->toBase()
            ->where('date_paiement', '>=', $debutPrecedent->toDateString())
            ->where('date_paiement', '<', $demain->toDateString())
            ->selectRaw('COUNT(CASE WHEN date_paiement >= ? AND date_paiement < ? THEN 1 END) AS countValidatedToday', [
                $jour->toDateString(), $demain->toDateString(),
            ]);
        $net = ESBTPPaiement::sqlCashCase();
        foreach ($periodes as $cle => [$debut, $fin]) {
            $query->selectRaw("COALESCE(SUM(CASE WHEN date_paiement >= ? AND date_paiement < ? THEN ($net) ELSE 0 END), 0) AS $cle", [
                $debut->toDateString(), $fin->toDateString(),
            ]);
        }

        $ligne = $query->first();
        $resultat = ['countValidatedToday' => (int) $ligne->countValidatedToday];
        foreach (array_keys($periodes) as $cle) {
            $resultat[$cle] = round((float) $ligne->{$cle}, 2);
        }

        return $resultat;
    }
}
