<?php

namespace App\Domain\Diplomes;

use App\Domain\Reglages\ModificationDeReglages;
use App\Helpers\SettingsHelper;
use Illuminate\Validation\Rule;

final class IdentiteModele
{
    public const TAILLES = [
        'hauteur_logo' => ModificationDeReglages::BORNES['pdf_logo_size'],
        'hauteur_signature' => ModificationDeReglages::BORNES['pdf_signature_height'],
    ];

    public static function reglages(string $type, array $pdf): array
    {
        $ecole = SettingsHelper::getSchoolInfo();
        $identite = [
            'etablissement' => $ecole['name'],
            'entete' => filled($ecole['subtitle']) ? $ecole['subtitle'] : $pdf['header_text'],
            'signataire' => $ecole['director_name'],
            'fonction' => $ecole['director_title'],
            'couleur' => $pdf['primary_color'],
            'encre' => $pdf['text_color'],
            'position_logo' => in_array($pdf['logo_position'], ['left', 'center', 'right'], true) ? $pdf['logo_position'] : 'left',
            'hauteur_logo' => $pdf['logo_size'],
            'hauteur_signature' => $pdf['signature_height'],
        ];
        foreach (self::TAILLES as $cle => [$min, $max]) {
            $identite[$cle] = min($max, max($min, $identite[$cle]));
        }
        if ($type !== 'pv') {
            $identite += [
                'ville' => $ecole['city'],
                'sigle' => SettingsHelper::get('school_acronym', ''),
                'couleur_reference' => $pdf['secondary_color'],
                'couleur_cadre' => $pdf['primary_color'],
                'accent_cadre' => $pdf['accent_color'],
            ] + array_intersect_key(DecorAttestation::defauts($pdf), array_flip(['filigrane', 'angle_filigrane', 'opacite_filigrane']));
        }

        return $identite;
    }

    public static function regles(): array
    {
        $regles = [
            'position_logo' => ['sometimes', Rule::in(['left', 'center', 'right'])],
        ];
        foreach (self::TAILLES as $cle => [$min, $max]) {
            $regles[$cle] = ['sometimes', 'integer', "between:$min,$max"];
        }

        return $regles;
    }
}
