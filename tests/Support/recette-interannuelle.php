<?php

use App\Http\Controllers\DepartementsLmdController;
use App\Http\Controllers\HarmonisationController;
use App\Http\Controllers\SuiviDepartementController;
use App\Models\ESBTPLMDJury;
use App\Models\User;
use App\Services\JuryDeliberationService;
use App\Services\LMD\Departements;
use App\Services\LMD\HarmonisationCalcul;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\PerimetreJury;
use App\Services\LMDBulletinService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Recette autonome, sans serveur HTTP, sans compte ni connexion de l'établissement.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
foreach (['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array'] as $key => $value) {
    putenv("$key=$value");
    $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
if ($app->configurationIsCached()) {
    throw new RuntimeException('Configuration de test isolée requise.');
}
$app->make(Kernel::class)->bootstrap();
config(['database.default' => 'recette', 'database.connections' => ['recette' => ['driver' => 'sqlite', 'database' => ':memory:']]]);
$check = static function ($condition, string $message) {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};
$check(DB::connection()->getDatabaseName() === ':memory:' && DB::connection()->getDriverName() === 'sqlite', 'Base isolée requise');
DB::unprepared(<<<'SQL'
CREATE TABLE users(id INTEGER PRIMARY KEY,name TEXT);
CREATE TABLE esbtp_annee_universitaires(id INTEGER PRIMARY KEY,name TEXT,is_current INTEGER,start_date TEXT,deleted_at TEXT);
INSERT INTO esbtp_annee_universitaires VALUES(1,'2024-2025',0,'2024-09-01',NULL),(4,'2025-2026',0,'2025-09-01',NULL),(5,'2026-2027',1,'2026-09-01',NULL);
CREATE TABLE esbtp_lmd_domaines(id INTEGER PRIMARY KEY,name TEXT,deleted_at TEXT);
CREATE TABLE esbtp_lmd_mentions(id INTEGER PRIMARY KEY,name TEXT,domaine_id INTEGER,deleted_at TEXT);
CREATE TABLE esbtp_lmd_parcours(id INTEGER PRIMARY KEY,name TEXT,mention_id INTEGER,deleted_at TEXT);
CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY,name TEXT,annee_universitaire_id INTEGER,systeme_academique TEXT,parcours_id INTEGER,deleted_at TEXT);
CREATE TABLE esbtp_etudiants(id INTEGER PRIMARY KEY,deleted_at TEXT);
CREATE TABLE esbtp_inscriptions(etudiant_id INTEGER,classe_id INTEGER,annee_universitaire_id INTEGER,status TEXT,deleted_at TEXT);
CREATE TABLE esbtp_lmd_jurys(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,deleted_at TEXT);
CREATE TABLE esbtp_lmd_bulletins(id INTEGER PRIMARY KEY,classe_id INTEGER,annee_universitaire_id INTEGER,etudiant_id INTEGER,semestre INTEGER,is_published INTEGER,moyenne_generale REAL,deleted_at TEXT);
INSERT INTO esbtp_lmd_domaines VALUES(1,'Sciences',NULL);
INSERT INTO esbtp_lmd_mentions VALUES(1,'Génie civil',1,NULL);
INSERT INTO esbtp_lmd_parcours VALUES(1,'Bâtiment',1,NULL),(2,'Travaux publics',1,NULL),(3,'Mines',1,NULL),(4,'Topographie',1,NULL);
INSERT INTO esbtp_lmd_jurys VALUES(1,100,1,NULL);
SQL);
(require database_path('migrations/2026_12_28_163000_create_lmd_departements.php'))->up();
DB::table('lmd_departement_annees')->insert(['annee' => 5, 'actif' => 1]);
foreach ([1 => [1, 2], 2 => [3, 4]] as $id => $parcours) {
    DB::table('lmd_departements')->insert([
        'id' => $id, 'annee' => 5, 'nom' => "Département $id", 'code' => "D$id", 'archive' => false,
        'regles' => json_encode(array_map(fn ($p) => ['type' => 'parcours', 'id' => $p, 'exclure' => false], $parcours)),
    ]);
}
$eleve = 0;
foreach ([30, 30, 30, 27, 33, 33, 33, 14, 14, 13, 13, 10, 11, 0, 0, 0, 0, 0, 0] as $i => $n) {
    $annee = match (true) {
        $i >= 13 => 5, $i < 4 || ($i >= 7 && $i < 11) => 1, default => 4
    };
    $parcours = match (true) {
        $i < 7 => 1, $i < 13 => 2, $i < 16 => 3, default => 4
    };
    DB::insert("INSERT INTO esbtp_classes VALUES(?,?,?,'LMD',?,NULL)", [100 + $i, "Fictive $i", $annee, $parcours]);
    for ($j = 0; $j < $n; $j++) {
        DB::insert('INSERT INTO esbtp_etudiants VALUES(?,NULL)', [++$eleve]);
        DB::insert("INSERT INTO esbtp_inscriptions VALUES(?,?,5,'active',NULL)", [$eleve, 100 + $i]);
    }
}
DB::unprepared(<<<'SQL'
INSERT INTO esbtp_etudiants VALUES(292,NULL),(293,NULL),(294,NULL),(295,'2026-01-01');
INSERT INTO esbtp_classes VALUES(200,'BTS',5,'BTS',1,NULL),(201,'Sans actif',1,'LMD',1,NULL);
INSERT INTO esbtp_inscriptions VALUES(1,100,5,'active',NULL),(292,201,5,'en_attente',NULL),(293,100,1,'active',NULL),(294,100,5,'active','2026-01-01'),(295,100,5,'active',NULL);
INSERT INTO esbtp_lmd_bulletins VALUES(1,100,5,1,1,1,13,NULL),(2,100,1,293,1,1,18,NULL),(3,100,5,292,1,1,17,NULL);
ALTER TABLE esbtp_etudiants ADD COLUMN nom TEXT DEFAULT 'Fictif';
ALTER TABLE esbtp_etudiants ADD COLUMN prenoms TEXT DEFAULT 'Test';
ALTER TABLE esbtp_etudiants ADD COLUMN matricule TEXT;
ALTER TABLE esbtp_lmd_bulletins ADD COLUMN credits_capitalises INTEGER;
ALTER TABLE esbtp_lmd_bulletins ADD COLUMN credits_totaux INTEGER;
ALTER TABLE esbtp_lmd_bulletins ADD COLUMN generation_proof TEXT;
CREATE TABLE esbtp_matieres(id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT);
CREATE TABLE esbtp_unites_enseignement(id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT);
CREATE TABLE esbtp_evaluations(id INTEGER PRIMARY KEY, titre TEXT, deleted_at TEXT);
SQL);
$user = new class extends User
{
    public function can($abilities, $arguments = [])
    {
        return ! array_diff((array) $abilities, ['module.lmd.access', 'lmd.jury.view', 'lmd.jury.preside', 'admin.access', 'lmd.departements.view', 'lmd.departements.manage', 'lmd.departements.all', 'lmd.departements.statistiques', 'lmd.harmonisation.view']);
    }

    public function canAny($abilities, $arguments = [])
    {
        return collect($abilities)->contains(fn ($ability) => $this->can($ability));
    }
};
$user->is_active = true;
$request = Request::create('/', 'GET', ['classe' => 100, 'annee' => 5]);
$request->setUserResolver(fn () => $user);
$etat = app(DepartementsLmdController::class)->etat($request);
$check($etat['diagnostic']['total'] === 291 && count($etat['diagnostic']['classes']) === 13, 'Diagnostic');
[$classes] = PerimetreJury::catalogue($user, [5]);
$check(count($classes) === 19 && $classes->where('departement_id', 1)->count() === 13, 'Registre');
$attente = (new ReflectionMethod(HarmonisationController::class, 'classesSansJury'))->invoke(app(HarmonisationController::class), $user);
$check(count($attente['groupes'][1]) === 13 && count($attente['groupes'][2]) === 6, 'Attente');
$service = app(JuryDeliberationService::class);
$methode = new ReflectionMethod($service, 'getEtudiantsForJury');
$profil = new LmdAcademicRuleProfile(fn ($cle, $defaut = null) => $defaut);
$calcul = new HarmonisationCalcul($profil, new LMDBulletinService($profil));
$effectifs = [1 => 0, 2 => 0];
foreach ($classes->where('departement_id', 1) as $classe) {
    $data = PerimetreJury::verifier(['classe_id' => $classe->id, 'annee_universitaire_id' => 5, 'departement_id' => 1], $user);
    $jury = (new ESBTPLMDJury)->forceFill($data);
    $cohorte = $methode->invoke($service, $jury);
    $check($cohorte->max('id') <= 291 && $cohorte->count() === $classe->effectif_interannuel, 'Cohorte');
    $jury->id = $classe->id;
    $jury->semestre = 1;
    $dossiers = $calcul->dossiers($jury);
    $check(array_column($dossiers, 'etudiant_id') === $cohorte->modelKeys(), 'Harmonisation');
    $effectifs[$classe->parcours_id] += count($cohorte);
}
$check($effectifs === [1 => 216, 2 => 75], 'Parcours');
$stats = app(SuiviDepartementController::class)($request, app(Departements::class))->getOriginalContent()->getData()['stats'];
$check($stats->sole()->effectif === 1 && (float) $stats->sole()->moyenne === 13.0, 'Suivi');
$check(DB::table('esbtp_classes')->where('annee_universitaire_id', 5)->count() === 7, 'Historique');
echo "RESULT SQLite 291 = 216 + 75, 13 + 6 classes, diagnostic, jurys, harmonisation et suivi OK\n";
