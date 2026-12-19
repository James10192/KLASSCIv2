<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\SimulationCev;
use App\Helpers\SettingsHelper;

final class SimulationCevController
{
    public function __invoke(ModeleDiplome $modele, int $fiche)
    {
        $dossier = SimulationCev::dossier($modele->type);
        abort_unless($dossier && $dossier->id === $fiche, 404);

        $school = SettingsHelper::getSchoolInfo();
        $palette = SettingsHelper::getPdfColors();
        $color = static fn (string $key, string $fallback) => preg_match('/^#[a-f0-9]{6}$/i', $palette[$key] ?? '') ? $palette[$key] : $fallback;

        return response()->view('diplomes.simulation', [
            'school' => $school['name'],
            'subtitle' => $school['subtitle'],
            'logo' => SettingsHelper::resolveLogoBase64()['data_uri'] ?? null,
            'primary' => $color('primary_color', '#0453cb'),
            'accent' => $color('accent_color', '#f59e0b'),
            'reference' => $dossier->matricule,
            'type' => ModeleDiplome::TYPES[$modele->type],
            'version' => $modele->version,
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
