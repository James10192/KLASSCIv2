<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\SaisieDiplome;
use App\Domain\Diplomes\SimulationCev;
use App\Models\ESBTPEtudiant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class RecetteDiplomeController
{
    public function __invoke(string $type, SaisieDiplome $saisie)
    {
        abort_unless(SimulationCev::disponible(), 404);
        $matricule = SimulationCev::RECETTE[$type];
        $dossier = DossierDiplome::where('matricule', $matricule)->first();
        if ($dossier) {
            return to_route('esbtp.diplomes.show', $dossier);
        }

        $date = today()->subDay();
        $fichier = tmpfile();
        try {
            $image = imagecreatetruecolor(680, 260);
            imagefill($image, 0, 0, imagecolorallocate($image, 247, 249, 252));
            $encre = imagecolorallocate($image, 27, 50, 83);
            $alerte = imagecolorallocate($image, 150, 50, 15);
            imagestring($image, 5, 30, 24, 'TEST - SANS VALEUR OFFICIELLE', $alerte);
            foreach ([
                'Exercice LMD / '.$matricule,
                'Identite fictive : TEST EXEMPLE',
                'Decision simulee du '.$date->format('d/m/Y').' : admis',
                'Licence - Urbanisme - Mention Bien',
                'Piece de recette exclusivement. Aucun jury reel.',
            ] as $index => $texte) {
                imagestring($image, 5, 30, 68 + 32 * $index, $texte, $encre);
            }
            imagepng($image, $fichier);
            fflush($fichier);
            $piece = new UploadedFile(stream_get_meta_data($fichier)['uri'], 'recette.png', 'image/png', null, true);
            $dossier = DB::transaction(function () use ($saisie, $matricule, $date, $piece) {
                abort_if(ESBTPEtudiant::withTrashed()->where('matricule', $matricule)->exists(), 409);
                ESBTPEtudiant::create([
                    'matricule' => $matricule, 'nom' => 'TEST', 'prenoms' => 'EXEMPLE',
                    'sexe' => 'F', 'date_naissance' => '2000-01-01', 'lieu_naissance' => 'Ville fictive',
                    'nationalite' => 'Fictive', 'statut' => 'inactif',
                ]);

                return $saisie->enregistrer([
                    'matricule' => $matricule, 'date_jury' => $date->toDateString(),
                    'annee' => ($date->year - 1).'-'.$date->year, 'reference_pv' => $matricule,
                    'diplome' => 'Licence', 'specialite' => 'Urbanisme', 'mention' => 'Bien', 'decision' => 'admis',
                ], $piece);
            });
        } finally {
            fclose($fichier);
        }

        return to_route('esbtp.diplomes.show', $dossier);
    }
}
