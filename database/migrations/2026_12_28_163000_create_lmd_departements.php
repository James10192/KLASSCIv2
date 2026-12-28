<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lmd_departement_annees', function (Blueprint $t) {
            $t->unsignedBigInteger('annee')->primary();
            $t->boolean('actif')->default(false);
            $t->unsignedInteger('version')->default(0);
        });
        Schema::create('lmd_departements', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('annee')->index();
            $t->string('nom', 150);
            $t->string('code', 40);
            $t->string('origine', 80)->nullable();
            $t->boolean('archive');
            $t->json('regles');
        });
        Schema::create('lmd_departement_responsables', function (Blueprint $t) {
            $t->unsignedBigInteger('departement_id');
            $t->unsignedBigInteger('user_id')->index();
            $t->json('usages');
            $t->primary(['departement_id', 'user_id']);
        });
        Schema::create('lmd_departement_jurys', function (Blueprint $t) {
            $t->unsignedBigInteger('jury_id')->primary();
            $t->unsignedBigInteger('departement_id')->nullable()->index();
            $t->string('nom', 150);
            $t->timestamp('created_at');
        });
        Schema::create('lmd_departement_journal', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('annee');
            $t->unsignedInteger('version');
            $t->unsignedBigInteger('acteur');
            $t->json('configuration');
            $t->timestamp('created_at');
            $t->unique(['annee', 'version']);
        });
    }

    public function down(): void
    {
        foreach (['lmd_departement_journal', 'lmd_departement_jurys', 'lmd_departement_responsables', 'lmd_departements', 'lmd_departement_annees'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
