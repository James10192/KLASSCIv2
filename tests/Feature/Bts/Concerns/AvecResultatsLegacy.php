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
    private function avecResultatsLegacy(callable $scenario, bool $avecProjection = true): void
    {
        // Les tests des writers reproduisent un schéma avec projection,
        // mais sans contrainte métier. Les tests de migration passent false.
        $projection = $avecProjection
            ? 'periode_metier_active VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND archived_at IS NULL THEN ('.\App\Domain\Notes\PeriodeResultatSql::expression().') ELSE NULL END) VIRTUAL,'
            : '';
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
            '.$projection.'
            UNIQUE KEY esbtp_resultats_unique_v2 (etudiant_id, classe_id, matiere_id, periode, annee_universitaire_id, deleted_at)
        )');
        try {
            $scenario();
        } finally {
            DB::statement('DROP TEMPORARY TABLE esbtp_resultats');
        }
    }
}
