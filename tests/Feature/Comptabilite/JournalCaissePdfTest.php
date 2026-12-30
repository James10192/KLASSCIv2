<?php

namespace Tests\Feature\Comptabilite;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use setasign\Fpdi\Fpdi;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class JournalCaissePdfTest extends TestCase
{
    use DatabaseTransactions;

    private const PERMISSIONS = ['admin.access', 'comptabilite.access', 'comptabilite.journal.view', 'paiements.view'];

    private User $comptable;

    private ESBTPInscription $inscription;

    private ESBTPFraisCategory $scolarite;

    protected function setUp(): void
    {
        parent::setUp();

        // Le garde « installed » du groupe de routes exige qu'un superAdmin existe :
        // sans lui, toutes les pages repondent 302 vers /install.
        Role::findOrCreate('superAdmin', 'web');
        User::factory()->create()->assignRole('superAdmin');

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $this->comptable = User::factory()->create([
            'name' => 'Koné Ibrahim',
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->comptable->givePermissionTo(self::PERMISSIONS);

        $classe = ESBTPClasse::factory()->create();
        $this->inscription = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'annee_universitaire_id' => $classe->annee_universitaire_id,
            'created_by' => $this->comptable->id,
        ]);

        $this->scolarite = ESBTPFraisCategory::create([
            'name' => 'Frais du journal PDF',
            'code' => 'SCOL_JPDF_'.uniqid(),
            'is_mandatory' => true,
            'is_active' => true,
            'category_type' => 'academic',
            'sort_order' => 1,
            'default_amount' => 100000,
            'payment_deadline_days' => 30,
        ]);

        $this->actingAs($this->comptable);
    }

    public function test_excel_du_journal_exclut_les_rejets_et_signe_les_sorties(): void
    {
        $versement = $this->paiement(['montant' => 110000]);
        $this->paiement(['montant' => 30000, 'status' => 'rejeté']);
        $this->paiement(['montant' => 10000, 'nature' => 'avoir', 'avoir_kind' => 'refund',
            'numero_avoir' => 'AV-JOURNAL-1', 'parent_paiement_id' => $versement->id]);
        $this->paiement(['montant' => 5000, 'nature' => 'avoir', 'avoir_kind' => 'credit']);
        $url = route('esbtp.comptabilite.journal-caisse.excel', [
            'date_debut' => today()->toDateString(), 'date_fin' => today()->toDateString(),
        ]);
        $this->actingAs($this->comptable)->get($url)->assertForbidden();
        Permission::findOrCreate('paiements.export', 'web');
        $this->comptable->givePermissionTo('paiements.export');
        $response = $this->get($url)->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet();
        self::assertSame(4, $sheet->getHighestRow());
        self::assertEquals(110000, $sheet->getCell('F2')->getValue());
        self::assertEquals(-10000, $sheet->getCell('F3')->getValue());
        self::assertEquals(100000, $sheet->getCell('F4')->getValue());
        self::assertSame('AV-JOURNAL-1', $sheet->getCell('B3')->getValue());
    }

    private function paiement(array $attributs = []): ESBTPPaiement
    {
        return ESBTPPaiement::create(array_merge([
            'inscription_id' => $this->inscription->id,
            'etudiant_id' => $this->inscription->etudiant_id,
            'annee_universitaire_id' => $this->inscription->annee_universitaire_id,
            'frais_category_id' => $this->scolarite->id,
            'montant' => 50000,
            'mode_paiement' => 'Espèces',
            'date_paiement' => now()->toDateString(),
            'status' => 'validé',
            'nature' => 'encaissement',
            'created_by' => $this->comptable->id,
            'numero_recu' => 'JOURNAL-PDF-'.uniqid(),
        ], $attributs));
    }

    private function ecritures(int $nombre): void
    {
        // 532 × 38 500 + 60 500 = 20 542 500 FCFA, sans copier de reçus de production.
        $source = $this->paiement(['numero_recu' => 'JC0001', 'montant' => 38500])->getAttributes();
        unset($source['id']);
        $source['validateur_id'] = $this->comptable->id;
        $source['validation_recorded_at'] = now()->setTime(14, 37);
        $lignes = [];
        for ($i = 2; $i <= $nombre; $i++) {
            $lignes[] = array_replace($source, [
                'numero_recu' => sprintf('JC%04d', $i),
                'montant' => $i === 533 ? 60500 : 38500,
                'mode_paiement' => $i % 7 ? 'Espèces' : 'Orange Money',
            ]);
        }
        foreach (array_chunk($lignes, 100) as $lot) {
            ESBTPPaiement::query()->insert($lot);
        }
    }

    public function test_le_mois_de_533_mouvements_forme_un_seul_document_sans_double_compte(): void
    {
        $this->ecritures(533);
        Permission::findOrCreate('paiements.export', 'web');
        $this->comptable->givePermissionTo('paiements.export');
        $totalEcran = $this->get(route('esbtp.comptabilite.journal-caisse.index'))->assertOk()
            ->viewData('totals')['total'];
        $excel = $this->get(route('esbtp.comptabilite.journal-caisse.excel'))->assertOk();
        $classeur = \PhpOffice\PhpSpreadsheet\IOFactory::load($excel->baseResponse->getFile()->getPathname());
        $feuille = $classeur->getActiveSheet();
        self::assertSame(535, $feuille->getHighestRow());
        self::assertEquals(20542500, $totalEcran);
        self::assertEquals($totalEcran, $feuille->getCell('F535')->getValue());
        $numeros = array_column($feuille->rangeToArray('B2:B534'), 0);
        $classeur->disconnectWorksheets();
        $lots = [];
        $syntheses = [];
        view()->composer('esbtp.comptabilite.journal-caisse.pdf', function ($vue) use (&$syntheses) {
            $syntheses[] = $vue->getData()['totals']['total'];
        });
        view()->composer('esbtp.comptabilite.journal-caisse.lignes', function ($vue) use (&$lots) {
            $data = $vue->getData();
            $dernier = $data['paiements']->last();
            self::assertTrue($dernier->relationLoaded('validatedBy'));
            self::assertTrue($this->comptable->is($dernier->validatedBy));
            self::assertStringEndsWith('14:37', $dernier->dateValidationLisible());
            $lots[] = $data['paiements']->pluck('numero_recu')->all();
        });
        $r = $this->get(route('esbtp.comptabilite.journal-caisse.preview-pdf'));
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('inline;', $r->headers->get('Content-Disposition'));
        self::assertSame([20542500.0], $syntheses);
        self::assertSame($numeros, array_merge(...$lots));
        self::assertSame([100, 100, 100, 100, 100, 33], array_map('count', $lots));
        self::assertSame(array_map(fn ($i) => sprintf('JC%04d', $i), range(1, 533)), array_merge(...$lots));
        self::assertStringStartsWith('%PDF-', $r->getContent());

        $chemin = tempnam(sys_get_temp_dir(), 'jc_');
        try {
            file_put_contents($chemin, $r->getContent());
            $lecteur = new Fpdi;
            $pages = $lecteur->setSourceFile($chemin);
            self::assertGreaterThan(count($lots), $pages);
            foreach (range(1, $pages) as $page) {
                $taille = $lecteur->getTemplateSize($lecteur->importPage($page));
                self::assertSame('L', $taille['orientation']);
            }
        } finally {
            unset($lecteur);
            @unlink($chemin);
        }
    }

    public function test_les_trois_routes_refusent_un_extrait_tronque(): void
    {
        $this->ecritures(1001);
        foreach (['preview-pdf', 'export-pdf-preview', 'export-pdf'] as $route) {
            $this->get(route('esbtp.comptabilite.journal-caisse.'.$route))
                ->assertStatus(422)->assertSee('1 000 lignes')->assertSee('période');
        }
    }

    public function test_la_selection_et_les_remboursements_restent_identiques_a_l_apercu_et_au_telechargement(): void
    {
        $source = $this->paiement(['montant' => 100000]);
        $this->paiement(['montant' => 16000, 'nature' => 'avoir', 'avoir_kind' => 'refund',
            'numero_avoir' => 'AV-JOURNAL-1', 'parent_paiement_id' => $source->id]);
        $this->paiement(['montant' => 5000, 'nature' => 'avoir', 'avoir_kind' => 'credit']);
        $this->paiement(['montant' => 2000, 'status' => 'en_attente']);
        $this->paiement(['montant' => 500, 'mode_paiement' => 'Orange Money']);
        $vus = [];
        view()->composer('esbtp.comptabilite.journal-caisse.pdf', function ($vue) use (&$vus) {
            $d = $vue->getData();
            $vus[] = [$d['totals']['count'], $d['totals']['total'], $d['appliedFilters']['Statut']];
        });

        foreach (['preview-pdf', 'export-pdf-preview', 'export-pdf'] as $action) {
            $r = $this->get(route('esbtp.comptabilite.journal-caisse.'.$action, ['mode_paiement' => 'Espèces']));
            $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
            self::assertStringStartsWith($action === 'export-pdf' ? 'attachment;' : 'inline;', $r->headers->get('Content-Disposition'));
            self::assertStringStartsWith('%PDF-', $r->getContent());
            self::assertSame([2, 84000.0, 'Validé'], end($vus));
        }
        $this->get(route('esbtp.comptabilite.journal-caisse.preview-pdf', ['statut' => 'tous']))->assertOk();
        self::assertSame([4, 86500.0, 'Tous'], end($vus));
    }

    public function test_le_journal_presente_le_libelle_sans_changer_la_cle_du_filtre_ni_le_net(): void
    {
        $ligne = $this->paiement(['montant' => 60000]);
        // Le journal relit également les prises en charge historiques déjà validées.
        $ligne->newQuery()->whereKey($ligne)->update(['mode_paiement' => 'prise_en_charge']);
        $this->paiement(['montant' => 226000]);
        $params = ['mode_paiement' => 'prise_en_charge'];
        $url = fn ($action) => route('esbtp.comptabilite.journal-caisse.'.$action, $params);

        $this->get($url('index'))->assertOk()->assertSee('value="prise_en_charge"', false)
            ->assertSee('Prise en charge')->assertDontSee('>prise_en_charge<', false);
        $this->getJson($url('index'). '&mode=mobile')->assertOk()
            ->assertJsonPath('filtres.mode_paiement', 'prise_en_charge')
            ->assertSee('Prise en charge');

        $this->comptable->givePermissionTo(Permission::findOrCreate('paiements.export', 'web'));
        $excel = $this->get($url('excel'))->assertOk();
        $feuille = \PhpOffice\PhpSpreadsheet\IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet();
        self::assertSame('Prise en charge', $feuille->getCell('E2')->getValue());
        self::assertEquals(60000, $feuille->getCell('F3')->getValue());

        $entete = $lignes = null;
        view()->composer('esbtp.comptabilite.journal-caisse.pdf', function ($vue) use (&$entete) {
            $entete = $vue->getData()['appliedFilters']['Mode de paiement'];
        });
        view()->composer('esbtp.comptabilite.journal-caisse.lignes', function ($vue) use (&$lignes) {
            $lignes = $vue->getData()['paiements']->count();
        });
        $this->get($url('preview-pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertSame('Prise en charge', $entete);
        self::assertSame(1, $lignes);
    }

    public function test_un_logo_volumineux_ne_casse_pas_le_journal_meme_vide(): void
    {
        // PNG synthétique non compressé : ses octets en base64 dépassent à eux
        // seuls le plafond PCRE usuel. Ne dépend ni de GD ni du logo d'une école.
        $bloc = static fn (string $type, string $corps): string => pack('N', strlen($corps))
            .$type.$corps.pack('N', crc32($type.$corps));
        $png = "\x89PNG\r\n\x1a\n"
            .$bloc('IHDR', pack('NNCCCCC', 512, 512, 8, 2, 0, 0, 0))
            .$bloc('IDAT', gzcompress(str_repeat("\0".str_repeat("\x04\x53\xcb", 512), 512), 0))
            .$bloc('IEND', '');
        self::assertGreaterThan(1000000, strlen(base64_encode($png)));

        $fichier = 'journal-'.bin2hex(random_bytes(8)).'.png';
        $chemin = storage_path('app/public/'.$fichier);
        File::ensureDirectoryExists(dirname($chemin));
        try {
            file_put_contents($chemin, $png);
            SettingsHelper::setOrCreate('school_logo', $fichier);
            SettingsHelper::setOrCreate('pdf_show_logo', '1');
            SettingsHelper::setOrCreate('pdf_logo_size', '0');
            $document = view('components.pdf-document', [
                'title' => 'Journal de caisse', 'slot' => '', 'mpdf' => (object) ['imageVars' => []],
            ])->render();
            self::assertStringContainsString('src="var:logoEcole" alt="Logo" width="60"', $document);
            $reponse = $this->get(route('esbtp.comptabilite.journal-caisse.preview-pdf', [
                'date_debut' => '2000-01-01', 'date_fin' => '2000-01-01',
            ]));
            $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
            self::assertStringContainsString('/Subtype /Image', $reponse->getContent());
        } finally {
            @unlink($chemin);
        }
    }

    public function test_un_journal_vide_peut_etre_ouvert(): void
    {
        $r = $this->get(route('esbtp.comptabilite.journal-caisse.preview-pdf', ['date_debut' => '2000-01-01', 'date_fin' => '2000-01-01']));
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF-', $r->getContent());
    }

    public function test_pas_d_export_du_journal_sans_permission(): void
    {
        $this->comptable->revokePermissionTo('comptabilite.journal.view');
        foreach (['export-pdf', 'export-pdf-preview', 'preview-pdf'] as $action) {
            $this->get(route('esbtp.comptabilite.journal-caisse.'.$action))->assertForbidden();
        }
    }
}
