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
        Schema::create('diplome_compteurs', function (Blueprint $table) {
            $table->string('type', 24);
            $table->unsignedSmallInteger('annee');
            $table->unsignedBigInteger('dernier')->default(0);
            $table->primary(['type', 'annee']);
        });

        Schema::create('diplome_attestations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dossier_id')->constrained('diplome_dossiers')->restrictOnDelete();
            $table->foreignId('modele_id')->constrained('diplome_modeles')->restrictOnDelete();
            $table->foreignId('document_id')->unique()->constrained('esbtp_official_documents')->restrictOnDelete();
            $table->foreignId('remplace_id')->nullable()->unique()->constrained('diplome_attestations')->restrictOnDelete();
            $table->string('type', 24);
            $table->string('reference', 96)->unique();
            $table->string('statut', 16)->default('valide');
            $table->char('empreinte_qr', 64)->unique();
            $table->text('jeton_qr');
            $table->index(['dossier_id', 'type', 'statut'], 'diplome_attestation_active');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diplome_attestations');
        Schema::dropIfExists('diplome_compteurs');
    }
};
