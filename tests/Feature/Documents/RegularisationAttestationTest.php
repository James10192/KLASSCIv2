<?php

namespace Tests\Feature\Documents;

use App\Models\ESBTPInscription;
use App\Services\Documents\PreuveHistorique;
use Tests\TestCase;

final class RegularisationAttestationTest extends TestCase
{
    public function test_regularisation_exige_les_trois_permissions_cumulatives(): void
    {
        $route = app('router')->getRoutes()->getByName('esbtp.etudiants.attestation.regulariser');
        $this->assertNotNull($route);
        $this->assertSame(['POST'], $route->methods());
        foreach (['inscriptions.edit_completed', 'inscriptions.edit', 'documents.approve'] as $permission) {
            $this->assertContains('permission:'.$permission, $route->gatherMiddleware());
        }
    }

    public function test_la_preuve_ne_survit_pas_au_changement_de_statut(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRawAttributes(['id' => 1, 'status' => 'annulée'], true);
        $inscription->setRelation('regularisationDocumentaire', new \stdClass());
        PreuveHistorique::charger(collect([$inscription]));
        $this->assertFalse($inscription->relationLoaded('regularisationDocumentaire'));
    }
}
