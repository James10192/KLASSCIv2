<?php

namespace App\Domain\Diplomes;

use Dompdf\Canvas;

final class CadreAttestation
{
    public static function dessiner(Canvas $page, array $config): void
    {
        if ($config['bordure'] === 'none') {
            return;
        }

        $page->set_opacity(1);
        $bord = ($config['retrait_cadre'] ?? 6) * 72 / 25.4;
        $largeur = $page->get_width() - 2 * $bord;
        $hauteur = $page->get_height() - 2 * $bord;
        $encre = self::rgb($config['couleur_cadre'] ?? $config['couleur']);
        $double = $config['bordure'] === 'double';
        $trait = $config['epaisseur_cadre'] ?? ($double ? 7 : 1);
        $page->rectangle($bord, $bord, $largeur, $hauteur, $encre, $trait);
        if (!$double) {
            return;
        }

        $ecart = $trait / 2 + 1.5;
        $page->rectangle($bord + $ecart, $bord + $ecart, $largeur - 2 * $ecart, $hauteur - 2 * $ecart, $encre, .8);
        if (($config['motif_cadre'] ?? 'vague') === 'uni') {
            return;
        }
        $or = self::rgb($config['accent_cadre'] ?? StylesAttestation::COULEURS['accent_cadre']);
        foreach ([0, $hauteur] as $y) {
            self::vague($page, $bord, $bord + $y, $largeur, false, $or, $trait / 7);
        }
        foreach ([0, $largeur] as $x) {
            self::vague($page, $bord + $x, $bord, $hauteur, true, $or, $trait / 7);
        }
    }

    private static function vague(Canvas $page, float $x, float $y, float $longueur, bool $vertical, array $or, float $echelle): void
    {
        $pas = (int) round($longueur / 19) * 12;
        $points = [];
        for ($i = 0; $i <= $pas; $i++) {
            $distance = $longueur * $i / $pas;
            $onde = 1.65 * $echelle * sin(M_PI * $i / 6);
            $points[] = $x + ($vertical ? $onde : $distance);
            $points[] = $y + ($vertical ? $distance : $onde);
        }
        for ($i = count($points) - 2; $i >= 0; $i -= 2) {
            $points[] = $points[$i] + ($vertical ? 1.3 * $echelle : 0);
            $points[] = $points[$i + 1] + ($vertical ? 0 : 1.3 * $echelle);
        }
        $page->polygon($points, $or, 0, [], true);
    }

    private static function rgb(string $hex): array
    {
        return array_map(fn ($v) => hexdec($v) / 255, str_split(substr($hex, 1), 2));
    }
}
