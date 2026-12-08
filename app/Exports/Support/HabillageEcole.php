<?php

namespace App\Exports\Support;

use App\Helpers\SettingsHelper;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Logo et couleur de l'école dans un classeur. */
final class HabillageEcole
{
    /** Couleur principale de l'école éclaircie : 0 la garde, 1 donne du blanc. */
    public static function fond(Worksheet $sheet, string $plage, float $clarte): void
    {
        // Lue une fois par requête : un classeur appelle cette méthode des centaines de fois.
        $requete = request()->attributes;
        if (! $requete->has('couleur_ecole')) {
            $requete->set('couleur_ecole', ltrim((string) (SettingsHelper::getPdfSettings()['primary_color'] ?? ''), '#'));
        }
        $hex = $requete->get('couleur_ecole');
        $hex = preg_match('/^[0-9a-f]{6}$/i', $hex) ? $hex : '0453cb';
        $teinte = implode('', array_map(
            fn ($c) => sprintf('%02X', (int) round(hexdec($c) + (255 - hexdec($c)) * $clarte)),
            str_split($hex, 2),
        ));
        $sheet->getStyle($plage)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($teinte);
    }

    /** Réduit une seule fois : un classeur peut compter une feuille par étudiant. */
    public static function imageDuLogo(int $hauteur): \GdImage|false
    {
        $logo = SettingsHelper::resolveLogoBase64();
        $image = $logo ? @imagecreatefromstring((string) base64_decode($logo['b64'], true)) : false;
        if ($image !== false && imagesy($image) > $hauteur * 2) {
            $image = imagescale($image, (int) round(imagesx($image) * $hauteur * 2 / imagesy($image)), $hauteur * 2) ?: $image;
        }
        if ($image !== false) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        }

        return $image;
    }

    public static function logo(Worksheet $sheet, string $cellule, int $hauteur, \GdImage|false|null $image = null): void
    {
        $image ??= self::imageDuLogo($hauteur);
        if ($image === false) {
            return;
        }
        $dessin = new MemoryDrawing;
        $dessin->setName('Logo')->setCoordinates($cellule)->setOffsetX(6)->setOffsetY(4);
        $dessin->setImageResource($image);
        $dessin->setRenderingFunction(MemoryDrawing::RENDERING_PNG);
        $dessin->setMimeType(MemoryDrawing::MIMETYPE_PNG);
        $dessin->setHeight($hauteur);
        $dessin->setWorksheet($sheet);
    }
}
