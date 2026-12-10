<?php

namespace Tests\Feature\API\CLI;

use App\Http\Controllers\API\CLI\CLIBtsTroncCommunController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPClasseOrientationTarget;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPInscriptionPhase;
use App\Models\ESBTPNiveauEtude;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BtsTroncCommunCliTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function cli_endpoints_return_phase_based_diagnostics(): void
    {
        [$user, $inscription, $etudiant, $sourceClasse] = $this->makeFixture();
        $controller = app(CLIBtsTroncCommunController::class);
        $request = Request::create('/', 'GET');
        $request->setUserResolver(fn () => new class($user) {
            public function __construct(private User $user) {}
            public function tokenCan(string $ability): bool { return $ability === 'cli:read'; }
        });

        $diagnose = $controller->diagnoseInscription($request, $inscription->id);

        $journeyRequest = Request::create('/?annee_universitaire_id=' . $inscription->annee_universitaire_id, 'GET');
        $journeyRequest->setUserResolver($request->getUserResolver());
        $journey = $controller->studentJourney($journeyRequest, $etudiant->id);

        $checkRequest = Request::create('/', 'GET');
        $checkRequest->setUserResolver($request->getUserResolver());
        $check = $controller->classOrientationCheck($checkRequest, $sourceClasse->id);

        $this->assertSame(200, $diagnose->getStatusCode());
        $this->assertSame('phase_based', $diagnose->getData(true)['data']['source_model']);
        $this->assertSame('specialisation', $diagnose->getData(true)['data']['current_phase']['type_phase']);
        $this->assertCount(2, $journey->getData(true)['data']['timeline']);
        $this->assertSame('ok', $check->getData(true)['data']['status']);
    }

    /** @test */
    public function cli_write_operations_can_prepare_a_real_bts_tc_flow(): void
    {
        [$user, $inscription] = $this->makeWritableFixture();
        $controller = app(CLIBtsTroncCommunController::class);
        $resolver = fn () => new class($user) {
            public function __construct(private User $user) {}
            public function tokenCan(string $ability): bool { return in_array($ability, ['cli:read', 'cli:admin'], true); }
            public function __get(string $name) { return $this->user->{$name}; }
        };

        $markRequest = Request::create('/', 'POST', ['is_tronc_commun' => true, 'semestres_tronc_commun' => 1]);
        $markRequest->setUserResolver($resolver);
        $mark = $controller->markFiliereTroncCommun($markRequest, $inscription->inscriptionOrigine?->filiere_id ?? $inscription->filiere_id);

        $sourceClasseId = $inscription->inscriptionOrigine?->classe_id ?? $inscription->classe_id;
        // La sortie va vers la classe de spécialité, pas vers la classe TC
        // elle-même : la CLI l'acceptait, l'écran l'a toujours refusé, et les
        // deux passent désormais par ConfigurationTroncCommun.
        $specialite = ESBTPClasse::whereHas('filiere', fn ($q) => $q->where('parent_id', $inscription->filiere_id))->firstOrFail();
        $targetRequest = Request::create('/', 'POST', ['target_classe_id' => $specialite->id, 'semestre_activation' => 2]);
        $targetRequest->setUserResolver($resolver);
        $target = $controller->addOrientationTarget($targetRequest, $sourceClasseId);

        $orientRequest = Request::create('/', 'POST', ['target_classe_id' => $specialite->id]);
        $orientRequest->setUserResolver($resolver);
        $orient = $controller->orientInscription($orientRequest, $inscription->inscriptionOrigine?->id ?? $inscription->id);

        $this->assertSame(200, $mark->getStatusCode());
        $this->assertSame(200, $target->getStatusCode());
        $this->assertSame(200, $orient->getStatusCode());
        $this->assertSame('specialisation', $orient->getData(true)['data']['current_phase']['type_phase']);
    }

    /** @test */
    public function cli_can_seed_academic_sample_for_bts_tc_flow(): void
    {
        [$user, $inscription] = $this->makeWritableFixture();
        $controller = app(CLIBtsTroncCommunController::class);
        $resolver = fn () => new class($user) {
            public function __construct(private User $user) {}
            public function tokenCan(string $ability): bool { return in_array($ability, ['cli:read', 'cli:admin'], true); }
            public function __get(string $name) { return $this->user->{$name}; }
        };

        $markRequest = Request::create('/', 'POST', ['is_tronc_commun' => true, 'semestres_tronc_commun' => 1]);
        $markRequest->setUserResolver($resolver);
        $controller->markFiliereTroncCommun($markRequest, $inscription->filiere_id);

        $targetClasse = ESBTPClasse::factory()->create([
            'filiere_id' => ESBTPFiliere::factory()->create(['parent_id' => $inscription->filiere_id])->id,
            'niveau_etude_id' => $inscription->niveau_id,
            'annee_universitaire_id' => $inscription->annee_universitaire_id,
        ]);

        $targetRequest = Request::create('/', 'POST', ['target_classe_id' => $targetClasse->id, 'semestre_activation' => 2]);
        $targetRequest->setUserResolver($resolver);
        $controller->addOrientationTarget($targetRequest, $inscription->classe_id);

        $orientRequest = Request::create('/', 'POST', ['target_classe_id' => $targetClasse->id]);
        $orientRequest->setUserResolver($resolver);
        $controller->orientInscription($orientRequest, $inscription->id);

        $seedRequest = Request::create('/', 'POST', ['semestre1_note' => 11, 'semestre2_note' => 15]);
        $seedRequest->setUserResolver($resolver);
        $response = $controller->seedAcademicSample($seedRequest, $inscription->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(2, ESBTPNote::count());
        $this->assertSame(2, ESBTPResultat::count());
        $this->assertSame(2, ESBTPBulletin::count());
        $this->assertEquals(13.13, $response->getData(true)['data']['seeded']['annual_expected_effective']);
        $ids = ESBTPResultat::orderBy('id')->pluck('id')->all();
        $relance = Request::create('/', 'POST', ['semestre1_note' => 11, 'semestre2_note' => 15]);
        $relance->setUserResolver($resolver);
        $this->assertSame(200, $controller->seedAcademicSample($relance, $inscription->id)->getStatusCode());
        $this->assertSame($ids, ESBTPResultat::orderBy('id')->pluck('id')->all());

        \Illuminate\Support\Facades\DB::table('esbtp_resultats')->where('periode', 'semestre2')->update(['periode' => 'S-02']);
        $avant = \Illuminate\Support\Facades\DB::table('esbtp_resultats')->orderBy('id')->get()->toArray();
        $notes = \Illuminate\Support\Facades\DB::table('esbtp_notes')->orderBy('id')->get()->toArray();
        $bulletins = \Illuminate\Support\Facades\DB::table('esbtp_bulletins')->orderBy('id')->get()->toArray();
        $modifie = Request::create('/', 'POST', ['semestre1_note' => 2, 'semestre2_note' => 3]);
        $modifie->setUserResolver($resolver);
        try {
            $controller->seedAcademicSample($modifie, $inscription->id);
            self::fail('Le seed doit refuser la période historique.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('resultats', $exception->errors());
        }
        self::assertEquals($avant, \Illuminate\Support\Facades\DB::table('esbtp_resultats')->orderBy('id')->get()->toArray());
        self::assertEquals($notes, \Illuminate\Support\Facades\DB::table('esbtp_notes')->orderBy('id')->get()->toArray());
        self::assertEquals($bulletins, \Illuminate\Support\Facades\DB::table('esbtp_bulletins')->orderBy('id')->get()->toArray());
    }

    private function makeFixture(): array
    {
        $user = User::factory()->create();
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $niveau = ESBTPNiveauEtude::factory()->create(['year' => 1, 'type' => 'BTS']);
        $tcFiliere = ESBTPFiliere::factory()->create(['is_tronc_commun' => true, 'semestres_tronc_commun' => 1]);
        $specFiliere = ESBTPFiliere::factory()->create(['parent_id' => $tcFiliere->id]);
        $sourceClasse = ESBTPClasse::factory()->create(['filiere_id' => $tcFiliere->id, 'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id]);
        $targetClasse = ESBTPClasse::factory()->create(['filiere_id' => $specFiliere->id, 'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id]);
        $target = ESBTPClasseOrientationTarget::create([
            'source_classe_id' => $sourceClasse->id,
            'target_classe_id' => $targetClasse->id,
            'semestre_activation' => 2,
            'is_active' => true,
        ]);

        $etudiant = ESBTPEtudiant::factory()->create();
        $inscription = ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $specFiliere->id,
            'niveau_id' => $niveau->id,
            'classe_id' => $targetClasse->id,
            'annee_universitaire_id' => $annee->id,
        ]);

        ESBTPInscriptionPhase::create([
            'inscription_id' => $inscription->id,
            'type_phase' => 'tronc_commun',
            'classe_id' => $sourceClasse->id,
            'filiere_id' => $tcFiliere->id,
            'semestre_debut' => 1,
            'semestre_fin' => 1,
            'is_active' => false,
            'orientation_target_id' => $target->id,
        ]);
        ESBTPInscriptionPhase::create([
            'inscription_id' => $inscription->id,
            'type_phase' => 'specialisation',
            'classe_id' => $targetClasse->id,
            'filiere_id' => $specFiliere->id,
            'semestre_debut' => 2,
            'is_active' => true,
            'orientation_target_id' => $target->id,
        ]);

        return [$user, $inscription, $etudiant, $sourceClasse];
    }

    private function makeWritableFixture(): array
    {
        $user = User::factory()->create();
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $niveau = ESBTPNiveauEtude::factory()->create(['year' => 1, 'type' => 'BTS']);
        $tcFiliere = ESBTPFiliere::factory()->create(['is_tronc_commun' => false, 'semestres_tronc_commun' => 1]);
        $specFiliere = ESBTPFiliere::factory()->create(['parent_id' => $tcFiliere->id]);
        $sourceClasse = ESBTPClasse::factory()->create(['filiere_id' => $tcFiliere->id, 'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id]);
        $targetClasse = ESBTPClasse::factory()->create(['filiere_id' => $specFiliere->id, 'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id]);
        $etudiant = ESBTPEtudiant::factory()->create();

        $inscription = ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $tcFiliere->id,
            'niveau_id' => $niveau->id,
            'classe_id' => $sourceClasse->id,
            'annee_universitaire_id' => $annee->id,
        ]);

        return [$user, $inscription];
    }
}
