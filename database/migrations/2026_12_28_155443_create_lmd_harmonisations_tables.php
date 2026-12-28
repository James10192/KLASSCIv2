<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lmd_harmonisation_seances', function (Blueprint $t) {
            $t->unsignedBigInteger('jury_id')->primary();
            $t->unsignedInteger('version')->default(0);
            $t->json('regles')->nullable();
            $t->string('reference')->nullable();
            $t->string('piece')->nullable();
            $t->unsignedBigInteger('pilote')->nullable();
            $t->longText('projection')->nullable();
        });
        Schema::create('lmd_harmonisations', function (Blueprint $t) {
            $t->id();
            foreach (['jury_id', 'etudiant_id', 'matiere_id', 'annee_universitaire_id', 'classe_id', 'auteur_id'] as $key) {
                $t->unsignedBigInteger($key);
            }
            $t->unsignedBigInteger('evaluation_id')->nullable();
            $t->unsignedBigInteger('validateur_id')->nullable();
            $t->unsignedSmallInteger('semestre');
            $t->string('composante', 20);
            $t->decimal('points', 6, 2);
            $t->string('statut', 16);
            foreach (['ligne', 'resultat', 'regles'] as $key) {
                $t->json($key);
            }
            $t->timestamps();
            $t->index(['jury_id', 'statut']);
            $t->index(['annee_universitaire_id', 'classe_id', 'etudiant_id', 'statut'], 'harmo_annee');
        });
        Schema::create('lmd_harmonisation_journal', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('jury_id')->index();
            $t->unsignedBigInteger('acteur');
            $t->string('action');
            $t->json('detail');
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        foreach (['lmd_harmonisation_journal', 'lmd_harmonisations', 'lmd_harmonisation_seances'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
