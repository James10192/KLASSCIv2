<?php

namespace Tests\Feature\Diplomes;

use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\DemandeDiplome;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\PreuveDiplome;
use App\Domain\Diplomes\SaisieDiplome;
use App\Http\Middleware\CheckInstalled;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\PaywallMiddleware;
use App\Models\ESBTPEtudiant;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DemandesLotTest extends TestCase
{
    use DatabaseTransactions;

    private User $eleve;
    private ESBTPEtudiant $profil;
    private User $scolarite;
    private User $emetteur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([CheckInstalled::class, EnsureInstalled::class, PaywallMiddleware::class]);
        config(['app.tenant_code' => 'demandes-'.uniqid()]);
        Storage::fake('local');
        foreach (['diplomes.view', 'diplomes.create', 'diplomes.issue', 'diplomes.request_own'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $this->eleve = User::factory()->create()->givePermissionTo('diplomes.request_own');
        $this->profil = ESBTPEtudiant::factory()->create(['user_id' => $this->eleve->id]);
        $this->scolarite = User::factory()->create()->givePermissionTo(['diplomes.view', 'diplomes.create']);
        $this->emetteur = User::factory()->create()->givePermissionTo(['diplomes.view', 'diplomes.issue']);
        $this->actingAs($this->eleve);
    }

    private function dossier(ESBTPEtudiant $profil, bool $valide = true): DossierDiplome
    {
        $ligne = DossierDiplome::create([
            'matricule' => $profil->matricule, 'etudiant_id' => $profil->id,
            'diplome' => 'Licence de gestion', 'specialite' => 'Comptabilité', 'mention' => 'Bien',
            'date_jury' => '2025-06-15', 'reference_pv' => 'PV-PRIVE-X7', 'annee' => '2024-2025',
            'decision' => 'admis', 'statut' => $valide ? 'valide' : 'a_verifier',
            'cle_dossier' => hash('sha256', uniqid()), 'created_by' => $this->scolarite->id,
            'updated_by' => $this->scolarite->id, 'approved_at' => $valide ? now() : null,
            'approved_by' => $valide ? User::factory()->create()->id : null,
        ] + ($valide ? PreuveDiplome::enregistrer(UploadedFile::fake()->createWithContent('preuve.pdf', '%PDF-1.7 test')) : []));
        if ($valide) {
            $ligne->update(['donnees_approuvees' => $ligne->donnees()]);
        }

        return $ligne;
    }

    public function test_reprise_historique_sans_doublon_rattachement_et_suivi_sans_emission(): void
    {
        $demander = route('esbtp.diplomes.mes.store');
        $this->post($demander, ['type' => 'authenticite', 'objet' => 'Licence 2025'])->assertSessionHasNoErrors();
        $this->post($demander, ['type' => 'authenticite', 'objet' => ' licence 2025 '])->assertSessionHasNoErrors();
        $demande = DemandeDiplome::sole();
        $this->assertSame($this->profil->id, $demande->etudiant_id);
        $this->assertNull($demande->dossier_id);
        $this->get(route('esbtp.diplomes.mes'))->assertOk()->assertSee('Transmise à la scolarité');

        $traiter = route('esbtp.diplomes.demandes.traiter', $demande);
        $autre = $this->dossier(ESBTPEtudiant::factory()->create());
        $ligne = $this->dossier($this->profil, false);
        $this->actingAs($this->scolarite)
            ->get(route('esbtp.diplomes.demandes.index', ['q' => $this->profil->matricule]))
            ->assertOk()->assertSee('Licence 2025');
        $this->postJson($traiter, ['dossier_id' => $autre->id])->assertUnprocessable()->assertJsonValidationErrors('dossier_id');
        $this->postJson($traiter, ['dossier_id' => $ligne->id, 'reponse' => 'Archives retrouvées'])
            ->assertOk()->assertJsonStructure(['html']);
        $this->assertSame($this->scolarite->id, $demande->refresh()->traite_par);
        $this->assertSame($ligne->id, $demande->dossier_id);
        $this->actingAs($this->eleve)->get(route('esbtp.diplomes.mes'), ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('En vérification')->assertSee('Archives retrouvées')->assertDontSee('PV-PRIVE-X7');
        $ligne->update(['statut' => 'valide', 'decision' => 'admis']);
        $this->post($demander, ['type' => 'authenticite', 'dossier_id' => $ligne->id])
            ->assertSessionHas('message', 'Cette demande figure déjà dans votre suivi.');
        $this->assertSame($demande->id, DemandeDiplome::sole()->id);
        $this->assertSame(0, AttestationDiplome::count());
    }

    public function test_corriger_le_matricule_libere_la_demande_sans_perdre_la_reponse(): void
    {
        $this->post(route('esbtp.diplomes.mes.store'), ['type' => 'authenticite', 'objet' => 'Licence 2025'])
            ->assertSessionHasNoErrors();
        $demande = DemandeDiplome::sole();
        $traiter = route('esbtp.diplomes.demandes.traiter', $demande);
        $dossier = $this->dossier($this->profil, false)->refresh();
        $this->actingAs($this->scolarite)->postJson($traiter, [
            'dossier_id' => $dossier->id, 'reponse' => 'Archives retrouvées',
        ])->assertOk();

        $autre = ESBTPEtudiant::factory()->create();
        $corrige = app(SaisieDiplome::class)->enregistrer([
            'revision' => $dossier->revision, 'matricule' => $autre->matricule,
            'date_jury' => '2025-06-15', 'annee' => '2024-2025', 'diplome' => $dossier->diplome,
            'decision' => 'admis', 'motif' => 'Matricule rectifié selon le PV',
        ], null, $dossier);
        $this->assertSame($autre->id, $corrige->etudiant_id);
        $this->assertNull($demande->refresh()->dossier_id);
        $this->assertSame($this->profil->id, $demande->etudiant_id);
        $this->assertSame('Archives retrouvées', $demande->reponse);

        $bon = $this->dossier($this->profil, false);
        $this->postJson($traiter, ['dossier_id' => $bon->id])->assertOk();
        $this->assertSame($bon->id, $demande->refresh()->dossier_id);
        $this->assertSame('Archives retrouvées', $demande->reponse);
    }

    public function test_un_ancien_lien_incoherent_est_reparable_mais_un_lien_valide_reste_protege(): void
    {
        $this->post(route('esbtp.diplomes.mes.store'), ['type' => 'authenticite', 'objet' => 'Ancien PV']);
        $demande = DemandeDiplome::sole();
        $demande->update(['dossier_id' => $this->dossier(ESBTPEtudiant::factory()->create(), false)->id]);
        $url = route('esbtp.diplomes.demandes.traiter', $demande);
        $bon = $this->dossier($this->profil, false);
        $this->actingAs($this->scolarite)->get(route('esbtp.diplomes.demandes.index'))
            ->assertOk()->assertSee('N° du dossier à rattacher');
        $this->postJson($url, ['dossier_id' => $bon->id])->assertOk();
        $this->postJson($url, ['dossier_id' => $bon->id, 'reponse' => 'Suivi'])->assertOk();
        $this->postJson($url, ['dossier_id' => $this->dossier($this->profil, false)->id])
            ->assertUnprocessable()->assertJsonValidationErrors('dossier_id');
        $this->assertSame($bon->id, $demande->refresh()->dossier_id);
        $this->assertSame('Suivi', $demande->reponse);
    }

    public function test_rattachement_historique_refuse_si_une_demande_directe_existe_deja(): void
    {
        $demander = route('esbtp.diplomes.mes.store');
        $this->post($demander, ['type' => 'authenticite', 'objet' => 'Licence 2025'])->assertSessionHasNoErrors();
        $historique = DemandeDiplome::sole();
        $dossier = $this->dossier($this->profil);
        $this->post($demander, ['type' => 'authenticite', 'dossier_id' => $dossier->id])->assertSessionHasNoErrors();
        $directe = DemandeDiplome::where('dossier_id', $dossier->id)->sole();

        $traiter = route('esbtp.diplomes.demandes.traiter', $historique);
        $this->actingAs($this->scolarite)->postJson($traiter, ['reponse' => 'Recherche en cours'])->assertOk();
        $this->postJson($traiter, ['dossier_id' => $dossier->id, 'reponse' => 'Rattachement demandé'])
            ->assertUnprocessable()->assertJsonValidationErrors('dossier_id');
        $this->assertSame($directe->id, DemandeDiplome::where('dossier_id', $dossier->id)->sole()->id);
        $this->assertNull($historique->refresh()->dossier_id);
        $this->assertSame('Recherche en cours', $historique->reponse);
    }

    public function test_un_etudiant_ne_demande_que_ses_dossiers_admis_et_ne_voit_pas_le_suivi_d_autrui(): void
    {
        $autre = User::factory()->create()->givePermissionTo('diplomes.request_own');
        $profil = ESBTPEtudiant::factory()->create(['user_id' => $autre->id]);
        $etranger = $this->dossier($profil);
        $enAttente = $this->dossier($this->profil, false);
        $url = route('esbtp.diplomes.mes.store');
        foreach ([$etranger, $enAttente] as $interdit) {
            $this->postJson($url, ['type' => 'diplome', 'dossier_id' => $interdit->id])->assertNotFound();
        }
        $this->postJson($url, ['type' => 'pv', 'objet' => 'PV de jury'])->assertUnprocessable();
        $this->post($url, ['type' => 'diplome', 'objet' => 'Historique confidentiel', 'etudiant_id' => $profil->id])
            ->assertSessionHasNoErrors();
        $this->assertSame($this->profil->id, DemandeDiplome::sole()->etudiant_id);
        $this->actingAs($autre)->get(route('esbtp.diplomes.mes'))->assertOk()->assertDontSee('Historique confidentiel');
    }

    public function test_separation_des_droits_et_isolement_des_demandes(): void
    {
        $this->post(route('esbtp.diplomes.mes.store'), ['type' => 'diplome', 'objet' => 'Promotion privée'])
            ->assertSessionHasNoErrors();
        $traiter = route('esbtp.diplomes.demandes.traiter', DemandeDiplome::sole());
        $this->getJson(route('esbtp.diplomes.demandes.index'))->assertForbidden();
        $this->postJson($traiter, ['reponse' => 'Réponse'])->assertForbidden();
        $this->actingAs($this->emetteur)->postJson($traiter, ['reponse' => 'Réponse'])->assertForbidden();
        $this->actingAs($this->scolarite)->getJson(route('esbtp.diplomes.mes'))->assertForbidden();
        $this->getJson(route('esbtp.diplomes.lot'))->assertForbidden();
        $this->postJson(route('esbtp.diplomes.lot.emettre'), ['type' => 'diplome', 'selection' => [1]])->assertForbidden();
        config(['app.tenant_code' => 'autre-'.uniqid()]);
        $this->postJson($traiter, ['reponse' => 'Réponse'])->assertNotFound();
        $this->assertSame(0, DemandeDiplome::count());
        $this->assertSame(0, AttestationDiplome::count());
    }

    public function test_lot_mixte_emet_une_seule_fois_et_restitue_l_original_a_son_titulaire(): void
    {
        $pret = $this->dossier($this->profil);
        $incomplet = $this->dossier(ESBTPEtudiant::factory()->create(), false);
        $saisie = ['type' => 'diplome', 'dossier_id' => $pret->id];
        $this->post(route('esbtp.diplomes.mes.store'), $saisie)->assertSessionHasNoErrors();
        $this->assertSame('En attente d’émission', DemandeDiplome::sole()->etat());
        $this->assertSame(0, AttestationDiplome::count());
        ModeleDiplome::forceCreate([
            'type' => 'diplome', 'version' => 1, 'actif' => true, 'publie_le' => now(),
            'publie_par' => $this->emetteur->id, 'created_by' => $this->emetteur->id,
            'configuration' => array_replace(ConfigurationModele::initiale('diplome'), [
                'etablissement' => 'Institut témoin', 'signataire' => 'Ada', 'fonction' => 'Direction',
                'numerotation' => 'TEST/{TYPE}/{ANNEE}/{NUM}', 'entete' => null, 'pied' => null,
            ]),
        ]);
        $this->actingAs($this->emetteur)->get(route('esbtp.diplomes.lot'))
            ->assertOk()->assertSee('Prêt à émettre')->assertSee('Exclu');
        $url = route('esbtp.diplomes.lot.emettre');
        $selection = ['type' => 'diplome', 'selection' => [$incomplet->id, $pret->id]];
        $resultats = $this->postJson($url, $selection)->assertOk()->json('resultats');
        $original = AttestationDiplome::sole();
        $this->assertSame($pret->id, $original->dossier_id);
        $this->assertStringContainsString($original->reference, $resultats[$pret->id]);
        $this->assertStringNotContainsString('Original disponible', $resultats[$incomplet->id]);
        $this->postJson($url, $selection)->assertOk();
        $this->assertSame($original->id, AttestationDiplome::sole()->id);
        $this->assertSame('Disponible', DemandeDiplome::sole()->etat());
        $this->actingAs($this->eleve)->get(route('esbtp.diplomes.mes'))
            ->assertOk()->assertSee($original->reference)->assertDontSee('PV-PRIVE-X7');
        $this->post(route('esbtp.diplomes.mes.store'), $saisie)->assertSessionHasNoErrors();
        $this->assertSame(1, DemandeDiplome::count());
        $this->assertSame(1, AttestationDiplome::count());
    }

    public function test_le_lot_refuse_les_doublons_les_types_inconnus_et_plus_de_douze_dossiers(): void
    {
        $url = route('esbtp.diplomes.lot.emettre');
        $this->actingAs($this->emetteur);
        $this->postJson($url, ['type' => 'pv', 'selection' => [1]])->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson($url, ['type' => 'diplome', 'selection' => [1, 1]])->assertUnprocessable()->assertJsonValidationErrors('selection.0');
        $this->postJson($url, ['type' => 'authenticite', 'selection' => range(1, 13)])->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertSame(0, AttestationDiplome::count());
    }
}
