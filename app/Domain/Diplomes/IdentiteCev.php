<?php

namespace App\Domain\Diplomes;

use App\Helpers\SettingsHelper;

final class IdentiteCev
{
    public static function parametres(): array
    {
        $school = SettingsHelper::getSchoolInfo();
        $palette = SettingsHelper::getPdfColors();
        $color = static fn (string $key, string $fallback) => preg_match('/^#[a-f0-9]{6}$/i', $palette[$key] ?? '') ? $palette[$key] : $fallback;

        return [
            'school' => $school['name'],
            'subtitle' => $school['subtitle'],
            'logo' => SettingsHelper::resolveLogoBase64()['data_uri'] ?? null,
            'primary' => $color('primary_color', '#0453cb'),
            'accent' => $color('accent_color', '#f59e0b'),
        ];
    }
}
