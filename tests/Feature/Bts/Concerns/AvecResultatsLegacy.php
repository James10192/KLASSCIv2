<?php

namespace Tests\Feature\Bts\Concerns;

use Illuminate\Support\Facades\DB;

trait AvecResultatsLegacy
{
    /**
     * Fixture de l'ancien schéma, uniquement sur la connexion de test.
     * CREATE/DROP TEMPORARY TABLE n'engendrent pas le commit implicite du
     * DDL permanent MySQL/MariaDB. Ne jamais retirer l'index de la vraie table.
     */
    private function avecResultatsLegacy(callable $scenario): void
    {
        DB::statement('CREATE TEMPORARY TABLE esbtp_resultats (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            etudiant_id BIGINT UNSIGNED NOT NULL,
            classe_id BIGINT UNSIGNED NOT NULL,
            matiere_id BIGINT UNSIGNED NOT NULL,
            annee_universitaire_id BIGINT UNSIGNED NOT NULL,
            periode VARCHAR(255) NOT NULL,
            moyenne DECIMAL(5,2) NOT NULL DEFAULT 0,
            coefficient DECIMAL(5,2) NOT NULL DEFAULT 1,
            deleted_at TIMESTAMP NULL,
            archived_at TIMESTAMP NULL,
            UNIQUE KEY esbtp_resultats_unique_v2 (etudiant_id, classe_id, matiere_id, periode, annee_universitaire_id, deleted_at)
        )');
        try {
            $scenario();
        } finally {
            DB::statement('DROP TEMPORARY TABLE esbtp_resultats');
        }
    }
}
