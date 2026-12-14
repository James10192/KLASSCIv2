<?php

namespace Tests\Feature\Notes;

use App\Exports\NotesClasseMatiereExport;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotesExcelExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Le garde « installed » renvoie tout vers /install tant qu'aucun
        // superAdmin n'existe : sans lui, chaque requête répond 302.
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');

        // Permissions
        Permission::findOrCreate('notes.view', 'web');
        Permission::findOrCreate('notes.export_excel', 'web');
        Permission::findOrCreate('module.notes_evaluations.access', 'web');
        Permission::findOrCreate('admin.access', 'web');
    }

    private function authUser(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo('notes.view');
        $user->givePermissionTo('notes.export_excel');
        $user->givePermissionTo('module.notes_evaluations.access');
        $user->givePermissionTo('admin.access');
        $this->actingAs($user);

        return $user;
    }

    private function buildContext(): array
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => 1]);
        $classe = ESBTPClasse::factory()->create();
        $matiere = ESBTPMatiere::factory()->create();

        $eval1 = ESBTPEvaluation::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $annee->id,
            'is_published' => 1,
            'bareme' => 20,
            'coefficient' => 1,
            'titre' => 'Devoir 1',
            // L'export ordonne les colonnes par date : sans date fixée, la
            // fabrique en tire une au hasard et l'ordre des en-têtes varie.
            'date_evaluation' => '2026-10-01',
        ]);

        $eval2 = ESBTPEvaluation::factory()->create([
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'periode' => 'semestre1',
            'annee_universitaire_id' => $annee->id,
            'is_published' => 1,
            'bareme' => 30,
            'coefficient' => 2,
            'titre' => 'Examen 1',
            'date_evaluation' => '2026-11-01',
        ]);

        return compact('annee', 'classe', 'matiere', 'eval1', 'eval2');
    }

    private function makeStudent(int $classeId, int $anneeId, string $matricule = 'STU001'): ESBTPEtudiant
    {
        $etudiant = ESBTPEtudiant::factory()->create([
            'matricule' => $matricule,
            'nom' => 'NOM',
            'prenoms' => 'Prenom',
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

    public function test_it_exports_classe_matiere_to_excel(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $student = $this->makeStudent($ctx['classe']->id, $ctx['annee']->id);

        ESBTPNote::create([
            'evaluation_id' => $ctx['eval1']->id,
            'etudiant_id' => $student->id,
            'classe_id' => $ctx['classe']->id,
            'matiere_id' => $ctx['matiere']->id,
            'semestre' => 'semestre1',
            'annee_universitaire' => $ctx['annee']->name,
            'note' => 15,
            'is_absent' => 0,
        ]);

        Excel::fake();

        $response = $this->get(route('esbtp.notes.export-excel', [
            'classe' => $ctx['classe']->id,
            'matiere' => $ctx['matiere']->id,
            'periode' => 'semestre1',
        ]));

        $response->assertOk();
        // Le nom porte un horodatage : on le reconnaît par motif.
        Excel::matchByRegex();
        Excel::assertDownloaded('/^notes_/');
    }

    public function test_notes_view_alone_does_not_allow_export(): void
    {
        $user = $this->authUser();
        $user->revokePermissionTo('notes.export_excel');
        $ctx = $this->buildContext();

        $this->get(route('esbtp.notes.export-excel', [
            'classe' => $ctx['classe']->id,
            'matiere' => $ctx['matiere']->id,
            'periode' => 'semestre1',
        ]))->assertForbidden();
    }

    public function test_export_sans_evaluation_garde_quatre_colonnes_ou_le_choix_explicite(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeStudent($ctx['classe']->id, $ctx['annee']->id);
        $args = [$ctx['classe']->id, $ctx['matiere']->id, 'semestre2', $ctx['annee']->id];
        $export = new NotesClasseMatiereExport(...$args);
        $this->assertSame(4, $export->evaluationsCount());
        $this->assertCount(7, $export->headings());
        $this->assertSame(1, (new NotesClasseMatiereExport(...array_merge($args, [false, 1])))->evaluationsCount());
    }

    public function test_it_includes_correct_headers_with_bareme(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeStudent($ctx['classe']->id, $ctx['annee']->id);

        $export = new NotesClasseMatiereExport(
            $ctx['classe']->id,
            $ctx['matiere']->id,
            'semestre1',
            $ctx['annee']->id
        );

        $this->assertSame(4, $export->evaluationsCount());
        $headings = $export->headings();
        $this->assertSame('Matricule', $headings[0]);
        $this->assertSame('Nom & Prénoms', $headings[1]);
        $this->assertStringContainsString('/20', $headings[2]);  // eval1
        $this->assertStringContainsString('/30', $headings[3]);  // eval2 bareme 30
        $this->assertStringContainsString('×2', $headings[3]);   // eval2 coef 2
        $this->assertSame('Moyenne /20', end($headings));
    }

    public function test_it_returns_422_when_volume_exceeds_5000_cells(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();

        // 1 évaluation existe déjà via buildContext (eval1 + eval2 = 2 évals)
        // Pour dépasser 5000 cellules, créer 2501 étudiants → 2501×2 = 5002
        for ($i = 0; $i < 2501; $i++) {
            $this->makeStudent($ctx['classe']->id, $ctx['annee']->id, 'BULK' . $i);
        }

        $response = $this->get(route('esbtp.notes.export-excel', [
            'classe' => $ctx['classe']->id,
            'matiere' => $ctx['matiere']->id,
            'periode' => 'semestre1',
        ]));

        $response->assertStatus(422);
        $response->assertJsonFragment(['success' => false]);
    }

    public function test_it_throttles_export_at_10_per_minute(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $this->makeStudent($ctx['classe']->id, $ctx['annee']->id);

        Excel::fake();

        // 10 requêtes OK
        for ($i = 0; $i < 10; $i++) {
            $r = $this->get(route('esbtp.notes.export-excel', [
                'classe' => $ctx['classe']->id,
                'matiere' => $ctx['matiere']->id,
                'periode' => 'semestre1',
            ]));
            $this->assertContains($r->getStatusCode(), [200, 429], "Iteration {$i}: status was {$r->getStatusCode()}");
        }

        // 11ème devrait être 429
        $r11 = $this->get(route('esbtp.notes.export-excel', [
            'classe' => $ctx['classe']->id,
            'matiere' => $ctx['matiere']->id,
            'periode' => 'semestre1',
        ]));

        $this->assertSame(429, $r11->getStatusCode(), 'La 11ème requête devrait être throttle 429.');
    }

    public function test_la_fiche_complete_les_colonnes_et_prend_le_gabarit_en_paysage(): void
    {
        $this->authUser();
        $ctx = $this->buildContext(); // deux évaluations existantes
        $this->makeStudent($ctx['classe']->id, $ctx['annee']->id);

        $export = new NotesClasseMatiereExport($ctx['classe']->id, $ctx['matiere']->id, 'semestre1', $ctx['annee']->id, false, 4, 'landscape');
        $this->assertSame(4, $export->evaluationsCount(), 'Deux évaluations existantes + deux colonnes ajoutées.');

        $chemin = tempnam(sys_get_temp_dir(), 'fiche_').'.xlsx';
        file_put_contents($chemin, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($chemin)->getActiveSheet();

        $this->assertSame('__KLASSCI_NOTES_EXPORT__', $sheet->getCell('A1')->getValue());
        $ligne = \App\Domain\Exports\GabaritExcelEtablissement::LIGNES_BANDEAU + 2;
        $this->assertSame('Matricule', $sheet->getCell('A'.$ligne)->getValue());
        $this->assertFalse($sheet->getRowDimension(1)->getVisible(), 'La ligne de métadonnées reste cachée.');
        for ($r = 2; $r < $ligne; $r++) {
            $this->assertTrue($sheet->getRowDimension($r)->getVisible(), "La ligne {$r} du bandeau doit être visible.");
        }
        $this->assertStringStartsWith('Évaluation 3', (string) $sheet->getCell('E'.$ligne)->getValue());
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());

        $meta = json_decode((string) $sheet->getCell('B1')->getValue(), true);
        $this->assertSame('landscape', $meta['orientation']);
        $this->assertCount(2, array_filter($meta['evaluations'], fn ($e) => $e['nouvelle']));
    }

    public function test_import_apres_nouvelle_inscription_laisse_le_nouvel_etudiant_sans_note(): void
    {
        $this->authUser();
        $ctx = $this->buildContext();
        $classe = $ctx['classe']->id;
        $annee = $ctx['annee']->id;
        $args = [$classe, $ctx['matiere']->id, 'semestre1', $annee];
        $initial = $this->makeStudent($classe, $annee, 'STU002');
        $export = new NotesClasseMatiereExport(...$args);
        $xlsx = Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX);

        $nouveau = $this->makeStudent($classe, $annee, 'STU001');
        $service = app(\App\Services\NotesImportService::class);
        $parsed = $service->parseFile(UploadedFile::fake()->createWithContent('notes.xlsx', $xlsx));
        $ligne = array_search($initial->matricule, array_map(fn ($row) => $row[0] ?? null, $parsed['rows']), true);
        $this->assertNotFalse($ligne);
        $parsed['rows'][$ligne][2] = 15;

        $preview = $service->dryRun($parsed, ...$args);
        $this->assertSame([], $preview['errors']);
        $this->assertSame(1, $preview['summary']['will_create']);
        $this->assertSame(['created' => 1, 'updated' => 0, 'errors' => 0], $service->apply($parsed, ...$args));
        $this->assertFalse(ESBTPNote::where('etudiant_id', $nouveau->id)->exists());

        $rows = collect((new NotesClasseMatiereExport(...$args))->array())->keyBy(0);
        $this->assertCount(2, $rows);
        $this->assertSame(15.0, $rows[$initial->matricule][2]);
        $this->assertSame([null, null, null, null, null], array_slice($rows[$nouveau->matricule], 2));
    }
}
