<?php

namespace Tests\Feature\Inscriptions;

use App\Domain\Inscriptions\StatutRedoublant;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPCandidature;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPReinscriptionDemande;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * « Redoublant ? » posé là où une inscription se crée : nouvelle inscription
 * (formulaire et « Accepter et inscrire », même enregistrement) et
 * réinscription d'une demande en ligne. Un motif manquant refuse AVANT toute
 * écriture.
 */
class QuestionRedoublantALaCreationTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'admin.access', 'inscriptions.view', 'inscriptions.create',
        'inscriptions.candidatures.view', 'inscriptions.candidatures.process',
        'reinscriptions.demandes.view', 'reinscriptions.demandes.process', 'students.view', 'classes.view',
    ];

    private User $agent;

    private ESBTPAnneeUniversitaire $annee;

    private ESBTPFiliere $filiere;

    private ESBTPNiveauEtude $niveau;

    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-05 10:15:00');
        Mail::fake();
        Notification::fake();
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);

        foreach ([...self::PERMISSIONS, 'paiements.create', StatutRedoublant::PERMISSION] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $this->agent = User::factory()->create();
        $this->agent->givePermissionTo([...self::PERMISSIONS, StatutRedoublant::PERMISSION]);

        $this->annee = ESBTPAnneeUniversitaire::factory()->create(['name' => '2026-2027', 'is_current' => true,
            'start_date' => '2026-09-01', 'end_date' => '2027-07-31']);
        $this->filiere = ESBTPFiliere::factory()->create(['name' => 'Génie civil']);
        $this->niveau = ESBTPNiveauEtude::factory()->create(['name' => 'BTS 1', 'year' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_nouvel_eleve_declare_redoublant_sans_motif_n_est_pas_inscrit(): void
    {
        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve(['redoublant' => '1']))
            ->assertStatus(422)->assertJsonValidationErrors('redoublant_motif');

        $this->assertSame(0, ESBTPInscription::count());
    }

    public function test_un_nouvel_eleve_declare_redoublant_avec_motif_est_corrige_a_son_nom(): void
    {
        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve([
            'redoublant' => '1', 'redoublant_motif' => 'Redouble sa 1re année, venu du lycée de Bouaké',
        ]))->assertOk()->assertJsonPath('ok', true);

        $inscription = ESBTPInscription::sole();
        $this->assertTrue((bool) $inscription->is_redoublant);
        $this->assertSame(StatutRedoublant::SOURCE_CORRIGE, $inscription->redoublant_source);
        $this->assertSame($this->agent->id, (int) $inscription->redoublant_confirme_par);
        $this->assertSame('Redouble sa 1re année, venu du lycée de Bouaké', $inscription->redoublant_motif);
    }

    public function test_creation_conserve_nationalite_affectation_et_reserve_au_rejeu_ajax(): void
    {
        $data = $this->nouvelEleve([
            'submission_token' => (string) \Illuminate\Support\Str::uuid(),
            'nationalite' => 'Ivoirienne',
            'affectation_status' => 'non_affecté',
            'is_sous_reserve' => '1',
            'condition_reserve' => 'Justificatif à fournir',
        ]);
        $this->actingAs($this->agent);
        $first = $this->postJson(route('esbtp.inscriptions.store'), $data)->assertOk()->assertJsonPath('ok', true);
        $this->postJson(route('esbtp.inscriptions.store'), $data)->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('redirect', $first->json('redirect'));
        $inscription = ESBTPInscription::sole();
        $this->assertSame('Ivoirienne', $inscription->etudiant->nationalite);
        $this->assertSame('non_affecté', $inscription->affectation_status);
        $this->assertTrue((bool) $inscription->is_sous_reserve);
        $this->assertSame('Justificatif à fournir', $inscription->condition_reserve);
    }

    public function test_le_statut_mesrs_choisi_est_conserve_pour_chaque_dossier(): void
    {
        $this->actingAs($this->agent);
        foreach (['non_affecté', 'réaffecté', 'affecté'] as $statut) {
            $data = $this->nouvelEleve(['affectation_status' => $statut]);
            $this->postJson(route('esbtp.inscriptions.store'), $data)->assertOk()->assertJsonPath('ok', true);
            $this->assertSame($statut, ESBTPInscription::where('classe_id', $data['classe_id'])->sole()->affectation_status);
        }
        $this->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve(['affectation_status' => 'inconnu']))
            ->assertUnprocessable()->assertJsonValidationErrors('affectation_status');
        $this->assertSame(3, ESBTPInscription::count());
    }

    public function test_repondre_non_confirme_la_proposition(): void
    {
        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve(['redoublant' => '0']))
            ->assertOk();

        $inscription = ESBTPInscription::sole();
        $this->assertFalse((bool) $inscription->is_redoublant);
        $this->assertSame(StatutRedoublant::SOURCE_CONFIRME, $inscription->redoublant_source);
    }

    public function test_sans_le_droit_de_confirmer_la_reponse_est_ignoree(): void
    {
        $agent = User::factory()->create();
        $agent->givePermissionTo(self::PERMISSIONS);

        $this->actingAs($agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve(['redoublant' => '1']))
            ->assertOk();

        $inscription = ESBTPInscription::sole();
        $this->assertFalse((bool) $inscription->is_redoublant);
        $this->assertSame(StatutRedoublant::SOURCE_DEDUIT, $inscription->redoublant_source);
    }

    public function test_la_proposition_de_reinscription_donne_le_niveau_de_l_annee_d_avant(): void
    {
        $demande = $this->demandeAvecAnneePassee();

        $this->actingAs($this->agent)
            ->getJson(route('esbtp.reinscription-demandes.proposition', ['demande' => $demande, 'annee' => $this->annee->id]))
            ->assertOk()->assertJsonPath('niveau_avant', $this->niveau->id);
    }

    public function test_reinscrire_une_demande_en_changeant_la_proposition_exige_un_motif_sans_rien_reserver(): void
    {
        $demande = $this->demandeAvecAnneePassee();

        // Même niveau que l'an dernier : la proposition est « oui ».
        $this->actingAs($this->agent)->postJson(route('esbtp.reinscription-demandes.convertir', $demande), [
            'classe_id' => $this->classe('1A BTS bis')->id, 'decision' => 'passage', 'redoublant' => '0',
        ])->assertStatus(422)->assertJsonValidationErrors('redoublant_motif');

        $this->assertSame('en_attente', $demande->fresh()->statut);
        $this->assertSame(1, ESBTPInscription::where('etudiant_id', $demande->etudiant_id)->count());
    }

    public function test_reinscrire_une_demande_enregistre_la_reponse(): void
    {
        $demande = $this->demandeAvecAnneePassee();

        $this->actingAs($this->agent)->postJson(route('esbtp.reinscription-demandes.convertir', $demande), [
            'classe_id' => $this->classe('1A BTS bis')->id, 'decision' => 'redoublement', 'redoublant' => '1',
        ])->assertOk()->assertJsonPath('ok', true);

        $inscription = ESBTPInscription::findOrFail($demande->fresh()->inscription_id);
        $this->assertTrue((bool) $inscription->is_redoublant);
        $this->assertSame(StatutRedoublant::SOURCE_CONFIRME, $inscription->redoublant_source);
    }

    public function test_une_inscription_d_avant_non_finalisee_compte_comme_a_l_enregistrement(): void
    {
        // Pas encore finalisee : la fenetre ne la voit pas comme « quittee »,
        // mais l'enregistrement la compte. L'ecran doit proposer la meme chose.
        $demande = $this->demandeAvecAnneePassee(['workflow_step' => 'valide']);

        $this->actingAs($this->agent)
            ->getJson(route('esbtp.reinscription-demandes.proposition', ['demande' => $demande, 'annee' => $this->annee->id]))
            ->assertOk()->assertJsonPath('niveau_avant', $this->niveau->id);

        $this->actingAs($this->agent)->postJson(route('esbtp.reinscription-demandes.convertir', $demande), [
            'classe_id' => $this->classe('1A BTS attente')->id, 'decision' => 'redoublement', 'redoublant' => '1',
        ])->assertStatus(422)->assertSee('Finalisez');
        $this->assertSame('en_attente', $demande->fresh()->statut);
        ESBTPInscription::where('etudiant_id', $demande->etudiant_id)->update(['workflow_step' => 'etudiant_cree']);

        // Une fois le dossier finalisé, la proposition reste valable sans motif.
        $this->actingAs($this->agent)->postJson(route('esbtp.reinscription-demandes.convertir', $demande), [
            'classe_id' => $this->classe('1A BTS bis')->id, 'decision' => 'redoublement', 'redoublant' => '1',
        ])->assertOk();
    }

    public function test_sans_inscription_d_avant_la_proposition_est_non(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create(['nom' => 'BAMBA', 'prenoms' => 'Ali', 'matricule' => 'MAT-X']);
        $demande = ESBTPReinscriptionDemande::forceCreate([
            'etudiant_id' => $etudiant->id, 'annee_universitaire_id' => $this->annee->id,
            'statut' => 'en_attente', 'consentement_at' => now(),
        ]);

        $this->actingAs($this->agent)
            ->getJson(route('esbtp.reinscription-demandes.proposition', ['demande' => $demande, 'annee' => $this->annee->id]))
            ->assertOk()->assertJsonPath('niveau_avant', null);
    }

    public function test_les_fenetres_posent_la_question_a_qui_peut_confirmer(): void
    {
        $this->actingAs($this->agent)->get(route('esbtp.demandes.index'))
            ->assertOk()->assertSee('"redoublant":true', false)->assertSee('Redoublant ?');
    }

    public function test_le_transfere_qui_declare_redoubler_est_inscrit_redoublant_sans_motif_a_ecrire(): void
    {
        $candidature = $this->candidatureTransfert(true);

        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve([
            'candidature_id' => $candidature->id, 'redoublant' => '1',
        ]))->assertOk()->assertJsonPath('ok', true);

        $inscription = ESBTPInscription::sole();
        $this->assertTrue((bool) $inscription->is_redoublant);
        $this->assertSame($this->agent->id, (int) $inscription->redoublant_confirme_par);
        // Garder la déclaration est une confirmation, comme par le parcours configurable.
        $this->assertSame(StatutRedoublant::SOURCE_CONFIRME, $inscription->redoublant_source);
    }

    public function test_contredire_la_declaration_du_transfere_exige_un_motif(): void
    {
        $candidature = $this->candidatureTransfert(true);

        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve([
            'candidature_id' => $candidature->id, 'redoublant' => '0',
        ]))->assertStatus(422)->assertJsonValidationErrors('redoublant_motif');

        $this->assertSame(0, ESBTPInscription::count());
    }

    public function test_le_depot_en_ligne_enregistre_la_reponse_du_transfere(): void
    {
        \App\Models\Setting::updateOrCreate(
            ['key' => \App\Services\Reinscription\PortailReinscriptionService::REGLAGE_ANNEE_CIBLE],
            ['value' => (string) $this->annee->id, 'type' => 'string', 'group' => 'scolarite', 'is_active' => true],
        );
        \Illuminate\Support\Facades\Cache::flush();

        $candidature = app(\App\Services\Inscription\PortailCandidatureService::class)->deposer([
            'nom' => 'TRA', 'prenoms' => 'Fé', 'date_naissance' => '2006-05-04', 'telephone' => '+2250701999901',
            'est_transfert' => true, 'etablissement_sup_origine' => 'Université de Bouaké',
            'redouble_niveau_origine' => true,
        ]);

        $this->assertTrue($candidature->fresh()->redouble_niveau_origine);
    }

    public function test_une_candidature_close_ne_dispense_pas_du_motif(): void
    {
        $candidature = $this->candidatureTransfert(true);
        $candidature->forceFill(['statut' => ESBTPCandidature::statutsDossierClos()[0]])->save();

        $this->actingAs($this->agent)->postJson(route('esbtp.inscriptions.store'), $this->nouvelEleve([
            'candidature_id' => $candidature->id, 'redoublant' => '1',
        ]))->assertStatus(422)->assertJsonValidationErrors('redoublant_motif');
    }

    public function test_le_formulaire_pre_rempli_propose_oui_sans_motif_a_ecrire(): void
    {
        $candidature = $this->candidatureTransfert(true);

        $this->actingAs($this->agent)->get(route('esbtp.inscriptions.create', ['candidature' => $candidature->id]))
            ->assertOk()->assertSee("valeur: '1', propose: '1'", false)->assertSee('Proposé : oui');
    }

    public function test_la_fenetre_propose_ce_que_le_transfere_a_declare(): void
    {
        $oui = $this->candidatureTransfert(true);
        $sansReponse = $this->candidatureTransfert(null);

        $this->actingAs($this->agent)->getJson(route('esbtp.demandes.preparer-inscription', $oui))
            ->assertOk()->assertJsonPath('candidature.redoublant_propose', true);
        $this->actingAs($this->agent)->getJson(route('esbtp.demandes.preparer-inscription', $sansReponse))
            ->assertOk()->assertJsonPath('candidature.redoublant_propose', false);
    }

    /* ─────────────── Données ─────────────── */

    private function candidatureTransfert(?bool $redouble): ESBTPCandidature
    {
        $n = ++$this->numero;

        return ESBTPCandidature::create([
            'nom' => 'KONE'.$n, 'prenoms' => 'Awa', 'date_naissance' => '2007-03-12', 'sexe' => 'F',
            'telephone' => '+22507071299'.sprintf('%02d', $n), 'annee_universitaire_id' => $this->annee->id,
            'consentement_at' => now(), 'statut' => ESBTPCandidature::STATUT_EN_ATTENTE,
            'est_transfert' => true, 'etablissement_sup_origine' => 'Université de Bouaké',
            'niveau_atteint_origine' => 'Licence 1', 'redouble_niveau_origine' => $redouble,
        ]);
    }

    private function nouvelEleve(array $valeurs = []): array
    {
        $n = ++$this->numero;

        return array_merge([
            'nom' => 'KONE'.$n, 'prenoms' => 'Awa', 'sexe' => 'F', 'date_naissance' => '2007-03-12',
            'telephone' => '+225 07 07 12 34 '.sprintf('%02d', $n), 'classe_id' => $this->classe('1A BTS '.$n)->id,
            'annee_universitaire_id' => $this->annee->id, 'duplicate_override' => 1,
        ], $valeurs);
    }

    private function demandeAvecAnneePassee(array $inscriptionPassee = []): ESBTPReinscriptionDemande
    {
        $passee = ESBTPAnneeUniversitaire::factory()->create(['name' => '2025-2026', 'is_current' => false,
            'start_date' => '2025-09-01', 'end_date' => '2026-07-31']);
        $etudiant = ESBTPEtudiant::factory()->create(['nom' => 'YAO', 'prenoms' => 'Serge', 'matricule' => 'MAT-'.(++$this->numero)]);
        ESBTPInscription::factory()->create(array_merge([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe('1A BTS')->id,
            'filiere_id' => $this->filiere->id, 'niveau_id' => $this->niveau->id,
            'annee_universitaire_id' => $passee->id, 'status' => 'active',
        ], $inscriptionPassee));

        return ESBTPReinscriptionDemande::forceCreate([
            'etudiant_id' => $etudiant->id, 'annee_universitaire_id' => $this->annee->id,
            'statut' => 'en_attente', 'consentement_at' => now(),
        ]);
    }

    private function classe(string $nom): ESBTPClasse
    {
        return ESBTPClasse::factory()->create([
            'name' => $nom, 'filiere_id' => $this->filiere->id, 'niveau_etude_id' => $this->niveau->id,
            'annee_universitaire_id' => $this->annee->id, 'places_totales' => 30, 'is_active' => true,
        ]);
    }
}
