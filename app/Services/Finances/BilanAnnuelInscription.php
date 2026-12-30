<?php

namespace App\Services\Finances;

use App\Models\ESBTPPaiement;
use Illuminate\Support\Collection;

/** Lecture des souscriptions et versements déjà chargés, sans requête par poste. */
final class BilanAnnuelInscription
{
    public static function paiementsAnnee(iterable $paiements): Collection
    {
        return collect($paiements)->reject(fn ($p) => ($p->type_paiement ?? null) === 'reliquat');
    }

    public static function netAnnuel(iterable $paiements): float
    {
        return ESBTPPaiement::netStudentPaidFrom(self::paiementsAnnee($paiements));
    }

    public static function calculer(iterable $souscriptions, iterable $paiements, iterable $parFrais): array
    {
        $dus = [];
        foreach ($souscriptions as $souscription) {
            if (! $souscription->is_active || $souscription->satisfied_in_kind) {
                continue;
            }
            $id = (int) $souscription->frais_category_id;
            $dus[$id] = ($dus[$id] ?? 0.0) + $souscription->chargedAmount();
        }
        $ventiles = collect($parFrais);
        $attendu = (float) array_sum($dus);
        $regle = 0.0;
        foreach ($dus as $id => $du) {
            $regle += min($du, max(0.0, (float) $ventiles->get($id, 0)));
        }
        $net = self::netAnnuel($paiements);

        return SoldeAnnuel::calculer($attendu, $net, $regle) + [
            'attendu' => $attendu,
            'attendus_par_frais' => $dus,
            'regle' => $regle,
            'reste_par_frais' => max(0.0, round($attendu - $regle, 2)),
            'paye_par_frais' => $ventiles,
            'hors_souscription' => $ventiles->except(array_keys($dus))->sum(),
        ];
    }
}
