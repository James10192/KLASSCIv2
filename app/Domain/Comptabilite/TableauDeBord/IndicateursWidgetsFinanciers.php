<?php

namespace App\Domain\Comptabilite\TableauDeBord;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Services\Finances\SoldeAnnuel;
use Illuminate\Support\Collection;

/** Une instance par rendu pour partager la même lecture de caisse entre widgets. */
final class IndicateursWidgetsFinanciers
{
    private ?Collection $modes = null;

    public function encaissementsDuMois(): Collection
    {
        $annee = ESBTPAnneeUniversitaire::getCurrent();
        if (! $annee) {
            return collect();
        }

        return $this->modes ??= ESBTPPaiement::query()
            ->parAnnee($annee->id)
            ->valides()->cashMovements()
            ->where('date_paiement', '>=', today()->startOfMonth()->toDateString())
            ->where('date_paiement', '<', today()->addDay()->toDateString())
            ->selectRaw('mode_paiement, COUNT(*) AS count, SUM('.ESBTPPaiement::sqlCashCase().') AS total')
            ->groupBy('mode_paiement')
            ->orderByDesc('count')
            ->get();
    }

    public function resteAnnuel(int $anneeId): float
    {
        $reste = 0.0;
        ESBTPInscription::query()
            ->where('annee_universitaire_id', $anneeId)
            ->whereIn('status', ESBTPInscription::STATUTS_ACTIFS_COMPTABLES)
            ->select('id')
            ->chunkById(500, function ($lot) use (&$reste) {
                $reste += array_sum(SoldeAnnuel::restesParInscription($lot->modelKeys()));
            });

        return round($reste, 2);
    }
}
