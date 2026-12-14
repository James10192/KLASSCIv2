<?php

namespace Tests\Feature\Documents;

use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPInscription as Inscription;
use App\Services\Documents\ContexteAttestation;
use App\Services\Documents\EligibiliteAttestation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ContexteAttestationTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_dernier_dossier_reste_visible_sans_certification_automatique(): void
    {
        $annee = fn ($offset) => Annee::factory()->create([
            'name' => 'Historique '.$offset, 'start_date' => today()->subYears($offset),
            'end_date' => today()->subYears($offset)->addMonths(9),
            'is_current' => false,
        ]);
        $recent = Inscription::factory()->create([
            'annee_universitaire_id' => $annee(1)->id, 'status' => 'terminée',
            'workflow_step' => 'documents_complets', 'date_validation' => null,
            'reinscription_validated_at' => null, 'is_sous_reserve' => false,
        ]);
        $id = $recent->etudiant_id;
        $ancien = Inscription::factory()->create([
            'etudiant_id' => $id, 'annee_universitaire_id' => $annee(2)->id,
            'status' => 'active', 'workflow_step' => 'etudiant_cree', 'is_sous_reserve' => false,
        ]);
        $service = app(ContexteAttestation::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $page = $service->resoudre(Request::create('/'), $id);
        $nombre = count(DB::getQueryLog());
        DB::disableQueryLog();
        fwrite(STDOUT, "Contexte attestation, deux inscriptions : $nombre requêtes\n");
        $this->assertLessThanOrEqual(7, $nombre);
        $this->assertSame($recent->id, $page['inscription']->id);
        $this->assertSame(EligibiliteAttestation::PREUVE_MANQUANTE, $page['motifs'][$recent->id]);
        $this->assertTrue($page['regularisable']);
        $certificat = app(\App\Services\Documents\ParcoursCertificat::class);
        $parcours = $certificat->preparer($page['inscriptions']);
        $this->assertSame([$ancien->id, $recent->id], $parcours['inscriptions']->pluck('id')->all());
        $this->assertArrayHasKey($recent->id, $parcours['alertesCertificat']);
        $page['inscription']->setRelation('regularisationDocumentaire', new \stdClass());
        $this->assertArrayHasKey($recent->id, $certificat->preparer($page['inscriptions'])['alertesCertificat']);
        $choix = fn ($i) => Request::create('/', 'GET', ['inscription_id' => $i->id]);
        $this->assertSame($ancien->id, $service->resoudre($choix($ancien), $id, true)['inscription']->id);
        try {
            $service->resoudre($choix($recent), $id, true);
            $this->fail('Document sans preuve');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $recent->update(['date_validation' => today(), 'validated_by' => \App\Models\User::factory()->create()->id]);
        $pdf = $service->resoudre($choix($recent), $id, true);
        $this->assertSame($recent->id, $pdf['inscription']->id);
        $this->assertSame([], $certificat->preparer($pdf['inscriptions'])['alertesCertificat']);
    }
}
