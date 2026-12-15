<?php

namespace Tests\Unit\Academique;

use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription as Inscription;
use App\Support\Etudiants\LigneEtudiantMobile;
use Tests\TestCase;

class ParcoursMobileTest extends TestCase
{
    public function test_sans_courante_le_dernier_dossier_connu_prime_sur_la_date_import(): void
    {
        $etudiant = (new ESBTPEtudiant)->forceFill(['id' => 1, 'nom' => 'Test']);
        $ligne = function ($age) {
            $annee = (new Annee)->forceFill(['id' => $age, 'name' => 'Année '.$age,
                'start_date' => today()->subYears($age), 'end_date' => today()->subYears($age)->addMonths(10)]);
            return (new Inscription)->forceFill(['id' => $age, 'annee_universitaire_id' => $age,
                'status' => $age === 1 ? 'terminée' : 'active', 'created_at' => now()->subDays(3 - $age)])
                ->setRelation('anneeUniversitaire', $annee)
                ->setRelation('classe', (new ESBTPClasse)->forceFill(['name' => 'Classe '.$age]));
        };
        $etudiant->setRelation('inscriptions', collect([$ligne(2), $ligne(1)]));
        $data = LigneEtudiantMobile::depuis($etudiant, null);
        $this->assertSame('Année 1', $data['annee']);
        $this->assertSame('Classe 1', $data['classe']);
        $this->assertSame('aucune', $data['etat']);
        $etudiant->inscriptions->push($ligne(2));
        $data = LigneEtudiantMobile::depuis($etudiant, 2);
        $this->assertSame('conflit', $data['etat']);
        $this->assertNull($data['a_valider_url']);
    }
}
