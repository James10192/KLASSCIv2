<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Une seule ligne par base d'établissement, uniquement lors d'une nouvelle installation.
        Schema::create('school_onboarding', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('user_id');
            $table->string('step')->default('mode');
            $table->string('mode')->nullable();
            $table->unsignedBigInteger('classe_id')->nullable();
            $table->json('academic_draft')->nullable();
            $table->timestamp('enrolled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_onboarding');
    }
};
