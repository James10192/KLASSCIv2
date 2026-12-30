<?php

namespace Tests\Feature\Comptabilite;

use App\Domain\Comptabilite\SuiviClasses\SituationClassesService;
use App\Domain\Comptabilite\SuiviClasses\SituationClasseMontants;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\Frais\MontantsParFrais;
use App\Services\RelanceCalculationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SituationFinanciereClassesTest extends TestCase
{
    use DatabaseTransactions;

    private ESBTPAnneeUniversitaire $annee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
            \App\Http\Middleware\ForcePasswordChange::class,
        ]);

        foreach ([
            'module.comptabilite.access', 'comptabilite.access',
            'comptabilite.suivi_classes.view',
            'comptabilite.suivi_classes.view_details',
            'comptabilite.suivi_classes.export',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $this->annee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2096-2097', 'start_date' => '2096-09-01',
            'end_date' => '2097-07-31', 'is_current' => true,
        ]);
    }

    private function utilisateur(array $permissions): User
    {
        $user = User::factory()->create([
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function test_les_totaux_sont_visibles_sans_autoriser_les_dossiers_ni_les_exports(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = $this->utilisateur([
            'module.comptabilite.access', 'comptabilite.access', 'comptabilite.suivi_classes.view',
        ]);
        $this->actingAs($user);

        $this->get(route('esbtp.comptabilite.suivi-classes.index', ['classe' => $classe->id]))
            ->assertOk()->assertSee('Situation financière des classes')
            ->assertDontSee('Voir les étudiants', false);

        $this->getJson(route('esbtp.comptabilite.suivi-classes.details', $classe))
            ->assertForbidden();

        $this->get(route('esbtp.comptabilite.suivi-classes.excel'))
            ->assertForbidden();

        $this->get(route('esbtp.comptabilite.suivi-classes.pdf-preview'))
            ->assertForbidden();
    }

    public function test_sans_droit_ou_module_pas_de_lecture_ni_endpoint_ajax(): void
    {
        $sansDroit = $this->utilisateur(['module.comptabilite.access', 'comptabilite.access']);
        $this->actingAs($sansDroit);
        $this->get(route('esbtp.comptabilite.suivi-classes.index'))->assertForbidden();
        $this->getJson(route('esbtp.comptabilite.suivi-classes.data'))->assertForbidden();

        $sansModule = $this->utilisateur(['comptabilite.access', 'comptabilite.suivi_classes.view']);
        $this->actingAs($sansModule);
        $this->get(route('esbtp.comptabilite.suivi-classes.index'))->assertForbidden();
    }

    public function test_un_filtre_inconnu_est_refuse_au_lieu_de_rendre_un_rapport_vide(): void
    {
        $this->actingAs($this->utilisateur([
            'module.comptabilite.access', 'comptabilite.access', 'comptabilite.suivi_classes.view',
        ]));

        foreach (['filiere', 'niveau', 'classe', 'categorie', 'annee'] as $filtre) {
            $this->getJson(route('esbtp.comptabilite.suivi-classes.data', [$filtre => 999999]))
                ->assertStatus(422)
                ->assertJsonValidationErrors($filtre);
        }
    }

    public function test_grant_individuel_autorise_le_detail_sans_export(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = $this->utilisateur([
            'module.comptabilite.access', 'comptabilite.access',
            'comptabilite.suivi_classes.view', 'comptabilite.suivi_classes.view_details',
        ]);
        $this->actingAs($user);
        $this->getJson(route('esbtp.comptabilite.suivi-classes.details', $classe))
            ->assertOk()->assertJsonStructure(['html']);
        $this->get(route('esbtp.comptabilite.suivi-classes.excel'))->assertForbidden();
    }

    public function test_souscriptions_reelles_par_classe_detail_et_export_apres_changement(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $categorie = \App\Models\ESBTPFraisCategory::factory()->create([
            'default_amount' => 525000, 'is_active' => true, 'is_mandatory' => true,
        ]);
        $user = User::factory()->create();
        foreach ([1400000, 35000, 0] as $montant) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'status' => 'active',
            ]);
            $sub = \App\Models\ESBTPFraisSubscription::factory()->create([
                'inscription_id' => $inscription->id, 'frais_category_id' => $categorie->id,
                'amount' => $montant, 'is_active' => true, 'satisfied_in_kind' => false,
                'created_by' => $user->id,
            ]);
        }
        $sans = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id,
            'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
            'status' => 'active',
        ]);
        \App\Models\ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $sans->id, 'frais_category_id' => $categorie->id,
            'amount' => 525000, 'is_active' => false, 'created_by' => $user->id,
        ]);
        $index = \App\Services\Frais\SoldesParSouscription::montantsActifs([$sans->id, $inscription->id]);
        $this->assertArrayNotHasKey($sans->id, $index);
        $this->assertSame(0.0, $index[$inscription->id][$categorie->id]);
        $service = app(SituationClassesService::class);
        $filtres = ['annee' => $this->annee->id, 'classe' => $classe->id, 'categorie' => $categorie->id];
        $this->assertEquals(1435000, $service->build($filtres)['totaux']['attendu']);
        $sub->update(['amount' => 10000]);
        $index = \App\Services\Frais\SoldesParSouscription::montantsActifs([$inscription->id]);
        $this->assertEquals(10000, $index[$inscription->id][$categorie->id]);
        $this->assertEquals(1445000, $service->build($filtres)['totaux']['attendu']);
        $detail = $service->build($filtres, true, false);
        $this->assertEquals(1445000, collect($detail['classes']->first()['etudiants'])->sum('attendu'));
        $this->assertEquals(1445000, $service->build($filtres, false, false)['totaux']['attendu']);

        $vue = app(\App\Http\Controllers\ESBTPPaiementSuiviController::class)
            ->suiviCategories(\Illuminate\Http\Request::create('/', 'GET', [
                'annee_id' => $this->annee->id, 'category_id' => $categorie->id,
            ]))->getData();
        $this->assertEquals(1445000, $vue['vueEnsemble']['montant_total_attendu']);
        $this->assertEquals(1445000, $vue['detailsCategorie']['montant_total_attendu']);
        $this->assertSame(0, $vue['vueEnsemble']['etudiants_en_regle']);
        $this->assertCount(3, $vue['detailsCategorie']['etudiants_non_payes']);
    }

    public function test_les_tranches_fixes_ne_gonflent_pas_les_souscriptions_individuelles(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        $state = [
            'items' => [
                ['item_key' => 'd', 'category_id' => 20, 'source_type' => 'configuration', 'amount' => 525000],
                ['item_key' => 'a', 'category_id' => 17, 'source_type' => 'subscription_override', 'amount' => 35000],
                ['item_key' => 'b', 'category_id' => 18, 'source_type' => 'subscription', 'amount' => 0],
                ['item_key' => 'c', 'category_id' => 19, 'source_type' => 'subscription', 'amount' => 12000],
            ],
            'due_lines' => [
                ['item_key' => 'd', 'category_id' => 20, 'amount' => 525000, 'due_date' => '2000-01-01'],
                ['item_key' => 'a', 'category_id' => 17, 'amount' => 25000, 'due_date' => '2099-01-01'],
                ['item_key' => 'a', 'category_id' => 17, 'amount' => 75000, 'due_date' => '2000-01-01'],
                ['item_key' => 'b', 'category_id' => 18, 'amount' => 20000, 'due_date' => '2000-01-01'],
                ['item_key' => 'c', 'category_id' => 19, 'amount' => 12000, 'due_date' => '2099-01-01'],
            ],
        ];
        $calcul = new SituationClasseMontants();
        $total = $calcul->calculer($state, $inscription, 0, [17 => 10000], 10000);
        $this->assertEquals(47000, $total['attendu']);
        $this->assertEquals(10000, $total['regle']);
        $this->assertEquals(37000, $total['restant']);
        $this->assertEquals(25000, $total['echu']);
        $this->assertEquals(35000, $calcul->calculer($state, $inscription, 17, [], 0)['attendu']);
        $this->assertEquals(0, $calcul->calculer($state, $inscription, 18, [], 0)['attendu']);
    }

    public function test_annee_inscription_et_ventilation_canonique_sans_n_plus_un(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $autreAnnee = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2097-2098', 'start_date' => '2097-09-01',
            'end_date' => '2098-07-31', 'is_current' => false,
        ]);
        $inscriptionCourante = null;
        foreach ([$this->annee, $autreAnnee] as $annee) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'status' => 'active',
            ]);
            if ($annee->is_current) $inscriptionCourante = $inscription;
        }

        $calcs = Mockery::mock(RelanceCalculationService::class);
        $calcs->shouldReceive('prechargerAvecMontants')->once()->andReturnSelf();
        $calcs->shouldReceive('getFinancialState')->once()->andReturn([
            'total_due' => 100000,
            'total_paid' => 60000,
            'remaining_total' => 40000,
            'overdue_amount' => 15000,
            'due_lines' => [
                ['category_id' => 17, 'amount' => 75000, 'paid_amount' => 60000,
                    'remaining_amount' => 15000, 'due_date' => '2000-01-01', 'grace_days' => 0],
                ['category_id' => 17, 'amount' => 25000, 'paid_amount' => 0,
                    'remaining_amount' => 25000, 'due_date' => '2099-01-01', 'grace_days' => 0],
            ],
        ]);
        $parFrais = Mockery::mock(MontantsParFrais::class);
        $parFrais->shouldReceive('netParInscriptionEtFrais')->once()
            ->andReturn([(int) $inscriptionCourante->id => [17 => 60000]]);
        $parFrais->shouldReceive('prisesEnChargePour')->once()
            ->andReturn([(int) $inscriptionCourante->id => [17 => ['Mairie' => 45000.0, 'ONG' => 15000.0]]]);
        $service = new SituationClassesService($calcs, $parFrais, new SituationClasseMontants());
        $rapport = $service->build([
            'annee' => $this->annee->id, 'classe' => $classe->id,
        ], pagination: false);

        $ligne = $rapport['classes']->first();
        $this->assertSame(1, $ligne['effectif']);
        $this->assertEquals(100000, $ligne['attendu']);
        $this->assertEquals(60000, $ligne['regle']);
        $this->assertEquals(40000, $ligne['restant']);
        $this->assertEquals(15000, $ligne['echu']);
        $this->assertEquals(60, $ligne['taux']);
        $this->assertEquals(100000, $rapport['totaux']['attendu']);
        $this->assertEquals(60000, $ligne['pris_en_charge']);
        $this->assertEquals(45000, $ligne['prises_en_charge']['Mairie']);
        $this->assertEquals(15000, $rapport['totaux']['prises_en_charge']['ONG']);
        $this->assertEquals(60000, $ligne['regle']);
    }
    public function test_le_detail_ne_montre_que_les_liens_que_l_utilisateur_peut_ouvrir(): void
    {
        foreach (['students.view', 'inscriptions.view', 'paiements.view'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $classe = ESBTPClasse::factory()->create();
        $inscription = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id,
            'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
            'status' => 'active',
        ]);
        $base = ['module.comptabilite.access', 'comptabilite.access', 'comptabilite.suivi_classes.view', 'comptabilite.suivi_classes.view_details'];
        $url = route('esbtp.comptabilite.suivi-classes.details', [$classe, 'annee' => $this->annee->id]);
        $fiche = route('esbtp.etudiants.show', $inscription->etudiant_id);
        $paiements = route('esbtp.paiements.index');

        $this->actingAs($this->utilisateur($base));
        $html = $this->getJson($url)->assertOk()->json('html');
        $this->assertStringNotContainsString($fiche, $html);
        $this->assertStringNotContainsString($paiements, $html);

        $this->actingAs($this->utilisateur([...$base, 'students.view', 'paiements.view']));
        $html = $this->getJson($url)->assertOk()->json('html');
        $this->assertStringContainsString($fiche, $html);
        $this->assertStringContainsString($paiements, $html);
    }

    public function test_un_export_autorise_produit_un_pdf_et_un_xlsx(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = $this->utilisateur([
            'module.comptabilite.access', 'comptabilite.access',
            'comptabilite.suivi_classes.view', 'comptabilite.suivi_classes.export',
        ]);
        $this->actingAs($user);

        $pdf = $this->get(route('esbtp.comptabilite.suivi-classes.pdf-preview', [
            'annee' => $this->annee->id, 'classe' => $classe->id,
        ]));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());

        $excel = $this->get(route('esbtp.comptabilite.suivi-classes.excel', [
            'annee' => $this->annee->id, 'classe' => $classe->id,
        ]));
        $excel->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $excel->headers->get('Content-Disposition'));
    }

    public function test_un_credit_individuel_ne_solde_pas_un_autre_etudiant_de_la_classe(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $categorie = \App\Models\ESBTPFraisCategory::factory()->create([
            'is_active' => true, 'is_mandatory' => true,
        ]);
        $createur = User::factory()->create();
        foreach ([[270000, 280000], [220000, 180000]] as [$du, $versement]) {
            $inscription = ESBTPInscription::factory()->create([
                'classe_id' => $classe->id, 'annee_universitaire_id' => $this->annee->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
                'status' => 'active',
            ]);
            \App\Models\ESBTPFraisSubscription::factory()->create([
                'inscription_id' => $inscription->id, 'frais_category_id' => $categorie->id,
                'amount' => $du, 'is_active' => true, 'satisfied_in_kind' => false,
                'created_by' => $createur->id,
            ]);
            \App\Models\ESBTPPaiement::factory()->pour($inscription)->surCategorie($categorie->id)
                ->montant($versement)->create();
        }

        $service = app(SituationClassesService::class);
        $filtres = ['annee' => $this->annee->id, 'classe' => $classe->id];
        $rapport = $service->build($filtres, avecEtudiants: true, pagination: false);
        $classeRapport = $rapport['classes']->first();
        $excel = new \App\Exports\SituationClassesExport($rapport, []);
        $colonnes = $excel->headings()[3];
        $ligne = array_combine($colonnes, $excel->map($classeRapport));

        $this->assertCount(2, $classeRapport['etudiants']);
        foreach (['attendu' => 490000, 'net_valide' => 460000, 'regle' => 450000,
            'solde_annuel' => 30000, 'reste_annuel' => 40000, 'credit' => 10000, 'a_ventiler' => 10000] as $champ => $valeur) {
            $this->assertEquals($valeur, $classeRapport[$champ], $champ);
            $this->assertEquals($valeur, $rapport['totaux'][$champ], $champ);
            $this->assertEquals($valeur, collect($classeRapport['etudiants'])->sum($champ), $champ);
        }
        $this->assertEquals(40000, $ligne['Reste annuel']);
        $this->assertEquals(10000, $ligne['Crédits individuels']);
        $this->assertEquals(460000, $ligne['Net validé année']);
        $this->assertEquals(30000, $ligne['Solde annuel signé']);

        $filtre = $service->build($filtres + ['categorie' => $categorie->id], pagination: false);
        $excelFiltre = new \App\Exports\SituationClassesExport($filtre, []);
        $this->assertNull(array_combine($colonnes, $excelFiltre->map($filtre['classes']->first()))['Reste annuel']);
    }
}
