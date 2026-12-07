<?php

namespace App\Services\Finances;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Validation centrale du catalogue, indépendante des formulaires et de la base. */
final class DonneesOrganismeFinanceur
{
    private const CHAMPS = [
        'nom', 'categorie', 'email', 'telephone', 'adresse', 'responsable', 'observations',
    ];

    public static function pourCreation(array $donnees): array
    {
        return self::valider($donnees, true);
    }

    public static function pourModification(array $donnees): array
    {
        return self::valider($donnees, false);
    }

    private static function valider(array $donnees, bool $creation): array
    {
        $autorises = $creation ? [...self::CHAMPS, 'code'] : self::CHAMPS;
        foreach (array_keys($donnees) as $champ) {
            if (! in_array($champ, $autorises, true)) {
                throw ValidationException::withMessages([
                    (string) $champ => 'Ce champ ne peut pas être modifié par cette opération.',
                ]);
            }
        }

        foreach ($donnees as $champ => $valeur) {
            if (is_string($valeur)) {
                $valeur = trim($valeur);
                $donnees[$champ] = $valeur === '' ? null : $valeur;
            }
        }

        $regles = [
            'nom' => [$creation ? 'required' : 'sometimes', 'required', 'string', 'max:180'],
            'categorie' => ['sometimes', 'nullable', 'string', 'max:120'],
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:255'],
            'telephone' => ['sometimes', 'nullable', 'string', 'max:255'],
            'adresse' => ['sometimes', 'nullable', 'string', 'max:255'],
            'responsable' => ['sometimes', 'nullable', 'string', 'max:255'],
            'observations' => ['sometimes', 'nullable', 'string', 'max:10000'],
        ];
        if ($creation) {
            $regles['code'] = ['required', 'string', 'max:80', 'regex:/\A[a-z0-9]+(?:[_-][a-z0-9]+)*\z/'];
        }

        return Validator::make($donnees, $regles)->validate();
    }
}
