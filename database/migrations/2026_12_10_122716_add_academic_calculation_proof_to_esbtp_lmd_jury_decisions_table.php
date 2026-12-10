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
        Schema::table('esbtp_lmd_jury_decisions', function (Blueprint $table) {
            // Null = décision historique sans preuve, jamais de backfill.
            $table->json('academic_calculation_proof')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esbtp_lmd_jury_decisions', function (Blueprint $table) {
            $table->dropColumn('academic_calculation_proof');
        });
    }
};
