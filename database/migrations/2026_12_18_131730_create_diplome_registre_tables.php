<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diplome_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 100)->unique();
            $table->date('date_jury');
            $table->string('promotion');
            $table->string('type_jury', 100);
            $table->foreignId('classe_id')->nullable()->constrained('esbtp_classes');
            $table->foreignId('annee_universitaire_id')->constrained('esbtp_annee_universitaires');
            $table->string('diplome');
            $table->string('specialite')->nullable();
            $table->string('preuve')->nullable();
            $table->char('empreinte', 64)->nullable();
            $table->foreignId('depose_par')->nullable()->constrained('users');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('diplome_dossiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->nullable()->constrained('diplome_sessions');
            $table->foreignId('etudiant_id')->nullable()->constrained('esbtp_etudiants');
            $table->string('matricule', 100)->index();
            $table->string('diplome');
            $table->string('specialite')->nullable();
            $table->string('mention')->nullable();
            $table->string('decision', 24);
            $table->string('annee', 40);
            $table->date('date_jury');
            $table->string('reference_pv', 100)->nullable();
            $table->unsignedInteger('page_pv')->nullable();
            $table->string('preuve')->nullable();
            $table->char('empreinte', 64)->nullable();
            $table->char('cle_dossier', 64)->unique();
            $table->string('statut', 20)->default('a_verifier');
            $table->text('motif_retour')->nullable();
            $table->json('donnees_approuvees')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->constrained('users');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->index(['statut', 'decision', 'id']);
            $table->index(['session_id', 'id']);
            $table->unique(['session_id', 'matricule']);
            $table->index(['etudiant_id', 'statut']);
        });

        Schema::create('diplome_evenements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_id')->nullable()->constrained('diplome_sessions');
            $table->foreignId('dossier_id')->nullable()->constrained('diplome_dossiers');
            $table->foreignId('acteur_id')->constrained('users');
            $table->string('action', 60);
            $table->json('details');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['dossier_id', 'id']);
            $table->index(['session_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diplome_evenements');
        Schema::dropIfExists('diplome_dossiers');
        Schema::dropIfExists('diplome_sessions');
    }
};
