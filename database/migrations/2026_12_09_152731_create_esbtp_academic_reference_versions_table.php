<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('esbtp_academic_reference_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('classe_id')->constrained('esbtp_classes')->restrictOnDelete();
            $table->foreignId('annee_universitaire_id')->constrained('esbtp_annee_universitaires')->restrictOnDelete();
            $table->string('periode', 20);
            $table->string('systeme', 8);
            $table->json('contenu');
            $table->char('empreinte', 64);
            $table->string('motif', 500);
            $table->timestamp('capturee_le');
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('reference_precedente_id')->nullable();
            $table->foreign('reference_precedente_id', 'esbtp_ref_acad_precedente_fk')
                ->references('id')->on('esbtp_academic_reference_versions')->restrictOnDelete();
            $table->string('justificatif_validation', 500)->nullable();
            $table->unique(['classe_id', 'annee_universitaire_id', 'periode', 'version'], 'esbtp_ref_acad_classe_annee_periode_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('esbtp_academic_reference_versions');
    }
};
