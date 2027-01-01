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
        Schema::create('reservations_versements', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('inscription_id');
            $table->uuid('cle')->unique();
            $table->timestamp('created_at');
            $table->primary(['user_id', 'inscription_id']);
        });

        // Retrouver aussi le dernier reçu émis avant le changement de version.
        Schema::table('soumissions_versements', function (Blueprint $table) {
            $table->index(['user_id', 'inscription_id', 'created_at', 'paiement_id'], 'soumissions_dernier_recu');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('soumissions_versements', function (Blueprint $table) {
            $table->dropIndex('soumissions_dernier_recu');
        });
        Schema::dropIfExists('reservations_versements');
    }
};
