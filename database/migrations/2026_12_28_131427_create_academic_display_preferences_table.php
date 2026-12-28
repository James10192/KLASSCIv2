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
        Schema::create('academic_display_preferences', function (Blueprint $table) {
            $table->id();
            // Une ligne par base d'établissement, seulement après un choix explicite.
            $table->string('mode', 12);
            $table->string('previous_mode', 12)->nullable();
            $table->unsignedBigInteger('revision')->default(0);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('academic_display_preferences');
    }
};
