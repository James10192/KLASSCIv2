<?php

namespace Tests\Feature\Finances;

use App\Models\ESBTPOrganismeFinanceur;
use App\Models\User;
use App\Services\OrganismesFinanceursService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class OrganismesFinanceursHttpTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([\App\Http\Middleware\CheckInstalled::class, \App\Http\Middleware\EnsureInstalled::class, \App\Http\Middleware\PaywallMiddleware::class]);
    }

    private function agent(array $droits): User
    {
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        foreach ($droits as $droit) {
            $user->givePermissionTo(Permission::findOrCreate('organismes_financeurs.'.$droit, 'web'));
        }

        return $user;
    }

    public function test_lecture_seule_ne_permet_aucune_mutation(): void
    {
        $o = (new OrganismesFinanceursService())->creer(['nom' => 'ONG témoin', 'code' => 'ong_temoin']);
        $this->actingAs($this->agent([]))->get(route('esbtp.organismes-financeurs.index'))->assertForbidden();
        $this->actingAs($this->agent(['view']));
        $this->get(route('esbtp.organismes-financeurs.index', ['q' => 'ong_temoin']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('ONG témoin')->assertDontSee('Archiver</button>', false);
        $this->postJson(route('esbtp.organismes-financeurs.store'), ['nom' => 'X', 'code' => 'x'])->assertForbidden();
        $this->putJson(route('esbtp.organismes-financeurs.update', $o->id), ['nom' => 'X'])->assertForbidden();
        $this->patchJson(route('esbtp.organismes-financeurs.statut', $o->id), ['is_active' => false])->assertForbidden();
        $this->assertSame('ONG témoin', $o->fresh()->nom);
        $this->assertTrue($o->fresh()->is_active);
    }

    public function test_repli_html_preserve_filtres_et_rend_la_page(): void
    {
        $this->actingAs($this->agent(['view', 'create']));
        $filtres = ['q' => 'ong', 'actif' => '1', 'categorie' => 'ONG'];
        $this->post(route('esbtp.organismes-financeurs.store', $filtres), ['nom' => 'ONG HTML', 'code' => 'ong_html', 'categorie' => 'ONG'])
            ->assertRedirect();
        $this->assertDatabaseHas('esbtp_organismes_financeurs', ['code' => 'ong_html', 'categorie' => 'ONG']);
        (new OrganismesFinanceursService())->creer(['nom' => 'ONG autre catégorie', 'code' => 'ong_hors_categorie', 'categorie' => 'Entreprise']);
        $this->get(route('esbtp.organismes-financeurs.index', $filtres))
            ->assertOk()->assertSee('ONG HTML')->assertDontSee('ONG autre catégorie')->assertSee('Ajouter un organisme')->assertSee('au-select-trigger');
    }

    public function test_crud_audite_et_permissions_separees(): void
    {
        config(['audit.enabled' => true]);
        $this->actingAs($this->agent(['view', 'create', 'edit', 'archive']));
        $this->postJson(route('esbtp.organismes-financeurs.store'), ['nom' => 'ONG initiale', 'code' => 'ong_http'])->assertCreated()
            ->assertJsonPath('html', fn (string $html) => str_contains($html, 'ONG initiale') && str_contains($html, 'Archiver</button>'));
        $o = ESBTPOrganismeFinanceur::where('code', 'ong_http')->firstOrFail();
        $this->postJson(route('esbtp.organismes-financeurs.store'), ['nom' => 'Doublon', 'code' => 'ong_http'])->assertUnprocessable();
        $this->putJson(route('esbtp.organismes-financeurs.update', $o->id), ['code' => 'autre'])->assertUnprocessable();
        $this->putJson(route('esbtp.organismes-financeurs.update', $o->id), ['nom' => 'ONG modifiée'])->assertOk();
        $this->patchJson(route('esbtp.organismes-financeurs.statut', $o->id), ['is_active' => false])->assertOk()
            ->assertJsonPath('html', fn (string $html) => str_contains($html, 'Réactiver</button>'));
        $this->get(route('esbtp.organismes-financeurs.index', ['q' => 'ong_http', 'actif' => '0']), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('ONG modifiée');
        $this->assertFalse($o->fresh()->is_active);
        $audit = DB::table('audits')->where('auditable_type', $o->getMorphClass())->where('auditable_id', $o->id)->where('event', 'updated')->get();
        $this->assertTrue($audit->contains(fn ($a) => (json_decode($a->new_values, true)['nom'] ?? null) === 'ONG modifiée'));
        $this->assertTrue($audit->contains(fn ($a) => array_key_exists('is_active', json_decode($a->new_values, true))));
        $this->assertTrue($audit->every(fn ($a) => !array_key_exists('id', json_decode($a->new_values, true))));
    }
}
