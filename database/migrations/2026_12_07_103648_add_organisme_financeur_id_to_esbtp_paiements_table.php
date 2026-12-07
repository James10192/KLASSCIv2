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
            $table->foreignId('organisme_financeur_id')->nullable();
            $table->index('organisme_financeur_id', 'paiements_organisme_idx');
            $table->foreign('organisme_financeur_id', 'paiements_organisme_fk')
                ->references('id')->on('esbtp_organismes_financeurs')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('esbtp_paiements')->whereNotNull('organisme_financeur_id')->exists()
            || DB::table('esbtp_organismes_financeurs')->exists()) {
            throw new \RuntimeException('Rollback destructif interdit : des données de financeurs existent.');
        }
        Schema::table('esbtp_paiements', function (Blueprint $table) {
            $table->dropForeign('paiements_organisme_fk');
            $table->dropIndex('paiements_organisme_idx');
            $table->dropColumn('organisme_financeur_id');
        });
    }
};
