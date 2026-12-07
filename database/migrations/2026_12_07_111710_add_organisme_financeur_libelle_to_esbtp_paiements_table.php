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
        Schema::table('esbtp_paiements', function (Blueprint $table) {
            $table->string('organisme_financeur_libelle', 180)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('esbtp_paiements')->whereNotNull('organisme_financeur_libelle')->exists()) {
            throw new \RuntimeException('Rollback destructif interdit : des libellés historiques de reçus existent.');
        }
        Schema::table('esbtp_paiements', function (Blueprint $table) {
            $table->dropColumn('organisme_financeur_libelle');
        });
    }
};
