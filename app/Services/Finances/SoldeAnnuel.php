<?php

namespace App\Services\Finances;

use App\Services\Frais\SoldesParSouscription;

/** Le solde signé d’une inscription précède toujours le regroupement par classe. */
final class SoldeAnnuel
{
    /**
     * @param list<int> $ids
     * @return array<int, float> Reste propre à chaque inscription, sans reports.
     */
    public static function restesParInscription(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $dus = SoldesParSouscription::montantsActifs($ids);
        $nets = MontantsNetsParInscription::pour($ids);
        $restes = [];
        foreach ($ids as $id) {
            $restes[$id] = self::calculer(array_sum($dus[$id] ?? []), $nets[$id], 0)['reste_annuel'];
        }

        return $restes;
    }

    /** @return array{net_valide:float,solde_annuel:float,reste_annuel:float,credit:float,a_ventiler:float} */
    public static function calculer(float $attendu, float $netValide, float $regle): array
    {
        $net = max(0.0, round($netValide, 2));
        $solde = round($attendu - $net, 2);

        return [
            'net_valide' => $net,
            'solde_annuel' => $solde,
            'reste_annuel' => max(0.0, $solde),
            'credit' => max(0.0, -$solde),
            // Le crédit annuel est déjà compris dans la part non imputée.
            'a_ventiler' => max(0.0, round($net - $regle, 2)),
        ];
    }
}
