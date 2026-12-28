<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait AcademicDisplaySchema
{
    /** Schéma minimal des opérations consultées, réservé aux tests SQLite en mémoire. */
    protected function createAcademicDisplaySchema(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \LogicException('Les tests d’affichage exigent SQLite en mémoire.');
        }
        if (! Schema::hasTable('academic_display_preferences')) {
            (require database_path('migrations/2026_12_28_131427_create_academic_display_preferences_table.php'))->up();
        }
        foreach ([
            'esbtp_classes' => ['systeme_academique'],
            'esbtp_niveau_etudes' => ['type'],
            'esbtp_annee_universitaires' => ['end_date', 'deleted_at'],
            'esbtp_candidatures' => ['statut', 'niveau_id'],
            'esbtp_reinscription_demandes' => ['statut', 'classe_souhaitee_id'],
            'esbtp_inscriptions' => ['classe_id', 'niveau_id', 'annee_universitaire_id', 'status', 'deleted_at'],
            'esbtp_paiements' => ['inscription_id', 'status', 'deleted_at'],
            'esbtp_evaluations' => ['classe_id', 'status', 'notes_published', 'deleted_at'],
            'esbtp_grade_sheets' => ['academic_system', 'status', 'deleted_at'],
            'esbtp_lmd_jurys' => ['status', 'deleted_at'],
            'esbtp_lmd_sessions' => ['status', 'deleted_at'],
            'esbtp_examens_planifies' => ['status', 'deleted_at'],
            'diplome_dossiers' => ['instance', 'statut'],
            'diplome_demandes' => ['instance', 'dossier_id', 'traite_par', 'type'],
            'diplome_attestations' => ['instance', 'dossier_id', 'type', 'statut'],
        ] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                Schema::create($table, fn (Blueprint $t) => $t->id());
            }
            $missing = array_diff($columns, Schema::getColumnListing($table));
            Schema::table($table, function (Blueprint $t) use ($missing) {
                foreach ($missing as $column) {
                    if (str_ends_with($column, '_id') || $column === 'notes_published') {
                        $t->integer($column)->nullable();
                    } else {
                        $t->string($column)->nullable();
                    }
                }
            });
        }
    }
}
