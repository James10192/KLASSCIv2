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
        Schema::create('diplome_modeles', function (Blueprint $table) {
            $table->id();
            $table->char('instance', 64);
            $table->string('type', 24);
            $table->unsignedInteger('version');
            $table->json('configuration');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('apercu_le')->nullable();
            $table->timestamp('publie_le')->nullable();
            $table->unsignedBigInteger('publie_par')->nullable();
            // NULL pour les brouillons et les anciennes versions, 1 pour la seule publication active.
            $table->boolean('actif')->nullable();
            $table->timestamps();
            $table->unique(['instance', 'type', 'version'], 'diplome_modele_version');
            $table->unique(['instance', 'type', 'actif'], 'diplome_modele_actif');
            $table->index(['instance', 'type', 'id'], 'diplome_modele_historique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diplome_modeles');
    }
};
