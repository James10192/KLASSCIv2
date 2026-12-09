<?php

namespace Tests\Feature\Bts;

use App\Domain\AcademicPilotage\Services\AcademicReferenceVersions;
use App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiereFilierNiveau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class AcademicReferenceVersionsTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    public function test_capture_explicite_immutable_et_lecture_sans_reconstruction(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
        ]);
        $service = app(AcademicReferenceVersions::class);
        $args = ['--classe' => (string) $this->classe->id, '--annee' => (string) $this->annee->id,
            '--periode' => 'S1', '--motif' => 'Validation du programme'];
        $this->artisan('academique:conserver-referentiel', $args)->assertExitCode(2);
        self::assertSame(0, DB::table('esbtp_academic_reference_versions')->count());
        $this->artisan('academique:conserver-referentiel', $args + ['--confirmer' => true])->assertSuccessful();

        $id = (int) DB::table('esbtp_academic_reference_versions')->value('id');
        $initiale = $service->pourCouverture($this->classe, $this->annee->id, 'semestre1');
        self::assertSame($id, $initiale['reference_id']);
        self::assertContains((int) $matiere->id, $initiale['subjects']->pluck('id')->all());
        $nom = $matiere->name;
        $coefficient = $initiale['subjects']->firstWhere('id', $matiere->id)->getAttribute('reference_bts');
        self::assertEquals(2, $coefficient['coefficient_classe']);
        self::assertEquals(2, $coefficient['coefficient_filiere']);
        self::assertSame('classe', $coefficient['origine']);
        self::assertNull($coefficient['coefficient_autre_semestre']);
        self::assertSame($id, $service->capturer($this->classe->id, $this->annee->id, '1', 'Relance identique'));
        $matiere->update(['name' => 'Nom modifié après capture']);
        \App\Models\ESBTPConfigMatiere::where('matiere_id', $matiere->id)->firstOrFail()
            ->update(['config' => ['type' => 'general', 'coefficient' => 4]]);
        $conservee = $service->pourCouverture($this->classe, $this->annee->id, 'S1');
        self::assertSame($nom, $conservee['subjects']->firstWhere('id', $matiere->id)->name);
        self::assertEquals(2, $conservee['subjects']->firstWhere('id', $matiere->id)->getAttribute('reference_bts')['coefficient_classe']);
        self::assertArrayNotHasKey('reference_id', $service->pourCouverture($this->classe, $this->annee->id, 'S2'));

        $this->app->forgetScopedInstances();
        try {
            app(AcademicReferenceVersions::class)->capturer($this->classe->id, $this->annee->id, 'S1', 'Autre programme');
            self::fail('La référence ne doit pas être écrasée.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('déjà conservée', $exception->getMessage());
        }
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());

        $etudiant = $this->etudiantInscrit();
        $inscription = ESBTPInscription::where('etudiant_id', $etudiant->id)->firstOrFail();
        $coverage = app(AcademicNoteCoverageService::class);
        $individuel = $coverage->summarize($this->annee->id, 'semestre1', null, $this->classe->id, null, $inscription);
        self::assertTrue($individuel['ok']);
        self::assertSame($id, $individuel['maquette']['reference_id']);
        self::assertSame($nom, collect($individuel['subjects'])->firstWhere('id', $matiere->id)['name']);

        $groupe = $coverage->summarize($this->annee->id, 'semestre1', null, $this->classe->id, null, collect([$inscription]));
        self::assertTrue($groupe['ok']);
        self::assertSame($id, $groupe['maquette']['reference_id']);

        $this->annee->update(['is_current' => false]);
        $this->artisan('academique:conserver-referentiel', array_replace($args, ['--periode' => 'S2', '--confirmer' => true]))->assertExitCode(1);
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());
    }

    public function test_revision_explicite_sans_ecrasement_et_refus_reference_obsolete(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
        ]);
        $service = app(AcademicReferenceVersions::class);
        $id = $service->capturer($this->classe->id, $this->annee->id, 'S1', 'Première capture');
        $avant = DB::table('esbtp_academic_reference_versions')->where('id', $id)->first();
        $nom = $matiere->name;
        $matiere->update(['name' => 'Matière révisée']);
        $this->app->forgetScopedInstances();

        $args = ['--classe' => (string) $this->classe->id, '--annee' => (string) $this->annee->id,
            '--periode' => 'S1', '--motif' => 'Correction de maquette', '--precedente' => (string) $id, '--confirmer' => true];
        $this->artisan('academique:conserver-referentiel', $args)->assertExitCode(1);
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());
        $this->artisan('academique:conserver-referentiel', $args + ['--validation' => 'PV scolarité 42'])->assertSuccessful();
        $service = app(AcademicReferenceVersions::class);
        $derniere = $service->pourCouverture($this->classe, $this->annee->id, 'S1');
        self::assertSame(2, $derniere['reference_version']);
        self::assertSame('Matière révisée', $derniere['subjects']->firstWhere('id', $matiere->id)->name);
        $this->assertDatabaseHas('esbtp_academic_reference_versions', [
            'id' => $derniere['reference_id'], 'version' => 2, 'reference_precedente_id' => $id,
            'justificatif_validation' => 'PV scolarité 42',
        ]);
        self::assertEquals($avant, DB::table('esbtp_academic_reference_versions')->where('id', $id)->first());
        self::assertSame($nom, $service->pourCouverture($this->classe, $this->annee->id, 'S1', $id)['subjects']->firstWhere('id', $matiere->id)->name);
        $this->artisan('academique:conserver-referentiel', $args + ['--validation' => 'PV scolarité 42'])->assertExitCode(1);
        self::assertSame(2, DB::table('esbtp_academic_reference_versions')->count());
        try {
            $service->pourCouverture($this->classe, $this->annee->id, 'S2', $id);
            self::fail('Référence hors périmètre acceptée.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('hors périmètre', $exception->getMessage());
        }
    }

}
