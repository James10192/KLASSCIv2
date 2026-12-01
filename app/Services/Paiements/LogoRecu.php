<?php

namespace App\Services\Paiements;

/**
 * Préparation locale au document, sans cache persistant.
 * Le logo réel sert aussi de filigrane ; le logo de secours ne sert jamais de filigrane.
 */
final class LogoRecu
{
    /** @return array{entete: ?string, filigrane: ?string} */
    public function preparer(?string $logoPath, bool $entete, bool $filigrane): array
    {
        $logo = null;
        if ($logoPath && ($entete || $filigrane)) {
            foreach ([storage_path('app/public/'.$logoPath), public_path($logoPath)] as $path) {
                $logo = $this->encoder($path);
                if ($logo !== null) {
                    break;
                }
            }
        }

        return [
            'entete' => $entete && $logoPath
                ? ($logo ?? $this->encoder(public_path('images/LOGO-KLASSCI-PNG.png')))
                : null,
            'filigrane' => $filigrane ? $logo : null,
        ];
    }

    private function encoder(string $path): ?string
    {
        if (! is_file($path)) {
            return null;
        }

        if (! is_readable($path)) {
            \Illuminate\Support\Facades\Log::warning('Reçu : fichier logo illisible.');
            return null;
        }
        $data = file_get_contents($path);
        if ($data === false) {
            \Illuminate\Support\Facades\Log::warning('Reçu : lecture du logo impossible.');
        }

        if ($data === false) {
            return null;
        }

        $mime = 'image/'.pathinfo($path, PATHINFO_EXTENSION);
        $optimise = $this->reduire($data);
        if ($optimise !== null) {
            [$data, $mime] = $optimise;
        }

        return 'data:'.$mime.';base64,'.base64_encode($data);
    }

    /**
     * Le filigrane est limité à 55 mm de haut et à 65 % de la largeur A4.
     * 1500 × 650 px couvrent ces dimensions à environ 300 ppp.
     * Ne modifie ni le fichier source ni les petites images.
     *
     * @return array{string, string}|null
     */
    private function reduire(string $data): ?array
    {
        if (strlen($data) < 256 * 1024 || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $info = @getimagesizefromstring($data);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return null;
        }

        [$largeur, $hauteur] = $info;
        $echelle = min(1500 / $largeur, 650 / $hauteur);
        // Limite le coût du décodage GD sur l'hébergement mutualisé.
        if ($echelle >= 1 || $largeur * $hauteur > 12000000) {
            return null;
        }

        $source = @imagecreatefromstring($data);
        if ($source === false) {
            return null;
        }

        $niveauTampon = ob_get_level();
        try {
            $l = max(1, (int) round($largeur * $echelle));
            $h = max(1, (int) round($hauteur * $echelle));
            $cible = imagecreatetruecolor($l, $h);
            if ($cible === false) {
                return null;
            }

            if ($info[2] === IMAGETYPE_PNG) {
                imagealphablending($cible, false);
                imagesavealpha($cible, true);
                imagefill($cible, 0, 0, imagecolorallocatealpha($cible, 0, 0, 0, 127));
            }

            if (! imagecopyresampled($cible, $source, 0, 0, 0, 0, $l, $h, $largeur, $hauteur)) {
                return null;
            }

            ob_start();
            $ok = $info[2] === IMAGETYPE_PNG ? imagepng($cible, null, 6) : imagejpeg($cible, null, 90);
            $sortie = ob_get_clean();

            return $ok && is_string($sortie) && $sortie !== '' && strlen($sortie) < strlen($data)
                ? [$sortie, $info['mime']]
                : null;
        } catch (\Throwable) {
            \Illuminate\Support\Facades\Log::warning('Reçu : réduction du logo impossible, original conservé.');

            return null;
        } finally {
            while (ob_get_level() > $niveauTampon) {
                ob_end_clean();
            }
            if (isset($cible) && $cible instanceof \GdImage) {
                imagedestroy($cible);
            }
            imagedestroy($source);
        }
    }
}
