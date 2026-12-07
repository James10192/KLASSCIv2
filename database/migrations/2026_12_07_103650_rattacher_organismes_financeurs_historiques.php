<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Reprise par lots, sans modèles applicatifs, sans modifier les écritures historiques.
        $alias = [
            'mairie' => ['mairie', 'prise_en_charge_mairie', 'prise en charge mairie', 'prise en charge – mairie', 'prise en charge - mairie'],
            'conseil_regional' => ['conseil_regional', 'conseil regional', 'prise_en_charge_conseil_regional', 'prise en charge conseil regional', 'prise en charge – conseil regional', 'prise en charge - conseil regional'],
        ];
        $noms = ['mairie' => 'Mairie', 'conseil_regional' => 'Conseil régional'];

        DB::table('esbtp_paiements')
            ->whereNull('organisme_financeur_id')
            ->where(fn ($q) => $q->whereNull('nature')->orWhere('nature', 'encaissement'))
            ->select('id', 'mode_paiement')
            ->chunkById(500, function ($paiements) use ($alias, $noms) {
                $groupes = [];
                foreach ($paiements as $paiement) {
                    $mode = str_replace(['é', 'è', 'ê'], 'e', mb_strtolower(trim((string) $paiement->mode_paiement), 'UTF-8'));
                    foreach ($alias as $code => $valeurs) {
                        if (in_array($mode, $valeurs, true)) {
                            $groupes[$code][] = $paiement->id;
                            break;
                        }
                    }
                }

                if ($groupes === []) {
                    return;
                }

                DB::transaction(function () use ($groupes, $noms) {
                    foreach ($groupes as $code => $ids) {
                        $date = now();
                        // Le code unique garantit la reprise sans écraser le catalogue existant.
                        DB::table('esbtp_organismes_financeurs')->upsert([[
                            'code' => $code, 'nom' => $noms[$code],
                            'categorie' => 'Collectivité territoriale', 'is_active' => true,
                            'created_at' => $date, 'updated_at' => $date,
                        ]], ['code'], ['code']);
                        $id = DB::table('esbtp_organismes_financeurs')->where('code', $code)->value('id');

                        DB::table('esbtp_paiements')->whereIn('id', $ids)
                            ->whereNull('organisme_financeur_id')->where(fn ($q) => $q->whereNull('nature')->orWhere('nature', 'encaissement'))
                            ->update(['organisme_financeur_id' => $id]);
                    }
                });
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Reprise volontairement non destructive. Le schéma refuse un rollback si des données existent.
    }
};
