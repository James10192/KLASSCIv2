<?php

namespace Tests\Feature;

use App\Models\ESBTPLMDJury;
use App\Services\LMD\HarmonisationDocuments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class HarmonisationDocumentsTest extends TestCase
{
    private HarmonisationDocuments $docs;

    private ESBTPLMDJury $jury;

    private array $fichiers = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->docs = app(HarmonisationDocuments::class);
        $this->jury = new ESBTPLMDJury(['libelle' => 'Licence', 'classe_id' => 2, 'annee_universitaire_id' => 4]);
        $this->jury->id = 14;
    }

    protected function tearDown(): void
    {
        foreach ($this->fichiers as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function dossiers(int $n): array
    {
        return array_map(fn ($i) => [
            'etudiant_id' => $i, 'code' => 'J-'.$i, 'matricule' => 'MATRICULE-SECRET', 'nom' => 'Nom confidentiel',
            'eligible' => true, 'matieres' => [[
                'semestre' => 1, 'matiere_id' => 21, 'matiere' => '=SUM(A1:A2)', 'ue' => 'Analyse', 'td' => 0,
                'cm' => 9.5, 'tp' => null, 'moyenne' => 5.7,
            ]],
        ], range(1, $n));
    }

    private function saisir(array $dossiers, array $modifications): UploadedFile
    {
        $response = $this->docs->exporter($this->jury, $dossiers, [], [], 'excel', false);
        $source = $this->fichiers[] = $response->getFile()->getPathname();
        $book = IOFactory::load($source);
        $sheet = $book->getActiveSheet();
        $this->assertNull($sheet->getCell('B3')->getValue());
        $this->assertSame('s', $sheet->getCell('E3')->getDataType());
        foreach (range(3, count($dossiers) + 2) as $i) {
            $sheet->fromArray(['oui', 'CM', '0,50', 'ue', 'Séance annuelle'], null, 'L'.$i);
        }
        foreach ($modifications as $coord => $value) {
            if (is_string($value) && str_starts_with($value, '=')) {
                $sheet->setCellValueExplicit($coord, $value, DataType::TYPE_FORMULA);
            } else {
                $sheet->setCellValue($coord, $value);
            }
        }
        $path = $this->fichiers[] = tempnam(sys_get_temp_dir(), 'jury-test');
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();

        return new UploadedFile($path, 'jury.xlsx', null, null, true);
    }

    public function test_classeur_anonyme_de_500_dossiers_trois_erreurs_puis_correction(): void
    {
        $dossiers = $this->dossiers(500);
        $f = $this->saisir($dossiers, ['N4' => 21, 'M18' => 'TP', 'F502' => 1]);
        try {
            $this->docs->importer($this->jury, $f, $dossiers, false);
            $this->fail('Les trois erreurs doivent bloquer le fichier.');
        } catch (ValidationException $e) {
            $errors = $e->errors()['fichier'];
            $this->assertCount(3, $errors);
            $this->assertStringContainsString('ligne 502', $errors[2]);
            $this->assertStringNotContainsString('MATRICULE-SECRET', implode(' ', $errors));
        }
        $ok = $this->saisir($dossiers, []);
        $lignes = $this->docs->importer($this->jury, $ok, $dossiers, false);
        $this->assertCount(500, $lignes);
        $this->assertSame(0.5, $lignes[0]['points']);
        $this->assertSame(500, $lignes[499]['etudiant_id']);
    }

    public function test_refuse_un_changement_apres_export(): void
    {
        $d = $this->dossiers(1);
        $f = $this->saisir($d, []);
        $d[0]['matieres'][0]['cm'] = 10;
        $this->expectException(ValidationException::class);
        $this->docs->importer($this->jury, $f, $d, false);
    }

    public function test_pdf_de_travail_et_annexe(): void
    {
        $dossiers = $this->dossiers(1);
        $annexe = [[
            'id' => 1, 'etudiant_id' => 1, 'statut' => 'valide', 'resultat' => ['matiere' => 'Analyse', 'avant' => 9.5, 'apres' => 10],
            'semestre' => 1, 'composante' => 'cm', 'motif' => 'PV signé', 'points' => 0.50, 'auteur_id' => 2,
            'validateur_id' => 3, 'created_at' => '2026-12-28',
        ]];
        foreach (['pdf', 'annexe'] as $format) {
            $r = $this->docs->exporter($this->jury, $dossiers, $annexe, [], $format, $format === 'annexe');
            $this->assertStringStartsWith('%PDF-', $r->getContent());
        }
    }

    public function test_refuse_les_formules(): void
    {
        $d = $this->dossiers(1);
        $f = $this->saisir($d, ['N3' => '=1+1']);
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('formules');
        $this->docs->importer($this->jury, $f, $d, false);
    }

    public function test_justificatif_prive(): void
    {
        Storage::fake('local');
        $f = UploadedFile::fake()->createWithContent('piece.pdf', "%PDF-1.4\n%%EOF");
        $path = $this->docs->justificatif($this->jury, $f);
        Storage::disk('local')->assertExists($path);
        $this->assertStringStartsWith('jurys/harmonisations/14/', $path);
        $this->assertSame('private', Storage::disk('local')->getVisibility($path));
    }
}
