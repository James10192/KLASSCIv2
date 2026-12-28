<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lmd_harmonisation_affectations', function (Blueprint $t) {
            $t->unsignedBigInteger('jury_id');
            $t->unsignedBigInteger('user_id');
            $t->primary(['jury_id', 'user_id']);
            $t->index('user_id');
        });
        Schema::table('esbtp_lmd_bulletins', function (Blueprint $t) {
            $t->timestamp('rectification_jury_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('esbtp_lmd_bulletins', function (Blueprint $t) {
            $t->dropColumn('rectification_jury_at');
        });
        Schema::dropIfExists('lmd_harmonisation_affectations');
    }
};
