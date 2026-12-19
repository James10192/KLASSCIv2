<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'diplome_sessions' => 'reference',
        'diplome_dossiers' => 'cle_dossier',
        'diplome_evenements' => null,
        'diplome_demandes' => 'cle',
    ];

    public function up(): void
    {
        $instance = hash('sha256', config('app.tenant_code').'|'.DB::connection()->getDatabaseName());
        foreach (self::TABLES as $nom => $cle) {
            Schema::table($nom, function (Blueprint $table) {
                $table->char('instance', 64)->nullable();
            });
            DB::table($nom)->whereNull('instance')->update(['instance' => $instance]);
            Schema::table($nom, function (Blueprint $table) use ($cle) {
                $table->char('instance', 64)->nullable(false)->change();
                $table->index(['instance', 'id']);
                if ($cle) {
                    $table->dropUnique([$cle]);
                    $table->unique(['instance', $cle]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $nom => $cle) {
            Schema::table($nom, function (Blueprint $table) use ($cle) {
                if ($cle) {
                    $table->unique([$cle]);
                    $table->dropUnique(['instance', $cle]);
                }
                $table->dropIndex(['instance', 'id']);
                $table->dropColumn('instance');
            });
        }
    }
};
