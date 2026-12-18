<?php

namespace Tests\Feature\Notes;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use App\Models\User;
use App\Services\NotesImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotesExcelImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le garde « installed » renvoie tout vers /install tant qu'aucun
        // superAdmin n'existe : sans lui, chaque requête répond 302.
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');

        Permission::findOrCreate('notes.view', 'web');
        Permission::findOrCreate('notes.create', 'web');
        Permission::findOrCreate('notes.edit', 'web');
        Permission::findOrCreate('notes.import_excel', 'web');
        Permission::findOrCreate('module.notes_evaluations.access', 'web');
        Permission::findOrCreate('admin.access', 'web');
    }

    private function authUser(array $perms = ['notes.view', 'notes.create', 'notes.edit', 'notes.import_excel']): User
    {
        $user = User::factory()->create();
        foreach (array_merge($perms, ['module.notes_evaluations.access', 'admin.access']) as $p) {
            $user->givePermissionTo($p);
        }
        $this->actingAs($user);

        return $user;
    }

    private function buildContext(): array
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => 1]);
        $classe = ESBTPClasse::factory()->create();
        $matiere = ESBTPMatiere::factory()->create();
        $eval = ESBTPEvaluation::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $annee->id,
            'is_published' => 1,
            'bareme' => 20,
            'coefficient' => 1,
            'titre' => 'Devoir 1',
        ]);

        return compact('annee', 'classe', 'matiere', 'eval');
    }

    private function makeInscription(int $classeId, int $anneeId, string $matricule = 'STU001'): ESBTPEtudiant
    {
        $etudiant = ESBTPEtudiant::factory()->create([
            'matricule' => $matricule,
            'nom' => 'KOFFI',
            'prenoms' => 'Marie',
        ]);
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classeId,
            'annee_universitaire_id' => $anneeId,
            'status' => 'active',
            'workflow_step' => 'etudiant_cree',
        ]);

        return $etudiant;
    }

    /**
     * Build une UploadedFile xlsx avec meta + 1 row note.
     */
    private function buildExcelFile(array $ctx, string $matricule, $noteValue): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Ligne 1 : meta
        $sheet->setCellValue('A1', '__KLASSCI_NOTES_EXPORT__');
        $sheet->setCellValue('B1', json_encode([
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $ctx['annee']->id,
            'evaluations' => [[
                'id' => $ctx['eval']->id,
                'titre' => $ctx['eval']->titre,
                'bareme' => 20,
                'coefficient' => 1,
            ]],
            'generated_at' => now()->toIso8601String(),
        ]));

        // Ligne 2 : header
        $sheet->setCellValue('A2', 'Matricule');
        $sheet->setCellValue('B2', 'Nom & Prénoms');
        $sheet->setCellValue('C2', 'Devoir 1 (/20 ×1)');
        $sheet->setCellValue('D2', 'Moyenne /20');

        // Ligne 3 : data
        $sheet->setCellValueExplicit('A3', $matricule, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('B3', 'KOFFI Marie');
        $sheet->setCellValue('C3', $noteValue);

        $tmpPath = tempnam(sys_get_temp_dir(), 'notes_imp_') . '.xlsx';
        $writer = new XlsxWriter($spreadsheet);
        $writer->save($tmpPath);

        return new UploadedFile($tmpPath, 'notes_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_it_parses_valid_excel_file(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', 15);

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);

        $this->assertArrayHasKey('rows', $parsed);
        $this->assertArrayHasKey('meta', $parsed);
        $this->assertNotNull($parsed['meta']);
        $this->assertSame($ctx['classe']->id, $parsed['meta']['classe_id']);
    }

    public function test_dry_run_returns_diff(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', 15);

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $diff = $service->dryRun($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(1, $diff['summary']['will_create']);
        $this->assertSame(0, $diff['summary']['will_update']);
        $this->assertSame(0, $diff['summary']['errors']);
        $this->assertCount(1, $diff['changes']);
        $this->assertSame('create', $diff['changes'][0]['action']);
        $this->assertSame(15.0, (float) $diff['changes'][0]['after']);
    }

    public function test_apply_persists_changes_atomically(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $student = $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', 17.5);

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $result = $service->apply($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);
        $this->assertSame(0, $result['errors']);

        $this->assertDatabaseHas('esbtp_notes', [
            'etudiant_id' => $student->id,
            'evaluation_id' => $ctx['eval']->id,
            'note' => 17.5,
            'is_absent' => 0,
        ]);
    }

    public function test_it_rejects_notes_exceeding_bareme_during_import(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', 25); // Bareme 20 → 25 hors barème

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $diff = $service->dryRun($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(0, $diff['summary']['will_create']);
        $this->assertSame(1, $diff['summary']['errors']);
        $this->assertStringContainsString('hors barème', $diff['errors'][0]['reason']);
    }

    /**
     * Un fichier à deux évaluations, dont la seconde a été dépubliée depuis
     * l'export. Elle porte des notes que plus rien ne réclame.
     */
    private function buildExcelFileDeuxEvaluations(array $ctx, ESBTPEvaluation $seconde): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setCellValue('A1', '__KLASSCI_NOTES_EXPORT__');
        $sheet->setCellValue('B1', json_encode([
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $ctx['annee']->id,
            'evaluations' => [
                ['id' => $ctx['eval']->id, 'titre' => $ctx['eval']->titre, 'bareme' => 20, 'coefficient' => 1],
                ['id' => $seconde->id, 'titre' => $seconde->titre, 'bareme' => 20, 'coefficient' => 1],
            ],
            'generated_at' => now()->toIso8601String(),
        ]));

        $sheet->setCellValue('A2', 'Matricule');
        $sheet->setCellValue('B2', 'Nom & Prénoms');
        $sheet->setCellValue('C2', 'Devoir 1 (/20 ×1)');
        $sheet->setCellValue('D2', 'Devoir 2 (/20 ×1)');
        $sheet->setCellValue('E2', 'Moyenne /20');

        $sheet->setCellValueExplicit('A3', 'STU001', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('B3', 'KOFFI Marie');
        $sheet->setCellValue('C3', 12);
        $sheet->setCellValue('D3', 14);

        $tmpPath = tempnam(sys_get_temp_dir(), 'notes_imp_deux_') . '.xlsx';
        (new XlsxWriter($spreadsheet))->save($tmpPath);

        return new UploadedFile($tmpPath, 'notes_deux.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_une_colonne_dont_l_evaluation_a_disparu_refuse_le_fichier_au_lieu_de_se_taire(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $seconde = ESBTPEvaluation::factory()->create([
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $ctx['annee']->id,
            'is_published' => 1,
            'bareme' => 20,
            'coefficient' => 1,
            'titre' => 'Devoir 2',
        ]);

        $file = $this->buildExcelFileDeuxEvaluations($ctx, $seconde);

        // Entre l'export et l'import, quelqu'un dépublie la seconde évaluation.
        // Son identifiant reste dans les métadonnées du fichier ; la requête de
        // l'import, qui exige `is_published = 1`, ne la rend plus.
        $seconde->update(['is_published' => 0]);

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $diff = $service->dryRun($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        // Ce qui rendait le défaut coûteux : la première colonne, elle, se lisait
        // parfaitement. Le tableau annonçait donc un import propre.
        $this->assertSame(1, $diff['summary']['will_create']);

        // Désormais la colonne D est nommée, avec sa lettre et son titre.
        $this->assertSame(1, $diff['summary']['errors']);
        $this->assertCount(1, $diff['errors']);
        $this->assertSame('D', $diff['errors'][0]['col']);
        $this->assertStringContainsString('Devoir 2', $diff['errors'][0]['reason']);

        // Et `apply()` étant tout-ou-rien, RIEN n'est écrit : mieux vaut refuser
        // le fichier entier que d'enregistrer une matière à moitié saisie.
        $result = $service->apply($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, ESBTPNote::count());
    }

    public function test_une_colonne_vide_non_reconnue_ne_declenche_aucune_erreur(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $seconde = ESBTPEvaluation::factory()->create([
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $ctx['annee']->id,
            'is_published' => 1,
            'bareme' => 20,
            'coefficient' => 1,
            'titre' => 'Devoir 2',
        ]);

        $file = $this->buildExcelFileDeuxEvaluations($ctx, $seconde);
        $seconde->update(['is_published' => 0]);

        // Le contre-cas, qui borne le contrôle : c'est la présence de NOTES qui
        // déclenche l'erreur, pas l'absence de rattachement. Une colonne non
        // reconnue mais vide ne fait rien perdre — sans cette borne, toute
        // colonne décorative refuserait le fichier.
        $parsed = app(NotesImportService::class)->parseFile($file);
        foreach ($parsed['rows'] as $i => $row) {
            if ($i === 0) {
                continue; // en-tête
            }
            $parsed['rows'][$i][3] = null; // colonne D vidée
        }

        $diff = app(NotesImportService::class)
            ->dryRun($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(0, $diff['summary']['errors']);
        $this->assertSame(1, $diff['summary']['will_create']);
    }

    public function test_it_throttles_import_dry_run_at_5_per_minute(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        // Fire 5 fast (each request needs a fresh file)
        for ($i = 0; $i < 5; $i++) {
            $file = $this->buildExcelFile($ctx, 'STU001', 10 + $i);
            $r = $this->postJson(route('esbtp.notes.import.dry-run'), [
                'file' => $file,
                'classe_id' => $ctx['classe']->id,
                'matiere_id' => $ctx['matiere']->id,
                'periode' => 'semestre1',
            ]);
            $this->assertContains($r->status(), [200, 422, 429], "Iteration {$i}: status was {$r->status()}");
        }

        // 6th = throttle
        $file6 = $this->buildExcelFile($ctx, 'STU001', 12);
        $r6 = $this->postJson(route('esbtp.notes.import.dry-run'), [
            'file' => $file6,
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'periode' => 'semestre1',
        ]);

        $this->assertSame(429, $r6->status(), 'La 6ème requête doit être throttled.');
    }

    public function test_it_supports_absent_marker(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $student = $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', 'ABS');

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $result = $service->apply($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(1, $result['created']);
        $this->assertDatabaseHas('esbtp_notes', [
            'etudiant_id' => $student->id,
            'evaluation_id' => $ctx['eval']->id,
            'is_absent' => 1,
        ]);
    }

    public function test_it_accepts_french_decimal_format(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $student = $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');

        $file = $this->buildExcelFile($ctx, 'STU001', '12,5');

        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($file);
        $result = $service->apply($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);

        $this->assertSame(1, $result['created']);
        $this->assertDatabaseHas('esbtp_notes', [
            'etudiant_id' => $student->id,
            'evaluation_id' => $ctx['eval']->id,
            'note' => 12.5,
        ]);
    }

    /**
     * Fiche au gabarit établissement : bandeau de quatre lignes au-dessus de
     * l'en-tête, une évaluation existante et trois colonnes ajoutées, dont
     * deux remplies. L'en-tête de l'une a été renommé dans Excel.
     */
    private function buildFicheAvecColonnesAjoutees(array $ctx, string $matricule): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', '__KLASSCI_NOTES_EXPORT__');
        $sheet->setCellValue('B1', json_encode([
            'classe_id' => $ctx['classe']->id, 'matiere_id' => $ctx['matiere']->id, 'periode' => 'semestre1',
            'annee_universitaire_id' => $ctx['annee']->id,
            'evaluations' => [
                ['id' => $ctx['eval']->id, 'titre' => 'Devoir 1', 'bareme' => 20, 'coefficient' => 1],
                ['id' => 0, 'nouvelle' => true, 'titre' => 'Évaluation 2', 'bareme' => 20, 'coefficient' => 1],
                ['id' => 0, 'nouvelle' => true, 'titre' => 'Évaluation 3', 'bareme' => 20, 'coefficient' => 1],
                ['id' => 0, 'nouvelle' => true, 'titre' => 'Évaluation 4', 'bareme' => 20, 'coefficient' => 1],
            ],
        ]));
        // Bandeau de l'établissement (lignes 2 à 5).
        $sheet->setCellValue('B2', 'École de test');
        $sheet->setCellValue('B4', 'FICHE DE NOTES');
        foreach (['Matricule', 'Nom & Prénoms', 'Devoir 1 (/20 ×1)', 'Interrogation (/40 ×2)', 'Évaluation 3 (/20 ×1)', 'Évaluation 4 (/20 ×1)', 'Moyenne /20'] as $i => $titre) {
            $sheet->setCellValue([$i + 1, 6], $titre);
        }
        $sheet->setCellValueExplicit('A7', $matricule, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        $sheet->setCellValue('B7', 'KOFFI Marie');
        $sheet->setCellValue('C7', 12);
        $sheet->setCellValue('D7', 32);
        $sheet->setCellValue('E7', 'ABS');
        // F7 vide : « Évaluation 4 » ne doit rien créer.
        $sheet->setCellValue('A9', 'École de test — exporté le …');

        $tmpPath = tempnam(sys_get_temp_dir(), 'notes_imp_').'.xlsx';
        (new XlsxWriter($spreadsheet))->save($tmpPath);

        return new UploadedFile($tmpPath, 'fiche.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    public function test_chaque_colonne_ajoutee_et_remplie_devient_une_evaluation(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $etudiant = $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');
        $service = app(NotesImportService::class);

        $parsed = $service->parseFile($this->buildFicheAvecColonnesAjoutees($ctx, 'STU001'));
        $diff = $service->dryRun($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);
        $this->assertSame([], $diff['errors']);
        $this->assertSame(3, $diff['summary']['will_create']);
        $this->assertSame(7, $diff['changes'][0]['row'], 'Le numéro de ligne doit être celui du fichier, bandeau compris.');

        $result = $service->apply($parsed, $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);
        $this->assertSame(3, $result['created']);

        $creees = ESBTPEvaluation::where('classe_id', $ctx['classe']->id)->where('id', '!=', $ctx['eval']->id)->get();
        $this->assertSame(['Interrogation', 'Évaluation 3'], $creees->pluck('titre')->sort()->values()->all());
        $interro = $creees->firstWhere('titre', 'Interrogation');
        $this->assertSame(40.0, (float) $interro->bareme);
        $this->assertSame(2.0, (float) $interro->coefficient);
        $this->assertDatabaseHas('esbtp_notes', ['etudiant_id' => $etudiant->id, 'evaluation_id' => $interro->id, 'note' => 32]);

        // Rejouer le même fichier ne recrée aucune évaluation.
        $service->apply($service->parseFile($this->buildFicheAvecColonnesAjoutees($ctx, 'STU001')), $ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id);
        $this->assertSame(3, ESBTPEvaluation::where('classe_id', $ctx['classe']->id)->count());
    }

    public function test_un_fichier_d_une_autre_matiere_est_refuse(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeInscription($ctx['classe']->id, $ctx['annee']->id, 'STU001');
        $autre = ESBTPMatiere::factory()->create();
        $service = app(NotesImportService::class);

        $parsed = $service->parseFile($this->buildExcelFile($ctx, 'STU001', 15));
        $diff = $service->dryRun($parsed, $ctx['classe']->id, $autre->id, 'semestre1', $ctx['annee']->id);

        $this->assertCount(1, $diff['errors']);
        $this->assertStringContainsString('autre classe, matière ou période', $diff['errors'][0]['reason']);
        $this->assertSame(0, $service->apply($parsed, $ctx['classe']->id, $autre->id, 'semestre1', $ctx['annee']->id)['created']);
    }

    public function test_moyenne_seule_et_refus_du_fichier_mixte_sur_les_deux_parcours(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $classe = $ctx['classe']->id;
        $matiere = ESBTPMatiere::factory()->create()->id;
        $annee = $ctx['annee']->id;
        $this->makeInscription($classe, $annee);
        $excel = new Spreadsheet();
        $sheet = $excel->getActiveSheet();
        $sheet->setCellValue('A1', '__KLASSCI_NOTES_EXPORT__');
        $sheet->setCellValue('B1', json_encode([
            'classe_id' => $classe, 'matiere_id' => $matiere, 'periode' => 'semestre1',
            'annee_universitaire_id' => $annee, 'evaluations' => [],
        ]));
        $sheet->fromArray([['Matricule', 'Nom & Prénoms', 'Moyenne /20'],
            ['STU001', 'Test', '1,33']], null, 'A6');
        $path = tempnam(sys_get_temp_dir(), 'bts');
        try {
            (new XlsxWriter($excel))->save($path);
            $file = fn () => new UploadedFile($path, 'notes.xlsx', null, null, true);
            $service = app(NotesImportService::class);
            $import = app(\App\Domain\Notes\Classeur\ImportDuClasseur::class);
            $parsed = $service->parseFile($file());
            $scope = [$classe, $matiere, 'semestre1', $annee];
            $preview = $service->dryRun($parsed, ...$scope);
            $this->assertSame(1, $preview['summary']['will_create']);
            $this->assertCount(1, $preview['summary']['alertes']);
            $this->assertSame(1.33, $preview['changes'][0]['after']);
            $this->assertSame($preview['summary'], $import->simuler($file(), $classe)['feuilles'][0]['summary']);
            $this->assertTrue($import->appliquer($file(), $classe)['applique']);
            $this->assertSame(1, ESBTPEvaluation::where('titre', 'Moyenne transmise')->count());
            $this->assertSame(1, $service->dryRun($parsed, ...$scope)['summary']['unchanged']);
            $this->assertSame(0, $service->apply($parsed, ...$scope)['created']);
            $dup = $parsed;
            $dup['rows'][] = ['STU001', 'Test', 14];
            $this->assertNotEmpty($service->dryRun($dup, ...$scope)['errors']);
            $this->assertNotEmpty($service->dryRun($parsed, $classe, $matiere, 'semestre1', $annee + 1)['errors']);
            $parsed['rows'][5][2] = 12;
            $this->makeInscription($classe, $annee, 'STU002');
            $parsed['rows'][] = ['STU002', 'Test', 15];
            $conflict = $service->dryRun($parsed, ...$scope);
            $this->assertSame(1, $conflict['summary']['will_create']);
            $this->assertSame(1, $conflict['summary']['errors']);
            $this->assertSame(1, $service->apply($parsed, ...$scope)['errors']);
            $sheet->setCellValue('C7', 12);
            $sheet->fromArray([['STU002', 'Test', 15]], null, 'A8');
            (new XlsxWriter($excel))->save($path);
            $this->assertFalse($import->appliquer($file(), $classe)['applique']);
            $this->assertSame(1, ESBTPNote::count());
            $this->assertSame(1.33, (float) ESBTPNote::firstOrFail()->note);
        } finally {
            unlink($path);
        }
    }

    public function test_la_carte_ne_compte_que_les_rattachements_actifs_du_cursus(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $classe = $ctx['classe'];
        foreach ([[true, true, null], [false, true, null], [true, false, null], [true, true, now()]] as [$filiere, $niveau, $suppression]) {
            $matiere = ESBTPMatiere::factory()->create(['is_active' => true]);
            $matiere->filieres()->attach($classe->filiere_id, ['is_active' => $filiere]);
            $matiere->niveaux()->attach($classe->niveau_etude_id, ['is_active' => $niveau, 'deleted_at' => $suppression]);
        }

        // Une matière du cursus et l'évaluation du contexte, sans rattachement direct.
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->getJson(route('esbtp.notes.index', [
            'classes_ajax' => 1,
            'search' => $classe->name,
            'annee_universitaire_id' => $ctx['annee']->id,
        ]))->assertOk()->assertJsonPath('hero_stats.total_matieres', 2)
            ->assertJsonPath('hero_stats.total_configured', 1)
            ->assertJsonPath('hero_stats.avg_completion', 50);
    }

    public function test_la_carte_compte_les_matieres_directes_et_les_evaluations_sans_doublon(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $classe = $ctx['classe'];
        $ctx['matiere']->update(['is_active' => true]);
        $autre = ESBTPMatiere::factory()->create(['is_active' => true]);
        $classe->matieres()->attach([$ctx['matiere']->id, $autre->id], ['is_active' => true]);

        $url = route('esbtp.notes.index', [
            'classes_ajax' => 1,
            'search' => $classe->name,
            'annee_universitaire_id' => $ctx['annee']->id,
        ]);
        $this->withHeader('X-Requested-With', 'XMLHttpRequest')->getJson($url)
            ->assertOk()->assertJsonPath('hero_stats.total_matieres', 2)
            ->assertJsonPath('hero_stats.total_configured', 1)
            ->assertJsonPath('hero_stats.avg_completion', 50);

        // Un changement de rattachement ne fait pas disparaître la matière évaluée.
        $classe->matieres()->detach($ctx['matiere']->id);
        $this->getJson($url)->assertOk()->assertJsonPath('hero_stats.total_matieres', 2)
            ->assertJsonPath('hero_stats.total_configured', 1);
    }

    public function test_carte_et_resultats_apres_import_sans_bulletin(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $classe = $ctx['classe']->id;
        $annee = $ctx['annee']->id;
        $this->makeInscription($classe, $annee);
        $service = app(NotesImportService::class);
        $parsed = $service->parseFile($this->buildExcelFile($ctx, 'STU001', 1.33));
        $this->assertSame(1, $service->apply($parsed, $classe, $ctx['matiere']->id, 'semestre1', $annee)['created']);

        $indicateurs = app(\App\Services\ESBTP\MoyennesEvaluationsParClasse::class);
        $this->assertSame([], $indicateurs->lire([], $annee));
        $this->expectsDatabaseQueryCountForCards($indicateurs, $classe, $annee);
        $this->assertSame([], $indicateurs->lire([$classe], $annee + 1));

        ESBTPInscription::where('classe_id', $classe)->update(['workflow_step' => 'prospect']);
        $this->assertSame([], $indicateurs->lire([$classe], $annee));
        $bulletins = app(\App\Services\BulletinService::class);
        $this->assertSame(0, $bulletins->buildEtudiantsQuery(null, $annee, false, 'semestre1', true)->count());
        $this->assertSame(1, $bulletins->buildEtudiantsQuery(null, $annee, true, 'semestre1', true)->count());
    }

    private function expectsDatabaseQueryCountForCards($indicateurs, int $classe, int $annee): void
    {
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->flushQueryLog();
        $db->enableQueryLog();
        try {
            $resultats = $indicateurs->lire([$classe, $classe + 1], $annee);
            $this->assertCount(1, $db->getQueryLog());
            $this->assertSame(1.33, $resultats[$classe]['semestre1']);
            $this->assertArrayNotHasKey('semestre2', $resultats[$classe]);
        } finally {
            $db->disableQueryLog();
        }
    }
}
