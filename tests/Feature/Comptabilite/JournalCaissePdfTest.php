<?php

namespace Tests\Feature\Comptabilite;

use App\Models\ESBTPClasse;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use setasign\Fpdi\Fpdi;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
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
        $lots = [];
        view()->composer('esbtp.comptabilite.journal-caisse.pdf', function ($vue) use (&$lots) {
            $data = $vue->getData();
            $dernier = $data['paiements']->last();
            self::assertTrue($dernier->relationLoaded('validatedBy'));
            self::assertTrue($this->comptable->is($dernier->validatedBy));
            self::assertStringEndsWith('14:37', $dernier->dateValidationLisible());
            $lots[] = [
                'recus' => $data['paiements']->pluck('numero_recu')->all(),
                'debut' => $data['isFirstChunk'],
                'pages' => $data['pageOffset'],
                'total' => $data['totals']['total'],
            ];
        });
        $r = $this->get(route('esbtp.comptabilite.journal-caisse.preview-pdf'));
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        self::assertStringStartsWith('inline;', $r->headers->get('Content-Disposition'));
        self::assertInstanceOf(BinaryFileResponse::class, $r->baseResponse);
        $chemin = $r->baseResponse->getFile()->getPathname();
        try {
            self::assertSame('%PDF-', file_get_contents($chemin, false, null, 0, 5));
            self::assertSame(array_map(fn ($i) => sprintf('JC%04d', $i), range(1, 533)), array_merge(...array_column($lots, 'recus')));
            self::assertTrue($lots[0]['debut']);
            self::assertSame(1, count(array_filter(array_column($lots, 'debut'))));
            self::assertSame([100, 100, 100, 100, 100, 33], array_map('count', array_column($lots, 'recus')));
            self::assertSame([20542500.0], array_values(array_unique(array_column($lots, 'total'))));
            self::assertSame(0, $lots[0]['pages']);
            foreach (array_slice($lots, 1) as $index => $lot) {
                self::assertGreaterThan($lots[$index]['pages'], $lot['pages']);
            }
            $lecteur = new Fpdi;
            $pages = $lecteur->setSourceFile($chemin);
            foreach ($lots as $lot) {
                $taille = $lecteur->getTemplateSize($lecteur->importPage($lot['pages'] + 1));
                self::assertSame('L', $taille['orientation']);
            }
            self::assertGreaterThan(end($lots)['pages'], $pages);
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
