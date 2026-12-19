<?php

namespace App\Domain\Diplomes;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class PreuveDiplome
{
    public const REGLES = ['file', 'mimes:pdf,jpg,jpeg,png', 'max:12288'];

    private static function repertoire(): string
    {
        return 'private/diplomes/'.ModeleDiplome::instance().'/preuves/';
    }

    /** Le fichier n'est accessible que par le contrôleur authentifié. */
    public static function enregistrer(UploadedFile $fichier): array
    {
        $empreinte = hash_file('sha256', $fichier->getRealPath());
        $chemin = $fichier->store(rtrim(self::repertoire(), '/'), ['disk' => 'local', 'visibility' => 'private']);
        if (! $chemin || ! self::conforme($chemin, $empreinte)) {
            if ($chemin) {
                Storage::disk('local')->delete($chemin);
            }
            throw ValidationException::withMessages(['preuve' => 'Le stockage du justificatif a échoué. Réessayez.']);
        }

        return ['preuve' => $chemin, 'empreinte' => $empreinte];
    }

    public static function conforme(?string $chemin, ?string $empreinte): bool
    {
        if (! $chemin || ! $empreinte || ! str_starts_with($chemin, self::repertoire())
            || basename($chemin) !== substr($chemin, strlen(self::repertoire()))) {
            return false;
        }

        $path = Storage::disk('local')->path($chemin);

        return is_file($path) && is_readable($path) && hash_equals($empreinte, (string) hash_file('sha256', $path));
    }

    public static function consulter(SessionJury|DossierDiplome $source)
    {
        abort_unless(self::conforme($source->preuve, $source->empreinte), 404);
        EvenementRegistre::tracer($source, 'Pièce consultée', ['empreinte' => $source->empreinte]);

        return Storage::disk('local')->response($source->preuve, 'justificatif.'.pathinfo($source->preuve, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ]);
    }

    /** Supprime uniquement un fichier neuf en cas de transaction refusée. */
    public static function avecDepot(?UploadedFile $fichier, callable $operation): mixed
    {
        $piece = $fichier ? self::enregistrer($fichier) : [];
        try {
            return $operation($piece);
        } catch (\Throwable $e) {
            if ($piece) {
                Storage::disk('local')->delete($piece['preuve']);
            }
            throw $e;
        }
    }
}
