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
        Schema::create('invitations_personnel', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('created_by');
            $table->string('fonction', 60);
            $table->char('empreinte', 64);
            $table->char('jeton_hash', 64)->nullable()->unique();
            $table->timestamp('expire_le')->nullable();
            $table->timestamp('envoyee_le')->nullable();
            $table->timestamp('activee_le')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'activee_le', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invitations_personnel');
    }
};
