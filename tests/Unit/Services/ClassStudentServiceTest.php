<?php

namespace Tests\Unit\Services;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPInscriptionPhase;
use App\Models\ESBTPNiveauEtude;
use App\Services\ClassStudentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassStudentServiceTest extends TestCase
{
    use RefreshDatabase;

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_blocks_removing_a_student_with_an_active_specialisation(): void
    {
        [$inscription, $specialisationClasse] = $this->makeActiveSpecialisationFixture();

        $result = app(ClassStudentService::class)->removeStudents(
            $specialisationClasse,
            [$inscription->etudiant_id]
        );

        $this->assertSame(0, $result['removed']);
        $this->assertStringContainsString('workflow de correction de spécialisation', $result['errors'][0]);
        $this->assertSame($specialisationClasse->id, $inscription->fresh()->classe_id);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function it_restores_a_missing_primary_pointer_only_when_the_target_matches_the_active_specialisation(): void
    {
        [$inscription, $specialisationClasse] = $this->makeActiveSpecialisationFixture();
        $inscription->update(['classe_id' => null]);

        $result = app(ClassStudentService::class)->addStudents(
            $specialisationClasse,
            [$inscription->etudiant_id]
        );

        $updated = $inscription->fresh();

        $this->assertSame(1, $result['added']);
        $this->assertSame($specialisationClasse->id, $updated->classe_id);
        $this->assertSame($specialisationClasse->filiere_id, $updated->filiere_id);
    }

    public function test_transfer_and_return_by_addition_follow_the_destination_level(): void
    {
        [$inscription, $source] = $this->makeActiveSpecialisationFixture();
        ESBTPInscriptionPhase::where('inscription_id', $inscription->id)->update(['is_active' => false]);
        $destination = ESBTPClasse::factory()->create([
            'filiere_id' => $source->filiere_id,
            'niveau_etude_id' => ESBTPNiveauEtude::factory()->create(['year' => 2, 'type' => 'BTS'])->id,
            'annee_universitaire_id' => $source->annee_universitaire_id,
        ]);
        $service = app(ClassStudentService::class);
        $ids = [$inscription->etudiant_id];
        $service->removeStudents($source, $ids, $destination->id);
        $this->assertEquals($destination->id, $inscription->refresh()->classe_id);
        $this->assertEquals($destination->niveau_etude_id, $inscription->niveau_id);

        $service->addStudents($source, $ids);
        $this->assertEquals($source->id, $inscription->refresh()->classe_id);
        $this->assertEquals($source->niveau_etude_id, $inscription->niveau_id);
    }

    private function makeActiveSpecialisationFixture(): array
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $niveau = ESBTPNiveauEtude::factory()->create(['year' => 1, 'type' => 'BTS']);
        $tcFiliere = ESBTPFiliere::factory()->create(['is_tronc_commun' => true]);
        $specialisationFiliere = ESBTPFiliere::factory()->create([
            'parent_id' => $tcFiliere->id,
            'is_tronc_commun' => false,
        ]);
        $specialisationClasse = ESBTPClasse::factory()->create([
            'filiere_id' => $specialisationFiliere->id,
            'niveau_etude_id' => $niveau->id,
            'annee_universitaire_id' => $annee->id,
        ]);
        $etudiant = ESBTPEtudiant::factory()->create();
        $inscription = ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $specialisationFiliere->id,
            'niveau_id' => $niveau->id,
            'classe_id' => $specialisationClasse->id,
            'annee_universitaire_id' => $annee->id,
        ]);

        ESBTPInscriptionPhase::create([
            'inscription_id' => $inscription->id,
            'type_phase' => ESBTPInscriptionPhase::TYPE_SPECIALISATION,
            'classe_id' => $specialisationClasse->id,
            'filiere_id' => $specialisationFiliere->id,
            'semestre_debut' => 2,
            'is_active' => true,
            'date_activation' => now(),
        ]);

        return [$inscription, $specialisationClasse];
    }
}
