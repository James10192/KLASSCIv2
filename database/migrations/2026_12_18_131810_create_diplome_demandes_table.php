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
        Schema::create('diplome_demandes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('etudiant_id')->constrained('esbtp_etudiants');
            $table->foreignId('dossier_id')->nullable()->constrained('diplome_dossiers');
            $table->string('type', 20);
            $table->string('objet');
            $table->char('cle', 64)->unique();
            $table->foreignId('traite_par')->nullable()->constrained('users');
            $table->text('reponse')->nullable();
            $table->timestamps();
            $table->index(['etudiant_id', 'id']);
            $table->index(['dossier_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('diplome_demandes');
    }
};
