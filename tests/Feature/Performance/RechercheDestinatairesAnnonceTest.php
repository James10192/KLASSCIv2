<?php

namespace Tests\Feature\Performance;

use App\Http\Controllers\ESBTPAnnonceController;
use App\Models\ESBTPAnnonce;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\Annonces\RechercheDestinatairesAnnonce;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RechercheDestinatairesAnnonceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        Role::findOrCreate('superAdmin', 'web');
        foreach (['admin.access', 'annonces.view', 'annonces.create', 'annonces.edit'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        ESBTPAnneeUniversitaire::flushCurrentCache();
    }

    private function inscrire(ESBTPEtudiant $etudiant, ESBTPAnneeUniversitaire $annee, ESBTPClasse $classe): void
    {
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id, 'annee_universitaire_id' => $annee->id,
            'classe_id' => $classe->id, 'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
        ]);
    }

    public function test_recherche_bornee_sans_count_et_permissions_effectives(): void
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $archive = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        ESBTPAnneeUniversitaire::flushCurrentCache();
        $classe = ESBTPClasse::factory()->create();
        $autre = ESBTPClasse::factory()->create();
        $ids = [];
        for ($i = 0; $i < 33; $i++) {
            $etudiant = ESBTPEtudiant::factory()->create(['nom' => 'RechercheAnnonce', 'prenoms' => sprintf('Eleve%02d', $i)]);
            $this->inscrire($etudiant, $annee, $classe);
            $ids[] = $etudiant->id;
        }
        $historique = ESBTPEtudiant::factory()->create(['nom' => 'RechercheAnnonce']);
        $this->inscrire($historique, $archive, $classe);
        $horsClasse = ESBTPEtudiant::factory()->create(['nom' => 'RechercheAnnonce']);
        $this->inscrire($horsClasse, $annee, $autre);
        $supprime = ESBTPEtudiant::factory()->create(['nom' => 'RechercheAnnonce']);
        $this->inscrire($supprime, $annee, $classe);
        $supprime->delete();

        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', 'annonces.view']);
        $this->actingAs($user);
        $url = route('esbtp.annonces.destinataires.recherche', [
            'q' => 'RechercheAnnonce', 'classe_id' => $classe->id,
        ]);
        $this->getJson($url)->assertForbidden();

        $user->givePermissionTo('annonces.create');
        $first = $this->getJson($url)->assertOk()->assertJsonCount(30, 'data')
            ->assertJsonPath('next_page', 2)->assertHeader('Cache-Control', 'no-store, private');
        $second = $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('next_page', null);
        $this->assertSame($ids, array_merge(array_column($first->json('data'), 'id'), array_column($second->json('data'), 'id')));
        $this->assertSame(['id', 'label', 'current_year'], array_keys($first->json('data.0')));
        $this->getJson($url.'&page=1001')->assertUnprocessable();
        $this->getJson(route('esbtp.annonces.destinataires.recherche', ['q' => '%_']))->assertOk()->assertJsonCount(0, 'data');

        $service = app(RechercheDestinatairesAnnonce::class);
        ESBTPAnneeUniversitaire::getCurrent(); // warm reference, pas un cache de données étudiant
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page = $service->rechercher('RechercheAnnonce', $classe->id, 1);
            $sql = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(1, $sql);
        $this->assertCount(30, $page->items());
        $this->assertStringNotContainsString('count(', strtolower($sql[0]['query']));
    }

    public function test_create_vide_et_edit_conserve_les_destinataires_historiques(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $etudiant = ESBTPEtudiant::factory()->create();
        $autre = ESBTPEtudiant::factory()->create();

        $annonce = ESBTPAnnonce::create([
            'titre' => 'Brouillon', 'contenu' => 'Test', 'type' => 'etudiant',
            'is_published' => false, 'date_publication' => now(),
            'date_expiration' => now()->addDays(2), 'priorite' => 0, 'created_by' => $user->id,
        ]);
        $annonce->etudiants()->attach($etudiant->id);
        $controller = app(ESBTPAnnonceController::class);

        $this->assertCount(0, $controller->create()->getData()['etudiants']);
        $edit = $controller->edit($annonce)->getData()['etudiants'];
        $this->assertSame([$etudiant->id], $edit->modelKeys());
        $this->assertFalse((bool) $edit->first()->current_year);
        $this->assertNotContains($autre->id, $edit->modelKeys());
    }

    public function test_repli_html_applique_la_selection_sans_creer_d_annonce(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', 'annonces.create']);
        $this->actingAs($user);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        ESBTPAnneeUniversitaire::flushCurrentCache();
        $classe = ESBTPClasse::factory()->create();
        $etudiant = ESBTPEtudiant::factory()->create(['nom' => 'RepliAnnonce']);
        $this->inscrire($etudiant, $annee, $classe);
        $ancien = ESBTPEtudiant::factory()->create();
        $avant = ESBTPAnnonce::count();
        $params = ['retour' => 'create', 'selected' => [$ancien->id], 'q' => 'RepliAnnonce'];
        $this->get(route('esbtp.annonces.destinataires.recherche', $params))
            ->assertOk()->assertViewIs('esbtp.annonces.destinataires-repli')
            ->assertSee('RepliAnnonce')->assertSee('Appliquer la sélection');

        $destination = route('esbtp.annonces.create', [
            'selection_repli' => '1', 'destinataires' => [$etudiant->id],
        ]);
        $this->get(route('esbtp.annonces.destinataires.recherche', $params + [
            'ajouter' => [$etudiant->id], 'retirer' => [$ancien->id], 'action' => 'retour',
        ]))->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertViewHas('etudiants',
            fn ($selection) => $selection->modelKeys() === [$etudiant->id]);
        $this->assertSame($avant, ESBTPAnnonce::count());
    }
}
