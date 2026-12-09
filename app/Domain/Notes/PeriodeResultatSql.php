<?php

declare(strict_types=1);

namespace App\Domain\Notes;

/** Projection de diagnostic MySQL/MariaDB, jamais utilisée pour réécrire les données. */
final class PeriodeResultatSql
{
    public static function expression(): string
    {
        // Comparaison binaire pour ne pas confondre une période inconnue
        // avec une variante par effet de la collation de l'instance.
        $cle = "CAST(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(periode)), ' ', ''), '-', ''), '_', ''), 'é', 'e') AS BINARY)";
        $branches = ["WHEN {$cle} IN ('annual', 'annee', 'annuel') THEN 'annuel'"];
        for ($semestre = 1; $semestre <= 14; $semestre++) {
            $variantes = [];
            foreach (['', 's', 'semester', 'semestre'] as $prefixe) {
                $variantes[] = "'".$prefixe.$semestre."'";
                if ($semestre < 10) {
                    $variantes[] = "'".$prefixe.'0'.$semestre."'";
                }
            }
            $branches[] = "WHEN {$cle} IN (".implode(', ', $variantes).") THEN 'semestre{$semestre}'";
        }

        // Toute valeur non reconnue est signalée, pas assimilée à un semestre.
        return 'CASE '.implode(' ', $branches).' ELSE NULL END';
    }
}
