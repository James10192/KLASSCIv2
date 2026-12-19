<?php

namespace App\Domain\Diplomes;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class ImagesModele
{
    public const CHAMPS = ['logo' => 'Logo', 'signature' => 'Signature principale', 'cachet' => 'Cachet'];

    public function enregistrer(UploadedFile $fichier): string
    {
        $image = @imagecreatefromstring($fichier->get());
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
