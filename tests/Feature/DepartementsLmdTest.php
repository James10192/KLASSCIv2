<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\ContractExpiryMiddleware;
use App\Http\Middleware\FirstSchoolVisit;
use App\Http\Middleware\PaywallMiddleware;
use App\Http\Middleware\UpdateLastLogin;
use App\Models\ESBTPLMDJury;
use App\Models\User;
use App\Services\LMD\Departements;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DepartementsLmdTest extends TestCase
{
    private User $agent;

    private User $gestion;

    private array $payload;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'dep_test', 'database.connections.dep_test' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->withoutMiddleware([CheckInstalled::class, PaywallMiddleware::class, UpdateLastLogin::class, FirstSchoolVisit::class, ContractExpiryMiddleware::class]);
        DB::statement('CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT,is_active INTEGER DEFAULT 1,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_annee_universitaires(id INTEGER PRIMARY KEY,name TEXT,is_current INTEGER,start_date TEXT,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_domaines(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_mentions(id INTEGER PRIMARY KEY,name TEXT,domaine_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_parcours(id INTEGER PRIMARY KEY,name TEXT,mention_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,annee_universitaire_id INTEGER,systeme_academique TEXT,parcours_id INTEGER,deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,status TEXT,deleted_at TEXT)');
        require_once database_path('migrations/2023_01_01_000000_create_permission_tables.php');
        (new \CreatePermissionTables)->up();
        (require database_path('migrations/2026_12_28_163000_create_lmd_departements.php'))->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        DB::statement("INSERT INTO users(id,name) VALUES(1,'Camille'),(2,'Alex')");
        DB::statement("INSERT INTO esbtp_annee_universitaires VALUES(1,'2026',1,NULL,NULL),(2,'2027',0,NULL,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_domaines VALUES(1,'Sciences',NULL)");
        DB::statement("INSERT INTO esbtp_lmd_mentions VALUES(1,'Info',1,NULL),(2,'Maths',1,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_parcours VALUES(1,'IA',1,NULL),(2,'Logiciel',1,NULL),(3,'Analyse',2,NULL)");
        DB::statement("INSERT INTO esbtp_classes VALUES(1,'IA L1',1,'LMD',1,NULL),(2,'Logiciel L1',1,'LMD',2,NULL),(3,'Analyse L2',1,'LMD',3,NULL),(4,'Autre',1,'LMD',NULL,NULL),(5,'BTS',1,'BTS',3,NULL),(6,'Futur',2,'LMD',3,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_jurys VALUES(1,1,1,'en_cours',NULL),(2,2,1,'preparation',NULL)");
        $this->gestion = User::findOrFail(1);
        $this->agent = User::findOrFail(2);
        foreach (['module.lmd.access', 'lmd.departements.view', 'lmd.departements.manage', 'lmd.departements.assign'] as $i => $nom) {
            $p = Permission::findOrCreate($nom, 'web');
            $this->gestion->givePermissionTo($p);
            if ($i < 2) {
                $this->agent->givePermissionTo($p);
            }
        }
        $this->actingAs($this->gestion);
        $this->url = route('departements.enregistrer');
        $this->payload = ['actif' => true, 'annee' => 1, 'version' => 0, 'departements' => [
            ['nom' => 'Scientifique', 'code' => 'S', 'archive' => false, 'origine' => null, 'regles' => [['type' => 'domaine', 'id' => 1, 'exclure' => false], ['type' => 'parcours', 'id' => 1, 'exclure' => false]], 'responsables' => [['id' => 2, 'usages' => ['jurys', 'pedagogie']]]],
            ['nom' => 'Numérique', 'code' => 'N', 'archive' => false, 'origine' => null, 'regles' => [['type' => 'mention', 'id' => 1, 'exclure' => false]], 'responsables' => []],
        ]];
    }

    public function test_les_annees_homonymes_restent_distinctes_sans_renommer_les_donnees(): void
    {
        DB::statement("INSERT INTO esbtp_annee_universitaires VALUES(3,'2027',0,'2026-10-01',NULL)");
        $etat = $this->getJson(route('departements.etat'))->assertOk()->json();
        $this->assertSame(1, $etat['annee']);
        $this->assertSame(['2026', '2027 · début le 01/10/2026 (n° 3)', '2027 · début non renseigné (n° 2)'], array_column($etat['annees'], 'nom'));
        $this->assertSame(2, DB::table('esbtp_annee_universitaires')->where('name', '2027')->count());
    }

    public function test_diagnostic_des_inscriptions_interannuelles_sans_donnees_individuelles(): void
    {
        DB::statement('CREATE TABLE esbtp_inscriptions(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,etudiant_id INTEGER,status TEXT,deleted_at TEXT)');
        DB::statement("INSERT INTO esbtp_annee_universitaires VALUES(3,'2025',0,NULL,NULL)");
        $inscriptions = [];
        // 7 classes et 216 inscriptions sur un parcours, 6 classes et 75 sur l’autre.
        foreach ([30, 30, 30, 30, 30, 30, 36, 12, 12, 12, 12, 12, 15] as $i => $effectif) {
            DB::table('esbtp_classes')->insert([
                'id' => 100 + $i, 'name' => "Classe fictive $i", 'systeme_academique' => 'LMD',
                'parcours_id' => $i < 7 ? 1 : 2, 'annee_universitaire_id' => 3,
            ]);
            for ($j = 0; $j < $effectif; $j++) {
                $inscriptions[] = [
                    'etudiant_id' => count($inscriptions) + 1, 'classe_id' => 100 + $i,
                    'annee_universitaire_id' => 1, 'status' => 'active',
                ];
            }
        }
        foreach (array_chunk($inscriptions, 100) as $lot) {
            DB::table('esbtp_inscriptions')->insert($lot);
        }
        DB::statement("INSERT INTO esbtp_inscriptions(classe_id,annee_universitaire_id,etudiant_id,status,deleted_at)
            VALUES(100,1,1,'active',NULL),(100,1,292,'en_attente',NULL),(100,1,293,'active','2026-01-01'),
                  (100,3,294,'active',NULL),(1,1,295,'active',NULL),(5,1,296,'active',NULL)");

        DB::statement('CREATE TABLE esbtp_etudiants(id INTEGER PRIMARY KEY,deleted_at TEXT)');
        DB::statement('INSERT INTO esbtp_etudiants(id) SELECT DISTINCT etudiant_id FROM esbtp_inscriptions');
        $url = route('departements.etat');
        $diagnostic = $this->getJson($url)->assertOk()->assertJsonPath('diagnostic.total', 291)
            ->assertJsonCount(13, 'diagnostic.classes')->json('diagnostic');
        $this->assertSame(['id' => 100, 'nom' => 'Classe fictive 0', 'parcours' => 'IA', 'origine' => '2025', 'effectif' => 30], $diagnostic['classes'][0]);
        $this->assertSame(216, collect($diagnostic['classes'])->where('parcours', 'IA')->sum('effectif'));
        $this->getJson($url.'?annee=3')->assertOk()->assertJsonPath('diagnostic', ['total' => 0, 'classes' => []]);
        $this->actingAs($this->agent)->getJson($url)->assertOk()->assertJsonMissingPath('diagnostic');
        $this->gestion->revokePermissionTo('lmd.departements.manage');
        $this->actingAs($this->gestion)->getJson($url)->assertOk()->assertJsonMissingPath('diagnostic');
        $this->assertDatabaseCount('esbtp_inscriptions', 297);
        $this->assertDatabaseCount('lmd_departement_journal', 0);
    }

    private function enregistrer(array $data): array
    {
        $this->postJson($this->url, ['confirmer' => false] + $data)->assertOk();

        return $this->postJson($this->url, ['confirmer' => true] + $data)->assertOk()->json();
    }

    public function test_apercu_explique_les_erreurs_sans_exposer_les_cles_techniques(): void
    {
        $data = ['confirmer' => false] + $this->payload;
        $data['departements'][0]['nom'] = '';
        $data['departements'][0]['code'] = '';
        $data['departements'][0]['responsables'][0]['usages'] = [];
        $data['departements'][1]['regles'][0]['type'] = 'inconnu';
        $errors = $this->postJson($this->url, $data)->assertUnprocessable()->json('errors');

        $this->assertSame('Saisissez le nom du département n° 1.', $errors['departements.0.nom'][0]);
        $this->assertSame('Saisissez le code du département n° 1.', $errors['departements.0.code'][0]);
        $this->assertStringContainsString('responsable n° 1 du département n° 1', $errors['departements.0.responsables.0.usages'][0]);
        $this->assertStringContainsString('rattachement n° 1 du département n° 2', $errors['departements.1.regles.0.type'][0]);
        $this->assertDatabaseCount('lmd_departement_journal', 0);
    }

    public function test_apercu_signale_les_doublons_et_limites_de_longueur(): void
    {
        $data = ['confirmer' => false] + $this->payload;
        $data['departements'][1]['nom'] = 'scientifique';
        $data['departements'][1]['code'] = str_repeat('A', 41);
        $errors = $this->postJson($this->url, $data)->assertUnprocessable()->json('errors');

        $this->assertSame('Choisissez un nom unique pour le département n° 2.', $errors['departements.1.nom'][0]);
        $this->assertSame('Limitez le code du département n° 2 à 40 caractères.', $errors['departements.1.code'][0]);
        $this->assertDatabaseCount('lmd_departements', 0);
    }

    public function test_retrait_suspend_la_projection_sans_toucher_aux_autres_annees(): void
    {
        (require database_path('migrations/2026_12_28_155443_create_lmd_harmonisations_tables.php'))->up();
        $etat = $this->enregistrer($this->payload);
        DB::statement("INSERT INTO esbtp_lmd_jurys VALUES(3,3,2,'en_cours',NULL)");
        foreach ([1, 3] as $id) {
            DB::table('lmd_harmonisation_seances')->insert(['jury_id' => $id, 'pilote' => 2, 'projection' => '{}', 'version' => 8]);
        }
        $etat['departements'][0]['responsables'] = [];
        $this->enregistrer($etat);
        $this->assertDatabaseHas('lmd_harmonisation_seances', ['jury_id' => 1, 'pilote' => null, 'projection' => null, 'version' => 9]);
        $this->assertDatabaseHas('lmd_harmonisation_seances', ['jury_id' => 3, 'pilote' => 2, 'projection' => '{}', 'version' => 8]);
    }

    public function test_les_branches_incompletes_conservent_les_rattachements_et_le_perimetre_des_jurys(): void
    {
        $this->enregistrer($this->payload);
        DB::statement('UPDATE esbtp_lmd_mentions SET domaine_id = NULL WHERE id = 1');
        DB::statement('UPDATE esbtp_lmd_parcours SET mention_id = NULL WHERE id = 1');
        DB::statement("INSERT INTO esbtp_classes VALUES(7,'IA L2',1,'LMD',1,NULL),(8,'Disparu',1,'LMD',99,NULL)");

        $etat = $this->getJson(route('departements.etat'))->assertOk()->json();
        self::assertEqualsCanonicalizing([4, 8], array_column($etat['sans_parcours'], 'id'));
        self::assertEqualsCanonicalizing([1, 2, 3, 7], array_column($etat['rattachements'], 'classe_id'));
        $horsDomaine = $etat['domaines'][1];
        self::assertNull($horsDomaine['id']);
        self::assertNull($horsDomaine['mentions'][0]['id']);
        self::assertSame([1, 7], array_column($horsDomaine['mentions'][0]['parcours'][0]['classes'], 'id'));
        self::assertSame(1, $horsDomaine['mentions'][1]['id']);
        self::assertSame([2], array_column($horsDomaine['mentions'][1]['parcours'][0]['classes'], 'id'));
        $this->postJson($this->url, ['confirmer' => false] + $etat)->assertOk();
        $etat['departements'][0]['regles'][] = ['type' => 'domaine', 'id' => null, 'exclure' => false];
        $this->postJson($this->url, ['confirmer' => false] + $etat)->assertUnprocessable();

        $this->actingAs($this->agent);
        $visible = $this->getJson(route('departements.etat'))->assertOk()->assertDontSee('Logiciel')->json();
        $ids = app(Departements::class)->idsClasses($this->agent, 'jurys');
        self::assertEqualsCanonicalizing([1, 3, 7], $ids);
        self::assertEqualsCanonicalizing($ids, array_column($visible['rattachements'], 'classe_id'));
        self::assertCount(1, $visible['domaines'][1]['mentions']);
        self::assertSame([], $visible['sans_parcours']);
    }

    public function test_herite_et_restreint_les_usages_par_annee(): void
    {
        $this->postJson($this->url, ['confirmer' => true] + $this->payload)->assertConflict();
        $etat = $this->enregistrer($this->payload);
        self::assertCount(3, $etat['rattachements']);
        self::assertCount(1, $etat['sans_parcours']);
        $service = app(Departements::class);
        self::assertEqualsCanonicalizing([1, 3], $service->idsClasses($this->agent, 'pedagogie'));
        self::assertSame([], $service->idsClasses($this->agent, 'resultats'));
        DB::statement("INSERT INTO esbtp_lmd_parcours VALUES(4,'Stat',2,NULL)");
        DB::statement("INSERT INTO esbtp_classes VALUES(7,'Stat L2',1,'LMD',4,NULL)");
        self::assertEqualsCanonicalizing([1, 3, 7], $service->idsClasses($this->agent, 'jurys'));
        $this->actingAs($this->agent);
        $this->getJson(route('departements.etat'))->assertOk()->assertJsonCount(1, 'departements')->assertDontSee('Logiciel L1');
        $this->postJson($this->url, ['confirmer' => false] + $etat)->assertForbidden();
        $this->getJson(route('departements.personnes', ['q' => 'Ca']))->assertForbidden();
        $this->actingAs($this->gestion);
        $etat['departements'][0]['responsables'] = [];
        $this->enregistrer($etat);
        self::assertSame([], $service->idsClasses($this->agent, 'jurys'));
        $this->postJson($this->url, ['confirmer' => true] + $etat)->assertConflict();
    }

    public function test_gel_et_exclusions(): void
    {
        $etat = $this->enregistrer($this->payload);
        $etat['departements'][0]['regles'][1]['exclure'] = true;
        $etat['departements'][0]['nom'] = 'Sciences appliquées';
        $etat = $this->enregistrer($etat);
        $service = app(Departements::class);
        $carte = $service->carte(ESBTPLMDJury::all());
        self::assertTrue($carte[1]['fige']);
        self::assertSame('Scientifique', $carte[1]['nom']);
        self::assertSame('Numérique', $carte[2]['nom']);
        self::assertSame([3], $service->idsClasses($this->agent, 'jurys'));
        $etat['actif'] = false;
        $this->enregistrer($etat);
        self::assertSame([], $service->carte(ESBTPLMDJury::all()));
        self::assertSame([], $service->idsAutorises($this->agent));
        $this->assertDatabaseCount('lmd_departement_journal', 3);
    }

    public function test_conflit_et_separation_des_permissions(): void
    {
        $p = $this->payload;
        $p['departements'][1]['regles'][] = $p['departements'][0]['regles'][0];
        $this->postJson($this->url, ['confirmer' => false] + $p)->assertUnprocessable();
        $this->gestion->revokePermissionTo('lmd.departements.assign');
        $this->actingAs($this->gestion->fresh());
        $this->postJson($this->url, ['confirmer' => false] + $this->payload)->assertForbidden();
        $this->assertDatabaseCount('lmd_departements', 0);
    }

    public function test_responsables_multiples_et_reprise_sans_transfert_implicite(): void
    {
        $p = $this->payload;
        $p['departements'][0]['responsables'][] = ['id' => 1, 'usages' => ['resultats']];
        $etat = $this->enregistrer($p);
        $service = app(Departements::class);
        self::assertEqualsCanonicalizing([1, 3], $service->idsClasses($this->gestion, 'resultats'));
        self::assertSame([], $service->idsClasses($this->gestion, 'jurys'));
        $copie = $p;
        $copie['annee'] = 2;
        $copie['departements'][0]['responsables'] = [];
        $suivant = $this->enregistrer($copie);
        self::assertNotSame($suivant['departements'][0]['id'], $etat['departements'][0]['id']);
        self::assertEqualsCanonicalizing([1, 3], $service->idsClasses($this->agent, 'jurys'));
        $etat['departements'][0]['archive'] = true;
        $this->enregistrer($etat);
        self::assertSame([], $service->idsAutorises($this->agent));
    }

    public function test_confirmer_refuse_une_modification_apres_apercu_et_l_affectation_seule_ne_modifie_pas_le_perimetre(): void
    {
        $p = $this->payload;
        $this->postJson($this->url, ['confirmer' => false] + $p)->assertOk();
        $p['departements'][0]['code'] = 'S2';
        $this->postJson($this->url, ['confirmer' => true] + $p)->assertConflict();
        $etat = $this->enregistrer($p);
        $this->gestion->revokePermissionTo('lmd.departements.manage');
        $this->actingAs($this->gestion->fresh());
        $etat['departements'][0]['responsables'] = [];
        $etat = $this->enregistrer($etat);
        $etat['departements'][0]['regles'] = [];
        $this->postJson($this->url, ['confirmer' => false] + $etat)->assertForbidden();
        $this->assertDatabaseCount('lmd_departement_journal', 2);
    }

    public function test_apercu_distingue_transfert_retrait_et_renommage_sans_relire_les_classes(): void
    {
        $etat = $this->enregistrer($this->payload);
        $etat['departements'][0]['nom'] = 'Sciences appliquées';
        $etat['departements'][0]['regles'][1]['exclure'] = true;
        $etat['departements'][0]['regles'][] = ['type' => 'parcours', 'id' => 2, 'exclure' => true];
        $etat['departements'][1]['regles'][] = ['type' => 'parcours', 'id' => 2, 'exclure' => true];
        DB::enableQueryLog();
        $apercu = $this->postJson($this->url, ['confirmer' => false] + $etat)->assertOk()
            ->assertJsonPath('sans_rattachement', 2)->assertJsonPath('modifications.0.motifs', ['Nom', 'Formations'])->json('changements');
        $lectures = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "esbtp_classes"'));
        DB::disableQueryLog();
        // L’arbre et l’aperçu partagent le même chargement. Une seconde lecture borne les jurys à figer.
        $this->assertLessThanOrEqual(2, $lectures->count());
        $actions = array_column($apercu, 'action', 'classe_id');
        $this->assertCount(3, $actions);
        $this->assertSame('Transfert', $actions[1]);
        $this->assertSame('Retrait', $actions[2]);
        $this->assertSame('Renommage', $actions[3]);
        $this->assertDatabaseCount('lmd_departement_journal', 1);
        DB::statement("INSERT INTO esbtp_classes VALUES(9,'À vérifier',1,'LMD',NULL,NULL)");
        $this->postJson($this->url, ['confirmer' => true] + $etat)->assertConflict();
        $this->assertDatabaseCount('lmd_departement_journal', 1);
    }

    public function test_deux_ensembles_et_formation_externe_sans_confondre_les_annees(): void
    {
        DB::statement("INSERT INTO esbtp_lmd_domaines VALUES(2,'Lettres',NULL)");
        DB::statement("INSERT INTO esbtp_lmd_mentions VALUES(3,'Langues',2,NULL)");
        DB::statement("INSERT INTO esbtp_lmd_parcours VALUES(4,'Anglais',3,NULL)");
        DB::statement("INSERT INTO esbtp_classes VALUES(7,'Anglais L1',1,'LMD',4,NULL)");
        $p = $this->payload;
        $p['departements'][1]['nom'] = 'Littéraire';
        $p['departements'][1]['regles'][] = ['type' => 'domaine', 'id' => 2, 'exclure' => false];
        $etat = $this->enregistrer($p);
        $carte = array_column($etat['rattachements'], 'departement_id', 'classe_id');
        $this->assertCount(4, $carte);
        $this->assertSame($carte[7], $carte[2]);
        $this->assertNotSame($carte[7], $carte[1]);
        $this->actingAs($this->agent);
        $this->getJson(route('departements.etat'))->assertOk()->assertDontSee('Anglais')->assertDontSee('Littéraire');
        $this->getJson(route('departements.etat', ['annee' => 2]))->assertOk()->assertJsonCount(0, 'rattachements');
    }
}
