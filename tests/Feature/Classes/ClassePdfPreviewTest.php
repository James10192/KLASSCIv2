<?php

namespace Tests\Feature\Classes;

use App\Helpers\InstallationHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class ClassePdfPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_apercus_natifs_rendent_un_pdf_de_l_annee_courante_sans_droit_export(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        InstallationHelper::flushCachedStatus();

        foreach (['classes.view', 'classes.liste_appel.view', 'classes.liste_complete.view',
            'classes.liste_appel.export', 'classes.liste_complete.export'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-31', 'is_current' => true,
        ]);
        $ancienne = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2025-2026', 'start_date' => '2025-09-01', 'end_date' => '2026-07-31', 'is_current' => false,
        ]);
        $classe = ESBTPClasse::factory()->create(['name' => 'Classe de recette PDF', 'annee_universitaire_id' => $annee->id]);
        foreach ([[$annee, 'DEMORECETTE', 'DEMO-01'], [$ancienne, 'HORSANNEE', 'DEMO-02'], [$annee, 'SANSCOORDONNEES', 'DEMO-03']] as [$periode, $nom, $matricule]) {
            $etudiant = ESBTPEtudiant::factory()->create([
                'nom' => $nom, 'prenoms' => 'Exemple fictif', 'matricule' => $matricule,
                'adresse' => 'ANCIENNEADRESSE', 'telephone' => '+2250000000000', 'email' => strtolower($nom).'@example.invalid',
                'ville' => $nom === 'SANSCOORDONNEES' ? null : 'Abidjan',
                'commune' => $nom === 'SANSCOORDONNEES' ? null : 'Cocody',
                'email_personnel' => $nom === 'SANSCOORDONNEES' ? null : 'perso@example.invalid',
                'user_id' => User::factory()->create(['email' => strtolower($nom).'.login@example.invalid'])->id,
            ]);
            ESBTPInscription::factory()->create([
                'etudiant_id' => $etudiant->id, 'classe_id' => $classe->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'annee_universitaire_id' => $periode->id,
                'date_inscription' => $periode->start_date,
            ]);
        }
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view', 'classes.liste_appel.view', 'classes.liste_complete.view');
        $this->actingAs($user);

        foreach (['liste-appel', 'liste-complete'] as $type) {
            $response = $this->get(route('esbtp.classes.'.$type.'.preview-pdf', $classe));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
            $content = $response->getContent();
            $this->assertIsString($content);
            $this->assertStringStartsWith('%PDF-', $content);
            $this->assertGreaterThan(1000, strlen($content));
            $this->get(route('esbtp.classes.'.$type.'.pdf', $classe))->assertForbidden();

            if (getenv('CLASSE_PDF_ARTIFACTS') === '1') {
                $dir = storage_path('app/classe-pdf-recette');
                File::ensureDirectoryExists($dir);
                File::put($dir.'/'.$type.'.pdf', $content);
            }
        }

        $user->givePermissionTo('classes.liste_appel.export', 'classes.liste_complete.export');
        foreach (['liste-appel', 'liste-complete'] as $type) {
            $response = $this->get(route('esbtp.classes.'.$type.'.pdf', $classe));
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
            if (getenv('CLASSE_PDF_ARTIFACTS') === '1') {
                File::put(storage_path('app/classe-pdf-recette/'.$type.'-export.pdf'), $response->getContent());
            }
        }
    }
}
