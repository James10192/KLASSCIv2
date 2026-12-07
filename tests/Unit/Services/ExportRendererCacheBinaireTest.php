<?php

namespace Tests\Unit\Services;

use App\Domain\Exports\ExportableReport;
use App\Services\ExportRenderer;
use Illuminate\Cache\ArrayStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use Maatwebsite\Excel\Concerns\FromCollection;
use Tests\TestCase;

/**
 * Le téléchargement PDF met le fichier en cache. Sur les instances en
 * `CACHE_DRIVER=database`, la valeur va dans une colonne texte que MySQL strict
 * refuse de remplir avec des octets binaires : tous les téléchargements PDF
 * répondaient 500 (presentation, 19/11/2026), l'aperçu non.
 *
 * Le magasin ci-dessous rejoue cette contrainte : il refuse toute valeur qui
 * n'est pas du texte UTF-8 valide.
 */
class ExportRendererCacheBinaireTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        View::addLocation(__DIR__.'/vues');
        Cache::extend('texte_strict', fn () => Cache::repository(new class extends ArrayStore {
            public function put($key, $value, $seconds)
            {
                if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                    throw new \RuntimeException('Incorrect string value');
                }

                return parent::put($key, $value, $seconds);
            }
        }));
        config(['cache.stores.texte_strict' => ['driver' => 'texte_strict'], 'cache.default' => 'texte_strict']);
        Cache::forgetDriver('texte_strict');
    }

    public function test_le_pdf_telecharge_passe_par_un_cache_texte_et_reste_intact(): void
    {
        $renderer = app(ExportRenderer::class);

        $premier = $renderer->pdfDownload($this->rapport())->getContent();
        $second = $renderer->pdfDownload($this->rapport())->getContent();

        self::assertStringStartsWith('%PDF', $premier);
        self::assertSame($premier, $second, 'Le second appel doit relire le cache sans altérer le fichier.');
    }

    public function test_une_entree_illisible_ne_donne_jamais_un_pdf_vide(): void
    {
        // Simuler une entrée illisible dans la nouvelle clé de cache.
        Cache::shouldReceive('remember')->once()->andReturn('%%% pas du base64 %%%');
        Cache::shouldReceive('forget')->once()->andReturnTrue();

        $pdf = app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent();

        self::assertStringStartsWith('%PDF', $pdf);
    }

    public function test_base64_valide_mais_non_pdf_est_recalcule_avec_ou_sans_verrou(): void
    {
        // Le réglage d'activation est une lecture distincte du cache PDF.
        Cache::shouldReceive('get')->with('setting_analytics.exports.cache_enabled')->andReturn(true);
        Cache::shouldReceive('remember')->twice()->andReturn(base64_encode('pas un PDF'));
        Cache::shouldReceive('forget')->twice()->andReturnTrue();
        foreach ([0, 2] as $attente) {
            config(['performance.pdf_cache_lock_wait_seconds' => $attente]);
            if ($attente > 0) {
                $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
                $lock->shouldReceive('block')->once()->with(2)->andReturnTrue();
                $lock->shouldReceive('release')->once()->andReturnTrue();
                Cache::shouldReceive('get')->once()->with(\Mockery::on(fn ($key) => str_starts_with($key, 'exports:pdf:v3:')))->andReturn(base64_encode('pas un PDF'));
                Cache::shouldReceive('lock')->once()->andReturn($lock);
            }
            self::assertStringStartsWith('%PDF-', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
        }
    }

    public function test_erreur_cache_ne_journalise_pas_le_contenu_du_document(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        Cache::shouldReceive('remember')->once()->andThrow(new \RuntimeException('DONNEE-CONFIDENTIELLE'));
        self::assertStringStartsWith('%PDF-', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')
            ->with('exports.pdf.cache_indisponible', \Mockery::on(fn ($contexte) =>
                $contexte['erreur'] === 'RuntimeException' && ! str_contains(json_encode($contexte), 'DONNEE-CONFIDENTIELLE')
            ))->once();
    }

    public function test_une_panne_du_cache_ne_fait_pas_tomber_le_telechargement(): void
    {
        Cache::shouldReceive('remember')->andThrow(new \RuntimeException('table cache absente'));

        $pdf = app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent();

        self::assertStringStartsWith('%PDF', $pdf);
    }

    public function test_une_panne_d_ecriture_ne_relance_pas_un_pdf_deja_rendu(): void
    {
        Cache::shouldReceive('remember')->once()->andReturnUsing(function ($key, $ttl, $callback) {
            $callback();
            throw new \RuntimeException('cache plein');
        });
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-test');
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->once()->andReturn($pdf);

        self::assertSame('%PDF-test', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
    }

    public function test_une_erreur_de_rendu_n_est_pas_rejouee_comme_une_panne_de_cache(): void
    {
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->once()
            ->andThrow(new \RuntimeException('rendu impossible'));

        $this->expectExceptionMessage('rendu impossible');
        app(ExportRenderer::class)->pdfDownload($this->rapport());
    }

    public function test_cache_illisible_et_invalidation_en_panne_servent_quand_meme_le_pdf(): void
    {
        Cache::shouldReceive('remember')->once()->andReturn('%%%');
        Cache::shouldReceive('forget')->once()->andThrow(new \RuntimeException('cache plein'));

        self::assertStringStartsWith('%PDF', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
    }

    public function test_le_cache_ne_partage_pas_un_pdf_entre_contenus_utilisateurs_ou_instances(): void
    {
        // Le composer global de navigation mobile n'est pas le sujet de ce
        // test sans base ; les utilisateurs restent authentifiés pour la clé PDF.
        $this->mock(\App\Services\Mobile\MobileProfileResolver::class, function ($mock) {
            $mock->shouldReceive('actif')->andReturnFalse();
        });
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->times(5)->andReturnSelf();
        $pdf->shouldReceive('output')->times(5)->andReturn('%PDF-1', '%PDF-2', '%PDF-3', '%PDF-4', '%PDF-5');
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->times(5)->andReturn($pdf);
        $renderer = app(ExportRenderer::class);
        config(['app.tenant_code' => 'ecole-a']);
        $a = new \App\Models\User();
        $a->id = 101;
        $b = new \App\Models\User();
        $b->id = 102;
        $this->actingAs($a);
        $this->assertSame('%PDF-1', $renderer->pdfDownload($this->rapport('A'))->getContent());
        $this->assertSame('%PDF-1', $renderer->pdfDownload($this->rapport('A'))->getContent());
        $this->assertSame('%PDF-2', $renderer->pdfDownload($this->rapport('B'))->getContent());
        $this->actingAs($b);
        $this->assertSame('%PDF-3', $renderer->pdfDownload($this->rapport('B'))->getContent());
        config(['app.tenant_code' => 'ecole-b']);
        $reponse = $renderer->pdfDownload($this->rapport('B'));
        $this->assertSame('%PDF-4', $reponse->getContent());
        $this->assertStringContainsString('no-store', $reponse->headers->get('Cache-Control'));
        // Même compte, tenant, HTML et nom de base, mais autre serveur.
        config(['database.connections.'.config('database.default').'.host' => 'autre-serveur.test']);
        $this->assertSame('%PDF-5', $renderer->pdfDownload($this->rapport('B'))->getContent());
    }

    public function test_verrou_pdf_relit_le_cache_apres_attente_sans_rendu(): void
    {
        config(['performance.pdf_cache_lock_wait_seconds' => 2]);
        $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->once()->with(2)->andReturnTrue();
        $lock->shouldReceive('release')->once()->andReturnTrue();
        Cache::shouldReceive('get')->once()->with(\Mockery::on(fn ($key) => str_starts_with($key, 'exports:pdf:v3:')))->andReturnNull();
        Cache::shouldReceive('lock')->once()->with(\Mockery::on(fn ($key) => str_ends_with($key, ':lock')), 600)->andReturn($lock);
        Cache::shouldReceive('remember')->once()->andReturn(base64_encode('%PDF-produit-par-autre-requete'));
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->never();

        self::assertSame('%PDF-produit-par-autre-requete', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
    }

    public function test_verrou_pdf_expire_preserve_le_telechargement(): void
    {
        config(['performance.pdf_cache_lock_wait_seconds' => 2]);
        $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->once()->with(2)->andThrow(new \Illuminate\Contracts\Cache\LockTimeoutException());
        $lock->shouldReceive('release')->never();
        Cache::shouldReceive('get')->once()->with(\Mockery::on(fn ($key) => str_starts_with($key, 'exports:pdf:v3:')))->andReturnNull();
        Cache::shouldReceive('lock')->once()->andReturn($lock);
        Cache::shouldReceive('remember')->once()->andReturnUsing(fn ($key, $ttl, $callback) => $callback());
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->andReturnSelf();
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-repli');
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->once()->andReturn($pdf);

        self::assertSame('%PDF-repli', app(ExportRenderer::class)->pdfDownload($this->rapport())->getContent());
    }

    public function test_verrou_pdf_libere_meme_si_le_rendu_echoue(): void
    {
        config(['performance.pdf_cache_lock_wait_seconds' => 2]);
        $lock = \Mockery::mock(\Illuminate\Contracts\Cache\Lock::class);
        $lock->shouldReceive('block')->once()->andReturnTrue();
        $lock->shouldReceive('release')->once()->andReturnTrue();
        Cache::shouldReceive('get')->once()->with(\Mockery::on(fn ($key) => str_starts_with($key, 'exports:pdf:v3:')))->andReturnNull();
        Cache::shouldReceive('lock')->once()->andReturn($lock);
        Cache::shouldReceive('remember')->once()->andReturnUsing(fn ($key, $ttl, $callback) => $callback());
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')->once()->andThrow(new \RuntimeException('rendu impossible'));

        $this->expectExceptionMessage('rendu impossible');
        app(ExportRenderer::class)->pdfDownload($this->rapport());
    }

    private function rapport(string $contenu = 'PV de test'): ExportableReport
    {
        return new class($contenu) extends ExportableReport {
            public function __construct(private readonly string $contenu) {}
            public function title(): string { return 'Test'; }
            public function pdfView(): string { return 'export-binaire'; }
            public function viewData(): array { return ['contenu' => $this->contenu]; }
            public function excelExport(): FromCollection
            {
                return new class implements FromCollection {
                    public function collection(): Collection { return collect(); }
                };
            }
        };
    }
}
