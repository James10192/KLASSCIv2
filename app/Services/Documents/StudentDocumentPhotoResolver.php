<?php

namespace App\Services\Documents;

use App\Services\Photos\StockagePhoto;
use Illuminate\Support\Facades\Storage;

final class StudentDocumentPhotoResolver
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_PIXELS = 16_000_000;
    private const MAX_EDGE = 600;

    public function __construct(private readonly StockagePhoto $stockage)
    {
    }

    public function photo(?string $valeur): ?string
    {
        $chemin = $this->stockage->chemin($valeur);
        if ($chemin === null) {
            return null;
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($chemin));

        if (! $root || ! $path || ! str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $this->fromPath($path);
    }

    public function avatar(): ?string
    {
        $path = public_path('images/placeholders/student-avatar-fallback.png');

        if (! is_file($path)) {
            return null;
        }

        $bytes = file_get_contents($path);

        return $bytes === false ? null : 'data:image/png;base64,'.base64_encode($bytes);
    }

    /** Aucun réseau ; n'embarque jamais un fichier non reconnu comme image. */
    public function fromPath(string $path): ?string
    {
        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $size = filesize($path);
        if ($size === false || $size > self::MAX_BYTES) {
            return null;
        }

        $info = @getimagesize($path);
        if (! $info || $info[0] <= 0 || $info[1] <= 0 || $info[0] * $info[1] > self::MAX_PIXELS
            || ! in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        $bytes = file_get_contents($path);
        if ($bytes === false) {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return in_array($info['mime'], ['image/jpeg', 'image/png'], true)
                ? 'data:'.$info['mime'].';base64,'.base64_encode($bytes)
                : null;
        }

        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }

        $ratio = min(1, self::MAX_EDGE / max($info[0], $info[1]));
        $width = max(1, (int) round($info[0] * $ratio));
        $height = max(1, (int) round($info[1] * $ratio));
        $dst = imagecreatetruecolor($width, $height);
        if (! $dst) {
            imagedestroy($src);

            return null;
        }

        try {
            imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
            ob_start();
            try {
                $ok = imagejpeg($dst, null, 85);
                $jpeg = ob_get_contents();
            } finally {
                ob_end_clean();
            }

            return $ok && $jpeg !== false ? 'data:image/jpeg;base64,'.base64_encode($jpeg) : null;
        } finally {
            imagedestroy($src);
            imagedestroy($dst);
        }
    }
}
