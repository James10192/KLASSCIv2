<?php

namespace Tests\Unit;

use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\SessionJury;
use App\Models\ESBTPEtudiant;
use Tests\TestCase;

class DiplomeEtatCivilTest extends TestCase
{
    public function test_etat_civil_fige_et_comparaison_des_anciennes_validations(): void
    {
        $etudiant = (new ESBTPEtudiant)->forceFill([
            'sexe' => 'F', 'date_naissance' => '2000-02-29',
            'lieu_naissance' => 'Bouaké', 'nationalite' => 'ivoirienne',
        ]);
        $dossier = (new DossierDiplome)->forceFill(['statut' => 'valide', 'date_jury' => '2025-03-01'])
            ->setRelation('etudiant', $etudiant)
            ->setRelation('session', (new SessionJury)->forceFill(['type_jury' => 'Soutenance']));
        $controle = $dossier->empreinteControle();
        $donnees = $dossier->donnees();
        $dossier->donnees_approuvees = $donnees;
        self::assertFalse($dossier->identiteModifiee());
        self::assertSame('Madame', $donnees['civilite']);
        self::assertSame('29/02/2000', $donnees['date_naissance']);
        self::assertSame('Bouaké', $donnees['lieu_naissance']);
        self::assertSame('ivoirienne', $donnees['nationalite']);
        self::assertSame('Soutenance', $donnees['type_jury']);
        $etudiant->lieu_naissance = 'Korhogo';
        self::assertNotSame($controle, $dossier->empreinteControle());
        self::assertTrue($dossier->identiteModifiee());
        self::assertSame('Bouaké', $dossier->donnees_approuvees['lieu_naissance']);
        unset($donnees['lieu_naissance']);
        $dossier->donnees_approuvees = $donnees;
        self::assertFalse($dossier->identiteModifiee());
        $etudiant->sexe = null;
        self::assertSame('', $dossier->donnees()['civilite']);
    }
}
