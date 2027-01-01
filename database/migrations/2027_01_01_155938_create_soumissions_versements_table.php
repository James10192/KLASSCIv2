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
        Schema::create('soumissions_versements', function (Blueprint $table) {
            $table->uuid('cle')->primary();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('inscription_id');
            $table->char('empreinte', 64);
            $table->unsignedBigInteger('paiement_id')->unique();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('soumissions_versements');
    }
};
