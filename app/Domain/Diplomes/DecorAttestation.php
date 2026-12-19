<?php

namespace App\Domain\Diplomes;

final class DecorAttestation
{
    public const NOMBRES = [
        'retrait_cadre' => ['Retrait du cadre (mm)', 4, 7, 6],
        'epaisseur_cadre' => ['Épaisseur (pt)', 1, 9, 7],
        'taille_filigrane' => ['Corps du filigrane (pt)', 12, 60, 40],
        'opacite_filigrane' => ['Opacité (%)', 2, 30, 5],
        'angle_filigrane' => ['Rotation (°)', -90, 90, -30],
    ];

    public static function defauts(array $pdf): array
    {
        $config = [
            'filigrane' => $pdf['watermark'] ?? '',
            'couleur_filigrane' => '#334155',
            'opacite_filigrane' => (int) round(($pdf['watermark_opacity'] ?? .05) * 100),
            'angle_filigrane' => (int) ($pdf['watermark_rotation'] ?? -30),
            'motif_cadre' => 'vague',
        ];
        foreach (self::NOMBRES as $cle => [, $min, $max, $defaut]) {
            $config[$cle] = max($min, min($max, $config[$cle] ?? $defaut));
        }

        return $config;
    }

    public static function regles(): array
    {
        $regles = [
            'filigrane' => ['nullable', 'string', 'max:120', 'not_regex:/[<>]/u'],
            'couleur_filigrane' => ['sometimes', 'string', 'regex:/^#[a-fA-F0-9]{6}$/D'],
            'motif_cadre' => ['sometimes', 'in:vague,uni'],
        ];
        foreach (self::NOMBRES as $cle => [, $min, $max]) {
            $regles[$cle] = ['sometimes', 'integer', "between:$min,$max"];
        }

        return $regles;
    }
}
