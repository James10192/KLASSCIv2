<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('esbtp_organismes_financeurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 180);
            $table->string('code', 80)->unique();
            $table->string('categorie', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('telephone')->nullable();
            $table->string('adresse')->nullable();
            $table->string('responsable')->nullable();
            $table->text('observations')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'nom', 'id'], 'organismes_actif_nom_id_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('esbtp_organismes_financeurs')->exists()) {
            throw new \RuntimeException('Rollback destructif interdit : le catalogue contient des organismes.');
        }
        Schema::dropIfExists('esbtp_organismes_financeurs');
    }
};
