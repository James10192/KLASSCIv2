<?php

namespace Tests\Unit\Services;

use App\Services\Finances\DonneesOrganismeFinanceur;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DonneesOrganismeFinanceurTest extends TestCase
{
    public function test_creation_normalise_les_champs_sans_inventer_le_code(): void
    {
        $this->assertSame([
            'nom' => 'ONG Éducation',
            'categorie' => null,
            'code' => 'ong_education',
        ], DonneesOrganismeFinanceur::pourCreation([
            'code' => 'ong_education', 'nom' => ' ONG Éducation ', 'categorie' => '  ',
        ]));
    }

    public function test_modification_partielle_ne_reinitialise_pas_les_autres_champs(): void
    {
        $this->assertSame(['email' => null], DonneesOrganismeFinanceur::pourModification(['email' => '']));
        $this->assertSame(['nom' => 'Nouveau nom'], DonneesOrganismeFinanceur::pourModification(['nom' => 'Nouveau nom']));
    }

    public function test_rejette_code_et_statut_dans_la_modification_ordinaire(): void
    {
        foreach (['code' => 'autre', 'is_active' => false, 'id' => 1] as $champ => $valeur) {
            try {
                DonneesOrganismeFinanceur::pourModification([$champ => $valeur]);
                $this->fail('Le champ '.$champ.' aurait dû être refusé.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($champ, $e->errors());
            }
        }
    }

    public function test_rejette_creation_invalide_et_nom_vide(): void
    {
        foreach ([
            ['nom' => 'ONG', 'code' => 'ONG / 12'],
            ['nom' => '', 'code' => 'ong'],
            ['nom' => 'ONG', 'code' => 'ong', 'email' => 'invalide'],
            ['nom' => 'ONG', 'code' => 'ong', 'is_active' => false],
        ] as $donnees) {
            try {
                DonneesOrganismeFinanceur::pourCreation($donnees);
                $this->fail('Création invalide acceptée.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }
}
