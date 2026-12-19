<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\ImagesModele;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\RenduDiplome;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ModelesDiplomesTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;
    private string $instance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class]);
        Storage::fake('local');
        $this->instance = 'ecole-fictive-'.uniqid();
        config(['app.tenant_code' => $this->instance]);
        $this->agent = User::factory()->create();
        $this->agent->givePermissionTo(Permission::findOrCreate('diplomes.templates', 'web'));
        $this->actingAs($this->agent);
    }

    private function configuration(string $type = 'diplome'): array
    {
        return array_replace(ConfigurationModele::initiale($type), [
            'etablissement' => 'Institut des sciences appliquées', 'signataire' => 'Élise Kouamé',
            'fonction' => 'Présidente du jury', 'pied' => 'Service de la scolarité',
        ]);
    }

    private function sauver(string $type, array $config, array $autres = []): ModeleDiplome
    {
        $this->post(route('esbtp.diplomes.modeles.store'), compact('type', 'config') + $autres, [
            'Accept' => 'application/json',
        ])->assertCreated();
        return ModeleDiplome::where('type', $type)->latest('version')->firstOrFail();
    }

    private function publier(ModeleDiplome $modele): void
    {
        $this->postJson(route('esbtp.diplomes.modeles.apercu', $modele))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->postJson(route('esbtp.diplomes.modeles.publier', $modele))->assertOk();
    }

    public function test_trois_etablissements_publient_independamment_les_deux_attestations_avec_qr(): void
    {
        $rendu = app(RenduDiplome::class);
        $precedent = null;
        foreach (['École des arts', 'Institut des sciences', 'Académie des métiers'] as $i => $ecole) {
            config(['app.tenant_code' => $this->instance.'-'.$i]);
            if ($precedent) {
                $this->postJson(route('esbtp.diplomes.modeles.apercu', $precedent))->assertNotFound();
            }
            foreach (['diplome', 'authenticite'] as $type) {
                $modele = $this->sauver($type, [
                    'etablissement' => $ecole, 'police' => ConfigurationModele::POLICES[$i],
                    'orientation' => $i === 1 ? 'landscape' : 'portrait',
                    'couleur' => ['#075985', '#166534', '#9f1239'][$i],
                    'numerotation' => 'E'.$i.'-{TYPE}-{ANNEE}/{NUM}',
                ] + $this->configuration($type));
                $this->publier($modele);
                $actif = $rendu->modelePublie($type);
                $this->assertSame(1, $actif->version);
                $this->assertSame($ecole, $actif->configuration['etablissement']);
                $ref = $actif->reference(18, 2026);
                $this->assertSame('E'.$i.'-'.($type === 'diplome' ? 'DIP' : 'AUT').'-2026/000018', $ref);
                $pdf = $rendu->pdf($actif, [
                    'nom' => 'KOUAMÉ-DUPONT DE LA RIVIÈRE', 'prenoms' => 'Éléonore Anaïs Marie-Christine',
                    'diplome' => 'Licence', 'specialite' => 'Énergie et procédés industriels',
                    'matricule' => 'FICTIF01', 'date_jury' => '2026-04-12', 'annee' => '2025-2026',
                ], $ref, 'https://exemple.invalid/verification/'.str_repeat('a', 64));
                $this->assertStringStartsWith('%PDF-', $pdf);
                $precedent = $actif;
            }
            $this->assertSame(2, ModeleDiplome::where('actif', true)->count());
        }
    }

    public function test_la_reprise_cree_une_nouvelle_version_sans_modifier_l_original(): void
    {
        $premier = $this->sauver('diplome', $this->configuration(), ['logo' => UploadedFile::fake()->image('logo.png', 90, 80)]);
        $this->postJson(route('esbtp.diplomes.modeles.publier', $premier))->assertUnprocessable();
        $this->publier($premier);
        $this->assertStringStartsWith('data:image/png;base64,', app(ImagesModele::class)->embarquer($premier->configuration)['logo']);
        $second = $this->sauver('diplome', ['titre' => 'Diplôme révisé'] + $this->configuration());
        $this->publier($second);
        $copie = $this->sauver('diplome', $premier->configuration, ['source_id' => $premier->id]);
        $this->publier($copie);
        $this->assertSame(3, $copie->version);
        $this->assertSame($premier->configuration, $copie->configuration);
        $this->assertTrue($copie->fresh()->actif);
        $this->assertNull($premier->fresh()->actif);
        $this->assertNull($second->fresh()->actif);
        $this->assertSame('Diplôme révisé', $second->fresh()->configuration['titre']);
        $this->assertSame(1, ModeleDiplome::where('actif', true)->count());
    }

    public function test_le_pv_reutilise_le_modele_publie_avec_pagination(): void
    {
        $modele = $this->sauver('pv', $this->configuration('pv'));
        $this->publier($modele);
        $rendu = app(RenduDiplome::class);
        $pdf = $rendu->pv($rendu->modelePublie('pv'), ['reference_pv' => 'PV-2026-001'], array_fill(0, 70, [
            'nom' => 'FICTIF', 'prenoms' => 'Élève test', 'matricule' => 'F01', 'decision' => 'Admis',
        ]), false);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(1, preg_match_all('~/Type\s*/Page\b~', $pdf));
    }

    public function test_le_service_refuse_toute_emission_sans_modele_publie(): void
    {
        $this->expectException(ValidationException::class);
        app(RenduDiplome::class)->modelePublie('diplome');
    }

    public function test_configuration_incomplete_html_bloc_duplique_et_debordement_sont_refuses(): void
    {
        $modele = $this->sauver('diplome', ['signataire' => null] + $this->configuration());
        $this->postJson(route('esbtp.diplomes.modeles.apercu', $modele))->assertOk();
        $this->postJson(route('esbtp.diplomes.modeles.publier', $modele))->assertJsonValidationErrors('signataire');
        foreach ([['titre' => '<i>Titre</i>'], ['blocs' => ['texte', 'texte', 'identite', 'resultat']], ['numerotation' => '{NUM}']] as $invalide) {
            $this->postJson(route('esbtp.diplomes.modeles.store'), [
                'type' => 'diplome', 'config' => $invalide + $this->configuration(),
            ])->assertUnprocessable();
        }
        $deborde = $this->sauver('diplome', ['texte' => str_repeat("Deux lignes.\n", 35)] + $this->configuration());
        $this->postJson(route('esbtp.diplomes.modeles.apercu', $deborde))->assertUnprocessable();
        $this->assertNull($deborde->fresh()->apercu_le);
    }

    public function test_les_droits_de_modeles_sont_requis_pour_toutes_les_actions(): void
    {
        $modele = $this->sauver('diplome', $this->configuration());
        $this->actingAs(User::factory()->create());
        $this->getJson(route('esbtp.diplomes.modeles.index'))->assertForbidden();
        $this->getJson(route('esbtp.diplomes.modeles.historique'))->assertForbidden();
        $this->postJson(route('esbtp.diplomes.modeles.store'))->assertForbidden();
        $this->postJson(route('esbtp.diplomes.modeles.apercu', $modele))->assertForbidden();
        $this->postJson(route('esbtp.diplomes.modeles.publier', $modele))->assertForbidden();
    }

    public function test_editeur_ajax_confirmation_integree_et_historique_par_curseur(): void
    {
        $config = $this->configuration();
        foreach (range(1, 9) as $version) {
            ModeleDiplome::create([
                'type' => 'diplome', 'version' => $version, 'configuration' => $config,
                'created_by' => $this->agent->id,
            ]);
        }
        $this->get(route('esbtp.diplomes.modeles.index'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('id="dm-confirm"', false)->assertSee('id="dm-cancel"', false)
            ->assertSee('id="dm-accept"', false)->assertSee('Charger plus');
        $this->assertStringNotContainsString('confirm(', file_get_contents(resource_path('views/esbtp/diplomes/modeles/script.blade.php')));
        $premiere = $this->getJson(route('esbtp.diplomes.modeles.historique'))->assertOk()->json();
        $this->assertSame(8, substr_count($premiere['html'], 'class="dm-version"'));
        $derniere = $this->getJson($premiere['suite'])->assertOk()->json();
        $this->assertNull($derniere['suite']);
        $this->assertSame(1, substr_count($derniere['html'], 'class="dm-version"'));
        $this->assertStringContainsString('Version 1', $derniere['html']);
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_simulation_du_cev_sans_publication_ni_emission(): void
    {
        gc_collect_cycles();
        config(['app.tenant_code' => 'presentation']);
        $this->agent->givePermissionTo(Permission::findOrCreate('diplomes.view', 'web'));
        foreach (['authenticite' => 'institutionnel', 'diplome' => 'ornemental'] as $type => $style) {
            $modele = $this->sauver($type, \App\Domain\Diplomes\StylesAttestation::appliquer($type, $style, $this->configuration($type)));
            $url = route('esbtp.diplomes.modeles.apercu', $modele);
            $this->postJson($url, ['simulation' => true])->assertNotFound();
            $fiche = \App\Domain\Diplomes\DossierDiplome::forceCreate([
                'matricule' => config("simulation_cev.$type"), 'date_jury' => today(),
                'diplome' => 'Licence', 'annee' => '2025-2026', 'decision' => 'en_attente',
                'statut' => 'a_verifier', 'cle_dossier' => hash('sha256', $type),
                'created_by' => $this->agent->id, 'updated_by' => $this->agent->id,
            ]);
            $pdf = $this->postJson($url, ['simulation' => true])->assertOk();
            \App\Helpers\SettingsHelper::setOrCreate('school_name', 'Institut des Arts', 'general', 'string');
            \App\Helpers\SettingsHelper::setOrCreate('pdf_primary_color', '#74365a', 'pdf', 'string');
            $lien = $pdf->headers->get('X-Simulation-Cev');
            $this->get($lien)->assertOk()->assertSee('Institut des Arts')->assertSee('#74365a')->assertSee('SANS VALEUR OFFICIELLE')->assertSee($fiche->matricule);
            $this->assertNull($modele->fresh()->apercu_le);
            $this->assertFalse($fiche->attestations()->exists());
            $fiche->update(['decision' => 'admis']);
            $this->get($lien)->assertNotFound();
        }
    }
}
