<?php

namespace Tests\Unit\Services;

use App\Models\ESBTPBulletin;
use App\Models\ESBTPResultatMatiere;
use App\Services\AppreciationScaleService;
use App\Services\BulletinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class ESBTPBulletinServiceTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    private BulletinService $bulletinService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->monterLaClasse();
        // Ce scénario utilise le barème à seuils 10, 12, 14 et 16, configurable en BTS.
        $bareme = (new AppreciationScaleService())->defaultScale('lmd');
        $this->app->instance(AppreciationScaleService::class, new AppreciationScaleService(fn () => $bareme));
        $this->bulletinService = app(BulletinService::class);
    }

    public function test_calculer_moyenne_matiere()
    {
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $this->noter($etudiant, $this->evaluationDe($matiere), 15);
        $seconde = $this->evaluationDe($matiere);
        $seconde->update(['coefficient' => 2]);
        $this->noter($etudiant, $seconde, 12);

        ESBTPBulletin::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
            'moyenne_generale' => null,
            'absences_justifiees' => 0,
            'absences_non_justifiees' => 0,
        ]);
        $this->bulletinService->genererDonneesBulletin($etudiant->id, $this->classe->id, $this->annee->id);
        $this->assertEquals(13.00, ESBTPResultatMatiere::where('matiere_id', $matiere->id)->sole()->moyenne);
    }

    public function test_calculer_rang_matiere()
    {
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        $eleves = [];
        foreach ([15, 12, 18] as $note) {
            $eleve = $this->etudiantInscrit();
            $this->noter($eleve, $evaluation, $note);
            $eleves[] = $eleve;
        }

        foreach ([2, 3, 1] as $i => $rang) {
            $rangs = $this->bulletinService->calculerRangsParMatierePourEtudiant(
                [$matiere->id], $eleves[$i]->id, $this->classe->id, $this->annee->id, 'semestre1'
            );
            $this->assertEquals($rang, $rangs[$matiere->id]);
        }
    }

    public function test_calculer_moyenne_generale()
    {
        // Création des données de test
        $resultats = collect([
            new ESBTPResultatMatiere([
                'moyenne' => 15,
                'coefficient' => 2
            ]),
            new ESBTPResultatMatiere([
                'moyenne' => 12,
                'coefficient' => 1
            ]),
            new ESBTPResultatMatiere([
                'moyenne' => 18,
                'coefficient' => 3
            ])
        ]);

        // Test du calcul de la moyenne générale
        $moyenne = $this->bulletinService->calculerMoyennePonderee($resultats);

        // (15 * 2 + 12 * 1 + 18 * 3) / (2 + 1 + 3) = 16
        $this->assertEquals(16.00, $moyenne);
    }

    public function test_calculer_mention()
    {
        $this->assertEquals('Très Bien', $this->bulletinService->getAppreciation(16));
        $this->assertEquals('Bien', $this->bulletinService->getAppreciation(14));
        $this->assertEquals('Assez Bien', $this->bulletinService->getAppreciation(12));
        $this->assertEquals('Passable', $this->bulletinService->getAppreciation(10));
        $this->assertEquals('Insuffisant', $this->bulletinService->getAppreciation(8));
    }

    public function test_generer_bulletin()
    {
        $classe = $this->classe;
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $this->noter($etudiant, $this->evaluationDe($matiere), 15);
        DB::table('esbtp_attendance_manual_hours')->insert([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
            'heures_absence_justifiees' => 4,
        ]);

        ESBTPBulletin::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'semestre1',
            'moyenne_generale' => null,
            'absences_justifiees' => 0,
            'absences_non_justifiees' => 0,
        ]);
        $this->bulletinService->genererDonneesBulletin($etudiant->id, $classe->id, $this->annee->id);
        $bulletin = ESBTPBulletin::where('etudiant_id', $etudiant->id)->sole();
        $bulletin->calculerMention();

        $this->assertInstanceOf(ESBTPBulletin::class, $bulletin);
        $this->assertEquals($etudiant->id, $bulletin->etudiant_id);
        $this->assertEquals($classe->id, $bulletin->classe_id);
        $this->assertEquals('semestre1', $bulletin->periode);
        $this->assertEquals($this->annee->id, $bulletin->annee_universitaire_id);
        $this->assertEquals(15.00, $bulletin->moyenne_generale);
        $this->assertEquals('Bien', $bulletin->mention);
        $this->assertEquals(4, $bulletin->absences_justifiees);
        $this->assertEquals(0, $bulletin->absences_non_justifiees);
    }
}
