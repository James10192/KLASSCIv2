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

        return $data === false ? null : 'data:image/'.pathinfo($path, PATHINFO_EXTENSION).';base64,'.base64_encode($data);
    }
}
