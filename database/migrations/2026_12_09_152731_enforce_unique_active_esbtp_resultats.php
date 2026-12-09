<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $doublons = DB::table('esbtp_resultats')
            ->whereNull('deleted_at')
            ->whereNull('archived_at')
            ->select('etudiant_id', 'classe_id', 'matiere_id', 'periode', 'annee_universitaire_id')
            ->groupBy('etudiant_id', 'classe_id', 'matiere_id', 'periode', 'annee_universitaire_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($doublons) {
            throw new \RuntimeException('Résultats actifs en double : exécuter resultats:audit-unicite par année et résoudre les conflits avant la migration. Aucune donnée modifiée.');
        }

        // MySQL/MariaDB : le discriminant vaut 1 pour une ligne active,
        // NULL pour une ligne historique. Les cinq colonnes métier sont
        // NOT NULL. Conserver l'ancien index (FK et compatibilité rollback).
        // Un seul ALTER : aucun intervalle entre la colonne et sa contrainte.
        DB::statement('ALTER TABLE esbtp_resultats
            ADD COLUMN unicite_active TINYINT GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND archived_at IS NULL THEN 1 ELSE NULL END) VIRTUAL,
            ADD UNIQUE INDEX esbtp_resultats_unique_active (etudiant_id, classe_id, matiere_id, periode, annee_universitaire_id, unicite_active)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE esbtp_resultats
            DROP INDEX esbtp_resultats_unique_active,
            DROP COLUMN unicite_active');
    }
};
