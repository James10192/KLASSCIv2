<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\SessionJury;
use App\Helpers\SettingsHelper;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class RegistreDiplomesTest extends TestCase
{
    use DatabaseTransactions;

    private User $agent;
    private User $direction;
    private ESBTPEtudiant $eleve;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class]);
        config(['app.tenant_code' => 'registre-'.uniqid()]);
        Storage::fake('local');
        foreach (['diplomes.view', 'diplomes.create', 'diplomes.approve'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->agent = User::factory()->create()->givePermissionTo(['diplomes.view', 'diplomes.create']);
        $this->direction = User::factory()->create()->givePermissionTo(['diplomes.view', 'diplomes.approve']);
        $this->eleve = ESBTPEtudiant::factory()->create(['nom' => 'DUPRÉ', 'prenoms' => 'Grâce Élodie']);
        $this->actingAs($this->agent);
    }

    private function saisie(): array
    {
        return [
            'matricule' => $this->eleve->matricule, 'decision' => 'admis', 'diplome' => 'Licence',
            'specialite' => 'Génie civil', 'annee' => '2024-2025', 'date_jury' => '2025-06-30',
        ];
    }

    private function preuve(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('jury.pdf', '%PDF-1.7 preuve fictive');
    }

    private function valider(DossierDiplome $dossier)
    {
        return $this->postJson(route('esbtp.diplomes.controle', $dossier), [
            'revision' => $dossier->revision, 'action' => 'valider', 'compare' => 1, 'controle' => $dossier->empreinteControle(),
        ]);
    }

    private function modeValidation(string $mode): void
    {
        SettingsHelper::setOrCreate('diplome_validation_mode', $mode, 'general', 'string');
    }

    public function test_validation_manuelle_reservee_a_un_auteur_habilite_et_non_retroactive(): void
    {
        $this->modeValidation('independante');
        $this->post(route('esbtp.diplomes.store'), $this->saisie() + ['preuve' => $this->preuve()])
            ->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->modeValidation('manuelle');
        $this->valider($ligne)->assertForbidden();
        $this->agent->givePermissionTo('diplomes.approve');
        $this->modeValidation('independante');
        $this->valider($ligne)->assertUnprocessable()->assertJsonValidationErrors('acteur');
        $this->modeValidation('manuelle');
        $this->assertFalse($ligne->refresh()->eligible());
        $this->assertNotNull($ligne->blocage());
        $this->valider($ligne)->assertRedirect();
        $this->assertSame($this->agent->id, $ligne->refresh()->approved_by);
        $this->assertTrue($ligne->eligible());
        $this->assertNull($ligne->blocage());
    }

    public function test_validation_automatique_a_la_saisie_complete_par_un_agent_habilite(): void
    {
        $this->modeValidation('automatique');
        $this->agent->givePermissionTo('diplomes.approve');
        $this->post(route('esbtp.diplomes.store'), $this->saisie() + ['preuve' => $this->preuve()])
            ->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->assertSame('valide', $ligne->statut);
        $this->assertSame($this->agent->id, $ligne->approved_by);
        $this->assertTrue($ligne->eligible());
        $this->assertNull($ligne->blocage());
        $this->assertGreaterThanOrEqual(2, $ligne->evenements()->count());
    }

    public function test_mode_automatique_sans_permission_conserve_la_validation_par_la_direction(): void
    {
        $this->modeValidation('automatique');
        $this->post(route('esbtp.diplomes.store'), $this->saisie() + ['preuve' => $this->preuve()])
            ->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->assertSame('a_verifier', $ligne->statut);
        $this->assertFalse($ligne->eligible());
        $this->assertNotNull($ligne->blocage());
        $this->actingAs($this->direction);
        $this->valider($ligne)->assertRedirect();
        $this->assertTrue($ligne->refresh()->eligible());
    }

    public function test_mode_automatique_sans_justificatif_ne_valide_pas(): void
    {
        $this->modeValidation('automatique');
        $this->agent->givePermissionTo('diplomes.approve');
        $this->post(route('esbtp.diplomes.store'), $this->saisie())->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->assertSame('a_verifier', $ligne->statut);
        $this->assertNull($ligne->approved_by);
        $this->assertFalse($ligne->eligible());
        $this->assertNotNull($ligne->blocage());
    }

    public function test_dossier_historique_sans_preuve_retour_correction_validation_et_integrite(): void
    {
        $this->get(route('esbtp.diplomes.create', ['etudiant_id' => $this->eleve->id]))
            ->assertOk()->assertSee($this->eleve->matricule);
        $this->post(route('esbtp.diplomes.store'), $this->saisie())->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->assertFalse($ligne->eligible());
        $this->valider($ligne)->assertForbidden();
        $this->agent->givePermissionTo('diplomes.approve');
        $this->valider($ligne)->assertUnprocessable()->assertJsonValidationErrors('acteur');
        $this->actingAs($this->direction);
        $this->valider($ligne)->assertUnprocessable()->assertJsonValidationErrors('preuve');
        $this->post(route('esbtp.diplomes.controle', $ligne), [
            'revision' => 1, 'action' => 'retour', 'motif' => 'Justificatif manquant',
        ])->assertSessionHasNoErrors();
        $this->assertSame('correction', $ligne->refresh()->statut);
        $this->actingAs($this->agent)->put(route('esbtp.diplomes.update', $ligne), $this->saisie() + [
            'revision' => 2, 'motif' => 'Justificatif retrouvé', 'preuve' => $this->preuve(),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->direction);
        $this->valider($ligne)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->valider($ligne->refresh())->assertRedirect();
        $this->assertTrue($ligne->refresh()->eligible());
        $this->assertSame('DUPRÉ', $ligne->donnees_approuvees['nom']);
        $this->assertSame(4, $ligne->evenements()->count());
        $this->get(route('esbtp.diplomes.justificatif', $ligne))->assertOk();
        $this->get(route('esbtp.diplomes.show', $ligne))->assertOk()->assertSee('Décision validée');
        $this->get(route('esbtp.diplomes.index', ['statut' => 'pret']))->assertOk()->assertSee($this->eleve->matricule);
        $this->eleve->update(['nom' => 'NOUVEAU NOM']);
        $this->get(route('esbtp.diplomes.show', $ligne))->assertOk()->assertSee('DUPRÉ')->assertSee('diffère de l’identité validée');
        Storage::disk('local')->put($ligne->preuve, 'modifié');
        $this->get(route('esbtp.diplomes.index', ['q' => $this->eleve->matricule]), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('Justificatif ou validation à vérifier')->assertDontSee('Prêt à émettre');
        $this->assertFalse($ligne->eligible());
        $this->get(route('esbtp.diplomes.justificatif', $ligne))->assertNotFound();
    }

    public function test_matricule_inconnu_preuve_privee_doublon_et_isolation(): void
    {
        $data = ['matricule' => 'INCONNU-REGISTRE'] + $this->saisie();
        $this->post(route('esbtp.diplomes.store'), $data + ['preuve' => $this->preuve()])->assertSessionHasNoErrors();
        $dossier = DossierDiplome::sole();
        $this->assertNull($dossier->etudiant_id);
        $this->post(route('esbtp.diplomes.store'), $data + ['preuve' => $this->preuve()])->assertSessionHasErrors('matricule');
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->actingAs($this->direction);
        $this->valider($dossier)->assertUnprocessable()->assertJsonValidationErrors('matricule');
        $this->actingAs(User::factory()->create()->givePermissionTo('diplomes.view'))
            ->getJson(route('esbtp.diplomes.justificatif', $dossier))->assertForbidden();
        config(['app.tenant_code' => 'autre-'.uniqid()]);
        $this->actingAs($this->agent)->get(route('esbtp.diplomes.show', $dossier))->assertNotFound();
        $this->get(route('esbtp.diplomes.justificatif', $dossier))->assertNotFound();
        $this->assertSame(0, DossierDiplome::count());
    }

    public function test_session_candidats_moyenne_indicative_pv_imprime_depot_unique_et_page_obligatoire(): void
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create();
        $classe = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id, 'systeme_academique' => 'BTS']);
        $contexte = ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id];
        ESBTPInscription::factory()->create($contexte + [
            'etudiant_id' => $this->eleve->id, 'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ]);
        ESBTPBulletin::factory()->create($contexte + [
            'etudiant_id' => $this->eleve->id, 'periode' => 'semestre1', 'moyenne_generale' => 16.75,
        ]);
        $this->get(route('esbtp.diplomes.sessions.create', $contexte))->assertOk();
        $this->post(route('esbtp.diplomes.sessions.store'), $contexte + [
            'reference' => 'PV-001', 'promotion' => 'Promotion 2025', 'type_jury' => 'Ordinaire',
            'diplome' => 'Licence', 'specialite' => 'Génie civil', 'date_jury' => '2025-06-30',
        ])->assertSessionHasNoErrors();
        $session = SessionJury::sole();
        $this->get(route('esbtp.diplomes.sessions.show', $session))
            ->assertOk()->assertSee('S1 16,75')->assertSee('Décision à saisir');
        $this->assertSame(0, $session->dossiers()->count());
        ModeleDiplome::forceCreate([
            'type' => 'pv', 'version' => 1, 'actif' => true, 'publie_le' => now(),
            'publie_par' => $this->agent->id, 'created_by' => $this->agent->id,
            'configuration' => array_replace(ConfigurationModele::initiale('pv'), [
                'etablissement' => 'École de test', 'signataire' => 'Ada', 'fonction' => 'Direction',
            ]),
        ]);
        $pdf = $this->get(route('esbtp.diplomes.sessions.imprimer', $session))->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->postJson(route('esbtp.diplomes.sessions.scan', $session), ['preuve' => $this->preuve()])
            ->assertOk()->assertExactJson(['message' => 'PV signé archivé. Vérifiez les décisions par rapport au scan.']);
        $this->post(route('esbtp.diplomes.sessions.scan', $session), ['preuve' => $this->preuve()])->assertSessionHasErrors('preuve');
        foreach (['diplome' => 'Master', 'specialite' => 'Commerce'] as $champ => $valeur) {
            $this->postJson(route('esbtp.diplomes.store'), [$champ => $valeur, 'session_id' => $session->id] + $this->saisie())
                ->assertUnprocessable()->assertJsonValidationErrors($champ);
        }
        $this->post(route('esbtp.diplomes.store'), $this->saisie() + ['session_id' => $session->id])->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $this->actingAs($this->direction);
        $this->valider($ligne)->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->actingAs($this->agent)->put(route('esbtp.diplomes.update', $ligne), $this->saisie() + [
            'revision' => 1, 'motif' => 'Page corrigée', 'page_pv' => 2,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->direction);
        $this->valider($ligne->refresh())->assertRedirect();
        $this->assertTrue($ligne->refresh()->eligible());
        $this->assertSame('PV-001', $ligne->donnees_approuvees['reference_pv']);
    }

    public function test_la_validation_refuse_un_changement_identite_pendant_la_comparaison(): void
    {
        $this->post(route('esbtp.diplomes.store'), $this->saisie() + ['preuve' => $this->preuve()])
            ->assertSessionHasNoErrors();
        $ligne = DossierDiplome::sole();
        $controle = $ligne->empreinteControle();
        $this->eleve->update(['nom' => 'AUTRE NOM']);
        $this->actingAs($this->direction)->postJson(route('esbtp.diplomes.controle', $ligne), [
            'revision' => 1, 'action' => 'valider', 'compare' => 1, 'controle' => $controle,
        ])->assertUnprocessable()->assertJsonValidationErrors('controle');
        $this->assertSame('a_verifier', $ligne->refresh()->statut);
    }

    public function test_liste_lmd_et_pagination_ajax_sans_decision_automatique(): void
    {
        $annee = ESBTPAnneeUniversitaire::factory()->create();
        $classe = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id, 'niveau_etude_id' => \App\Models\ESBTPNiveauEtude::factory()->create(['type' => 'Licence', 'year' => 3])->id]);
        $contexte = ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id];
        ESBTPInscription::factory()->create($contexte + [
            'etudiant_id' => $this->eleve->id, 'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ]);
        \Illuminate\Support\Facades\DB::table('esbtp_lmd_bulletins')->insert($contexte + [
            'etudiant_id' => $this->eleve->id, 'semestre' => 6, 'moyenne_generale' => 14.55,
        ]);
        $this->post(route('esbtp.diplomes.sessions.store'), $contexte + [
            'reference' => 'LMD-PV', 'promotion' => 'Promotion L3', 'type_jury' => 'Ordinaire',
            'diplome' => 'Licence', 'date_jury' => '2025-06-30',
        ])->assertSessionHasNoErrors();
        $session = SessionJury::sole();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get(route('esbtp.diplomes.sessions.show', $session), $ajax)
            ->assertOk()->assertSee('S6 14,55')->assertSee('Décision à saisir')->assertDontSee('<html', false);
        $this->assertSame(0, $session->dossiers()->count());
        $this->get(route('esbtp.diplomes.sessions.index', ['q' => 'LMD']), $ajax)
            ->assertOk()->assertSee('LMD-PV')->assertDontSee('<html', false);
        $this->get(route('esbtp.diplomes.index', ['session_id' => $session->id]), $ajax)
            ->assertOk()->assertSee('Aucun dossier trouvé');
    }

    public function test_reglage_de_validation_reserve_et_conserve_si_absent(): void
    {
        $url = route('esbtp.settings.update');
        $this->putJson($url, ['setting_diplome_validation_mode' => 'automatique'])->assertForbidden();
        $this->agent->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->putJson($url, ['setting_diplome_validation_mode' => 'invalid'])->assertStatus(422);
        foreach (['manuelle', 'automatique', 'independante'] as $mode) {
            $this->putJson($url, ['setting_diplome_validation_mode' => $mode])->assertOk();
            $this->assertSame($mode, SettingsHelper::get('diplome_validation_mode'));
            $this->putJson($url, ['setting_school_subtitle' => 'test'])->assertOk();
            $this->assertSame($mode, SettingsHelper::get('diplome_validation_mode'));
        }
    }

    public function test_recette_limitee_a_presentation_et_aux_administrateurs(): void
    {
        $url = route('esbtp.diplomes.recette', 'authenticite');
        $this->post($url)->assertForbidden();
        $this->agent->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->post($url)->assertNotFound();
    }

    public function test_emission_de_recette_sans_double_creation(): void
    {
        $this->agent->givePermissionTo(Permission::findOrCreate('system.manage', 'web'));
        $this->agent->givePermissionTo(Permission::findOrCreate('diplomes.issue', 'web'));
        config(['app.tenant_code' => 'presentation']);
        $this->modeValidation('manuelle');
        $this->agent->givePermissionTo('diplomes.approve');
        foreach (['authenticite', 'diplome'] as $type) {
            $url = route('esbtp.diplomes.recette', $type);
            $this->post($url)->assertRedirect()->assertSessionHasNoErrors();
            $dossier = DossierDiplome::latest('id')->firstOrFail();
            $this->post($url)->assertRedirect(route('esbtp.diplomes.show', $dossier));
            $this->valider($dossier)->assertRedirect();
            $this->assertTrue($dossier->refresh()->eligible());
            ModeleDiplome::forceCreate([
                'type' => $type, 'version' => 3, 'actif' => true, 'publie_le' => now(),
                'publie_par' => $this->direction->id, 'created_by' => $this->agent->id,
                'configuration' => \App\Domain\Diplomes\StylesAttestation::appliquer(
                    $type, $type === 'diplome' ? 'ornemental' : 'institutionnel',
                    array_replace(ConfigurationModele::initiale($type), [
                        'etablissement' => 'Institut de démonstration', 'signataire' => 'Direction fictive',
                        'fonction' => 'Direction', 'numerotation' => 'TEST/{TYPE}/{ANNEE}/{NUM}',
                    ])
                ),
            ]);
            $this->postJson(route('esbtp.diplomes.emettre', [$dossier, $type]))->assertOk();
            $attestation = $dossier->attestations()->sole();
            $this->get(route('esbtp.diplomes.download', $attestation))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->get(route('diplomes.verifier', $attestation->jeton_qr))->assertOk()
                ->assertSee('SANS VALEUR OFFICIELLE')->assertSee($attestation->reference);
        }
        $this->assertSame(2, DossierDiplome::count());
    }
}
