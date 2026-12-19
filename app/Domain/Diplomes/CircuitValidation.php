<?php

namespace App\Domain\Diplomes;

use App\Helpers\SettingsHelper;
use Illuminate\Validation\ValidationException;

final class CircuitValidation
{
    public const MODES = ['independante', 'manuelle', 'automatique'];

    public static function mode(): string
    {
        $mode = SettingsHelper::get('diplome_validation_mode', 'independante');

        return in_array($mode, self::MODES, true) ? $mode : 'independante';
    }

    public static function participant(DossierDiplome $ligne, int $acteur): bool
    {
        return in_array($acteur, [$ligne->created_by, $ligne->updated_by, $ligne->session?->depose_par])
            || $ligne->evenements()->where('acteur_id', $acteur)->whereIn('action', ['Dossier saisi', 'Dossier corrigé'])->exists();
    }

    public static function apresSaisie(DossierDiplome $dossier): DossierDiplome
    {
        if (self::mode() !== 'automatique' || ! auth()->user()?->can('diplomes.approve')) {
            return $dossier;
        }

        $dossier->refresh();
        try {
            app(ApprobationDiplome::class)->traiter($dossier, $dossier->revision, null, $dossier->empreinteControle(), true);
        } catch (ValidationException $exception) {
            // Une pièce manquante ou une décision en attente ne doit pas empêcher la saisie.
            EvenementRegistre::tracer($dossier, 'Validation automatique différée', ['champs' => array_keys($exception->errors())]);
        }

        return $dossier->refresh();
    }
}
