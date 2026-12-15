<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('esbtp_inscriptions', function (Blueprint $table) {
            $table->char('creation_request_key', 64)->nullable();
            $table->unique('creation_request_key', 'esbtp_inscriptions_creation_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('esbtp_inscriptions', function (Blueprint $table) {
            $table->dropUnique('esbtp_inscriptions_creation_request_unique');
            $table->dropColumn('creation_request_key');
        });
    }
};
