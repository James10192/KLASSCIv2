<?php

namespace Tests\Feature\LMD;

use App\Helpers\SettingsHelper;
use App\Http\Controllers\API\CLI\CLILMDJuryE2EController;
use App\Http\Controllers\ESBTPStudentBulletinController;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPNote;
use App\Models\ESBTPPlanificationAcademique;
use App\Models\User;
use App\Services\JuryDeliberationService;
use App\Services\LMD\HarmonisationSeance;
use App\Services\LMD\LMDImportService;
use App\Services\LMDBulletinService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\TransientToken;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class HarmonisationParcoursTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([false])]
    #[TestWith([true])]
    #[TestWith([false, true])]
    public function test_saisie_simulation_validation_et_regeneration(bool $annuel, bool $volume = false): void
    {
        $enseignant = User::factory()->create(['is_active' => true]);
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6),
        ]);
        foreach (['LPA' => 'ECUE-PA', 'LPV' => 'ECUE-PV'] as $code => $ecue) {
            app(LMDImportService::class)->import([
                'domaine' => ['name' => 'Sciences Agronomiques', 'code' => 'SA'],
                'mention' => ['name' => 'Productions', 'code' => 'PVA'],
                'parcours' => ['name' => $code, 'code' => $code, 'credits_licence' => 180],
                'filiere' => ['name' => $code, 'code' => 'F'.$code],
                'niveaux' => [['name' => 'Licence 2', 'year' => 2]],
                'ues' => [[
                    'code' => 'UE-COMMUNE', 'name' => 'Unite partagee', 'credit' => 6,
                    'niveau_year' => 2, 'semestre' => 3,
                    'ecues' => [['code' => $ecue, 'name' => 'Element '.$ecue, 'credit_ecue' => 3]],
                ], [
                    'code' => 'UE-S4-'.$code, 'name' => 'Unite semestre 4', 'credit' => 12,
                    'niveau_year' => 2, 'semestre' => 4,
                    'ecues' => [['code' => $ecue.'-S4', 'name' => 'Element S4', 'credit_ecue' => 3]],
                ]],
            ]);
        }

        $parcours = ESBTPLMDParcours::where('code', 'LPA')->firstOrFail();
        $niveau = ESBTPNiveauEtude::where('year', 2)->where('type', 'Licence')->firstOrFail();
        $classe = ESBTPClasse::factory()->create([
            'filiere_id' => $parcours->filiere_id, 'parcours_id' => $parcours->id,
            'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id,
        ])->fresh();
        self::assertTrue($classe->isLMD());
        self::assertEquals($parcours->id, $classe->parcours_id);

        SettingsHelper::setOrCreate('lmd_ponderation_cc_examen', '1');
        $avant = $annuel ? 9.75 : 9.7;
        SettingsHelper::setOrCreate('lmd_cc_weight', $annuel ? '50' : '40');
        $etudiant = ESBTPEtudiant::factory()->create();
        foreach ($annuel ? [4, 3] : [3] as $semestre) {
            $matiere = ESBTPMatiere::where('code', $semestre === 3 ? 'ECUE-PA' : 'ECUE-PA-S4')->firstOrFail();
            // Un ECUE ne peut être évalué sans enseignant confirmé dans le planning.
            ESBTPPlanificationAcademique::updateOrCreate([
                'annee_universitaire_id' => $annee->id, 'filiere_id' => $classe->filiere_id,
                'niveau_etude_id' => $classe->niveau_etude_id, 'matiere_id' => $matiere->id, 'semestre' => $semestre,
            ], [
                'volume_horaire_total' => 30, 'coefficient' => 3, 'credits_ects' => 3,
                'enseignant_principal_id' => $enseignant->id,
                'statut' => ESBTPPlanificationAcademique::STATUT_PLANIFIE, 'is_active' => true,
                'created_by' => $enseignant->id,
            ]);

            foreach (['devoir' => 10, 'examen' => 9.5] as $type => $note) {
                $evaluation = ESBTPEvaluation::factory()->create([
                    'matiere_id' => $matiere->id, 'classe_id' => $classe->id,
                    'annee_universitaire_id' => $annee->id, 'periode' => 'semestre'.$semestre,
                    'status' => ESBTPEvaluation::STATUS_COMPLETED, 'type' => $type, 'bareme' => 20, 'coefficient' => 1,
                ]);
                self::assertSame((int) $enseignant->id, (int) $evaluation->enseignant_id);
                ESBTPNote::withoutEvents(fn () => ESBTPNote::create([
                    'evaluation_id' => $evaluation->id, 'etudiant_id' => $etudiant->id,
                    'matiere_id' => $matiere->id, 'classe_id' => $classe->id,
                    'note' => $note, 'is_absent' => false,
                ]));
            }
        }
        SettingsHelper::setOrCreate('lmd_exam_weight', $annuel ? '50' : '60');
        $this->actingAs($enseignant);
        if ($volume) {
            $this->verifierPromotionFictive($classe, $enseignant);
        }
        $calcul = app(LMDBulletinService::class);
        if ($annuel) {
            $autre = $calcul->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 4, true);
        }
        $args = [$etudiant->id, $classe->id, $annee->id, 3, true];
        $bulletin = $calcul->genererBulletinLMD(...$args);
        self::assertEquals($avant, $bulletin->moyenne_generale);
        $jury = ESBTPLMDJury::create(['libelle' => 'L2', 'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id, 'semestre' => $annuel ? null : 3, 'status' => 'en_cours']);
        $regles = ['groupes' => [], 'mapping' => ['td' => ['devoir'], 'cm' => ['examen'], 'tp' => []]];
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class,
            UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        Storage::fake('local');
        $validateur = User::factory()->create(['is_active' => true]);
        foreach ([$enseignant, $validateur] as $acteur) {
            foreach (['module.lmd.access', 'lmd.harmonisation.view', 'lmd.harmonisation.rules', 'lmd.harmonisation.enter', 'lmd.harmonisation.project', 'lmd.harmonisation.export', 'lmd.harmonisation.import', 'lmd.harmonisation.validate'] as $droit) {
                $acteur->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            }
            $jury->membres()->create(['user_id' => $acteur->id, 'role' => $acteur === $enseignant ? 'president' : 'assesseur', 'present' => false]);
        }
        SettingsHelper::setOrCreate(HarmonisationSeance::CLE, '{"active":true}', 'lmd', 'json');
        $url = fn ($action) => route('harmonisation.'.$action, $jury);
        if ($annuel) {
            foreach (['lmd.departements.view', 'lmd.departements.manage', 'lmd.departements.assign'] as $droit) {
                $enseignant->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            }
            $this->get(route('departements.index'))->assertOk();
            $config = ['annee' => $annee->id, 'actif' => true, 'version' => 0, 'departements' => [[
                'code' => 'SCI', 'nom' => 'Pôle scientifique', 'archive' => false, 'origine' => null, 'responsables' => [],
                'regles' => [['type' => 'domaine', 'id' => $parcours->mention->domaine_id, 'exclure' => false]],
            ]]];
            $save = route('departements.enregistrer');
            $this->postJson($save, $config + ['confirmer' => true])->assertConflict();
            $this->postJson($save, $config + ['confirmer' => false])->assertOk()->assertJsonCount(1, 'changements');
            $dep = $this->postJson($save, $config + ['confirmer' => true])->assertOk()->json('departements.0.id');
            $this->postJson($save, $config + ['confirmer' => true])->assertConflict();
        }
        $this->get(route('harmonisation.index'))->assertOk();
        $this->get($url('jury'))->assertOk();
        $this->get($url('salle'))->assertOk();
        $this->postJson($url('regles'), ['version' => 0, 'regles' => $regles])->assertOk();
        $this->getJson($url('etat'))->assertOk()->assertJsonCount(1, 'dossiers')->assertJsonMissingPath('dossiers.0.nom');
        if ($volume) {
            $this->importerPromotion($jury, $bulletin);

            return;
        }
        $this->get(route('harmonisation.export', [$jury, 'pdf']))->assertOk();
        $this->get(route('harmonisation.export', [$jury, 'pdf', 'nominatif' => 1]))->assertForbidden();
        $this->get(route('harmonisation.export', [$jury, 'annexe']))->assertForbidden();
        $payload = ['ligne' => ['semestre' => 3, 'matiere_id' => $matiere->id, 'etudiant_id' => $etudiant->id, 'objectif' => 'ue', 'composante' => 'cm', 'motif' => 'PV signé de la classe']];
        $this->postJson($url('simuler'), $payload + ['version' => 1])->assertOk()->assertJsonPath('resultat.points', $annuel ? 0.49 : 0.5);
        if ($annuel) {
            $this->postJson($url('saisir'), $payload + ['version' => 1])->assertOk();
        } else {
            $export = $this->get(route('harmonisation.export', [$jury, 'excel']))->assertOk();
            $path = $export->baseResponse->getFile()->getPathname();
            try {
                $book = IOFactory::load($path);
                $book->getActiveSheet()->fromArray(['oui', 'CM', '0,50', 'ue', 'PV signé de la classe'], null, 'L3');
                (new Xlsx($book))->save($path);
                $book->disconnectWorksheets();
                $import = fn ($confirmer, $version) => $this->post($url('importer'), [
                    'fichier' => new UploadedFile($path, 'jury.xlsx', null, null, true),
                    'version' => $version, 'confirmer' => $confirmer,
                ], ['Accept' => 'application/json']);
                $import(1, 1)->assertConflict();
                $import(0, 1)->assertOk()->assertJsonCount(1, 'lignes');
                $this->assertDatabaseMissing('lmd_harmonisations', ['jury_id' => $jury->id]);
                $import(1, 1)->assertOk();
                $import(1, 2)->assertConflict();
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
        $this->postJson($url('saisir'), $payload + ['version' => 1])->assertConflict();
        self::assertEquals($avant, $bulletin->fresh()->moyenne_generale);
        $id = DB::table('lmd_harmonisations')->where('jury_id', $jury->id)->sole()->id;
        $this->postJson($url('projeter'), ['version' => 2, 'mode' => 'prendre'])->assertOk();
        $this->postJson($url('projeter'), ['version' => 3, 'mode' => 'dossier', 'id' => $id])->assertOk();
        $this->getJson($url('projection'))->assertOk()->assertJsonPath('ligne.resultat.points', $annuel ? 0.49 : 0.5)->assertJsonMissingPath('ligne.motif');
        $v = 4;
        $this->postJson($url('valider'), ['version' => $v, 'ids' => [$id]])->assertStatus(422);
        if ($annuel) {
            $jury->membres()->update(['present' => true]);
        } else {
            $this->post($url('pv'), ['version' => $v++, 'reference' => 'PV-3', 'fichier' => UploadedFile::fake()->createWithContent('jury.pdf', "%PDF-1.4\n%%EOF")])->assertOk();
        }
        $this->postJson($url('valider'), ['version' => $v, 'ids' => [$id]])->assertForbidden();
        $this->actingAs($validateur);
        if ($annuel) {
            foreach (['admin.access', 'lmd.bulletins.publish'] as $droit) {
                $validateur->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            }
            $publication = route('esbtp.lmd.bulletins.toggle-publication', $bulletin);
            $this->put($publication)->assertSessionHas('success');
            self::assertTrue((bool) $bulletin->fresh()->is_published);
            $this->getJson($url('etat'))->assertOk()->assertJsonPath('preparation.quorum', null);
            $validateur->givePermissionTo(Permission::findOrCreate('lmd.jury.view', 'web'));
            $this->getJson($url('etat'))->assertOk()->assertJsonPath('preparation.publies', [3])
                ->assertJsonPath('preparation.quorum.ok', true)
                ->assertJsonPath('preparation.incomplets', 0)->assertJsonMissingPath('dossiers.0.semestres_publies');
            $this->postJson($url('valider'), ['version' => $v, 'ids' => [$id]])->assertUnprocessable()->assertJsonValidationErrors('harmonisation');
            self::assertEquals($avant, $bulletin->fresh()->moyenne_generale);
            $this->assertDatabaseHas('lmd_harmonisations', ['id' => $id, 'statut' => 'brouillon']);
            $this->put($publication)->assertSessionHas('success');
        }
        $this->postJson($url('valider'), ['version' => $v, 'ids' => [$id]])->assertOk();
        $this->getJson($url('projection'))->assertJsonPath('mode', 'pause');
        if ($annuel) {
            self::assertNotNull($bulletin->fresh()->rectification_jury_at);
            self::assertNull($autre->fresh()->rectification_jury_at);
            self::assertEquals($avant, $autre->fresh()->moyenne_generale);
        }
        self::assertEquals(10, $bulletin->fresh()->moyenne_generale);
        self::assertEquals(10, $calcul->genererBulletinLMD(...$args)->moyenne_generale);
        if ($annuel) {
            $this->put($publication)->assertSessionHas('success');
            self::assertTrue((bool) $bulletin->fresh()->is_published);
            self::assertNotNull($bulletin->fresh()->rectification_jury_at);
            self::assertEquals(10, $bulletin->fresh()->moyenne_generale);
            $responsable = User::factory()->create(['is_active' => true]);
            foreach (['module.lmd.access', 'lmd.harmonisation.view', 'lmd.departements.view', 'lmd.departements.statistiques', 'lmd.departements.pedagogie'] as $droit) {
                $responsable->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            }
            $this->actingAs($responsable);
            $suivi = route('departements.suivi', ['classe' => $classe->id]);
            $this->getJson($suivi)->assertForbidden();
            $this->getJson($url('etat'))->assertForbidden();
            $this->assertDatabaseHas('lmd_departement_jurys', ['jury_id' => $jury->id, 'departement_id' => $dep, 'nom' => 'Pôle scientifique']);
            DB::table('lmd_departement_responsables')->insert(['departement_id' => $dep, 'user_id' => $responsable->id, 'usages' => json_encode(['jurys', 'statistiques', 'pedagogie', 'resultats'])]);
            $this->get(route('departements.index'))->assertOk();
            $this->getJson(route('departements.etat'))->assertOk()->assertJsonCount(1, 'departements');
            $this->get($suivi)->assertOk()->assertSee('Unite partagee')->assertSee('10,00')->assertDontSee('Résultats individuels');
            $responsable->givePermissionTo(Permission::findOrCreate('lmd.departements.resultats', 'web'));
            $this->get($suivi)->assertOk()->assertSee('Résultats individuels')->assertSee($etudiant->nom_complet);
            $this->getJson($url('etat'))->assertOk();
            $this->get(route('harmonisation.index'))->assertOk()->assertSee('Pôle scientifique');
            $cible = ESBTPLMDJury::create(['libelle' => 'Jury S3', 'classe_id' => $classe->id,
                'annee_universitaire_id' => $annee->id, 'semestre' => 3, 'status' => 'preparation']);
            $this->getJson(route('synthese_departements.index'))->assertOk()
                ->assertJsonPath('etudiants', 1)->assertJsonPath('classes', 1)->assertJsonCount(2, 'rows.0.jurys');
            $excel = route('synthese_departements.excel', ['departement' => $dep]);
            $diffusion = route('synthese_departements.diffuser');
            $donnees = ['source' => $jury->id, 'cibles' => [$cible->id]];
            $this->getJson($excel)->assertForbidden();
            $this->postJson($diffusion, $donnees)->assertForbidden();
            foreach (['lmd.harmonisation.rules', 'lmd.harmonisation.export', 'lmd.departements.export', 'lmd.departements.distribute'] as $droit) {
                $responsable->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            }
            $fichier = $this->get($excel)->assertOk()->baseResponse->getFile()->getPathname();
            try {
                $feuille = IOFactory::load($fichier)->getActiveSheet();
                self::assertSame('Pôle scientifique', $feuille->getCell('A3')->getValue());
                self::assertEquals(1, $feuille->getCell('C3')->getValue());
                self::assertEquals(2, $feuille->getCell('D3')->getValue());
            } finally {
                unlink($fichier);
            }
            $signature = $this->postJson($diffusion, $donnees)->assertOk()->json('signature');
            $this->assertDatabaseMissing(HarmonisationSeance::TABLE, ['jury_id' => $cible->id]);
            $this->postJson($diffusion, $donnees + compact('signature'))->assertOk();
            $this->postJson($diffusion, $donnees + compact('signature'))->assertConflict();
            DB::table('lmd_departement_responsables')->where('departement_id', $dep)->delete();
            $this->getJson($url('etat'))->assertForbidden();
            $this->getJson($suivi)->assertForbidden();
            $this->getJson($excel)->assertUnprocessable();
            $this->postJson($diffusion, $donnees)->assertForbidden();
            $compte = User::factory()->create(['is_active' => true]);
            $etudiant->forceFill(['user_id' => $compte->id])->saveQuietly();
            $this->actingAs($compte);
            $detail = route('esbtp.mon-bulletin-lmd.show', $bulletin);
            $this->getJson($detail)->assertForbidden();
            $compte->givePermissionTo(Permission::findOrCreate('bulletins.view_own', 'web'));
            $this->get(route('esbtp.mon-bulletin.index'))->assertOk();
            $compte->is_active = false;
            $this->getJson($detail)->assertForbidden();
            $compte->is_active = true;
            $this->get($detail)->assertOk()->assertSee('Rectificatif')->assertDontSee('PV signé de la classe');
            $tiers = User::factory()->create(['is_active' => true]);
            $tiers->givePermissionTo(Permission::findOrCreate('bulletins.view_own', 'web'));
            ESBTPEtudiant::factory()->create(['user_id' => $tiers->id]);
            $this->actingAs($tiers)->get($detail)->assertRedirect(route('esbtp.mon-bulletin.index'));
            $this->actingAs($compte);
            $portail = app(ESBTPStudentBulletinController::class);
            $html = $portail->showStudentLmdBulletin($bulletin->fresh())->render();
            self::assertStringContainsString('Rectificatif', $html);
            self::assertStringNotContainsString('PV signé de la classe', $html);
            self::assertStringNotContainsString('generation_proof', $html);
        }
        self::assertEquals(9.5, ESBTPNote::where('evaluation_id', $evaluation->id)->value('note'));
    }

    private function verifierPromotionFictive($classe, $acteur): void
    {
        $request = Request::create('/', 'POST', [
            'classe_id' => $classe->id, 'avec_evaluations' => true, 'confirm' => 'presentation-jury-annuel-fictif',
        ]);
        $acteur->withAccessToken(new TransientToken);
        $request->setUserResolver(fn () => $acteur);
        DB::beginTransaction();
        try {
            $resultat = app(CLILMDJuryE2EController::class)
                ->prepare($request, app(JuryDeliberationService::class));
            self::assertSame(200, $resultat->status(), $resultat->getData()->message);
            $nouvelle = ESBTPClasse::where('code', 'like', 'TEST-%')->firstOrFail();
            self::assertNotEquals($classe->id, $nouvelle->id);
            self::assertSame(6, DB::table('esbtp_lmd_bulletins')->where('classe_id', $nouvelle->id)->whereNotNull('generation_proof')->count());
            self::assertSame(12, ESBTPNote::where('classe_id', $nouvelle->id)->count());
        } finally {
            DB::rollBack();
        }
    }

    private function importerPromotion($jury, $bulletin): void
    {
        ESBTPEtudiant::insert(ESBTPEtudiant::factory()->count(499)->raw());
        $source = $bulletin->fresh()->replicate()->getAttributes();
        $copies = ESBTPEtudiant::where('id', '!=', $bulletin->etudiant_id)->pluck('id')
            ->map(fn ($id) => ['etudiant_id' => $id] + $source);
        foreach ($copies->chunk(50) as $lot) {
            DB::table('esbtp_lmd_bulletins')->insert($lot->all());
        }
        $path = $this->get(route('harmonisation.export', [$jury, 'excel']))->assertOk()->baseResponse->getFile()->getPathname();
        try {
            $book = IOFactory::load($path);
            $sheet = $book->getActiveSheet();
            self::assertSame(502, $sheet->getHighestDataRow());
            foreach (range(3, 502) as $line) {
                $sheet->fromArray(['oui', 'CM', '0,50', 'ue', 'PV de simulation'], null, 'L'.$line);
            }
            $import = fn ($confirmer, $version) => $this->post(route('harmonisation.importer', $jury), [
                'fichier' => new UploadedFile($path, 'jury.xlsx', null, null, true),
                'version' => $version, 'confirmer' => $confirmer,
            ], ['Accept' => 'application/json']);
            foreach ([3, 251, 502] as $line) {
                $sheet->setCellValue('N'.$line, 21);
            }
            (new Xlsx($book))->save($path);
            $import(0, 1)->assertUnprocessable()->assertJsonCount(3, 'errors.fichier');
            $this->assertDatabaseCount('lmd_harmonisations', 0);
            foreach ([3, 251, 502] as $line) {
                $sheet->setCellValue('N'.$line, '0,50');
            }
            (new Xlsx($book))->save($path);
            $book->disconnectWorksheets();
            $import(0, 1)->assertOk()->assertJsonCount(500, 'lignes');
            $this->assertDatabaseCount('lmd_harmonisations', 0);
            $import(1, 1)->assertOk();
            $this->assertDatabaseCount('lmd_harmonisations', 500);
            $import(1, 2)->assertConflict();
            $this->assertDatabaseCount('lmd_harmonisations', 500);
            self::assertSame(500, DB::table('lmd_harmonisations')->where('statut', 'brouillon')->distinct()->count('etudiant_id'));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
