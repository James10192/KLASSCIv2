<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * « Mairie » et « Conseil régional » ne sont plus des modes proposés : toute
     * école doit donc les trouver au catalogue, y compris celle qui n'en avait
     * encore encaissé aucun. Un organisme déjà configuré n'est pas modifié.
     */
    public function up(): void
    {
        foreach (['mairie' => 'Mairie', 'conseil_regional' => 'Conseil régional'] as $code => $nom) {
            DB::table('esbtp_organismes_financeurs')->insertOrIgnore([
                'code' => $code, 'nom' => $nom, 'categorie' => 'Collectivité territoriale',
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Versements enregistrés sous ces modes depuis la première reprise :
        // elle est idempotente et ne touche que les lignes non rattachées.
        (require __DIR__.'/2026_12_07_103650_rattacher_organismes_financeurs_historiques.php')->up();
    }

    public function down(): void
    {
        // Reprise volontairement non destructive : des versements y sont rattachés.
    }
};
