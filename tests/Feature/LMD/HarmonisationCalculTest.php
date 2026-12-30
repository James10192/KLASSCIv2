<?php

namespace Tests\Feature\LMD;

use App\Models\ESBTPClasse;
use App\Models\ESBTPLMDJury;
use App\Models\User;
use App\Services\LMD\HarmonisationCalcul;
use App\Services\LMD\HarmonisationDocuments;
use App\Services\LMD\HarmonisationSeance;
use App\Services\LMD\HarmonisationTraitement;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\LmdGenerationEvaluationReplay;
use App\Services\LMD\LmdGenerationSourceFreshness;
use App\Services\LMDBulletinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class HarmonisationCalculTest extends TestCase
{
    private function notesFigees(float $cm = 9.5): array
    {
        return ['mode' => 'cc_examen', 'ponderation' => ['cc' => 40, 'examen' => 60],
            'notes' => [
                LmdGenerationSourceFreshness::projection(1, 11, 'devoir', 10, false, 20, 1),
                LmdGenerationSourceFreshness::projection(2, 12, 'examen', $cm, false, 20, 1),
            ]];
    }

    private function simuler(array $ligne = [], ?array $rattrapage = null): array
    {
        $profil = new LmdAcademicRuleProfile(fn ($cle, $defaut = null) => $defaut);
        $calcul = new HarmonisationCalcul($profil, new LMDBulletinService($profil));
        $jury = new ESBTPLMDJury;
        $jury->id = 44;
        $dossier = ['etudiant_id' => 9, 'moyenne' => 9.97, 'matieres' => [
            ['matiere_id' => 5, 'semestre' => 1, 'matiere' => 'Statistiques', 'ue' => 'Méthodes'],
        ]];
        $unite = fn ($credit, $id, $session, $r = null) => ['credit' => $credit, 'ecues' => [
            ['matiere_id' => $id, 'coefficient' => 1, 'session_normale' => $session, 'rattrapage' => $r],
        ]];
        $regles = ['acquisition' => $profil->politiqueAcquisitionUE()->parametres()];
        $traces = [1 => $regles + ['unites' => [$unite(6, 5, $this->notesFigees(), $rattrapage), $unite(24, 6, $this->notesFigees(10))]],
            2 => $regles + ['unites' => [$unite(30, 7, $this->notesFigees(10))]]];
        (new \ReflectionProperty($calcul, 'traces'))->setValue($calcul, [44 => [9 => $traces]]);

        return $calcul->simuler($jury, $dossier, $ligne + ['etudiant_id' => 9, 'matiere_id' => 5, 'semestre' => 1,
            'composante' => 'cm', 'objectif' => 'ue'], [], ['mapping' => ['td' => ['devoir'], 'cm' => ['examen'], 'tp' => []]]);
    }

    public function test_un_demi_point_valide_l_unite_et_recalcule_les_deux_semestres(): void
    {
        $r = $this->simuler();
        $this->assertSame(0.5, $r['points']);
        $this->assertSame(9.5, $r['avant']);
        foreach (['apres', 'moyenne_ue', 'moyenne_semestre', 'moyenne_matiere', 'moyenne'] as $champ) {
            $this->assertSame(10.0, $r[$champ]);
        }
        $this->assertSame(60, $r['credits']);
        $this->assertSame('admis', $r['decision']);
        $this->assertNull($r['alerte']);
        $moins = $this->simuler(['points' => 0.49]);
        $this->assertSame(9.99, $moins['moyenne_ue']);
        $this->assertNotNull($moins['alerte']);
    }

    public function test_le_rattrapage_peut_rendre_l_objectif_inaccessible(): void
    {
        $this->expectException(ValidationException::class);
        $this->simuler([], ['note' => 8, 'remplacement' => true, 'note_finale' => 8]);
    }

    public function test_trois_td_restent_intacts_et_le_rejeu_tient_compte_du_bonus(): void
    {
        $session = ['mode' => 'coefficients', 'ponderation' => null, 'notes' => []];
        foreach ([8, 10, 9] as $i => $n) {
            $session['notes'][] = LmdGenerationSourceFreshness::projection($i + 1, $i + 10, 'devoir', $n, false, 20, 1);
        }
        $original = $session['notes'];
        $note = HarmonisationCalcul::ajouter($session, ['points' => 1, 'composante' => 'td'], ['mapping' => ['td' => ['devoir']]], []);
        $this->assertSame(9.0, $note);
        $this->assertSame(10.0, LmdGenerationEvaluationReplay::session($session));
        $this->assertSame($original, $session['notes']);
        HarmonisationCalcul::ajouter($session, ['points' => 1.5, 'composante' => 'evaluation', 'evaluation_id' => 11], [], []);
        $this->assertSame(10.5, LmdGenerationEvaluationReplay::session($session));
    }

    public function test_limite_de_vingt(): void
    {
        $this->expectException(ValidationException::class);
        $this->simuler(['points' => 10.51]);
    }

    public function test_une_moyenne_transmise_ne_donne_pas_un_td(): void
    {
        $this->expectException(ValidationException::class);
        $session = $this->notesFigees();
        HarmonisationCalcul::ajouter($session, ['composante' => 'td', 'points' => 1], ['mapping' => ['td' => ['devoir']]], [11 => 'Moyenne transmise']);
    }

    public function test_une_absence_ne_devient_pas_une_note(): void
    {
        $this->expectException(ValidationException::class);
        $session = $this->notesFigees();
        $session['notes'][0]['absent'] = true;
        HarmonisationCalcul::ajouter($session, ['composante' => 'td', 'points' => 1], ['mapping' => ['td' => ['devoir']]], []);
    }

    private function fixtureDossiers(): array
    {
        config(['database.default' => 'jury_calc', 'database.connections.jury_calc' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::statement('CREATE TABLE esbtp_classes(id INTEGER PRIMARY KEY, annee_universitaire_id INTEGER, deleted_at TEXT)');
        DB::table('esbtp_classes')->insert(['id' => 2, 'annee_universitaire_id' => 3]);
        DB::statement('CREATE TABLE esbtp_lmd_bulletins(id INTEGER PRIMARY KEY, classe_id INTEGER, annee_universitaire_id INTEGER, semestre INTEGER, etudiant_id INTEGER, moyenne_generale REAL, credits_capitalises INTEGER, credits_totaux INTEGER, is_published INTEGER DEFAULT 0, generation_proof TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_inscriptions(etudiant_id INTEGER, classe_id INTEGER, annee_universitaire_id INTEGER, status TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_etudiants(id INTEGER PRIMARY KEY, nom TEXT, prenoms TEXT, matricule TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_matieres(id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_unites_enseignement(id INTEGER PRIMARY KEY, name TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE esbtp_evaluations(id INTEGER PRIMARY KEY, titre TEXT, deleted_at TEXT)');
        DB::table('esbtp_etudiants')->insert([['id' => 9], ['id' => 10]]);
        DB::table('esbtp_inscriptions')->insert(['etudiant_id' => 10, 'classe_id' => 2, 'annee_universitaire_id' => 3, 'status' => 'active']);
        $profil = new LmdAcademicRuleProfile(fn ($cle, $defaut = null) => $defaut);
        $jury = new ESBTPLMDJury(['classe_id' => 2, 'semestre' => 1, 'annee_universitaire_id' => 3]);
        $jury->id = 12;
        $trace = ['schema' => 2, 'moyenne' => 9.7, 'acquisition' => $profil->politiqueAcquisitionUE()->parametres(),
            'unites' => [['ue_id' => 1, 'credit' => 6, 'moyenne' => 9.7, 'historique_conserve' => false, 'ecues' => [
                ['matiere_id' => 5, 'coefficient' => 1, 'note_effective' => 9.7, 'session_normale' => $this->notesFigees(), 'rattrapage' => null],
            ]]]];
        DB::table('esbtp_lmd_bulletins')->insert(['classe_id' => 2, 'annee_universitaire_id' => 3, 'semestre' => 1, 'etudiant_id' => 9,
            'moyenne_generale' => 9.7, 'credits_capitalises' => 0, 'credits_totaux' => 6, 'generation_proof' => json_encode($trace)]);
        $calcul = new HarmonisationCalcul($profil, new LMDBulletinService($profil));
        $regles = ['mapping' => ['td' => ['devoir'], 'cm' => ['examen'], 'tp' => []]];

        return [$jury, $calcul, $regles];
    }

    public function test_classe_reutilisee_le_bulletin_ne_remplace_pas_une_inscription_active(): void
    {
        [$jury, $calcul, $regles] = $this->fixtureDossiers();
        DB::table('esbtp_classes')->where('id', 2)->update(['annee_universitaire_id' => 2]);
        $inscription = ['classe_id' => 2, 'etudiant_id' => 9, 'annee_universitaire_id' => 3, 'status' => 'active'];
        foreach ([['annee_universitaire_id' => 2], ['status' => 'en_attente'], ['deleted_at' => now()]] as $ecart) {
            DB::table('esbtp_inscriptions')->insert($ecart + $inscription);
        }
        self::assertSame([10], array_column($calcul->dossiers($jury, $regles), 'etudiant_id'));
        DB::table('esbtp_inscriptions')->insert([$inscription, $inscription]);
        self::assertSame([9, 10], array_column($calcul->dossiers($jury, $regles), 'etudiant_id'));
    }

    public function test_dossiers_en_lectures_groupees_et_inscrit_sans_bulletin(): void
    {
        [$jury,$calcul,$regles] = $this->fixtureDossiers();
        DB::enableQueryLog();
        $dossiers = $calcul->dossiers($jury, $regles);
        $this->assertCount(2, $dossiers);
        $this->assertSame(9.5, $dossiers[0]['matieres'][0]['cm']);
        $this->assertNull($dossiers[1]['moyenne']);
        $this->assertCount(6, DB::getQueryLog());
        $r = $calcul->simuler($jury, $dossiers[0], ['etudiant_id' => 9, 'semestre' => 1, 'matiere_id' => 5, 'objectif' => 'ue', 'composante' => 'cm'], [], $regles);
        $this->assertSame(0.5, $r['points']);
        $this->assertCount(6, DB::getQueryLog());
    }

    public function test_simulation_saisie_doublon_plafond_et_double_controle_conservent_les_notes_sources(): void
    {
        [$jury,$calcul,$mapping] = $this->fixtureDossiers();
        config(['cache.default' => 'array', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        DB::statement('CREATE TABLE settings(id INTEGER PRIMARY KEY, key TEXT, value TEXT, type TEXT, is_active INTEGER)');
        DB::statement('CREATE TABLE esbtp_notes(id INTEGER PRIMARY KEY, note REAL)');
        DB::table('esbtp_notes')->insert([['id' => 1, 'note' => 10], ['id' => 2, 'note' => 9.5]]);
        (require database_path('migrations/2026_12_28_155443_create_lmd_harmonisations_tables.php'))->up();
        $acteur = new User;
        $acteur->id = 81;
        $this->actingAs($acteur);
        $traitement = new HarmonisationTraitement;
        $regles = $traitement->regles(Request::create('/', 'POST', ['regles' => $mapping + [
            'max_etudiant' => 0.75,
            'groupes' => [[['champ' => 'moyenne', 'operateur' => '>=', 'valeur' => 9.5]]],
        ]]));
        $etat = (object) ['regles' => $regles, 'piece' => 'pv.pdf', 'reference' => 'PV-1'];
        $documents = app(HarmonisationDocuments::class);
        $executer = function (string $action, array $donnees) use ($calcul, $jury, $traitement, $etat, $documents) {
            $seance = new HarmonisationSeance($calcul);
            $seance->charger($jury, $etat->regles);
            $this->assertTrue($seance->dossiers[9]['eligible']);
            $this->assertFalse($seance->dossiers[10]['eligible']);

            return DB::transaction(fn () => $traitement->traiter(Request::create('/', 'POST', $donnees), $jury, $action, $etat, $seance, $documents));
        };
        $ligne = ['etudiant_id' => 9, 'semestre' => 1, 'matiere_id' => 5, 'objectif' => 'ue', 'composante' => 'cm', 'motif' => 'Décision du jury'];
        $bulletin = DB::table('esbtp_lmd_bulletins')->first();
        $this->assertSame(0.5, $executer('simuler', compact('ligne'))['apercu']['resultat']['points']);
        $this->assertDatabaseCount('lmd_harmonisations', 0);
        $executer('saisir', compact('ligne'));
        $this->assertDatabaseHas('lmd_harmonisations', ['statut' => 'brouillon', 'points' => 0.5, 'auteur_id' => 81]);
        try {
            $executer('saisir', compact('ligne'));
            $this->fail('Le doublon aurait dû être refusé.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertStringContainsString('déjà', $e->getMessage());
        }
        try {
            $executer('saisir', ['ligne' => ['composante' => 'td', 'points' => 0.26] + $ligne]);
            $this->fail('Le plafond cumulé aurait dû bloquer la saisie.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Plafond', $e->errors()['points'][0]);
        }
        try {
            $executer('valider', ['ids' => [1]]);
            $this->fail('La validation par le même compte aurait dû échouer.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
            $this->assertStringContainsString('autre personne', $e->getMessage());
        }
        $this->assertDatabaseCount('lmd_harmonisations', 1);
        $this->assertDatabaseHas('lmd_harmonisations', ['statut' => 'brouillon', 'validateur_id' => null]);
        $this->assertEquals($bulletin, DB::table('esbtp_lmd_bulletins')->first());
        $this->assertEquals([10, 9.5], DB::table('esbtp_notes')->orderBy('id')->pluck('note')->all());
    }

    public function test_plafond_annuel_apres_relectures_sans_cumul_et_dossier_incomplet(): void
    {
        [$jury, $calcul, $mapping] = $this->fixtureDossiers();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        (require database_path('migrations/2026_12_28_155443_create_lmd_harmonisations_tables.php'))->up();
        $jury->semestre = null;
        $jury->setRelation('classe', (new ESBTPClasse)->setRelation('niveau', null));
        foreach ([1 => 0.75, 2 => 0.50] as $semestre => $points) {
            DB::table(HarmonisationSeance::LIGNES)->insert([
                'classe_id' => 2, 'annee_universitaire_id' => 3, 'etudiant_id' => 9,
                'jury_id' => $semestre, 'semestre' => $semestre, 'points' => $points,
                'auteur_id' => 81, 'composante' => 'td', 'matiere_id' => 5, 'statut' => 'valide',
                'ligne' => '{}', 'regles' => '{}', 'resultat' => '{}',
            ]);
        }
        $seance = new HarmonisationSeance($calcul);
        $regles = $mapping + ['max_etudiant' => 2, 'groupes' => []];
        $cible = ['semestre' => 1, 'matiere_id' => 5];
        for ($i = 0; $i < 3; $i++) {
            $seance->charger($jury, $regles);
            self::assertSame(1.25, $seance->dossiers[9]['cumul']);
            self::assertFalse($seance->dossiers[10]['eligible']);
            HarmonisationSeance::plafonds($regles, $seance->accordes[9], $cible + ['points' => 0.75]);
        }
        $this->expectException(ValidationException::class);
        HarmonisationSeance::plafonds($regles, $seance->accordes[9], $cible + ['points' => 0.76]);
    }
}
