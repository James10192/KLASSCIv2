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
        Schema::table('esbtp_lmd_bulletins', function (Blueprint $table) {
            $table->json('generation_proof')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('esbtp_lmd_bulletins', function (Blueprint $table) {
            $table->dropColumn('generation_proof');
        });
    }
};
