<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\User;
use App\Services\LMD\HarmonisationSeance as Seance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class HarmonisationAccesTest extends TestCase
{
    private Role $profil;

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database.default' => 'jury_test',
            'database.connections.jury_test' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'cache.default' => 'array',
        ]);
        $this->withoutMiddleware([CheckInstalled::class, PaywallMiddleware::class,
            UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        DB::statement('CREATE TABLE users(id INTEGER PRIMARY KEY, name TEXT, is_active INTEGER DEFAULT 1, deleted_at TEXT)');
        DB::statement('CREATE TABLE settings(id INTEGER PRIMARY KEY, key TEXT, value TEXT, type TEXT, is_active INTEGER, [group] TEXT, updated_by INTEGER, updated_at TEXT, created_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY, classe_id INTEGER, status TEXT, libelle TEXT, pv_genere_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_jury_membres(id INTEGER PRIMARY KEY, jury_id INTEGER, user_id INTEGER, deleted_at TEXT)');
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        (require database_path('migrations/2026_12_28_155443_create_lmd_harmonisations_tables.php'))->up();
        DB::statement('CREATE TABLE lmd_harmonisation_affectations(jury_id INTEGER, user_id INTEGER, PRIMARY KEY(jury_id,user_id))');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('users')->insert(['id' => 11, 'name' => 'Agent fictif']);
        DB::table('esbtp_lmd_jurys')->insert(['id' => 12, 'classe_id' => 42, 'status' => 'en_cours', 'libelle' => 'L1']);
        DB::table('esbtp_lmd_jury_membres')->insert(['jury_id' => 12, 'user_id' => 11]);
        $this->profil = Role::findOrCreate('Bureau local 83', 'web');
        foreach (['module.lmd.access', 'lmd.harmonisation.view', 'lmd.harmonisation.project'] as $permission) {
            $this->profil->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->agent = User::findOrFail(11);
        $this->agent->assignRole($this->profil);
        $this->actingAs($this->agent);
    }

    private function activer(): void
    {
        DB::table('settings')->insert(['key' => Seance::CLE, 'type' => 'json', 'is_active' => 1, 'value' => '{"active":true}']);
    }

    public function test_routes_protegees_et_desactivation_par_defaut(): void
    {
        $this->assertSame(['active' => false, 'double' => true, 'pv' => true, 'affichage' => 'code'], Seance::options());
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->getName() ?? '', 'harmonisation.')) {
                continue;
            }
            foreach (['auth', 'permission:module.lmd.access', 'paywall', 'permission:lmd.harmonisation.view'] as $garde) {
                $this->assertContains($garde, $route->middleware());
            }
        }
        $this->getJson(route('harmonisation.projection', 12))->assertForbidden();
    }

    public function test_role_renomme_et_retrait_effectif_du_droit_de_projection(): void
    {
        $this->activer();
        $url = route('harmonisation.projection', 12);
        $this->getJson($url)->assertOk()->assertJsonPath('mode', 'pause');
        $this->profil->update(['name' => 'Nouvel intitulé']);
        $this->actingAs($this->agent->fresh());
        $this->getJson($url)->assertOk();
        $this->getJson(route('harmonisation.piece', 12))->assertForbidden();
        $this->getJson(route('harmonisation.export', [12, 'annexe']))->assertForbidden();
        $this->profil->revokePermissionTo('lmd.harmonisation.project');
        $this->actingAs($this->agent->fresh());
        $this->getJson($url)->assertForbidden();
    }

    public function test_piloter_ne_permet_pas_de_modifier_les_notes_ou_de_publier(): void
    {
        $this->activer();
        foreach (['regles', 'pv', 'saisir', 'simuler', 'valider', 'importer', 'emettre', 'annuler'] as $action) {
            $this->postJson(route('harmonisation.'.$action, 12), ['version' => 0])->assertForbidden();
        }
        $this->postJson(route('harmonisation.projeter', 12), ['version' => 0, 'mode' => 'prendre'])->assertOk();
        $this->postJson(route('harmonisation.projeter', 12), ['version' => 0, 'mode' => 'pause'])->assertStatus(409);
        $this->assertDatabaseHas(Seance::TABLE, ['jury_id' => 12, 'pilote' => 11, 'version' => 1]);
        $this->assertDatabaseCount(Seance::LIGNES, 0);
        $this->assertDatabaseCount('esbtp_lmd_jury_membres', 1);
    }

    private function accorder(string ...$actions): void
    {
        foreach ($actions as $action) {
            $this->profil->givePermissionTo(Permission::findOrCreate('lmd.harmonisation.'.$action, 'web'));
        }
        $this->actingAs($this->agent->fresh());
    }

    public function test_activation_configuration_et_pause_depuis_les_routes(): void
    {
        $options = ['active' => true, 'double' => true, 'pv' => true, 'affichage' => 'code'];
        $this->postJson(route('harmonisation.options'), $options)->assertForbidden();
        $this->accorder('configure', 'rules');
        $this->postJson(route('harmonisation.options'), $options)->assertOk();
        $this->assertSame($options, Seance::options());
        $regles = Seance::DEFAUT;
        $regles['groupes'] = [[['champ' => 'moyenne', 'operateur' => '>=', 'valeur' => 9.5]]];
        $regles['mapping'] = ['td' => ['devoir'], 'cm' => ['examen'], 'tp' => []];
        foreach (['max_etudiant' => 1.234, 'max_matiere' => 0.001, 'groupes.0.0.valeur' => 9.999] as $cle => $valeur) {
            $invalide = $regles;
            data_set($invalide, $cle, $valeur);
            $this->postJson(route('harmonisation.regles', 12), ['regles' => $invalide, 'version' => 0])->assertStatus(422);
        }
        $invalide = $regles;
        $invalide['groupes'] = [[['champ' => 'eliminatoire', 'operateur' => '=', 'valeur' => 0.5]]];
        $this->postJson(route('harmonisation.regles', 12), ['regles' => $invalide, 'version' => 0])->assertStatus(422);
        $regles['max_etudiant'] = 1.25;
        $this->postJson(route('harmonisation.regles', 12), ['regles' => $regles, 'version' => 0])->assertOk()->assertJsonPath('version', 1);
        $this->assertEquals($regles, json_decode(DB::table(Seance::TABLE)->where('jury_id', 12)->value('regles'), true));
        $this->postJson(route('harmonisation.projeter', 12), ['version' => 1, 'mode' => 'prendre'])->assertOk()->assertJsonPath('version', 2);
        $this->postJson(route('harmonisation.projeter', 12), ['version' => 1, 'mode' => 'pause'])->assertStatus(409);
        $this->postJson(route('harmonisation.projeter', 12), ['version' => 2, 'mode' => 'pause'])->assertOk()->assertJsonPath('version', 3);
        $this->getJson(route('harmonisation.projection', 12))->assertOk()->assertJsonPath('mode', 'pause');
        $this->postJson(route('harmonisation.valider', 12), ['version' => 3, 'ids' => [99]])->assertForbidden();
        $this->assertDatabaseCount('lmd_harmonisation_journal', 3);
        $this->postJson(route('harmonisation.options'), ['active' => false] + $options)->assertOk();
        $this->assertDatabaseHas(Seance::TABLE, ['jury_id' => 12, 'pilote' => null, 'version' => 4]);
        $this->getJson(route('harmonisation.projection', 12))->assertForbidden();
    }

    public function test_une_identite_revoquee_interrompt_la_diffusion_nominative(): void
    {
        $this->accorder('configure', 'identity');
        $options = ['active' => true, 'double' => true, 'pv' => true, 'affichage' => 'nom'];
        $this->postJson(route('harmonisation.options'), $options)->assertOk();
        $projection = ['mode' => 'tableau', 'dossiers' => [['code' => 'NOM CONFIDENTIEL']], 'ligne' => null, 'libelle' => 'L1'];
        DB::table(Seance::TABLE)->insert(['jury_id' => 12, 'pilote' => 11, 'projection' => json_encode($projection)]);
        $url = route('harmonisation.projection', 12);
        $this->getJson($url)->assertOk()->assertExactJson($projection);
        $this->profil->revokePermissionTo('lmd.harmonisation.identity');
        $this->actingAs($this->agent->fresh());
        $r = $this->getJson($url);
        $this->assertContains($r->status(), [200, 403]);
        $r->assertDontSee('NOM CONFIDENTIEL');
        if ($r->status() === 200) {
            $r->assertJsonPath('mode', 'pause')->assertJsonPath('dossiers', []);
        }
    }

    public function test_transfert_du_pilotage_sans_modifier_le_quorum(): void
    {
        $this->activer();
        DB::table('users')->insert(['id' => 21, 'name' => 'Agent de relève']);
        $releve = User::findOrFail(21);
        $releve->assignRole($this->profil);
        $url = route('harmonisation.projeter', 12);
        $this->postJson($url, ['version' => 0, 'mode' => 'prendre'])->assertOk();
        $this->postJson($url, ['version' => 1, 'mode' => 'ceder', 'user_id' => 21])->assertForbidden();
        DB::table('esbtp_lmd_jury_membres')->insert(['jury_id' => 12, 'user_id' => 21]);
        $this->actingAs($releve);
        $this->postJson($url, ['version' => 1, 'mode' => 'prendre'])->assertStatus(409);
        $this->actingAs($this->agent);
        DB::table(Seance::TABLE)->insert(['jury_id' => 13, 'pilote' => 21, 'projection' => '{}']);
        $this->postJson($url, ['version' => 1, 'mode' => 'ceder', 'user_id' => 21])->assertConflict();
        $this->assertDatabaseHas(Seance::TABLE, ['jury_id' => 13, 'pilote' => 21, 'projection' => '{}']);
        DB::table(Seance::TABLE)->where('jury_id', 13)->delete();
        $this->postJson($url, ['version' => 1, 'mode' => 'ceder', 'user_id' => 21])->assertOk();
        $this->postJson($url, ['version' => 2, 'mode' => 'pause'])->assertForbidden();
        $this->actingAs($releve);
        $this->postJson($url, ['version' => 2, 'mode' => 'pause'])->assertOk();
        $this->assertDatabaseHas(Seance::TABLE, ['jury_id' => 12, 'pilote' => 21, 'version' => 3]);
        $this->assertDatabaseCount('esbtp_lmd_jury_membres', 2);
    }

    public function test_le_droit_de_projection_seul_ne_contourne_pas_le_module(): void
    {
        $this->activer();
        $this->profil->revokePermissionTo('module.lmd.access');
        $this->actingAs($this->agent->fresh());
        $this->getJson(route('harmonisation.projection', 12))->assertForbidden();
    }

    public function test_jury_hors_perimetre_rejete(): void
    {
        $this->activer();
        DB::table('esbtp_lmd_jury_membres')->delete();
        $this->getJson(route('harmonisation.projection', 12))->assertForbidden();
    }

    public function test_desactiver_le_pilote_masque_immediatement_lecran_de_salle(): void
    {
        $this->activer();
        DB::table('users')->insert(['id' => 21, 'name' => 'Pilotage']);
        DB::table('esbtp_lmd_jury_membres')->insert(['jury_id' => 12, 'user_id' => 21]);
        User::findOrFail(21)->assignRole($this->profil);
        DB::table(Seance::TABLE)->insert(['jury_id' => 12, 'pilote' => 21, 'projection' => json_encode(['mode' => 'tableau', 'dossiers' => [['code' => 'A']]])]);
        $url = route('harmonisation.projection', 12);
        $this->getJson($url)->assertJsonPath('mode', 'tableau');
        DB::table('users')->where('id', 21)->update(['is_active' => 0]);
        $this->getJson($url)->assertJsonPath('mode', 'pause')->assertJsonPath('dossiers', []);
    }

    public function test_projection_anonyme_sans_identite_vote_motif_ou_jeton(): void
    {
        $this->activer();
        $prive = ['etudiant_id' => 41, 'nom' => 'Nom caché', 'matricule' => 'SECRET', 'motif' => 'confidentiel', 'vote' => 'unanime', 'jeton' => 'prive'];
        $d = Seance::publicDossier($prive + ['code' => 'J-XYZ', 'credits' => 30], 'code');
        $l = Seance::publicLigne($prive + ['composante' => 'td', 'resultat' => $prive + ['points' => 1]]);
        $this->assertSame(['code' => 'J-XYZ', 'credits' => 30], $d);
        $this->assertSame(['composante' => 'td', 'resultat' => ['points' => 1]], $l);
        $projection = ['mode' => 'dossier', 'dossiers' => [$d], 'ligne' => $l, 'libelle' => 'L1'];
        DB::table(Seance::TABLE)->insert(['jury_id' => 12, 'pilote' => 11, 'projection' => json_encode($projection)]);
        $this->getJson(route('harmonisation.projection', 12))->assertOk()->assertExactJson($projection);
        DB::table('esbtp_lmd_jurys')->update(['pv_genere_at' => now()]);
        $this->getJson(route('harmonisation.projection', 12))->assertOk()->assertJsonPath('mode', 'pause')->assertJsonPath('dossiers', []);
    }
}
