<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\ESBTPAbsenceService;
use App\Models\ESBTPAbsence;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPClasse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

class ESBTPAbsenceServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $anneeId;

    private ESBTPAbsenceService $absenceService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->anneeId = \App\Models\ESBTPAnneeUniversitaire::factory()->create()->id;
        $this->absenceService = new ESBTPAbsenceService();
    }

    public function test_enregistrer_absence()
    {
        // Création des données de test
        $etudiant = ESBTPEtudiant::factory()->create();
        $matiere = ESBTPMatiere::factory()->create();

        $data = [
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere->id,
            'date_absence' => '2024-03-15',
            'nombre_heures' => 4,
            'motif' => 'Maladie',
            'est_justifiee' => true,
            'justification' => 'Certificat médical',
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ];

        // Test de l'enregistrement
        $absence = $this->absenceService->enregistrerAbsence($data)->refresh();

        $this->assertInstanceOf(ESBTPAbsence::class, $absence);
        $this->assertEquals($etudiant->id, $absence->etudiant_id);
        $this->assertEquals($matiere->id, $absence->matiere_id);
        $this->assertEquals('2024-03-15', $absence->date->toDateString());
        $this->assertEquals(4, $absence->hours);
        $this->assertEquals('Maladie', $absence->motif);
        $this->assertTrue($absence->justified);
        $this->assertEquals('Certificat médical', $absence->justification_text);
        $this->assertEquals('semestre1', $absence->periode);
        $this->assertEquals($this->anneeId, $absence->annee_universitaire_id);
        $this->assertSame('2024-03-15', $absence->date_absence);
        $this->assertSame(4.0, $absence->nombre_heures);
        $this->assertTrue($absence->est_justifiee);
        $this->assertSame('Certificat médical', $absence->justification);
        $this->assertNotNull($absence->date_justification);
    }

    public function test_justifier_absence()
    {
        // Création des données de test
        $absence = ESBTPAbsence::factory()->create([
            'justified' => false,
            'justification_text' => null,
            'justification_date' => null
        ]);

        // Test de la justification
        $absenceJustifiee = $this->absenceService->justifierAbsence($absence, 'Certificat médical')->refresh();

        $this->assertTrue($absenceJustifiee->justified);
        $this->assertEquals('Certificat médical', $absenceJustifiee->justification_text);
        $this->assertNotNull($absenceJustifiee->justification_date);
    }

    public function test_annuler_justification()
    {
        // Création des données de test
        $absence = ESBTPAbsence::factory()->create([
            'justified' => true,
            'justification_text' => 'Certificat médical',
            'justification_date' => now()
        ]);

        // Test de l'annulation
        $absenceAnnulee = $this->absenceService->annulerJustification($absence)->refresh();

        $this->assertFalse($absenceAnnulee->justified);
        $this->assertNull($absenceAnnulee->justification_text);
        $this->assertNull($absenceAnnulee->justification_date);
        $this->assertFalse($absenceAnnulee->est_justifiee);
        $this->assertNull($absenceAnnulee->justification);
        $this->assertNull($absenceAnnulee->date_justification);
    }

    public function test_calculer_total_absences()
    {
        // Création des données de test
        $etudiant = ESBTPEtudiant::factory()->create();

        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'hours' => 4,
            'justified' => true,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ]);

        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'hours' => 2,
            'justified' => false,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ]);

        // Une ligne historique non rattachée ne doit pas modifier le semestre.
        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'hours' => 3,
            'periode' => null,
            'annee_universitaire_id' => null,
        ]);
        $vide = $this->absenceService->calculerTotalAbsences($etudiant, 'semestre2', $this->anneeId);
        $this->assertSame(['total' => 0.0, 'justifiees' => 0.0, 'non_justifiees' => 0.0], $vide);

        $totaux = $this->absenceService->calculerTotalAbsences($etudiant, 'semestre1', $this->anneeId);

        $this->assertEquals(6, $totaux['total']);
        $this->assertEquals(4, $totaux['justifiees']);
        $this->assertEquals(2, $totaux['non_justifiees']);
    }

    public function test_calculer_pourcentage_absences_par_matiere()
    {
        // Création des données de test
        $etudiant = ESBTPEtudiant::factory()->create();
        $matiere = ESBTPMatiere::factory()->create([
            'heures_cm' => 20,
            'heures_td' => 10,
            'heures_tp' => 10
        ]);

        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere->id,
            'hours' => 8,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ]);

        // Test du calcul
        $pourcentage = $this->absenceService->calculerPourcentageAbsencesParMatiere(
            $etudiant,
            $matiere,
            'semestre1',
            $this->anneeId
        );

        // 8 heures d'absence sur 40 heures total = 20%
        $this->assertEquals(20.00, $pourcentage);
    }

    public function test_generer_rapport_classe()
    {
        // Création des données de test
        $classe = ESBTPClasse::factory()->create();
        $matiere1 = ESBTPMatiere::factory()->create(['name' => 'Mathématiques']);
        $matiere2 = ESBTPMatiere::factory()->create(['name' => 'Physique']);
        $etudiant = ESBTPEtudiant::factory()->create(['classe_id' => $classe->id]);
        $classe->matieres()->attach([$matiere1->id, $matiere2->id]);
        \App\Models\ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $this->anneeId,
            'status' => 'active',
            'workflow_step' => 'etudiant_cree',
        ]);

        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere1->id,
            'hours' => 4,
            'justified' => true,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ]);

        ESBTPAbsence::factory()->create([
            'etudiant_id' => $etudiant->id,
            'matiere_id' => $matiere2->id,
            'hours' => 2,
            'justified' => false,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $this->anneeId
        ]);

        // Les deux matières doivent être traitées par une seule agrégation.
        $connexion = DB::connection();
        $journalActif = $connexion->logging();
        $debut = count($connexion->getQueryLog());
        $connexion->enableQueryLog();
        try {
            $rapport = $this->absenceService->genererRapportClasse($classe, 'semestre1', $this->anneeId);
            $requetes = array_slice($connexion->getQueryLog(), $debut);
        } finally {
            if (! $journalActif) {
                $connexion->disableQueryLog();
                $connexion->flushQueryLog();
            }
        }
        $this->assertCount(1, array_filter($requetes, fn ($r) => str_contains($r['query'], 'esbtp_absences')));

        $this->assertIsArray($rapport);
        $this->assertCount(1, $rapport);
        $this->assertEquals($etudiant->nom_complet, $rapport[0]['etudiant']);
        $this->assertEquals($etudiant->matricule, $rapport[0]['matricule']);
        $this->assertEquals(6, $rapport[0]['total_absences']);
        $this->assertEquals(4, $rapport[0]['absences_justifiees']);
        $this->assertEquals(2, $rapport[0]['absences_non_justifiees']);
        $this->assertArrayHasKey('Mathématiques', $rapport[0]['matieres']);
        $this->assertArrayHasKey('Physique', $rapport[0]['matieres']);
    }
}
