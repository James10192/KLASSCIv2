<?php

namespace Tests\Feature\Classes;

use App\Domain\Exports\GabaritExcelEtablissement;
use App\Helpers\InstallationHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class ClasseDocumentsVolumeTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_documents_reels_conservent_toutes_les_lignes_sur_150_inscriptions(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        InstallationHelper::flushCachedStatus();
        foreach (['classes.liste_complete.view', 'classes.liste_complete.export'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['name' => '2026-2027', 'is_current' => true]);
        $classes = [];
        foreach (['A' => 120, 'B' => 30] as $suffixe => $effectif) {
            $classe = ESBTPClasse::factory()->create([
                'name' => 'Recette volume '.$suffixe, 'code' => 'VOL-'.$suffixe,
                'annee_universitaire_id' => $annee->id, 'places_totales' => $effectif,
            ]);
            $classes[$suffixe] = $classe;
            $this->inscrire($classe, $annee, $suffixe, $effectif);
        }
        $user = User::factory()->create();
        $user->givePermissionTo('classes.liste_complete.view', 'classes.liste_complete.export');
        $this->actingAs($user);

        $pdf = $this->get(route('esbtp.classes.liste-complete.preview-pdf', $classes['A']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $xlsx = $this->get(route('esbtp.classes.export.listes-completes', ['search' => 'Recette volume']));
        $xlsx->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $xlsx->baseResponse);
        $path = $xlsx->baseResponse->getFile()->getPathname();
        $classeur = IOFactory::createReader('Xlsx')->load($path);
        try {
            $this->assertSame(2, $classeur->getSheetCount());
            $header = GabaritExcelEtablissement::LIGNES_BANDEAU + 1;
            foreach (['A' => 120, 'B' => 30] as $suffixe => $effectif) {
                $sheet = $classeur->getSheet($suffixe === 'A' ? 0 : 1);
                $this->assertSame($header + $effectif, $sheet->getHighestDataRow());
                for ($n = 1; $n <= $effectif; $n++) {
                    $this->assertSame(sprintf('VOL-%s-%03d', $suffixe, $n), $sheet->getCell('B'.($header + $n))->getValue());
                    $this->assertSame('15/09/2026', $sheet->getCell('Q'.($header + $n))->getValue());
                    $this->assertSame($n === 1 ? 'Non renseigné' : 'Abidjan, Cocody', $sheet->getCell('J'.($header + $n))->getValue());
                    $this->assertSame($n === 1 ? 'Non renseigné' : 'perso-'.strtolower(sprintf('VOL-%s-%03d', $suffixe, $n)).'@example.invalid', $sheet->getCell('I'.($header + $n))->getValue());
                }
            }
            if (getenv('CLASSE_PDF_ARTIFACTS') === '1') {
                $dir = storage_path('app/classe-pdf-recette');
                File::ensureDirectoryExists($dir);
                File::put($dir.'/volume.pdf', $pdf->getContent());
                File::copy($path, $dir.'/volume.xlsx');
            }
        } finally {
            $classeur->disconnectWorksheets();
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function inscrire(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, string $suffixe, int $effectif): void
    {
        for ($n = 1; $n <= $effectif; $n++) {
            $matricule = sprintf('VOL-%s-%03d', $suffixe, $n);
            $etudiant = ESBTPEtudiant::factory()->create([
                'matricule' => $matricule, 'nom' => sprintf('DEMO %03d', $n),
                'prenoms' => 'Étudiant fictif', 'sexe' => 'M', 'date_naissance' => '2006-01-01',
                'lieu_naissance' => 'Ville fictive', 'adresse' => 'Adresse fictive',
                'telephone' => '+2250000000000', 'email' => strtolower($matricule).'@example.invalid',
                'ville' => $n === 1 ? null : 'Abidjan', 'commune' => $n === 1 ? null : 'Cocody',
                'email_personnel' => $n === 1 ? null : 'perso-'.strtolower($matricule).'@example.invalid',
            ]);
            ESBTPInscription::factory()->create([
                'etudiant_id' => $etudiant->id, 'classe_id' => $classe->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'annee_universitaire_id' => $annee->id, 'date_inscription' => '2026-09-15',
            ]);
        }
    }
}
