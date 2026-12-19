<?php

namespace App\Domain\Diplomes;

use App\Domain\Reglages\ImageDeReglage;
use App\Helpers\SettingsHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ImagesModele
{
    public const CHAMPS = ['logo' => 'Logo', 'signature' => 'Signature principale', 'cachet' => 'Cachet'];

    /** Fige les pixels du réglage dans la version, sans faire référence à un fichier modifiable. */
    public function importerEcole(string $cle): ?string
    {
        $reglage = match ($cle) {
            'logo' => 'school_logo',
            'signature' => 'pdf_signature_director',
            default => null,
        };
        if (!$reglage || blank($valeur = SettingsHelper::get($reglage))) {
            return null;
        }

        $relatif = preg_replace('#^storage/#', '', ltrim(str_replace('\\', '/', (string) $valeur), '/'));
        if (str_contains($relatif, ':') || str_contains($relatif, "\0") || in_array('..', explode('/', $relatif), true)) {
            return null;
        }

        $disque = Storage::disk('public');
        $chemin = realpath($disque->path($relatif));
        if (!$chemin && $cle === 'logo') {
            $chemin = realpath(SettingsHelper::resolveLogoPath() ?? '');
        }
        if (!$chemin || !is_file($chemin) || !is_readable($chemin)) {
            return null;
        }
        $racines = [$disque->path('')];
        if ($cle === 'logo') {
            $racines[] = public_path();
        }
        foreach ($racines as $racine) {
            $base = realpath($racine);
            if ($base && str_starts_with($chemin, $base.DIRECTORY_SEPARATOR)) {
                $octets = file_get_contents($chemin, false, null, 0, ImageDeReglage::OCTETS_MAX + 1);
                $info = app(ImageDeReglage::class)->examinerOctets($octets ?: '');
                if ($info['refus'] || max($info['largeur'], $info['hauteur']) > 1800) {
                    throw ValidationException::withMessages([$cle => $info['refus'] ?? 'Dimensions maximales de 1 800 × 1 800 pixels.']);
                }

                return $this->conserver($octets);
            }
        }

        return null;
    }

    public function enregistrer(UploadedFile $fichier): string
    {
        return $this->conserver($fichier->get());
    }

    private function conserver(string $octets): string
    {
        $image = @imagecreatefromstring($octets);
        if (! $image) {
            throw ValidationException::withMessages(['image' => 'Image illisible. Utilisez un fichier PNG ou JPEG.']);
        }

        // Seuls les pixels sont réencodés, sans conserver les métadonnées du fichier reçu.
        imagesavealpha($image, true);
        ob_start();
        try {
            imagepng($image);
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $empreinte = hash('sha256', $png);
        if (! $png || ! Storage::disk('local')->put($this->chemin($empreinte), $png, 'private')) {
            throw ValidationException::withMessages(['image' => 'Impossible de conserver l’image dans le stockage privé.']);
        }

        return $empreinte;
    }

    public function embarquer(array $configuration): array
    {
        $images = [];
        foreach (self::CHAMPS as $cle => $nom) {
            if (! $empreinte = $configuration[$cle] ?? null) {
                continue;
            }
            $contenu = Storage::disk('local')->get($this->chemin($empreinte));
            if (! $contenu || ! hash_equals($empreinte, hash('sha256', $contenu))) {
                throw ValidationException::withMessages([$cle => $nom.' indisponible. Remplacez cette image dans une nouvelle version.']);
            }
            $images[$cle] = 'data:image/png;base64,'.base64_encode($contenu);
        }

        return $images;
    }

    private function chemin(string $empreinte): string
    {
        abort_unless(preg_match('/\A[a-f0-9]{64}\z/', $empreinte), 404);

        return 'private/diplomes/'.ModeleDiplome::instance().'/modeles/'.$empreinte.'.png';
    }
}
