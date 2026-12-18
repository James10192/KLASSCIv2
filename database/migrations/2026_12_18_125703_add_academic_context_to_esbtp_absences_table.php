<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('esbtp_absences', function (Blueprint $table) {
            // Les lignes historiques ne portent aucun semestre fiable à déduire.
            $table->foreignId('annee_universitaire_id')->nullable()->constrained('esbtp_annee_universitaires');
            $table->string('periode', 20)->nullable();
            $table->text('motif')->nullable();
            $table->index(['etudiant_id', 'annee_universitaire_id', 'periode', 'matiere_id'], 'absences_etudiant_periode_idx');
        });
    }

    public function down(): void
    {
        Schema::table('esbtp_absences', function (Blueprint $table) {
            $table->dropIndex('absences_etudiant_periode_idx');
            $table->dropConstrainedForeignId('annee_universitaire_id');
            $table->dropColumn(['periode', 'motif']);
        });
    }
};
