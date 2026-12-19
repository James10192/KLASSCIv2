<?php

namespace Tests\Feature\Bulletins;

use App\Http\Controllers\ESBTPBulletinController;
use App\Http\Controllers\ESBTPStudentBulletinController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\BulletinService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DiffusionBulletinEtudiantTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private ESBTPBulletin $bulletin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('etudiant', 'web');
        Permission::findOrCreate('bulletins.view_own', 'web');
        $this->user = User::factory()->create()->assignRole('etudiant')->givePermissionTo('bulletins.view_own');
        $this->actingAs($this->user);
        $etudiant = ESBTPEtudiant::factory()->create(['user_id' => $this->user->id]);
        $annee = ESBTPAnneeUniversitaire::where('is_current', true)->first()
            ?? ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $classe = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $dossier = [
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $annee->id,
        ];
        ESBTPInscription::factory()->create($dossier + [
            'status' => 'active', 'created_by' => $this->user->id,
            'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
        ]);
        $this->bulletin = ESBTPBulletin::factory()->create($dossier + ['is_published' => false]);
    }

    public function test_liste_et_detail_suivent_la_publication_et_le_retrait(): void
    {
        $service = $this->mock(BulletinService::class);
        $service->shouldReceive('genererDonneesBulletin')->twice()->andReturn([
            'moyenneAvecAssiduite' => 13, 'rang' => 2, 'effectif' => 15, 'appreciation' => 'Bien',
        ]);
        $service->shouldReceive('prepareLogoBase64')->once()->andReturn(null);
        $service->shouldReceive('getBulletinTemplateView')->once()->andReturn('esbtp.bulletins.mon-bulletin');
        $controller = app(ESBTPStudentBulletinController::class);
        foreach ([false, true, false] as $publie) {
            $this->bulletin->update(['is_published' => $publie]);
            $liste = $controller->studentBulletins()->getData();
            $this->assertSame($publie ? [$this->bulletin->id] : [], $liste['bulletins']->modelKeys());
            $this->assertFalse($liste['peutImprimer']);
            $this->assertSame($publie, $this->user->can('view', $this->bulletin));
            $detail = $controller->showStudentBulletin($this->bulletin->id);
            if ($publie) {
                $this->assertSame(13, $detail->getData()['moyenneAvecAssiduite']);
            } else {
                $this->assertSame(route('esbtp.mon-bulletin.index'), $detail->getTargetUrl());
            }
        }
    }

    public function test_les_deux_entrees_pdf_refusent_un_brouillon_avant_tout_calcul(): void
    {
        $controller = app(ESBTPBulletinController::class);
        foreach (['previewPDF', 'genererPDF'] as $action) {
            try {
                $controller->{$action}($this->bulletin);
                $this->fail('Bulletin en attente accessible par '.$action);
            } catch (AuthorizationException $exception) {
                $this->assertFalse($this->user->can('download', $this->bulletin));
            }
        }
    }

    public function test_publication_reservee_au_destinataire_et_brouillon_accessible_a_la_direction(): void
    {
        Permission::findOrCreate('bulletins.view', 'web');
        $direction = User::factory()->create()->givePermissionTo('bulletins.view');
        $this->assertTrue($direction->can('view', $this->bulletin));
        $this->bulletin->update(['is_published' => true]);
        $autre = User::factory()->create()->givePermissionTo('bulletins.view_own');
        $this->assertFalse($autre->can('view', $this->bulletin));
        $this->assertFalse($autre->can('download', $this->bulletin));
    }
}
