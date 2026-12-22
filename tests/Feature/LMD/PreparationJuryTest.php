<?php

namespace Tests\Feature\LMD;

use App\Helpers\InstallationHelper;
use App\Http\Controllers\ESBTPLMDPreparationJuryController;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDJury;
use App\Services\LMD\LmdPvAnnuelAssembler;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNiveauEtude;
use App\Models\User;
use App\Services\LMD\PvSemestreDetailleAssembler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Tableau de préparation du jury : une ligne par étudiant, tiré sans jury, sans
 * rien écrire. Données inventées, sur la structure d'un PV de licence 1.
 */
final class PreparationJuryTest extends TestCase
{
    use RefreshDatabase;

    private ESBTPAnneeUniversitaire $annee;

    private array $ues = [];

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');
        InstallationHelper::flushCachedStatus();
        $this->annee = ESBTPAnneeUniversitaire::factory()->create(['name' => '2025-2026', 'is_current' => true]);
        $this->actingAs($this->utilisateur(['lmd.bulletins.view', 'lmd.bulletins.export.bulk']));
    }

    public function test_la_note_retenue_le_zero_et_l_absence_de_note_restent_distincts(): void
    {
        $classe = $this->classe('L1 Génie civil A');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [14]], ['MAT', [11, 13]]], 12.5, 30);
        // Algèbre passée au rattrapage (6 puis 12), analyse jamais notée, chimie à zéro.
        $this->bulletin($classe, 1, 'YAO', [['CHI', [0]], ['MAT', [[6, 12], null]]], 9.1, 24);
        $this->inscrire($classe, 'ZADI');

        $tableau = app(PvSemestreDetailleAssembler::class)->pourPreparation($classe, $this->annee, 1);
        [$koffi, $yao, $zadi] = $tableau['rows'];

        $this->assertSame([11.0, 13.0], $koffi['ues'][1]['notes']);
        $this->assertSame('Proposition : Admis', $koffi['decision']);
        $this->assertSame(0.0, $yao['ues'][0]['notes'][0]);
        $this->assertSame([12.0, null], $yao['ues'][1]['notes']);
        $this->assertEquals(6, $yao['ues'][1]['rattrapages'][0]['normale']);
        $this->assertSame(['SN', 'SR'], array_column($yao['ues'], 'session'));
        $this->assertStringStartsWith('Proposition : ', $yao['decision']);
        // Inscrit sans bulletin : visible, sans note ni crédit inventés.
        $this->assertSame(['ZADI', null, null, 'Bulletin non calculé', false], [$zadi['nom'], $zadi['moyenne'], $zadi['credits'], $zadi['decision'], $zadi['present']]);
        $this->assertSame([3, 2, 0], array_slice(array_column($tableau['statistiques'], 'nombre'), 0, 3));
    }

    public function test_une_decision_de_jury_publiee_remplace_la_proposition(): void
    {
        $classe = $this->classe('L1 Droit');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [14]]], 14, 30, ['decision_deliberation' => 'ajourne']);

        $tableau = app(PvSemestreDetailleAssembler::class)->pourPreparation($classe, $this->annee, 1);

        $this->assertStringEndsWith('(jury)', $tableau['rows'][0]['decision']);
        $this->assertStringNotContainsString('Proposition', $tableau['rows'][0]['decision']);
    }

    public function test_une_donnee_manquante_ne_devient_pas_une_decision(): void
    {
        $classe = $this->classe('L1 Chimie');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [14]]], 14, 30, ['moyenne_generale' => null]);
        $this->bulletin($classe, 1, 'YAO', [['CHI', [14]]], 14, 30);

        $tableau = app(PvSemestreDetailleAssembler::class)->pourPreparation($classe, $this->annee, 1);

        $this->assertSame(['Dossier incomplet', 'Proposition : Admis'], array_column($tableau['rows'], 'decision'));
    }

    public function test_le_classeur_a_une_feuille_par_classe_et_semestre_sans_rien_ecrire(): void
    {
        $a = $this->classe('L1 Sciences: économie/gestion [groupe A] 2025');
        $b = $this->classe('L1 Sciences: économie/gestion [groupe B] 2025');
        $this->bulletin($a, 1, '=HYPERLINK("http://x";"y")', [['CHI', [14.5]]], 14.5, 24, [], '00123');
        $this->bulletin($a, 2, 'KOFFI', [['MAT', [8, 9]]], 8.5, 0);
        $this->bulletin($b, 1, 'YAO', [['CHI', [10]]], 10, 30);
        $avant = $this->empreinte();

        $classeur = $this->classeur([$a->id.'-1', $a->id.'-2', $b->id.'-1']);

        $noms = $classeur->getSheetNames();
        $this->assertCount(3, array_unique($noms));
        foreach ($noms as $nom) {
            $this->assertLessThanOrEqual(31, mb_strlen($nom));
        }
        $feuille = $classeur->getSheet(0);
        $this->assertStringContainsString('NON OFFICIEL', $feuille->getCell('A2')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $feuille->getCell('C10')->getDataType());
        $this->assertSame('00123', $feuille->getCell('B10')->getValue());
        // I : note, J : moyenne de l'UE, M : moyenne du semestre, N : crédits.
        $this->assertSame([14.5, 14.5, 14.5, 24.0], array_map(fn ($c) => (float) $feuille->getCell($c)->getValue(), ['I10', 'J10', 'M10', 'N10']));
        $this->assertSame(DataType::TYPE_NUMERIC, $feuille->getCell('N10')->getDataType());
        $this->assertSame('SEMESTRE 1', $feuille->getCell('I7')->getValue());
        $this->assertSame('UE 1 : (CHI1 : UNITÉ CHI)', $feuille->getCell('I8')->getValue());
        $this->assertCount(1, $feuille->getDrawingCollection());
        $this->assertNotEmpty($feuille->getAutoFilter()->getRange());
        $this->assertEquals([8, 9], $feuille->getPageSetup()->getRowsToRepeatAtTop());
        $this->assertSame('I10', $feuille->getFreezePane());
        $this->assertSame($avant, $this->empreinte(), 'Un export de préparation ne modifie rien.');
    }

    public function test_le_pdf_porte_la_mention_de_document_de_travail(): void
    {
        $classe = $this->classe('L1 Agronomie');
        $this->bulletin($classe, 1, 'KOFFI', collect(range(1, 7))->map(fn ($i) => ['UE'.$i, [12, 13, 14]])->all(), 13, 30);
        $payloads = [app(PvSemestreDetailleAssembler::class)->pourPreparation($classe, $this->annee, 1)];

        $html = view('esbtp.lmd.jurys.pdf.pv-semestre-detaille', compact('payloads'))->render();
        $this->assertStringContainsString('NON OFFICIEL', $html);
        $this->assertStringContainsString('partie 1 sur 3', $html);
        $this->assertSame(1, substr_count($html, 'Résultats semestriels'));
        $this->get($this->url('pdf', [$classe->id.'-1']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_les_fiches_tiennent_une_feuille_par_etudiant_et_distinguent_l_absence(): void
    {
        $classe = $this->classe('L1 Droit');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [[6, 12]]]], 12, 30);
        $this->bulletin($classe, 1, 'YAO', [['CHI', [0]]], 0, 0);
        $bulletins = DB::table('esbtp_lmd_resultats_ecues')->get();
        $evaluation = \App\Models\ESBTPEvaluation::withoutEvents(fn () => \App\Models\ESBTPEvaluation::factory()->create(['classe_id' => $classe->id, 'matiere_id' => $bulletins[0]->matiere_id, 'annee_universitaire_id' => $this->annee->id, 'titre' => 'Partiel', 'bareme' => 20, 'status' => 'completed']));
        foreach ([[$bulletins[0]->etudiant_id, 6, false], [$bulletins[1]->etudiant_id, 0, true]] as [$id, $note, $absent]) {
            \App\Models\ESBTPNote::withoutEvents(fn () => \App\Models\ESBTPNote::factory()->create(['evaluation_id' => $evaluation->id, 'etudiant_id' => $id, 'matiere_id' => $bulletins[0]->matiere_id, 'classe_id' => $classe->id, 'note' => $note, 'valeur' => $note, 'is_absent' => $absent]));
        }

        DB::table('esbtp_evaluations')->where('id', $evaluation->id)->update(['bareme' => 20]);

        $classeur = $this->classeur([$classe->id.'-1'], ['presentation' => 'fiches']);
        $this->assertSame(['KOFFI Fictif - S1', 'YAO Fictif - S1'], $classeur->getSheetNames());
        $this->assertSame('Partiel : 6,00', $classeur->getSheet(0)->getCell('D9')->getValue());
        $this->assertEquals([6, 12, 12], array_map(fn ($c) => $classeur->getSheet(0)->getCell($c)->getValue(), ['E9', 'F9', 'G9']));
        $this->assertSame('Partiel : absent', $classeur->getSheet(1)->getCell('D9')->getValue());
        $this->assertSame('0', (string) $classeur->getSheet(1)->getCell('G9')->getValue(), 'Un zéro reste un zéro.');
        $this->assertSame('0', (string) $this->classeur([$classe->id.'-1'])->getSheet(0)->getCell('I11')->getValue());

        $un = $this->classeur([$classe->id.'-1'], ['presentation' => 'fiches', 'etudiant_id' => $bulletins[1]->etudiant_id]);
        $this->assertSame(['YAO Fictif - S1'], $un->getSheetNames());
        $this->get($this->url('pdf', [$classe->id.'-1'], ['presentation' => 'fiches']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_le_pv_annuel_reunit_les_deux_semestres_sans_inventer_le_second(): void
    {
        $classe = $this->classe('Licence de droit');
        $this->bulletin($classe, 1, 'EXEMPLE', [['DRO', [10, 14]]], 12, 30);
        $this->bulletin($classe, 1, 'INCOMPLET', [['DRO', [0, 8]]], 4, 0);
        $id = DB::table('esbtp_lmd_bulletins')->where('classe_id', $classe->id)->min('etudiant_id');
        DB::table('esbtp_lmd_bulletins')->insert([
            'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id, 'etudiant_id' => $id,
            'semestre' => 2, 'moyenne_generale' => 16, 'credits_capitalises' => 30, 'credits_totaux' => 30,
        ]);
        $jury = new ESBTPLMDJury(['annee_universitaire_id' => $this->annee->id, 'classe_id' => $classe->id]);
        $avant = $this->empreinte();
        $p = app(LmdPvAnnuelAssembler::class)->forJury($jury);
        self::assertCount(2, $p['rows']);
        self::assertCount(1, $p['details'][1]);
        self::assertEquals(14, $p['rows'][0]['moy_annuelle']);
        self::assertEquals(60, $p['rows'][0]['credits_annuels']);
        self::assertNull($p['rows'][1]['moy_annuelle']);
        self::assertNull($p['rows'][1]['credits_annuels']);
        self::assertSame($avant, $this->empreinte());
    }

    public function test_la_fiche_fixe_la_classe_et_le_semestre_sans_affecter_la_liste_globale(): void
    {
        $classe = $this->classe('L1 Communication');
        $autre = $this->classe('L1 Autre');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [14]]], 14, 30);
        $this->bulletin($classe, 2, 'YAO', [['MAT', [12]]], 12, 30);
        $this->bulletin($autre, 1, 'ZADI', [['INF', [11]]], 11, 30);
        $liste = route('esbtp.lmd.preparation-jury.perimetres', ['annee_universitaire_id' => $this->annee->id]);

        $this->get($liste)->assertOk()->assertSee('L1 Autre')->assertSee('L1 Communication')
            ->assertDontSee('checked disabled', false)->assertDontSee('type="hidden"', false);
        $this->get($liste.'&classe_id='.$classe->id.'&semestre=2')->assertOk()
            ->assertDontSee('L1 Autre')->assertSee('Semestre 1')
            ->assertSee('checked disabled value="'.$classe->id.'-2"', false)
            ->assertSee('type="hidden" name="selection[]" value="'.$classe->id.'-2"', false);
        $this->get($liste.'&classe_id='.$autre->id.'&semestre=2')->assertOk()
            ->assertSee('Aucun bulletin LMD calculé pour le semestre 2')->assertDontSee('type="checkbox"', false);
        $this->getJson($liste.'&classe_id='.$classe->id)->assertStatus(422);
    }

    public function test_droits_perimetre_et_volume(): void
    {
        $classe = $this->classe('L1 Communication');
        $this->bulletin($classe, 1, 'KOFFI', [['CHI', [14]]], 14, 30);
        $this->inscrire($classe, 'ZADI');
        $bts = ESBTPClasse::factory()->create(['systeme_academique' => 'BTS']);
        $liste = route('esbtp.lmd.preparation-jury.perimetres', ['annee_universitaire_id' => $this->annee->id]);

        $this->get($liste)->assertOk()->assertSee('L1 Communication')->assertSee('1 bulletin calculé')->assertSee('1 manquant');
        foreach ([[], ['DROP'], [$classe->id.'-11'], [$classe->id.'-2'], [$bts->id.'-1']] as $selection) {
            $this->getJson($this->url('excel', $selection))->assertStatus(422);
        }
        // Des inscrits sans bulletin : ils occupent des lignes, donc ils comptent.
        for ($i = 0; $i < ESBTPLMDPreparationJuryController::PDF_MAX_LIGNES; $i++) {
            $this->inscrire($classe, 'N'.$i);
        }
        $this->getJson($this->url('pdf', [$classe->id.'-1']))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Excel'));

        $this->actingAs($this->utilisateur(['lmd.bulletins.view']));
        $this->getJson($liste)->assertForbidden();
        $this->getJson($this->url('excel', [$classe->id.'-1']))->assertForbidden();
    }

    public function test_le_nombre_de_requetes_ne_depend_pas_de_l_effectif(): void
    {
        \App\Models\Setting::updateOrCreate(['key' => 'lmd_note_eliminatoire'], ['value' => '5', 'type' => 'integer', 'group' => 'lmd', 'is_active' => true]);
        $compter = function (int $effectif): int {
            $classe = $this->classe('Classe de '.$effectif);
            foreach (range(1, $effectif) as $i) {
                $this->bulletin($classe, 1, 'ETU'.$i, [['CHI', [14]], ['MAT', [11, 13]]], 12, 30);
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(PvSemestreDetailleAssembler::class)->pourPreparation($classe->fresh(), $this->annee, 1);
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $compter(1);

        $this->assertSame($compter(2), $compter(12));
    }

    private function utilisateur(array $permissions): User
    {
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        foreach ([...$permissions, 'admin.access', 'module.lmd.access'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }

        return $user;
    }

    private function classe(string $nom): ESBTPClasse
    {
        return ESBTPClasse::factory()->create([
            'name' => $nom, 'systeme_academique' => 'LMD',
            'filiere_id' => ESBTPFiliere::factory()->create()->id,
            'niveau_etude_id' => ESBTPNiveauEtude::factory()->create(['type' => 'Licence', 'year' => 1])->id,
        ]);
    }

    private function inscrire(ESBTPClasse $classe, string $nom, ?string $matricule = null): ESBTPEtudiant
    {
        $etudiant = ESBTPEtudiant::factory()->create(['nom' => $nom, 'prenoms' => 'Fictif'] + array_filter(['matricule' => $matricule]));
        ESBTPInscription::factory()->create(['etudiant_id' => $etudiant->id, 'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id, 'status' => 'active']);

        return $etudiant;
    }

    /** @param list<array{0: string, 1: list<float|array|null>}> $ues note, [normale, rattrapage], ou null */
    private function bulletin(ESBTPClasse $classe, int $semestre, string $nom, array $ues, float $moyenne, int $credits, array $plus = [], ?string $matricule = null): void
    {
        $dates = ['created_at' => now(), 'updated_at' => now()];
        $etudiant = $this->inscrire($classe, $nom, $matricule);
        $bulletin = DB::table('esbtp_lmd_bulletins')->insertGetId($plus + ['etudiant_id' => $etudiant->id, 'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id, 'semestre' => $semestre, 'moyenne_generale' => $moyenne, 'credits_capitalises' => $credits, 'credits_totaux' => 30] + $dates);
        foreach ($ues as [$code, $notes]) {
            [$ueId, $matieres] = $this->ue($code, count($notes));
            $moyenneUe = collect($notes)->map(fn ($n) => is_array($n) ? $n[1] : $n)->filter(fn ($n) => $n !== null)->avg();
            $resultat = DB::table('esbtp_lmd_resultats_ues')->insertGetId(['bulletin_id' => $bulletin, 'unite_enseignement_id' => $ueId, 'etudiant_id' => $etudiant->id, 'moyenne' => $moyenneUe, 'statut' => $moyenneUe >= 10 ? 'AQ' : 'NAQ', 'credit' => 4] + $dates);
            foreach ($notes as $i => $note) {
                DB::table('esbtp_lmd_resultats_ecues')->insert(['bulletin_id' => $bulletin, 'resultat_ue_id' => $resultat, 'matiere_id' => $matieres[$i], 'etudiant_id' => $etudiant->id, 'moyenne' => is_array($note) ? $note[0] : $note, 'note_rattrapage' => is_array($note) ? $note[1] : null, 'note_finale' => is_array($note) ? $note[1] : null, 'credit' => 2] + $dates);
            }
        }
    }

    private function ue(string $code, int $elements): array
    {
        if (! isset($this->ues[$code.$elements])) {
            $ue = DB::table('esbtp_unites_enseignement')->insertGetId(['code' => $code.$elements, 'name' => 'Unité '.$code, 'credit' => 4, 'created_at' => now(), 'updated_at' => now()]);
            $this->ues[$code.$elements] = [$ue, array_map(fn ($i) => ESBTPMatiere::factory()->create([
                'code' => $code.$elements.$i, 'name' => 'Élément '.$code.' '.$i, 'unite_enseignement_id' => $ue,
            ])->id, range(1, $elements))];
        }

        return $this->ues[$code.$elements];
    }

    private function url(string $format, array $selection, array $plus = []): string
    {
        return route('esbtp.lmd.preparation-jury.exporter', ['format' => $format, 'annee_universitaire_id' => $this->annee->id, 'selection' => $selection] + $plus);
    }

    private function classeur(array $selection, array $plus = []): Spreadsheet
    {
        $reponse = $this->get($this->url('excel', $selection, $plus))->assertOk();

        return IOFactory::load($reponse->baseResponse->getFile()->getPathname());
    }

    private function empreinte(): array
    {
        return collect(['esbtp_lmd_bulletins', 'esbtp_lmd_resultats_ues', 'esbtp_lmd_resultats_ecues', 'esbtp_lmd_jurys', 'esbtp_lmd_jury_decisions', 'esbtp_official_documents', 'esbtp_pv_sequences'])
            ->mapWithKeys(fn ($table) => [$table => md5(DB::table($table)->get()->toJson())])->all();
    }
}
