<?php

namespace App\Domain\Diplomes;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class NumerotationAttestation
{
    /** Appelée sous transaction, après verrouillage du dossier. */
    public function reserver(ModeleDiplome $modele, string $type, int $annee): string
    {
        $cle = compact('type', 'annee');
        DB::table('diplome_compteurs')->upsert(
            [$cle + ['dernier' => 1]], ['type', 'annee'], ['dernier' => DB::raw('dernier + 1')]
        );
        $numero = (int) DB::table('diplome_compteurs')->where($cle)->lockForUpdate()->value('dernier');
        $reference = $modele->reference($numero, $annee);
        if (blank($reference) || mb_strlen($reference) > 96) {
            throw ValidationException::withMessages(['modele' => 'Corrigez la numérotation du modèle publié (96 caractères maximum).']);
        }
        return $reference;
    }
}
