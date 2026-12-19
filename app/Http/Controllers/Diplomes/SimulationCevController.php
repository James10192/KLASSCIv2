<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\IdentiteCev;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\SimulationCev;

final class SimulationCevController
{
    public function __invoke(ModeleDiplome $modele, int $fiche)
    {
        $dossier = SimulationCev::dossier($modele->type);
        abort_unless($dossier && $dossier->id === $fiche, 404);

        return response()->view('diplomes.simulation', IdentiteCev::parametres() + [
            'reference' => $dossier->matricule,
            'type' => ModeleDiplome::TYPES[$modele->type],
            'version' => $modele->version,
        ])->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }
}
