<?php

namespace App\Domain\Diplomes;

use Illuminate\Support\Facades\URL;

final class SimulationCev
{
    public const RECETTE = ['authenticite' => 'TEST-LMD-A01', 'diplome' => 'TEST-LMD-D02'];

    public static function fictif(array $donnees): bool
    {
        return self::disponible() && in_array($donnees['matricule'] ?? null, self::RECETTE, true);
    }

    public static function disponible(): bool
    {
        return config('app.tenant_code') === 'presentation';
    }

    public static function dossier(string $type): ?DossierDiplome
    {
        if (!self::disponible() || !in_array($type, ['authenticite', 'diplome'], true)) {
            return null;
        }

        return DossierDiplome::where('matricule', config("simulation_cev.$type"))
            ->where('statut', 'a_verifier')->where('decision', 'en_attente')
            ->whereNull('etudiant_id')->whereNull('session_id')->whereNull('preuve')
            ->first();
    }

    public static function lien(ModeleDiplome $modele): string
    {
        $dossier = self::dossier($modele->type);
        abort_unless($dossier, 404);

        return URL::temporarySignedRoute('diplomes.simulation', now()->addMinutes(30), [
            'modele' => $modele->id, 'fiche' => $dossier->id,
        ]);
    }
}
