<?php

namespace Tests\Feature\Scolarite;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPDocumentApproval;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\DocumentPrintGuard;
use App\Services\PermissionRegistry;
use App\Services\PrintDecision;
use App\Services\TenantScolariteSettings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Qui debloque l'impression d'un document de scolarite, et pour quel document.
 *
 * L'organigramme scolarite separe deux mains : la responsable ACCORDE, le
 * service IMPRIME. Les tests existants verifient la garde elle-meme
 * (DocumentPrintGatesTest) et le contenu des paquets de droits
 * (ScolariteOrgChartPermissionsTest) ; aucun ne verifiait que les deux roles
 * reels, avec leurs droits reels, jouent bien chacun leur moitie.
 *
 * C'est la question que pose une ecole qui active le reglage : « qu'est-ce que
 * la responsable doit donner pour que le guichet puisse tirer un certificat ? »
 * La reponse tient en une phrase, et ce fichier la fige : rien de plus que
 * `documents.print`, qu'il a deja — il lui manque un ACCORD, document par
 * document, que seul `documents.approve` sait donner.
 */
class ScolariteDocumentsRolesTest extends TestCase
{
    use DatabaseTransactions;

    private User $responsable;

    private User $service;

    private ESBTPInscription $inscription;

    private int $etudiantId;

    protected function setUp(): void
    {
        parent::setUp();

        // Une instance en service a toujours un superAdmin. Sans lui, le
        // middleware « installed » renvoie toute requete vers l'installateur et
        // les routes testees ne s'executent jamais.
        $this->utilisateurAvecLeRole('superAdmin');

        $this->responsable = $this->utilisateurAvecLeRole('responsableScolarite');
        $this->service = $this->utilisateurAvecLeRole('serviceScolarite');

        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true, 'start_date' => today()->subMonths(8), 'end_date' => today()->addMonths(2)]);
        $this->inscription = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee->id,
            'status' => 'active',
            'workflow_step' => 'etudiant_cree',
            'is_sous_reserve' => false,
            'created_by' => $this->responsable->id,
            'date_inscription' => now()->subMonths(6),
        ]);
        $this->etudiantId = (int) $this->inscription->etudiant_id;

        // L'etudiant est a jour : sans cela c'est le solde qui bloque, et on ne
        // verrait jamais la porte suivante.
        $this->soldeATaJour(40000);

        // Le reglage de l'instance, ecrit pour de vrai : c'est lui qui ouvre la
        // porte de l'accord. ISLG l'a a 1.
        SettingsHelper::setOrCreate(TenantScolariteSettings::PRINT_REQUIRES_APPROVAL, '1', 'scolarite', 'boolean');
    }

    public function test_attestation_au_passe_uniquement_apres_la_fin_de_l_annee(): void
    {
        $this->freezeTime();
        $annee = $this->inscription->anneeUniversitaire;
        foreach ([-1 => 'A été', 0 => 'Est', 1 => 'Est'] as $jours => $verbe) {
            $annee->end_date = today()->addDays($jours);
            $html = view('esbtp.etudiants.attestation-frequentation', [
                'etudiant' => $this->inscription->etudiant,
                'inscription' => $this->inscription,
                'settings' => [],
            ])->render();
            $this->assertStringContainsString($verbe.' régulièrement inscrit(e)', $html);
            $this->assertStringContainsString('la présente attestation lui est délivrée', $html);
        }
    }

    public function test_le_service_scolarite_imprime_mais_n_approuve_pas(): void
    {
        $this->assertTrue($this->service->can('documents.print'));
        $this->assertFalse($this->service->can('documents.approve'));

        $this->assertTrue($this->responsable->can('documents.approve'));
    }

    public function test_sans_accord_les_trois_documents_restent_bloques(): void
    {
        $guard = app(DocumentPrintGuard::class);

        foreach (['certificat', 'attestation', 'bulletin'] as $type) {
            $decision = $guard->decide($this->service, $type, $this->etudiantId, $type === 'attestation' ? $this->inscription->id : null);

            $this->assertFalse($decision->allowed, "{$type} ne doit pas sortir sans accord");
            $this->assertSame(PrintDecision::APPROVAL, $decision->reason, "{$type} : c'est l'accord qui manque, pas le droit");
            $this->assertSame(0.0, $decision->solde, "{$type} : l'etudiant est a jour, le solde ne doit pas etre en cause");
        }
    }

    public function test_l_accord_de_la_responsable_debloque_chacun_des_trois_documents(): void
    {
        $guard = app(DocumentPrintGuard::class);

        foreach (['certificat', 'attestation', 'bulletin'] as $type) {
            $this->accorder($type);

            $this->assertTrue(
                $guard->decide($this->service, $type, $this->etudiantId, $type === 'attestation' ? $this->inscription->id : null)->allowed,
                "{$type} doit sortir une fois l'accord donne"
            );
        }
    }

    public function test_un_accord_ne_vaut_que_pour_le_document_qu_il_nomme(): void
    {
        $this->accorder('certificat');

        $guard = app(DocumentPrintGuard::class);

        $this->assertTrue($guard->decide($this->service, 'certificat', $this->etudiantId)->allowed);
        $this->assertSame(
            PrintDecision::APPROVAL,
            $guard->decide($this->service, 'bulletin', $this->etudiantId)->reason,
            'Accorder un certificat ne doit pas ouvrir le bulletin.'
        );
    }

    public function test_le_service_ne_peut_pas_signer_l_accord_a_la_place_de_la_responsable(): void
    {
        $approval = ESBTPDocumentApproval::create([
            'document_type' => 'certificat',
            'etudiant_id' => $this->etudiantId,
            'status' => ESBTPDocumentApproval::STATUS_PENDING,
            'requested_by' => $this->service->id,
        ]);

        $this->actingAs($this->service)
            ->post(route('esbtp.documents.approvals.approve', $approval))
            ->assertForbidden();

        $this->assertSame(
            ESBTPDocumentApproval::STATUS_PENDING,
            $approval->fresh()->status,
            "Le guichet ne doit pas pouvoir faire passer sa propre demande en 'approuve'."
        );
    }

    public function test_la_responsable_approuve_la_demande_du_guichet(): void
    {
        $demande = ['document_type' => 'attestation', 'etudiant_id' => $this->etudiantId];
        $url = route('esbtp.documents.approvals.store');
        $this->actingAs($this->service)->postJson($url, $demande)->assertUnprocessable();
        $this->postJson($url, $demande + ['document_id' => $this->inscription->id])->assertOk();
        $approval = ESBTPDocumentApproval::where($demande)->where('document_id', $this->inscription->id)
            ->where('status', ESBTPDocumentApproval::STATUS_PENDING)->sole();

        $this->actingAs($this->responsable)
            ->post(route('esbtp.documents.approvals.approve', $approval))
            ->assertRedirect();

        $this->assertSame(ESBTPDocumentApproval::STATUS_APPROVED, $approval->fresh()->status);
        $this->assertTrue(
            app(DocumentPrintGuard::class)->decide($this->service, 'attestation', $this->etudiantId, $this->inscription->id)->allowed
        );
        $this->postJson(route('esbtp.documents.approvals.approve', $approval))->assertStatus(409);
        $params = ['etudiant' => $this->etudiantId, 'inscription_id' => $this->inscription->id];
        $prefix = 'esbtp.etudiants.attestation-frequentation';
        $this->actingAs($this->service)->get(route($prefix.'.preview', $params))->assertOk()
            ->assertSee(route($prefix.'.preview-pdf', $params))
            ->assertSee(route($prefix, $params));
        $autre = ESBTPInscription::factory()->create(['created_by' => $this->responsable->id]);
        $params['inscription_id'] = $autre->id;
        foreach (['.preview', '.preview-pdf', ''] as $suffix) {
            $this->getJson(route($prefix.$suffix, $params))->assertNotFound();
        }
        $this->postJson($url, $demande + ['document_id' => $autre->id])->assertNotFound();
    }

    public function test_approbations_anciennes_sans_portee_refusees_en_lot_et_en_individuel(): void
    {
        $guard = app(DocumentPrintGuard::class);
        $id = $this->inscription->id;
        foreach ([null, $id] as $ancienneCible) {
            ESBTPDocumentApproval::create([
                'document_type' => 'attestation', 'etudiant_id' => $this->etudiantId,
                'document_id' => $ancienneCible, 'status' => ESBTPDocumentApproval::STATUS_APPROVED,
                'approved_at' => now(), 'approved_by' => $this->responsable->id,
            ]);
        }
        $this->assertNull($guard->latestApproved('attestation', $this->etudiantId, $id));
        $docs = array_map(fn ($n) => (object) ['id' => $n, 'etudiant_id' => $this->etudiantId], [$id, $id + 1]);
        $this->assertSame([], $guard->filtrerExport($this->service, 'attestation', $docs)['allowed_ids']);
        $this->accorder('attestation');
        $this->assertNull($guard->latestApproved('attestation', $this->etudiantId));
        $this->assertNull($guard->latestApproved('attestation', $this->etudiantId + 1, $id));
        $this->assertNotNull($guard->latestApproved('attestation', $this->etudiantId, $id));
        $filtre = $guard->filtrerExport($this->service, 'attestation', $docs);
        $this->assertSame([$id], $filtre['allowed_ids']);
        $this->assertSame(1, $filtre['bloques_approbation']);
    }

    public function test_regularisation_individuelle_ne_vaut_pas_approbation(): void
    {
        foreach (['inscriptions.edit', 'inscriptions.edit_completed'] as $permission) {
            $this->responsable->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $dossier = $this->inscription;
        $dossier->anneeUniversitaire->update(['end_date' => today()->subDay(), 'is_current' => false]);
        $dossier->update(['status' => 'terminée', 'workflow_step' => 'documents_complets',
            'date_validation' => null, 'reinscription_validated_at' => null]);
        $url = route('esbtp.etudiants.attestation.regulariser', ['etudiant' => $this->etudiantId, 'inscription' => $dossier->id]);
        $preuve = ['justification' => 'Registre de scolarité signé et contrôlé sur pièce.'];
        $this->actingAs($this->service)->postJson($url, $preuve)->assertForbidden();
        $this->actingAs($this->responsable->fresh())->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, $preuve)->assertOk();
        $this->postJson($url, $preuve)->assertUnprocessable();
        $this->assertSame('terminée', $dossier->fresh()->status);
        $this->assertSame('documents_complets', $dossier->fresh()->workflow_step);
        $this->assertSame(1, $dossier->workflowHistory()->where('action', 'regularisation_attestation')->count());
        $this->assertSame(PrintDecision::APPROVAL, app(DocumentPrintGuard::class)
            ->decide($this->service, 'attestation', $this->etudiantId, $dossier->id)->reason);
    }

    public function test_la_page_du_certificat_n_offre_l_impression_qu_une_fois_l_accord(): void
    {
        // Cette page reste ouverte sans accord — c'est d'elle qu'on le demande —
        // mais elle ne donne pas les boutons qui sortent le document.
        $this->actingAs($this->service);

        $avant = $this->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId));
        $avant->assertOk();
        $avant->assertSee("Demander l'approbation", false);
        $avant->assertDontSee('Aperçu PDF / Imprimer', false);

        $this->accorder('certificat');

        $apres = $this->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId));
        $apres->assertOk();
        $apres->assertSee('Aperçu PDF / Imprimer', false);
        $apres->assertDontSee("Demander l'approbation", false);
    }

    public function test_preparation_integree_reutilise_les_droits_et_la_garde_pdf(): void
    {
        Permission::findOrCreate('students.view', 'web');
        Permission::findOrCreate('certificates.view', 'web');
        $lecteur = User::factory()->create();
        $lecteur->givePermissionTo('certificates.view');
        $url = route('esbtp.etudiants.certificat.preview', ['etudiant' => $this->etudiantId, 'integre' => 1]);
        $this->actingAs($lecteur)->getJson($url)->assertForbidden();
        $lecteur->givePermissionTo('students.view');
        $r = $this->actingAs($lecteur->fresh())->getJson($url)->assertOk()->assertJsonStructure(['html']);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertStringContainsString('Parcours universitaire', $r->json('html'));
        $this->assertStringNotContainsString('Aperçu PDF / Imprimer', $r->json('html'));
        $this->actingAs($lecteur)->getJson(route('esbtp.etudiants.attestation-frequentation.preview', ['etudiant' => $this->etudiantId, 'integre' => 1]))->assertForbidden();

        $this->service->givePermissionTo('students.view');
        $avant = $this->actingAs($this->service)->getJson($url)->assertOk();
        $this->assertStringContainsString("Demander l'approbation", $avant->json('html'));
        $this->assertStringNotContainsString('Aperçu PDF / Imprimer', $avant->json('html'));
        $this->postJson(route('esbtp.documents.approvals.store'), ['document_type' => 'certificat', 'etudiant_id' => $this->etudiantId])->assertOk()->assertJsonStructure(['message']);
        $this->accorder('certificat');
        $apres = $this->getJson($url)->assertOk();
        $this->assertStringContainsString('Aperçu PDF / Imprimer', $apres->json('html'));
    }

    public function test_le_pdf_du_certificat_reste_ferme_sans_accord(): void
    {
        // Le PDF, lui, est la sortie : il se refuse tant que l'accord manque.
        $this->actingAs($this->service);

        $this->refus($this->get(route('esbtp.etudiants.certificat.preview-pdf', $this->etudiantId)));

        $this->accorder('certificat');

        // L'accord leve le refus. Le rendu du PDF lui-meme depend des donnees de
        // l'etudiant (annee, classe, moyennes) et n'est pas l'objet de ce test :
        // on verifie que la porte s'ouvre, pas ce qui sort derriere.
        $this->assertNotSame(
            403,
            $this->get(route('esbtp.etudiants.certificat.preview-pdf', $this->etudiantId))->status(),
            "L'accord donne, le PDF ne doit plus etre refuse."
        );
    }

    public function test_les_deux_roles_de_scolarite_atteignent_la_route_du_certificat(): void
    {
        // Le certificat de scolarite se tirait derriere le seul admin.access,
        // que ni la responsable ni le service ne portent : le metier repondait
        // « Acces restreint » a ceux dont c'est justement le metier.
        $this->accorder('certificat');

        foreach (['responsable' => $this->responsable, 'service' => $this->service] as $qui => $agent) {
            $this->actingAs($agent)
                ->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId))
                ->assertOk("Le {$qui} scolarite doit atteindre le certificat.");
        }
    }

    public function test_les_permissions_individuelles_de_documents_ne_requierent_pas_un_role_scolarite(): void
    {
        $lecteur = User::factory()->create();
        foreach (['documents.view', 'students.view', 'documents.print'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $lecteur->givePermissionTo('documents.view');
        $this->actingAs($lecteur)->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId))
            ->assertOk()->assertDontSee('Aperçu PDF / Imprimer', false);
        $this->actingAs($lecteur)->getJson(route('esbtp.etudiants.certificat.preview-pdf', $this->etudiantId))
            ->assertForbidden();

        $lecteur->givePermissionTo('documents.print');
        $this->actingAs($lecteur->fresh())->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId))
            ->assertOk()->assertSee("Demander l'approbation", false);
    }

    public function test_un_droit_specifique_ne_donne_pas_acces_a_l_autre_document(): void
    {
        foreach (['certificates.view', 'certificates.print', 'attestations.view', 'attestations.print'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $agent = User::factory()->create();
        $agent->givePermissionTo('certificates.view');
        $this->actingAs($agent)->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId))
            ->assertOk()->assertDontSee('Aperçu PDF / Imprimer', false);
        $this->getJson(route('esbtp.etudiants.certificat.preview-pdf', $this->etudiantId))->assertForbidden();
        $this->getJson(route('esbtp.etudiants.attestation-frequentation.preview', $this->etudiantId))->assertForbidden();
        $this->postJson(route('esbtp.documents.approvals.store'), [
            'document_type' => 'attestation', 'etudiant_id' => $this->etudiantId,
        ])->assertForbidden();

        $agent->givePermissionTo('certificates.print');
        $this->actingAs($agent->fresh())->get(route('esbtp.etudiants.certificat.preview', $this->etudiantId))
            ->assertOk()->assertSee("Demander l'approbation", false);
        $this->accorder('certificat');
        $this->accorder('attestation');
        $guard = app(DocumentPrintGuard::class);
        $this->assertTrue($guard->decide($agent, 'certificat', $this->etudiantId)->allowed);
        $this->assertSame(PrintDecision::PERMISSION, $guard->decide($agent, 'attestation', $this->etudiantId, $this->inscription->id)->reason);
        $this->getJson(route('esbtp.etudiants.attestation-frequentation.preview-pdf', $this->etudiantId))->assertForbidden();

        $autre = User::factory()->create();
        $autre->givePermissionTo('attestations.print');
        $this->actingAs($autre)->get(route('esbtp.etudiants.attestation-frequentation.preview', $this->etudiantId))->assertOk();
        $this->getJson(route('esbtp.etudiants.certificat.preview', $this->etudiantId))->assertForbidden();
        $this->assertTrue($guard->decide($autre, 'attestation', $this->etudiantId, $this->inscription->id)->allowed);
    }

    public function test_consulter_les_etudiants_ne_donne_aucun_droit_sur_les_documents(): void
    {
        $lecteur = User::factory()->create();
        foreach (['students.view', 'admin.access'] as $permission) {
            Permission::findOrCreate($permission, 'web');
            $lecteur->givePermissionTo($permission);
        }
        foreach (['certificat', 'attestation-frequentation'] as $type) {
            foreach (['.preview', '.preview-pdf', ''] as $suffix) {
                $this->actingAs($lecteur)->getJson(route('esbtp.etudiants.'.$type.$suffix, $this->etudiantId))
                    ->assertForbidden();
            }
        }
    }

    public function test_une_inscription_non_finalisee_ne_permet_pas_de_delivrer_une_attestation(): void
    {
        $this->inscription->update(['workflow_step' => 'documents_complets']);
        $this->accorder('attestation');

        $this->actingAs($this->service)
            ->get(route('esbtp.etudiants.attestation-frequentation.preview', $this->etudiantId))
            ->assertOk()
            ->assertSee('Validation de l’inscription incomplète.')
            ->assertDontSee('Aperçu PDF / Imprimer', false);

        foreach (['esbtp.etudiants.attestation-frequentation', 'esbtp.etudiants.attestation-frequentation.preview-pdf'] as $route) {
            $this->actingAs($this->service)->getJson(route($route, $this->etudiantId))
                ->assertUnprocessable()->assertJsonValidationErrors('inscription_id');
            $this->getJson(route($route, ['etudiant' => $this->etudiantId, 'inscription_id' => $this->inscription->id]))
                ->assertUnprocessable()->assertJsonPath('message', 'Validation de l’inscription incomplète.');
        }
    }

    public function test_les_blocages_pdf_restent_explicites_et_sans_lien_pdf_actif(): void
    {
        $this->actingAs($this->service);
        $this->accorder('certificat');
        $this->inscription->update(['workflow_step' => 'documents_complets', 'date_validation' => null, 'reinscription_validated_at' => null]);
        $params = ['etudiant' => $this->etudiantId, 'inscription_id' => $this->inscription->id];
        foreach (['certificat', 'attestation-frequentation'] as $type) {
            $prefix = 'esbtp.etudiants.'.$type;
            $selection = $type === 'certificat' ? ['etudiant' => $this->etudiantId] : $params;
            $this->get(route($prefix.'.preview', $selection))->assertOk()
                ->assertSee('data-document-status="blocked"', false)
                ->assertSee('data-pdf-action="preview" disabled', false)
                ->assertSee('data-pdf-action="download" disabled', false)
                ->assertDontSee(route($prefix.'.preview-pdf', $selection), false);
            foreach (['.preview-pdf', ''] as $suffix) {
                $this->get(route($prefix.$suffix, $selection))->assertUnprocessable()
                    ->assertSee('Document non disponible')
                    ->assertSee('Vérifier le dossier')
                    ->assertSee(route($prefix.'.preview', $selection));
            }
        }
        $this->get(route('esbtp.etudiants.attestation-frequentation.preview-pdf', $this->etudiantId))
            ->assertUnprocessable()->assertSee('Choisissez une inscription valide');
    }

    public function test_sans_aucun_des_trois_droits_c_est_le_droit_qui_manque_pas_l_accord(): void
    {
        $quidam = User::factory()->create();

        $decision = app(DocumentPrintGuard::class)->decide($quidam, 'certificat', $this->etudiantId);

        $this->assertSame(PrintDecision::PERMISSION, $decision->reason);
    }

    /**
     * Le refus d'impression prend deux formes selon ce que le client accepte :
     * une redirection avec le message en session pour un navigateur, un 403
     * pour un appel qui attend du JSON. Les deux disent la meme chose.
     */
    private function refus(\Illuminate\Testing\TestResponse $reponse): void
    {
        $this->assertContains(
            $reponse->status(),
            [302, 403],
            'Le document ne doit pas sortir sans accord ; recu : '.$reponse->status()
        );
    }

    /**
     * Un utilisateur portant le paquet de droits reel du registre pour ce role.
     */
    private function utilisateurAvecLeRole(string $role): User
    {
        $registry = app(PermissionRegistry::class);
        $roleModel = Role::findOrCreate($role, 'web');

        foreach ($registry->defaultPermissionsFor($role) as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $roleModel->syncPermissions($registry->defaultPermissionsFor($role));

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user->fresh();
    }

    private function accorder(string $type): void
    {
        ESBTPDocumentApproval::create([
            'document_type' => $type,
            'document_id' => $type === 'attestation' ? $this->inscription->id : null,
            'notes' => $type === 'attestation' ? DocumentPrintGuard::PORTEE_INSCRIPTION : null,
            'etudiant_id' => $this->etudiantId,
            'status' => ESBTPDocumentApproval::STATUS_APPROVED,
            'requested_by' => $this->service->id,
            'approved_by' => $this->responsable->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * Une souscription soldee par un versement qui DESIGNE le frais : un
     * versement sans frais designe tombe dans le pool global et n'eteint
     * aucune tranche rattachee a une categorie.
     */
    private function soldeATaJour(int $montant): void
    {
        $categorie = ESBTPFraisCategory::factory()->create([
            'is_mandatory' => true,
            'is_active' => true,
            'default_amount' => $montant,
        ]);

        ESBTPFraisSubscription::factory()->create([
            'inscription_id' => $this->inscription->id,
            'frais_category_id' => $categorie->id,
            'amount' => $montant,
            'is_active' => true,
            'satisfied_in_kind' => false,
            'created_by' => $this->responsable->id,
        ]);

        ESBTPPaiement::factory()->pour($this->inscription)->surCategorie((int) $categorie->id)
            ->create(['montant' => $montant]);
    }
}
