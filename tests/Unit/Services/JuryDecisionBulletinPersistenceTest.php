<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Domain\OfficialDocuments\Services\JuryPvIssuanceGuard;
use App\Domain\OfficialDocuments\Services\OfficialDocumentIntegrityService;
use App\Domain\OfficialDocuments\Services\OfficialDocumentService;
use App\Domain\OfficialDocuments\Services\PvNumberSequenceService;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDJury;
use App\Services\JuryDeliberationService;
use App\Services\LMD\LmdDecisionProjectionService;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Unit\Domain\OfficialDocuments\OfficialDocumentDatabaseTestCase;

final class JuryDecisionBulletinPersistenceTest extends OfficialDocumentDatabaseTestCase
{
    private JuryDeliberationService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new JuryDeliberationService(
            Mockery::mock(OfficialDocumentService::class),
            Mockery::mock(OfficialDocumentIntegrityService::class),
            Mockery::mock(JuryPvIssuanceGuard::class),
            Mockery::mock(PvNumberSequenceService::class),
            new LmdDecisionProjectionService,
        );
    }

    public function test_projection_revue_paginee_sans_perte_et_chiffree(): void
    {
        config(['cache.default' => 'array']);
        $classe = \App\Services\LMD\JuryReviewProjection::class;
        $lignes = array_map(fn ($id) => ['etudiant_id' => $id, 'nom' => 'Dossier '.$id], range(1, 51));
        $id = $classe::conserver($lignes);
        self::assertSame(2, $classe::page($id, 1)['suivant']);
        self::assertSame(3, $classe::page($id, 2)['suivant']);
        self::assertNull($classe::page($id, 3)['suivant']);
        self::assertSame($lignes, array_merge($classe::page($id, 1)['lignes'], $classe::page($id, 2)['lignes'], $classe::page($id, 3)['lignes']));
        $chiffre = \Illuminate\Support\Facades\Cache::get('jury-review-projection:v1:'.$id.':1');
        self::assertStringNotContainsString('Dossier 1', $chiffre);
        $this->travel(11)->minutes();
        try {
            $classe::page($id, 1);
            self::fail('Projection expirée.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            self::assertSame(409, $e->getStatusCode());
        } finally {
            $this->travelBack();
        }
    }

    public function test_jeton_revue_est_authentifie_et_borne_au_compte_et_au_jury(): void
    {
        $classe = \App\Services\LMD\JuryReviewToken::class;
        $revue = ['selection' => ['reference_id' => 10, 'approval_id' => 12, 'empreinte' => str_repeat('a', 64)],
            'empreinte_revue' => str_repeat('b', 64)];
        $jeton = $classe::creer(1, 2, $revue);
        self::assertSame($revue['selection'], $classe::lire($jeton, 1, 2)['selection']);
        self::assertSame($revue['empreinte_revue'], $classe::lire($jeton, 1, 2)['empreinte_revue']);
        $rectification = $classe::creer(1, 2, $revue, 'rectification', 17);
        self::assertSame(17, $classe::lire($rectification, 1, 2, 'rectification', 17)['document_id']);
        foreach ([[$rectification, 'calcul', null], [$rectification, 'rectification', 18], [$jeton, 'rectification', 17]] as [$valeur, $usage, $document]) {
            try {
                $classe::lire($valeur, 1, 2, $usage, $document);
                self::fail('Le jeton ne doit pas pouvoir changer de finalité ou de PV.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                self::assertSame(409, $exception->getStatusCode());
            }
        }
        foreach ([[$jeton, 2, 2], [$jeton, 1, 3], ['jeton-invalide', 1, 2]] as [$valeur, $jury, $acteur]) {
            try {
                $classe::lire($valeur, $jury, $acteur);
                self::fail('Le jeton ne doit pas être accepté.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                self::assertSame(409, $exception->getStatusCode());
            }
        }
        $this->travel(11)->minutes();
        try {
            $classe::lire($jeton, 1, 2);
            self::fail('Le jeton expiré ne doit pas être accepté.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        } finally {
            $this->travelBack();
        }
    }

    public function test_auto_decision_persists_the_resolved_bulletin_id(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_decisions')->where('id', 1)->update(['bulletin_id' => null]);

        $updated = $this->service->appliquerDecisionsAuto($jury);

        $this->assertSame(1, $updated);
        $this->assertSame(100, DB::table('esbtp_lmd_jury_decisions')->where('id', 1)->value('bulletin_id'));
        $preuve = \App\Models\ESBTPLMDJuryDecision::findOrFail(1)->academic_calculation_proof;
        self::assertSame('current_jury_policy', $preuve['source']);
        self::assertNull($preuve['reference_id']);
        self::assertNull($preuve['approval_id']);
        self::assertFalse($preuve['bulletin_generation_verified']);
        self::assertSame(100, $preuve['source_bulletins'][0]['id']);
        self::assertEquals(14, $preuve['source_bulletins'][0]['moyenne']);
        self::assertNull(\App\Models\ESBTPLMDJuryDecision::findOrFail(2)->academic_calculation_proof);
        // Une lecture de préparation ne doit ni écrire ni prétendre prouver.
        self::assertArrayNotHasKey('academic_calculation_proof', $this->service->calculerDecisionAuto(
            ESBTPEtudiant::findOrFail(10), $jury
        ));
        $snapshot = app(\App\Domain\OfficialDocuments\Services\JuryPvSnapshotBuilder::class);
        $etat = ['jury' => $jury, 'members' => collect(), 'sheets' => collect(),
            'decisions' => $jury->decisions()->with('etudiant')->get()];
        $donnees = $snapshot->build($etat, ['reference' => 'PV-TEST', 'version' => 1, 'number' => 'PV-TEST'],
            \App\Models\User::findOrFail(1), now());
        self::assertSame('settings_at_issuance_not_calculation_proof', $donnees['rules_origin']);
        self::assertEquals($preuve, $donnees['decisions'][0]['calculation_proof']);
        self::assertNull($donnees['decisions'][1]['calculation_proof']);
        self::assertSame(1, $donnees['calculation_summary']['current']);
        self::assertSame(1, $donnees['calculation_summary']['untraced']);
        self::assertSame(0, $donnees['calculation_summary']['generation_verified']);
        self::assertSame(1, $donnees['calculation_summary']['policies'][0]['effectif']);
    }

    public function test_reference_complete_verifie_agregats_et_bloque_une_divergence(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->update(['override_par_jury' => false]);
        DB::table('esbtp_lmd_bulletins')->where('id', 101)->update(['moyenne_generale' => 0, 'credits_capitalises' => 0]);
        \Illuminate\Support\Facades\Schema::create('esbtp_lmd_resultats_ecues', function (\Illuminate\Database\Schema\Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('bulletin_id');
            $t->unsignedBigInteger('matiere_id');
            $t->decimal('moyenne', 5, 2)->nullable();
            $t->decimal('note_finale', 5, 2)->nullable();
            $t->decimal('note_rattrapage', 5, 2)->nullable();
            $t->decimal('note_session_normale', 5, 2)->nullable();
            $t->softDeletes();
        });
        DB::table('esbtp_lmd_resultats_ecues')->insert([
            ['bulletin_id' => 100, 'matiere_id' => 1, 'moyenne' => 2, 'note_finale' => 14],
            ['bulletin_id' => 101, 'matiere_id' => 1, 'moyenne' => 9, 'note_finale' => 0],
        ]);
        $contenu = json_encode([
            'schema' => 1,
            'subjects' => [['id' => 1, 'name' => 'ECUE', 'reference_lmd' => [
                'ue_id' => 1, 'credit_ue' => 30, 'credit_ecue' => 30, 'coefficient_ecue' => 1, 'origine' => 'pivot',
            ]]],
            'regles_observees' => ['validation' => 10, 'eliminatoire' => 5,
                'compensation_inter_ue' => true, 'minimum_inter_ue' => 8,
                'bareme_mentions' => [['min' => 0, 'max' => 20, 'label' => 'Bien', 'slug' => 'bien']]],
        ], JSON_THROW_ON_ERROR);
        $ref = DB::table('esbtp_academic_reference_versions')->insertGetId([
            'classe_id' => 1, 'annee_universitaire_id' => 1, 'periode' => 'semestre1', 'systeme' => 'LMD',
            'contenu' => $contenu, 'empreinte' => hash('sha256', $contenu), 'motif' => 'Maquette complète de test', 'capturee_le' => now(),
        ]);
        $role = \Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web');
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('lmd.jury.deliberate', 'web'));
        $maker = \App\Models\User::findOrFail(1);
        $checker = \App\Models\User::findOrFail(2);
        $maker->assignRole($role);
        $checker->assignRole($role);
        $approvals = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $empreinte = $approvals->apercu($ref)['empreinte'];
        $approval = $approvals->demander($ref, $empreinte, 'Maquette complète vérifiée');
        $this->actingAs($checker);
        $approvals->trancher($ref, $approval, $empreinte, 'approved', 'Validation indépendante');
        $revue = $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
        self::assertTrue($revue['aggregate_verification_available']);
        self::assertFalse($revue['bulletin_generation_verified']);
        self::assertSame(2, $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revue['empreinte_revue'])['ecrites']);
        $decision = $jury->decisions()->where('etudiant_id', 11)->firstOrFail();
        self::assertEquals(0, $decision->academic_calculation_proof['aggregate_verification']['moyenne']);
        self::assertSame(0, $decision->academic_calculation_proof['aggregate_verification']['credits_obtenus']);
        self::assertFalse($decision->academic_calculation_proof['bulletin_generation_verified']);
        $garde = app(JuryPvIssuanceGuard::class);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);

        // Une trace apparue après le vote exige une nouvelle revue ; une trace
        // divergente est refusée même si les agrégats et ECUE courants concordent.
        \Illuminate\Support\Facades\Schema::table('esbtp_lmd_bulletins', function (\Illuminate\Database\Schema\Blueprint $t): void {
            $t->json('generation_proof')->nullable();
        });
        $trace = ['schema' => 2, 'source' => 'generation_lmd_agregats_effectifs',
            'bulletin_id' => 100, 'etudiant_id' => 10, 'classe_id' => 1,
            'annee_universitaire_id' => 1, 'semestre' => 1,
            'moyenne' => 14, 'credits_obtenus' => 30, 'credits_attendus' => 30,
            'unites' => [['historique_conserve' => false, 'ecues' => [['matiere_id' => 1, 'note_effective' => 14]]]]];
        $source = \App\Models\ESBTPLMDBulletin::findOrFail(100);
        $trace['etudiant_id'] = (int) $source->etudiant_id;
        $trace['credits_obtenus'] = (int) $source->credits_capitalises;
        $trace['credits_attendus'] = (int) $source->credits_totaux;
        $trace['unites'][0]['ecues'][0]['rattrapage'] = ['note' => 14, 'remplacement' => false, 'note_finale' => 14];
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_rattrapage' => 14, 'note_session_normale' => 2]);
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['generation_proof' => json_encode($trace, JSON_THROW_ON_ERROR)]);
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        $revue = $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
        $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revue['empreinte_revue']);
        $preuve = $jury->decisions()->where('bulletin_id', 100)->firstOrFail()->academic_calculation_proof;
        self::assertSame('effective_aggregates_match', $preuve['generation_trace_check']['status']);
        self::assertSame('current_sources_match', $preuve['generation_trace_check']['retake_source_freshness']['status']);
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_rattrapage' => 0]);
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        try {
            $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
            self::fail('La correction de seconde session non répercutée doit être détectée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('seconde session LMD ont changé', $e->getMessage());
        }
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_rattrapage' => 14]);
        self::assertFalse($preuve['bulletin_generation_verified']);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // JSON malformé : une valeur numérique partielle et un ECUE scalaire
        // ne doivent jamais être acceptés ni provoquer une erreur PHP 500.
        foreach ([array_replace($trace, ['bulletin_id' => '100x']),
            array_replace($trace, ['credits_obtenus' => (string) $trace['credits_obtenus']]),
            array_replace($trace, ['unites' => [['historique_conserve' => false, 'ecues' => [1]]]])] as $invalide) {
            DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['generation_proof' => json_encode($invalide, JSON_THROW_ON_ERROR)]);
            self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
            try {
                $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
                self::fail('La trace malformée doit être refusée.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('Trace de génération LMD', $e->getMessage());
            }
        }
        $trace['unites'][0]['ecues'][0]['note_effective'] = 13;
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['generation_proof' => json_encode($trace, JSON_THROW_ON_ERROR)]);
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        try {
            $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
            self::fail('La trace de génération divergente doit être refusée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('divergente des ECUE effectifs', $e->getMessage());
        }
        $trace['unites'][0]['ecues'][0]['note_effective'] = 14;
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['generation_proof' => json_encode($trace, JSON_THROW_ON_ERROR)]);

        // Une moyenne plausible, mais incompatible avec les ECUE effectifs.
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['moyenne_generale' => 13]);
        $avant = DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get();
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        try {
            $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
            self::fail('Le calcul doit refuser les agrégats incompatibles.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('agrégats du bulletin divergent', $e->getMessage());
        }
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
    }

    public function test_calcul_approuve_persiste_la_reference_et_refuse_un_repli_ou_un_ecue_manquant(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->update(['override_par_jury' => false]);
        \Illuminate\Support\Facades\Schema::create('esbtp_lmd_resultats_ecues', function (\Illuminate\Database\Schema\Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('bulletin_id');
            $t->unsignedBigInteger('matiere_id');
            $t->decimal('moyenne', 5, 2)->nullable();
            $t->decimal('note_finale', 5, 2)->nullable();
            $t->decimal('note_rattrapage', 5, 2)->nullable();
            $t->decimal('note_session_normale', 5, 2)->nullable();
            $t->softDeletes();
        });
        DB::table('esbtp_lmd_resultats_ecues')->insert([
            ['bulletin_id' => 100, 'matiere_id' => 1, 'moyenne' => 2, 'note_finale' => 14],
            ['bulletin_id' => 101, 'matiere_id' => 1, 'moyenne' => 9, 'note_finale' => 0],
        ]);
        $contenu = json_encode(['schema' => 1, 'subjects' => [['id' => 1, 'name' => 'ECUE']],
            'regles_observees' => ['validation' => 15, 'eliminatoire' => 5, 'bareme_mentions' => [
                ['min' => 0, 'max' => 20, 'label' => 'Bien', 'slug' => 'bien'],
            ]]], JSON_THROW_ON_ERROR);
        $ref = DB::table('esbtp_academic_reference_versions')->insertGetId([
            'classe_id' => 1, 'annee_universitaire_id' => 1, 'periode' => 'semestre1', 'systeme' => 'LMD',
            'contenu' => $contenu, 'empreinte' => hash('sha256', $contenu), 'motif' => 'Maquette de test', 'capturee_le' => now(),
        ]);
        $role = \Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web');
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('lmd.jury.deliberate', 'web');
        $role->givePermissionTo($permission);
        $maker = \App\Models\User::findOrFail(1);
        $checker = \App\Models\User::findOrFail(2);
        $maker->assignRole($role);
        $checker->assignRole($role);
        $approvals = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $empreinte = $approvals->apercu($ref)['empreinte'];
        $approval = $approvals->demander($ref, $empreinte, 'Maquette vérifiée pour le jury');
        $this->actingAs($checker);
        $approvals->trancher($ref, $approval, $empreinte, 'approved', 'Validation indépendante');
        $avantRevue = DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get();
        $statutAvant = $jury->fresh()->status;
        $revue = $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
        $this->app->instance(JuryDeliberationService::class, $this->service);
        $controleur = app(\App\Http\Controllers\ESBTPLMDJuryController::class);
        $catalogue = $controleur->referencesCalcul($jury)->getData(true);
        self::assertCount(1, $catalogue['references']);
        self::assertEquals($ref, $catalogue['references'][0]['reference_id']);
        self::assertArrayNotHasKey('contenu', $catalogue['references'][0]);
        self::assertFalse($catalogue['reference_epinglee']);
        $horsPerimetre = clone $jury;
        $horsPerimetre->semestre = 2;
        self::assertSame([], $controleur->referencesCalcul($horsPerimetre)->getData(true)['references']);
        $requete = \Illuminate\Http\Request::create('/', 'POST', [
            'reference_id' => $ref, 'approval_id' => $approval, 'empreinte' => $empreinte,
        ]);
        $reponse = $controleur->revoirReference($requete, $jury);
        $revueHttp = $reponse->getData(true);
        self::assertArrayNotHasKey('empreinte_revue', $revueHttp);
        self::assertSame($revue['empreinte_revue'], \App\Services\LMD\JuryReviewToken::lire($revueHttp['jeton'], (int) $jury->id, (int) $checker->id)['empreinte_revue']);
        self::assertStringContainsString('no-store', $reponse->headers->get('Cache-Control'));
        self::assertSame(2, $revue['effectif']);
        self::assertSame(2, $revue['a_calculer']);
        self::assertSame(['admission_rattrapage' => 1, 'ajourne' => 1], $revue['synthese']);
        self::assertSame($statutAvant, $jury->fresh()->status);
        self::assertEquals($avantRevue, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 13]);
        try {
            $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revue['empreinte_revue']);
            self::fail('Une revue périmée ne doit pas écrire de décisions.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('changé depuis la revue', $e->getMessage());
        }
        self::assertEquals($avantRevue, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        self::assertSame($statutAvant, $jury->fresh()->status);
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 14]);
        $resultat = $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revue['empreinte_revue']);
        self::assertSame(2, $resultat['ecrites']);
        $decision = \App\Models\ESBTPLMDJuryDecision::where('etudiant_id', 10)->firstOrFail();
        self::assertSame('admission_rattrapage', $decision->decision_auto); // 14 < 15, pas le seuil courant.
        self::assertSame('approved_jury_policy', $decision->academic_calculation_proof['source']);
        self::assertSame($ref, $decision->academic_calculation_proof['reference_id']);
        self::assertSame($approval, $decision->academic_calculation_proof['approval_id']);
        self::assertSame($empreinte, $decision->academic_calculation_proof['empreinte']);
        self::assertFalse($decision->academic_calculation_proof['bulletin_generation_verified']);
        self::assertSame('ajourne', \App\Models\ESBTPLMDJuryDecision::where('etudiant_id', 11)->value('decision_auto'));
        $garde = app(JuryPvIssuanceGuard::class);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // Un PV approuvé déjà scellé ne doit pas projeter un autre résultat.
        $etat = ['jury' => $jury, 'members' => collect(), 'sheets' => collect(),
            'decisions' => $jury->decisions()->with('etudiant')->get()];
        $scelle = app(\App\Domain\OfficialDocuments\Services\JuryPvSnapshotBuilder::class)
            ->build($etat, ['reference' => 'PV-TEST', 'version' => 1, 'number' => 'PV-TEST'], $checker, now());
        $document = new \App\Domain\OfficialDocuments\Models\OfficialDocument(['snapshot' => $scelle]);
        DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->update(['locked' => true]);
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 13]);
        try {
            DB::transaction(fn () => $garde->assertApprovedPublication($jury, $document));
            self::fail('La divergence ECUE doit bloquer la publication.');
        } catch (\App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException $e) {
            self::assertStringContainsString('trace approuvée', implode(' ', $e->reasons));
        }
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 14]);
        DB::table('esbtp_lmd_jury_decisions')->where('id', $decision->id)->update(['decision' => 'admis']);
        try {
            DB::transaction(fn () => $garde->assertApprovedPublication($jury, $document));
            self::fail('Une décision divergente du PV doit bloquer la publication.');
        } catch (\App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException $e) {
            self::assertStringContainsString('PV scellé', implode(' ', $e->reasons));
        }
        DB::table('esbtp_lmd_jury_decisions')->where('id', $decision->id)->update(['decision' => 'admission_rattrapage']);
        DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->update(['locked' => false]);
        // Une variation ECUE sans changement des agrégats doit empêcher le PV.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 13]);
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 14]);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // Approbation perdue ou contenu altéré : refus même si les notes restent identiques.
        DB::table('esbtp_academic_reference_approvals')->where('id', $approval)->update(['status' => 'pending']);
        self::assertStringContainsString('Référence approuvée non utilisable', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        DB::table('esbtp_academic_reference_approvals')->where('id', $approval)->update(['status' => 'approved']);
        DB::table('esbtp_lmd_jury_decisions')->where('id', $decision->id)->update(['decision_auto' => 'admis']);
        self::assertStringContainsString('trace approuvée', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        DB::table('esbtp_lmd_jury_decisions')->where('id', $decision->id)->update(['decision_auto' => 'admission_rattrapage']);
        $seconde = \App\Models\ESBTPLMDJuryDecision::where('etudiant_id', 11)->firstOrFail();
        DB::table('esbtp_lmd_jury_decisions')->where('id', $seconde->id)->update(['academic_calculation_proof' => null]);
        self::assertStringContainsString('mélange', implode(' ', $garde->raisonsParEtape($jury)['decisions']));
        DB::table('esbtp_lmd_jury_decisions')->where('id', $seconde->id)->update([
            'academic_calculation_proof' => json_encode($seconde->academic_calculation_proof, JSON_THROW_ON_ERROR),
        ]);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        $avant = DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get();
        try {
            $this->service->appliquerDecisionsAuto($jury);
            self::fail('Le repli implicite doit être refusé.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('sans repli', $e->getMessage());
        }
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 101)->update(['note_finale' => null, 'moyenne' => null]);
        try {
            $this->service->appliquerDecisionsAvecReference($jury, $ref, $approval, $empreinte);
            self::fail('Une note manquante doit annuler toute la cohorte.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('incomplet', $e->getMessage());
        }
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());

        // La décision manuelle conserve la politique et les données revues.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 101)->update(['moyenne' => 9, 'note_finale' => 0]);
        $decision = $this->service->overrideDecision($jury, ESBTPEtudiant::findOrFail(10),
            'admis_sous_condition', 'Vote motivé du jury', 'majorite');
        self::assertTrue($decision->override_par_jury);
        self::assertSame('admission_rattrapage', $decision->decision_auto);
        self::assertSame('admis_sous_condition', $decision->decision);
        self::assertSame($empreinte, $decision->academic_calculation_proof['empreinte']);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // Avant première émission : une dérogation obsolète est revue et non reconduite.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 12]);
        $avantVote = DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get();
        $revueVote = $this->service->revoirDecisionsAvecReference($jury, $ref, $approval, $empreinte);
        self::assertSame(1, $revueVote['synthese']['a_revoir']);
        self::assertCount(1, $revueVote['derogations_a_revoir']);
        self::assertSame(10, $revueVote['derogations_a_revoir'][0]['etudiant_id']);
        self::assertEquals($avantVote, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        try {
            $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revueVote['empreinte_revue']);
            self::fail('Un vote obsolète ne peut pas être reconduit implicitement.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('nouvelle revue', $e->getMessage());
        }
        self::assertEquals($avantVote, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        $nouveauVote = [['etudiant_id' => 10, 'decision' => 'admis_sous_condition', 'motif' => 'Vote renouvelé après correction', 'vote_resultat' => 'majorite']];
        self::assertSame(2, $this->service->confirmerDecisionsAvecReference($jury, $ref, $approval, $empreinte, $revueVote['empreinte_revue'], $nouveauVote)['ecrites']);
        self::assertSame('Vote renouvelé après correction', $decision->fresh()->motif_override);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // Rectification automatique sous la même référence, sans retoucher le vote.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 101)->update(['note_finale' => 16]);
        self::assertSame(1, $this->service->rouvrirLaDeliberation($jury, 'Note rectifiée'));
        self::assertSame('admis_sous_condition', $decision->fresh()->decision);
        self::assertSame($empreinte, $seconde->fresh()->academic_calculation_proof['empreinte']);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
        // Une dérogation devenue obsolète ne peut pas être reconduite implicitement.
        $role->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('lmd.jury.publish', 'web'));
        $checker->unsetRelation('roles');
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 13]);
        $avant = DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get();
        try {
            $this->service->rouvrirLaDeliberation($jury, 'Note de la dérogation rectifiée');
            self::fail('Une nouvelle revue du vote doit être exigée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('nouvelle revue', $e->getMessage());
        }
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        DB::table('esbtp_etudiants')->insert(['id' => 12, 'matricule' => 'LMD003', 'nom' => 'TEST', 'prenoms' => 'Nouvel inscrit']);
        DB::table('esbtp_inscriptions')->insert(['etudiant_id' => 12, 'classe_id' => 1, 'annee_universitaire_id' => 1, 'status' => 'active']);
        try {
            $this->service->revoirRectificationApprouvee($jury);
            self::fail('La cohorte modifiée doit bloquer la rectification.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('périmètre', $e->getMessage());
        }
        DB::table('esbtp_inscriptions')->where('etudiant_id', 12)->delete();
        $revueRectification = $this->service->revoirRectificationApprouvee($jury);
        self::assertCount(1, $revueRectification['derogations_a_revoir']);
        self::assertSame(10, $revueRectification['derogations_a_revoir'][0]['etudiant_id']);
        self::assertSame('admis_sous_condition', $revueRectification['derogations_a_revoir'][0]['ancienne_decision']);
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        $votes = [['etudiant_id' => 10, 'decision' => 'admission_rattrapage', 'motif' => 'Nouveau vote après correction', 'vote_resultat' => 'unanime']];
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 12]);
        try {
            DB::transaction(fn () => $this->service->confirmerRectificationApprouvee($jury, 'Correction validée', $revueRectification['empreinte_revue'], $votes));
            self::fail('Le vote ne peut pas valider une revue devenue périmée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('changé depuis la revue', $e->getMessage());
        }
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->orderBy('id')->get());
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 13]);
        self::assertSame(2, DB::transaction(fn () => $this->service->confirmerRectificationApprouvee(
            $jury, 'Correction validée', $revueRectification['empreinte_revue'], $votes
        )));
        self::assertSame('admission_rattrapage', $decision->fresh()->decision);
        self::assertSame('unanime', $decision->fresh()->vote_resultat);
        self::assertSame($empreinte, $decision->fresh()->academic_calculation_proof['empreinte']);
        self::assertSame([], $garde->raisonsParEtape($jury)['decisions']);
    }

    public function test_lecture_groupee_parite_et_budget_sans_eliminatoire(): void
    {
        $jury = $this->seedScopedJury();
        $ids = collect([10, 11, 12]);
        $individuel = [];
        foreach ($ids as $id) {
            $individuel[$id] = $this->service->calculerDecisionAuto((new ESBTPEtudiant)->forceFill(['id' => $id]), $jury);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $groupe = iterator_to_array($this->service->proposerPourCohorte($jury, $ids));
            $lectures = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'esbtp_lmd_bulletins'));
            self::assertCount(1, $lectures);
            self::assertSame($individuel, $groupe);
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_bareme_resolu_une_fois_et_eliminatoire_sur_note_effective(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_bulletins')->where('id', 101)->update([
            'moyenne_generale' => 14, 'credits_capitalises' => 30,
        ]);
        // Table de fixture minimale : seules les colonnes lues par le jury.
        \Illuminate\Support\Facades\Schema::create('esbtp_lmd_resultats_ecues', function (\Illuminate\Database\Schema\Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('bulletin_id');
            $t->unsignedBigInteger('matiere_id');
            $t->decimal('moyenne', 5, 2)->nullable();
            $t->decimal('note_finale', 5, 2)->nullable();
            $t->decimal('note_rattrapage', 5, 2)->nullable();
            $t->decimal('note_session_normale', 5, 2)->nullable();
            $t->softDeletes();
        });
        DB::table('esbtp_lmd_resultats_ecues')->insert([
            ['bulletin_id' => 100, 'matiere_id' => 1, 'moyenne' => 2, 'note_finale' => 14],
            ['bulletin_id' => 101, 'matiere_id' => 1, 'moyenne' => 14, 'note_finale' => 14],
        ]);
        $regles = new \App\Services\LMD\LmdAcademicRuleProfile(
            fn ($key, $default) => $key === 'lmd_note_eliminatoire' ? 5 : $default
        );
        $service = new JuryDeliberationService(
            Mockery::mock(OfficialDocumentService::class),
            Mockery::mock(OfficialDocumentIntegrityService::class),
            Mockery::mock(JuryPvIssuanceGuard::class),
            Mockery::mock(PvNumberSequenceService::class),
            new LmdDecisionProjectionService,
            $regles,
        );
        $appels = 0;
        $this->app->instance(\App\Services\AppreciationScaleService::class, new \App\Services\AppreciationScaleService(
            function ($key, $default) use (&$appels) {
                $appels++;
                return [['min' => 0, 'max' => 20, 'label' => 'Bien']];
            }
        ));
        $ids = collect([10, 11]);
        $individuel = [];
        foreach ($ids as $id) {
            $individuel[$id] = $service->calculerDecisionAuto((new ESBTPEtudiant)->forceFill(['id' => $id]), $jury);
        }
        self::assertSame(2, $appels);
        $appels = 0;
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $groupe = iterator_to_array($service->proposerPourCohorte($jury, $ids));
            $lectures = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'esbtp_lmd_resultats_ecues'));
            self::assertCount(1, $lectures);
        } finally {
            DB::disableQueryLog();
        }
        self::assertSame(1, $appels);
        self::assertSame($individuel, $groupe);
        self::assertSame('bien', $groupe[10]['mention']);
        self::assertSame('bien', $groupe[11]['mention']);
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', 100)->update(['note_finale' => 0]);
        $groupe = iterator_to_array($service->proposerPourCohorte($jury, $ids));
        self::assertSame('ajourne', $groupe[10]['decision_auto']);
        self::assertSame('admis', $groupe[11]['decision_auto']);
    }

    public function test_rectification_incomplete_annule_le_deverrouillage(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->update(['locked' => true, 'locked_at' => now()]);
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['moyenne_generale' => null]);
        $avant = DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->orderBy('id')->get();
        try {
            $this->service->rouvrirLaDeliberation($jury, 'Rectification suite à réclamation');
            self::fail('Un dossier incomplet interdit la rectification automatique.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('incomplet', $e->getMessage());
        }
        self::assertEquals($avant, DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $jury->id)->orderBy('id')->get());
    }

    public function test_sans_president_aucune_decision_automatique_n_est_ecrite(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_membres')->where('role', 'president')->update(['present' => false]);
        DB::table('esbtp_lmd_jury_decisions')->delete();

        try {
            $this->service->appliquerDecisionsAuto($jury);
            $this->fail('Le quorum aurait dû être exigé.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('Quorum non atteint', $e->getMessage());
        }

        $this->assertSame(0, DB::table('esbtp_lmd_jury_decisions')->count());
    }

    public function test_un_dossier_sans_moyenne_est_incomplet_et_non_defere(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update(['moyenne_generale' => null]);
        // Un inscrit sans bulletin entre dans la cohorte et ressort incomplet.
        DB::table('esbtp_etudiants')->insert(['id' => 12, 'matricule' => 'LMD003', 'nom' => 'BAMBA', 'prenoms' => 'Ali']);
        DB::table('esbtp_inscriptions')->insert(['etudiant_id' => 12, 'classe_id' => 1, 'annee_universitaire_id' => 1, 'status' => 'active']);

        $resultat = $this->service->appliquerDecisionsAutoDetaillees($jury);

        $incomplets = collect($resultat['incompletes'])->pluck('etudiant_id')->sort()->values()->all();
        $this->assertSame([10, 12], $incomplets);
        $this->assertNull(DB::table('esbtp_lmd_jury_decisions')->where('etudiant_id', 10)->whereNull('deleted_at')->first());
        $this->assertSame(0, DB::table('esbtp_lmd_jury_decisions')->where('decision', 'defere')->count());
    }

    public function test_override_decision_persists_the_resolved_bulletin_id(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_lmd_jury_decisions')->where('id', 2)->update(['bulletin_id' => null]);

        $decision = $this->service->overrideDecision(
            $jury,
            ESBTPEtudiant::query()->findOrFail(11),
            'admis_sous_condition',
            'Validation jury documentee',
            'majorite',
        );

        $this->assertSame(101, $decision->bulletin_id);
        $this->assertSame(101, DB::table('esbtp_lmd_jury_decisions')->where('id', 2)->value('bulletin_id'));
        self::assertSame(101, $decision->academic_calculation_proof['source_bulletins'][0]['id']);
        self::assertSame('admission_rattrapage', $decision->decision_auto);
        self::assertSame('admis_sous_condition', $decision->decision);
    }

    public function test_un_nouveau_jury_reprend_la_composition_du_dernier_jury_du_parcours(): void
    {
        $precedent = $this->seedScopedJury();
        $nouveau = ESBTPLMDJury::query()->create([
            'annee_universitaire_id' => 1,
            'parcours_id' => $precedent->parcours_id,
            'semestre' => 2,
            'libelle' => 'Jury S2',
            'status' => 'preparation',
        ]);

        $repris = $this->service->reprendreLaDerniereComposition($nouveau);

        $this->assertSame(2, $repris);
        $membres = DB::table('esbtp_lmd_jury_membres')->where('jury_id', $nouveau->id)->orderBy('user_id')->get();
        $this->assertSame([1, 2], $membres->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(['president', 'assesseur'], $membres->pluck('role')->all());
        // Rien de la délibération précédente ne suit : ni signature, ni décision.
        $this->assertSame(0, $membres->whereNotNull('signature_at')->count());
        $this->assertSame(0, DB::table('esbtp_lmd_jury_decisions')->where('jury_id', $nouveau->id)->count());
    }

    public function test_un_compte_desactive_n_est_pas_repris(): void
    {
        $precedent = $this->seedScopedJury();
        DB::table('users')->where('id', 2)->update(['is_active' => false]);
        $nouveau = ESBTPLMDJury::query()->create([
            'annee_universitaire_id' => 1, 'parcours_id' => $precedent->parcours_id, 'libelle' => 'Jury S2', 'status' => 'preparation',
        ]);

        $this->assertSame(1, $this->service->reprendreLaDerniereComposition($nouveau));
    }

    public function test_la_classe_reutilisee_exclut_les_bulletins_sans_reinscription_et_bloque_la_publication_obsolete(): void
    {
        $jury = $this->seedScopedJury();
        DB::table('esbtp_classes')->where('id', 1)->update(['annee_universitaire_id' => 2]);
        DB::table('esbtp_inscriptions')->insert([
            ['classe_id' => 1, 'annee_universitaire_id' => 1, 'etudiant_id' => 10, 'status' => 'active'],
            ['classe_id' => 1, 'annee_universitaire_id' => 1, 'etudiant_id' => 11, 'status' => 'en_attente'],
            ['classe_id' => 1, 'annee_universitaire_id' => 2, 'etudiant_id' => 11, 'status' => 'active'],
        ]);
        $garde = app(JuryPvIssuanceGuard::class);
        self::assertFalse($garde->readiness($jury)['ok']);
        $projection = app(LmdDecisionProjectionService::class);
        try {
            $projection->publish($jury, 1);
            self::fail('Un bulletin hors cohorte ne doit pas être publié.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('introuvable ou incohérent', $e->getMessage());
        }
        self::assertSame(0, DB::table('esbtp_lmd_bulletins')->where('is_published', true)->count());
        DB::table('esbtp_lmd_jury_decisions')->delete();
        self::assertSame(1, $this->service->appliquerDecisionsAuto($jury));
        self::assertSame([10], DB::table('esbtp_lmd_jury_decisions')->pluck('etudiant_id')->all());
        self::assertTrue($garde->readiness($jury)['ok']);
        self::assertSame(1, $projection->publish($jury, 1));
        self::assertSame([100], DB::table('esbtp_lmd_bulletins')->where('is_published', true)->pluck('id')->all());
    }

    private function seedScopedJury(): ESBTPLMDJury
    {
        $jury = $this->seedIssuableJury();
        DB::table('esbtp_lmd_bulletins')->where('id', 100)->update([
            'moyenne_generale' => 14,
            'credits_capitalises' => 30,
            'credits_totaux' => 30,
        ]);
        DB::table('esbtp_lmd_bulletins')->where('id', 101)->update([
            'moyenne_generale' => 9,
            'credits_capitalises' => 24,
            'credits_totaux' => 30,
        ]);

        return $jury->fresh();
    }
}
