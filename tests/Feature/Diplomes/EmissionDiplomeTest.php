<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\EmissionDiplomeService;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\PreuveDiplome;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\ESBTPEtudiant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class EmissionDiplomeTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;
    private User $etudiant;
    private DossierDiplome $dossier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class]);
        Storage::fake('local');
        config(['app.tenant_code' => 'ecole-test-'.uniqid()]);
        foreach (['diplomes.view', 'diplomes.issue', 'diplomes.request_own'] as $droit) {
            Permission::findOrCreate($droit, 'web');
        }
        $this->agent = User::factory()->create()->givePermissionTo(['diplomes.view', 'diplomes.issue']);
        $this->etudiant = User::factory()->create()->givePermissionTo('diplomes.request_own');
        $profil = ESBTPEtudiant::factory()->create(['user_id' => $this->etudiant->id, 'nom' => 'DUPRÉ', 'prenoms' => 'Élise']);
        $saisie = User::factory()->create();
        $this->dossier = DossierDiplome::create([
            'matricule' => $profil->matricule, 'etudiant_id' => $profil->id,
            'diplome' => 'Licence de gestion', 'specialite' => 'Comptabilité', 'mention' => 'Bien',
            'date_jury' => '2025-08-20', 'reference_pv' => 'PV-CONFIDENTIEL-001',
            'annee' => '2024-2025', 'decision' => 'admis', 'statut' => 'valide',
            'cle_dossier' => hash('sha256', uniqid()), 'created_by' => $saisie->id, 'updated_by' => $saisie->id,
            'approved_at' => now(), 'approved_by' => User::factory()->create()->id,
        ] + PreuveDiplome::enregistrer(UploadedFile::fake()->createWithContent('preuve.pdf', '%PDF-1.7 preuve fictive')));
        $this->dossier->update(['donnees_approuvees' => $this->dossier->donnees()]);
        $this->actingAs($this->agent);
    }

    private function publier(string $type, int $version = 1, ?string $ecole = null): ModeleDiplome
    {
        return ModeleDiplome::forceCreate([
            'type' => $type, 'version' => $version, 'actif' => true, 'publie_le' => now(),
            'publie_par' => $this->agent->id, 'created_by' => $this->agent->id,
            'configuration' => array_replace(ConfigurationModele::initiale($type), [
                'etablissement' => $ecole ?? 'Institut de démonstration '.$version, 'signataire' => 'Mme Diallo',
                'fonction' => 'Direction', 'numerotation' => ($ecole ?? 'TEST').'/{TYPE}/{ANNEE}/{NUM}',
                'entete' => null, 'pied' => null,
            ]),
        ]);
    }

    public function test_trois_instances_emettent_les_deux_types_sans_partager_modeles_ni_archives(): void
    {
        $emission = app(EmissionDiplomeService::class);
        $archives = [];
        foreach (['ABIDJAN-TEST', 'USAT-TEST', 'ECOLE-TIERS'] as $code) {
            config(['app.tenant_code' => $code]);
            $this->assertSame(0, ModeleDiplome::count());
            $this->assertSame(0, AttestationDiplome::count());
            $dossier = $this->dossier->replicate();
            $dossier->cle_dossier = hash('sha256', uniqid());
            $dossier->forceFill(PreuveDiplome::enregistrer(UploadedFile::fake()->createWithContent('preuve.pdf', '%PDF-1.7 '.$code)));
            $dossier->donnees_approuvees = $dossier->donnees();
            $dossier->save();
            foreach (['diplome', 'authenticite'] as $type) {
                $modele = $this->publier($type, 1, $code);
                $piece = $emission->emettre($dossier, $type, $this->agent);
                $this->assertSame($modele->id, $piece->modele_id);
                $this->assertStringStartsWith($code.'/', $piece->reference);
                $this->assertSame($code, $piece->document->snapshot['etablissement']);
                $archives[] = $piece->document->path;
            }
        }
        $this->assertCount(6, array_unique($archives));
        Storage::disk('local')->assertExists($archives);
    }

    public function test_droits_modele_et_dossier_sont_controles_et_l_apercu_ne_numerote_pas(): void
    {
        $url = route('esbtp.diplomes.emettre', [$this->dossier, 'diplome']);
        $lecteur = User::factory()->create()->givePermissionTo('diplomes.view');
        $this->actingAs($lecteur)->postJson($url)->assertForbidden();
        $this->actingAs($this->agent)->postJson($url)->assertJsonValidationErrors('modele');
        $this->publier('diplome');
        $this->dossier->update(['statut' => 'a_verifier']);
        $this->postJson($url)->assertJsonValidationErrors('dossier');
        $this->get(route('esbtp.diplomes.preview', [$this->dossier, 'diplome']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertFalse($this->dossier->attestations()->exists());
        $this->dossier->update(['statut' => 'valide']);
        Storage::disk('local')->delete($this->dossier->preuve);
        $this->postJson($url)->assertJsonValidationErrors('dossier');
    }

    public function test_la_premiere_emission_verrouille_le_dossier_sans_verrouiller_les_intervalles_vides(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Verrous InnoDB uniquement.');
        }

        $this->publier('diplome');
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            app(EmissionDiplomeService::class)->emettre($this->dossier, 'diplome', $this->agent);
            $lectures = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => strtolower($sql))
                ->filter(fn ($sql) => str_starts_with($sql, 'select') && str_contains($sql, 'for update'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertTrue($lectures->contains(fn ($sql) => str_contains($sql, 'diplome_dossiers')));
        $this->assertFalse($lectures->contains(fn ($sql) => str_contains($sql, 'diplome_attestations')));
    }

    public function test_double_clic_original_fige_controle_proprietaire_et_verification_publique(): void
    {
        $modele = $this->publier('diplome');
        $url = route('esbtp.diplomes.emettre', [$this->dossier, 'diplome']);
        $this->postJson($url)->assertOk()->assertJsonStructure(['html', 'message']);
        $this->postJson($url)->assertOk();
        $piece = $this->dossier->attestations()->sole();
        $telecharger = route('esbtp.diplomes.download', $piece);
        $pdf = $this->get($telecharger)->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(hash('sha256', $pdf), $piece->document->checksum_sha256);
        $modele->forceFill(['actif' => null])->save();
        $this->publier('diplome', 2);
        $this->dossier->etudiant->update(['nom' => 'NOUVEAU']);
        $this->assertSame($pdf, $this->actingAs($this->etudiant)->get($telecharger)->assertOk()->getContent());
        $this->assertSame('DUPRÉ', $piece->document->snapshot['donnees']['nom']);
        $autre = User::factory()->create()->givePermissionTo('diplomes.request_own');
        $this->actingAs($autre)->get($telecharger)->assertForbidden();
        auth()->logout();
        $qr = route('diplomes.verifier', $piece->jeton_qr);
        $this->get($qr)->assertOk()->assertSee('Attestation valide')->assertSee($piece->reference)
            ->assertSee('Institut de démonstration 1')->assertDontSee('DUPRÉ')->assertDontSee($this->dossier->matricule)
            ->assertDontSee('PV-CONFIDENTIEL-001')->assertDontSee('Licence de gestion')->assertDontSee($telecharger);
        $this->get(route('diplomes.verifier', str_repeat('a', 64)))->assertNotFound();
        $instance = config('app.tenant_code');
        config(['app.tenant_code' => 'autre-instance']);
        $this->get($qr)->assertNotFound();
        config(['app.tenant_code' => $instance]);
        Storage::disk('local')->put($piece->document->path, 'altération');
        $this->get($qr)->assertNotFound();
        $this->actingAs($this->agent)->get($telecharger)->assertStatus(409);
    }

    public function test_annulation_et_reemission_liees_sans_ecrasement_ni_double_creation(): void
    {
        $this->publier('authenticite');
        $service = app(EmissionDiplomeService::class);
        $piece = $service->emettre($this->dossier, 'authenticite', $this->agent);
        $qr = route('diplomes.verifier', $piece->jeton_qr);
        $motif = ['motif' => 'Correction du signataire'];
        $annuler = route('esbtp.diplomes.annuler', $piece);
        $this->postJson($annuler, [])->assertJsonValidationErrors('motif');
        $this->postJson($annuler, $motif)->assertOk();
        $this->agent->givePermissionTo(Permission::findOrCreate('diplomes.create', 'web'));
        $this->putJson(route('esbtp.diplomes.update', $this->dossier), [
            'revision' => $this->dossier->fresh()->revision,
            'matricule' => ESBTPEtudiant::factory()->create()->matricule,
            'diplome' => 'Licence de gestion', 'decision' => 'admis', 'date_jury' => '2025-08-20',
            'annee' => '2024-2025', 'motif' => 'Remplacement du bénéficiaire',
        ])->assertUnprocessable()->assertJsonValidationErrors('matricule');
        $this->assertSame($this->dossier->etudiant_id, $this->dossier->fresh()->etudiant_id);
        $this->get($qr)->assertOk()->assertSee('Attestation annulée');
        $this->get(route('esbtp.diplomes.download', $piece))->assertStatus(409);
        $this->postJson(route('esbtp.diplomes.emettre', [$this->dossier, 'authenticite']))->assertJsonValidationErrors('attestation');
        $url = route('esbtp.diplomes.reemettre', $piece);
        $this->postJson($url, $motif)->assertOk();
        $this->postJson($url, $motif)->assertOk();
        $nouvelle = AttestationDiplome::where('remplace_id', $piece->id)->sole();
        $this->assertSame($piece->document_id, $nouvelle->document->supersedes_document_id);
        $this->assertNotSame($piece->reference, $nouvelle->reference);
        $this->assertSame(2, $this->dossier->attestations()->count());
        $this->assertSame(3, $this->dossier->evenements()->count());
        Storage::disk('local')->assertExists([$piece->document->path, $nouvelle->document->path]);
        $this->get($qr)->assertOk()->assertSee('Attestation remplacée')->assertDontSee($nouvelle->reference);
        $this->get(route('diplomes.verifier', $nouvelle->jeton_qr))->assertOk()->assertSee('Attestation valide');
    }
}
