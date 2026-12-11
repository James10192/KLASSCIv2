<?php

declare(strict_types=1);

namespace App\Domain\Notes;

/** Projection de diagnostic MySQL/MariaDB, jamais utilisée pour réécrire les données. */
final class PeriodeResultatSql
{
    public static function expression(bool $binaire = true): string
    {
        // Comparaison binaire pour ne pas confondre une période inconnue
        // avec une variante par effet de la collation de l'instance.
        $type = $binaire ? 'BINARY' : 'TEXT';
        $cle = "CAST(REPLACE(REPLACE(REPLACE(REPLACE(LOWER(TRIM(periode)), ' ', ''), '-', ''), '_', ''), 'é', 'e') AS {$type})";
        // CASE simple : une seule expression de nettoyage plutôt que
        // répéter le même arbre d'expressions pour chaque semestre.
        $branches = ["WHEN 'annual' THEN 'annuel'", "WHEN 'annee' THEN 'annuel'", "WHEN 'annuel' THEN 'annuel'"];
        for ($semestre = 1; $semestre <= 14; $semestre++) {
            $variantes = [];
            foreach (['', 's', 'semester', 'semestre'] as $prefixe) {
                $variantes[] = "'".$prefixe.$semestre."'";
                if ($semestre < 10) {
                    $variantes[] = "'".$prefixe.'0'.$semestre."'";
                }
            }
            foreach ($variantes as $variante) {
                $branches[] = "WHEN {$variante} THEN 'semestre{$semestre}'";
            }
        }

        // Toute valeur non reconnue est signalée, pas assimilée à un semestre.
        return 'CASE '.$cle.' '.implode(' ', $branches).' ELSE NULL END';
    }
}
