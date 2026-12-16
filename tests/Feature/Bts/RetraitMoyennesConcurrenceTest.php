<?php

namespace Tests\Feature\Bts;

use App\Domain\Notes\CorrectionDeNotes;
use App\Domain\Notes\RetraitMoyennesSansNote;
use App\Domain\Notes\SaisieGroupeeDeNotes;
use App\Domain\Notes\SuppressionDEvaluation;
use App\Domain\Notes\ChangementDeStatut;
use App\Domain\Notes\RebasculeDeMatiere;
use App\Domain\Notes\DeplacementDePeriode;
use App\Http\Controllers\ESBTPEvaluationController;
use App\Models\ESBTPEvaluation;
use App\Http\Controllers\ESBTPNoteController;
use App\Http\Requests\Notes\StoreNoteRequest;
use App\Services\NotesImportService;
use App\Services\Notes\NoteSubmissionSynchronizationService;
use App\Http\Controllers\API\CLI\CLINotesImportController;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

/**
 * Recette isolée sur le vrai schéma CI, sans transaction de fixture
 * (les deux connexions doivent voir les mêmes lignes commises).
 * À exécuter dans un processus artisan test dédié.
 */
class RetraitMoyennesConcurrenceTest extends TestCase
{
    use MonteUneClasseBts;

    public function test_retrait_et_retour_de_note_sous_verrous_sur_deux_connexions(): void
    {
        $source = config('database.default');
        $configuration = config('database.connections.'.$source);
        self::assertTrue(app()->environment('testing'));
        self::assertSame('mysql', $configuration['driver']);
        self::assertSame('klassci_testing', $configuration['database']);
        self::assertSame(0, DB::transactionLevel());

        $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        $nomB = 'retrait_concurrence_b';
        config(['database.connections.'.$nomB => $configuration]);
        $b = DB::connection($nomB);

        try {
            self::assertNotSame(DB::connection()->getPdo(), $b->getPdo());
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');
            $b->statement('SET SESSION innodb_lock_wait_timeout = 1');
            $this->monterLaClasse();
            $eleve = $this->etudiantInscrit();
            $matiere = $this->matiereConfiguree();
            $evaluation = $this->evaluationDe($matiere);
            $evaluation->update(['is_published' => true, 'date_evaluation' => now()->subDay()]);
            Role::findOrCreate('superAdmin', 'web');
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $acteur = User::findOrFail(1);
            $acteur->assignRole('superAdmin');
            $saisie = app(SaisieGroupeeDeNotes::class);
            $entrees = [['etudiant_id' => $eleve->id, 'evaluation_id' => $evaluation->id,
                'note' => 12, 'is_absent' => false]];
            ESBTPNote::withoutEvents(fn () => $this->noter($eleve, $evaluation, 15));
            $noteId = DB::table('esbtp_notes')->where('etudiant_id', $eleve->id)
                ->where('evaluation_id', $evaluation->id)->value('id');
            self::assertNotNull($noteId);
            DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => now()]);
            $resultat = ESBTPResultat::create([
                'etudiant_id' => $eleve->id, 'classe_id' => $this->classe->id,
                'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $matiere->id,
                'periode' => 'semestre1', 'moyenne' => 0, 'coefficient' => 2,
            ]);
            $requete = ESBTPResultat::query()->sansNoteSurLaPeriode($this->classe->id, $this->annee->id, ['semestre1', '1'])
                ->where('matiere_id', $matiere->id);
            $service = app(RetraitMoyennesSansNote::class);
            $traces = fn () => DB::table('audits')->where('auditable_type', ESBTPResultat::class)
                ->where('auditable_id', $resultat->id)->where('event', 'bts_mutation_resultat')->count();
            $retirer = fn () => DB::transaction(fn () => $service->retirer(
                $requete, $service->verrouiller($requete), 1, 'retrait_sans_note_web'
            ));
            $this->actingAs($acteur);
            $controleur = app(ESBTPNoteController::class);
            $requeteAjax = fn ($valeur) => StoreNoteRequest::create('/esbtp/notes/save-ajax', 'POST', [
                'etudiant_id' => $eleve->id, 'evaluation_id' => $evaluation->id,
                'note' => $valeur, 'is_absent' => false,
            ]);

            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                // Vérifier les deux véritables entrées de la saisie groupée.
                // B ne verrouille aucune note : seul le verrou dossier doit
                // empêcher une modification de la note EXISTANTE.
                DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => null]);
                $apercu = $saisie->analyser($entrees, $acteur)[0];
                self::assertSame('modification', $apercu['statut'], $apercu['raison'] ?? '');
                $attendus = [$eleve->id.'_'.$evaluation->id => $apercu['avant']];
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $eleve->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => $saisie->enregistrer($entrees, $acteur, false));
                    $this->assertTimeout(fn () => $saisie->enregistrerToutOuRien($entrees, $acteur, false, $attendus));
                    $correction = app(CorrectionDeNotes::class);
                    $lignesCorrection = [['note_id' => $noteId, 'note' => 11]];
                    $rapport = $correction->appliquer($eleve->id, $lignesCorrection, true, $acteur->id)['lignes'];
                    self::assertEquals(15, $rapport[0]['avant']);
                    $this->assertTimeout(fn () => $correction->appliquer($eleve->id, $lignesCorrection, false, $acteur->id, $rapport));
                    // Le vrai contrôleur AJAX doit refuser, sans fuite SQL.
                    $reponse = $controleur->saveNoteAjax($requeteAjax(12));
                    self::assertSame(409, $reponse->getStatusCode(), $reponse->getContent());
                    self::assertFalse($reponse->getData(true)['success']);
                    self::assertStringNotContainsString('SQLSTATE', $reponse->getContent());
                    // Les formulaires classiques doivent attendre le même dossier,
                    // même avec un modèle déjà chargé par le route model binding.
                    $noteChargee = ESBTPNote::findOrFail($noteId);
                    $formulaire = fn () => Request::create('/esbtp/notes', 'POST', [
                        'etudiant_id' => $eleve->id, 'evaluation_id' => $evaluation->id, 'note' => 12,
                    ]);
                    foreach ([
                        fn () => $controleur->store($formulaire()),
                        fn () => $controleur->update($formulaire(), $noteChargee),
                        fn () => $controleur->destroy($noteChargee),
                    ] as $actionClassique) {
                        $redirection = $actionClassique();
                        self::assertSame(302, $redirection->getStatusCode());
                        self::assertStringContainsString('modification du dossier est en cours', session('error') ?? '');
                        self::assertStringNotContainsString('SQLSTATE', session('error') ?? '');
                        self::assertNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));
                    }
                    $rapide = Request::create('/esbtp/notes/saisie-rapide', 'POST', [
                        'evaluation_id' => $evaluation->id,
                        'notes' => [['etudiant_id' => $eleve->id, 'valeur' => 12]],
                    ]);
                    $import = app(NotesImportService::class);
                    $parsed = ['rows' => [
                        ['Matricule', 'Nom', 'Evaluation', 'Moyenne'],
                        [$eleve->matricule, 'Eleve', 12],
                    ], 'meta' => ['classe_id' => $this->classe->id, 'matiere_id' => $matiere->id,
                        'periode' => 'semestre1', 'evaluations' => [['id' => $evaluation->id]]]];
                    $apercuImport = $import->dryRun($parsed, $this->classe->id, $matiere->id, 'semestre1', $this->annee->id);
                    self::assertSame(1, $apercuImport['summary']['will_update'], json_encode($apercuImport['errors']));
                    $this->assertTimeout(fn () => $import->apply($parsed, $this->classe->id, $matiere->id, 'semestre1', $this->annee->id));
                    $cli = app(CLINotesImportController::class);
                    $requeteCli = function (bool $simuler, array $lignes) {
                        $r = Request::create('/api/cli/notes/import', 'POST', [
                            'annee_universitaire_id' => $this->annee->id,
                            'motif' => 'Recette de concurrence SQL',
                            'entries' => $lignes, 'dry_run' => $simuler,
                            'confirmation' => 'IMPORTER_LES_NOTES',
                        ]);
                        $r->setUserResolver(fn () => new class extends User {
                            public function tokenCan(string $ability): bool
                            {
                                return $ability === 'cli:admin';
                            }
                            public function getIdAttribute(): int
                            {
                                return 1;
                            }
                        });

                        return $r;
                    };
                    $lignesCli = [['etudiant_id' => $eleve->id, 'evaluation_id' => $evaluation->id, 'note' => 12]];
                    $simulationCli = $cli->importer($requeteCli(true, $lignesCli));
                    self::assertSame(200, $simulationCli->getStatusCode(), $simulationCli->getContent());
                    $conflitCli = $cli->importer($requeteCli(false, $lignesCli));
                    self::assertSame(409, $conflitCli->getStatusCode(), $conflitCli->getContent());
                    self::assertStringNotContainsString('SQLSTATE', $conflitCli->getContent());
                    $redirection = $controleur->enregistrerSaisieRapide($rapide);
                    self::assertSame(302, $redirection->getStatusCode());
                    self::assertStringContainsString('modification du dossier est en cours', session('error') ?? '');
                    self::assertSame(0, DB::transactionLevel());
                    self::assertEquals(15, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
                } finally {
                    $b->rollBack();
                }

                // Fixture remise à zéro uniquement dans la base CI dédiée.
                DB::table('esbtp_resultats')->where('id', $resultat->id)->update(['deleted_at' => null]);
                DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => now()]);
                $avant = $traces();

                // B coopère : verrou dossier puis restauration d'une note.
                $b->beginTransaction();
                $b->table('esbtp_etudiants')->where('id', $eleve->id)->lockForUpdate()->first();
                $b->table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => null]);
                $this->assertTimeout($retirer);
                self::assertSame(0, DB::transactionLevel(), $isolation);
                self::assertNull($resultat->fresh()->deleted_at);
                self::assertSame($avant, $traces());
                $b->commit();
                self::assertSame(0, $retirer(), 'La note commise protège désormais la moyenne.');
                self::assertNull($resultat->fresh()->deleted_at);
                self::assertSame($avant, $traces());

                // Même contention, mais annulation du retour de la note.
                DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => now()]);
                $b->beginTransaction();
                $b->table('esbtp_etudiants')->where('id', $eleve->id)->lockForUpdate()->first();
                $b->table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => null]);
                $this->assertTimeout($retirer);
                $b->rollBack();
                self::assertSame($avant, $traces());

                // Sens inverse : le retrait détient le dossier. Un autre
                // writer coopérant ne peut pas franchir ce verrou.
                DB::transaction(function () use ($service, $requete, $b, $eleve, $resultat, $avant, $traces): void {
                    $lignes = $service->verrouiller($requete);
                    self::assertCount(1, $lignes);
                    $b->beginTransaction();
                    try {
                        $this->assertTimeout(fn () => $b->table('esbtp_etudiants')->where('id', $eleve->id)->lockForUpdate()->first());
                    } finally {
                        $b->rollBack();
                    }
                    self::assertSame(1, $service->retirer($requete, $lignes, 1, 'retrait_sans_note_web'));
                    self::assertSame($avant + 1, $traces());
                    self::assertNotNull(DB::table('esbtp_resultats')->where('id', $resultat->id)->value('deleted_at'));
                });
                self::assertSame($avant + 1, $traces());
                self::assertSame(0, $retirer());
                self::assertSame($avant + 1, $traces());
                self::assertEquals(0, DB::table('esbtp_resultats')->where('id', $resultat->id)->value('moyenne'));
            }
            // Après libération du verrou : contrôle du barème et contrat JSON.
            DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => null]);
            $horsBareme = $controleur->saveNoteAjax($requeteAjax(21));
            self::assertSame(422, $horsBareme->getStatusCode(), $horsBareme->getContent());
            self::assertEquals(15, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            // Isoler le contrat de saisie des tâches d'observer déjà testées ailleurs.
            $reponse = ESBTPNote::withoutEvents(fn () => $controleur->saveNoteAjax($requeteAjax(0)));
            self::assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
            self::assertTrue($reponse->getData(true)['success']);
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertSame((int) $noteId, (int) $reponse->getData(true)['note_id']);

            $noteChargee = ESBTPNote::findOrFail($noteId);
            $formulaire = fn ($valeur) => Request::create('/esbtp/notes', 'POST', [
                'etudiant_id' => $eleve->id, 'evaluation_id' => $evaluation->id, 'note' => $valeur,
            ]);
            $controleur->store($formulaire(12));
            self::assertStringContainsString('déjà une note', session('error') ?? '');
            $controleur->update($formulaire(21), $noteChargee);
            self::assertStringContainsString('barème', session('error') ?? '');
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            ESBTPNote::withoutEvents(fn () => $controleur->update($formulaire(13), $noteChargee));
            self::assertEquals(13, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            ESBTPNote::withoutEvents(fn () => $controleur->destroy($noteChargee));
            self::assertNotNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));
            $controleur->update($formulaire(10), $noteChargee);
            self::assertStringContainsString('a changé ou a été supprimée', session('error') ?? '');
            self::assertEquals(13, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertNotNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));

            // Une ligne invalide annule aussi les écritures précédentes du lot.
            DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => null]);
            $autre = $this->etudiantInscrit();
            $rapide = fn ($seconde) => Request::create('/esbtp/notes/saisie-rapide', 'POST', [
                'evaluation_id' => $evaluation->id,
                'notes' => [
                    ['etudiant_id' => $eleve->id, 'valeur' => 0],
                    ['etudiant_id' => $autre->id, 'valeur' => $seconde, 'absent' => false],
                ],
            ]);
            ESBTPNote::withoutEvents(fn () => $controleur->enregistrerSaisieRapide($rapide(21)));
            self::assertStringContainsString('barème', session('error') ?? '');
            self::assertEquals(13, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertFalse(ESBTPNote::where('etudiant_id', $autre->id)->where('evaluation_id', $evaluation->id)->exists());
            ESBTPNote::withoutEvents(fn () => $controleur->enregistrerSaisieRapide($rapide(null)));
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertFalse(ESBTPNote::where('etudiant_id', $autre->id)->where('evaluation_id', $evaluation->id)->exists());
            self::assertSame(ESBTPNote::SUBMISSION_SUBMITTED, ESBTPNote::findOrFail($noteId)->submission_status);
            $import = app(NotesImportService::class);
            $parsed['rows'][1][2] = 14;
            $scope = [$this->classe->id, $matiere->id, 'semestre1', $this->annee->id];
            $preview = $import->dryRun($parsed, ...$scope);
            self::assertSame(1, $preview['summary']['will_update']);
            self::assertSame(1, $import->apply($parsed, ...$scope)['errors']);
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            request()->merge(['confirmations' => [$preview['summary']['confirmation']]]);
            $r = ESBTPNote::withoutEvents(fn () => $import->apply($parsed, $this->classe->id, $matiere->id, 'semestre1', $this->annee->id));
            request()->request->remove('confirmations');
            request()->query->remove('confirmations');
            self::assertSame(['created' => 0, 'updated' => 1, 'errors' => 0], $r);
            self::assertEquals(14, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            $r = $import->apply($parsed, $this->classe->id, $matiere->id, 'semestre1', $this->annee->id);
            self::assertSame(['created' => 0, 'updated' => 0, 'errors' => 0], $r);

            // Une note supprimée peut être restaurée sur le même identifiant,
            // mais jamais si une autre ligne rend le lot invalide.
            DB::table('esbtp_notes')->where('id', $noteId)->update(['deleted_at' => now()]);
            $lignesCli[0]['note'] = 0;
            $invalide = $lignesCli;
            $invalide[] = ['etudiant_id' => $autre->id, 'evaluation_id' => $evaluation->id, 'note' => 21];
            $refus = $cli->importer($requeteCli(false, $invalide));
            self::assertSame(422, $refus->getStatusCode(), $refus->getContent());
            self::assertNotNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));
            self::assertEquals(14, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            $restauration = ESBTPNote::withoutEvents(fn () => $cli->importer($requeteCli(false, $lignesCli)));
            self::assertSame(200, $restauration->getStatusCode(), $restauration->getContent());
            self::assertSame(1, $restauration->getData(true)['data']['mises_a_jour']);
            self::assertNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            $rejeu = $cli->importer($requeteCli(false, $lignesCli));
            self::assertSame(1, $rejeu->getData(true)['data']['inchangees']);

            // Un étudiant hors des lignes entrantes possède une note
            // finalisée incohérente. La saisie finale doit verrouiller
            // son dossier AVANT de modifier la note de l'élève entrant.
            ESBTPNote::withoutEvents(fn () => $this->noter($autre, $evaluation, 8));
            $autreNoteId = ESBTPNote::where('etudiant_id', $autre->id)->where('evaluation_id', $evaluation->id)->value('id');
            DB::table('esbtp_notes')->where('id', $autreNoteId)->update([
                'semestre' => 'semestre1', 'submission_status' => ESBTPNote::SUBMISSION_SUBMITTED,
            ]);
            $sync = app(NoteSubmissionSynchronizationService::class);
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $autre->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => $sync->synchronize([$evaluation->id]));
                    $this->assertTimeout(fn () => $saisie->enregistrer($entrees, $acteur, true));
                    self::assertSame(0, DB::transactionLevel());
                    self::assertEquals(0, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
                    self::assertSame('semestre1', DB::table('esbtp_notes')->where('id', $autreNoteId)->value('semestre'));
                } finally {
                    $b->rollBack();
                }
            }
            $r = ESBTPNote::withoutEvents(fn () => $saisie->enregistrer($entrees, $acteur, true));
            self::assertSame(1, $r['saved']);
            // Sans événements Eloquent, le writer lui-même doit écrire
            // le semestre canonique : seule la note transversale est réparée.
            self::assertSame('1', DB::table('esbtp_notes')->where('id', $noteId)->value('semestre'));
            self::assertEquals(12, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertSame(1, $r['synchronization']['notes_synchronized']);
            self::assertSame('1', DB::table('esbtp_notes')->where('id', $autreNoteId)->value('semestre'));
            self::assertEquals(8, DB::table('esbtp_notes')->where('id', $autreNoteId)->value('note'));
            self::assertSame(0, $sync->synchronize([$evaluation->id])['notes_synchronized']);

            // La suppression doit attendre les dossiers des notes, y compris
            // hors saisie ; la saisie attend à son tour le verrou évaluation.
            // Transition non annulante : préserver les intentions du CLI,
            // sans déclencher de recalcul BTS sur le changement de brouillon.
            $evaluation->update(['status' => ESBTPEvaluation::STATUS_DRAFT, 'is_published' => false, 'notes_published' => false]);
            $evaluation->refresh();
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $autre->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => ChangementDeStatut::poser($evaluation, ESBTPEvaluation::STATUS_COMPLETED, $acteur));
                    self::assertSame(ESBTPEvaluation::STATUS_DRAFT, DB::table('esbtp_evaluations')->where('id', $evaluation->id)->value('status'));
                } finally {
                    $b->rollBack();
                }
            }
            $ancien = ESBTPEvaluation::findOrFail($evaluation->id);
            $evaluation->is_published = true;
            $evaluation->notes_published = true;
            ChangementDeStatut::poser($evaluation, ESBTPEvaluation::STATUS_COMPLETED, $acteur);
            self::assertSame(ESBTPEvaluation::STATUS_COMPLETED, $evaluation->status);
            self::assertTrue((bool) $evaluation->fresh()->is_published);
            self::assertTrue((bool) $evaluation->fresh()->notes_published);
            try {
                ChangementDeStatut::annuler($ancien, $acteur);
                self::fail('Le modèle de statut devenu obsolète doit être refusé.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('a changé', $e->getMessage());
            }
            self::assertSame(ESBTPEvaluation::STATUS_COMPLETED, $evaluation->fresh()->status);
            $evaluation->update(['status' => ESBTPEvaluation::STATUS_CANCELLED, 'is_published' => false]);
            $evaluation->refresh();
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $autre->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => SuppressionDEvaluation::supprimer($evaluation, $acteur));
                    self::assertNull(DB::table('esbtp_evaluations')->where('id', $evaluation->id)->value('deleted_at'));
                } finally {
                    $b->rollBack();
                }

                $b->beginTransaction();
                try {
                    $b->table('esbtp_evaluations')->where('id', $evaluation->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => $saisie->enregistrer($entrees, $acteur, false));
                    self::assertEquals(12, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
                } finally {
                    $b->rollBack();
                }
            }

            // Modèle de route obsolète : le statut réel doit prévaloir.
            DB::table('esbtp_evaluations')->where('id', $evaluation->id)->update(['status' => ESBTPEvaluation::STATUS_COMPLETED]);
            try {
                SuppressionDEvaluation::supprimer($evaluation, $acteur);
                self::fail('Une évaluation terminée ne doit pas être supprimée.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('état actuel', $e->getMessage());
            }
            self::assertNull(DB::table('esbtp_evaluations')->where('id', $evaluation->id)->value('deleted_at'));
            DB::table('esbtp_evaluations')->where('id', $evaluation->id)->update(['status' => ESBTPEvaluation::STATUS_CANCELLED]);
            SuppressionDEvaluation::supprimer($evaluation->refresh(), $acteur);
            self::assertNotNull(DB::table('esbtp_evaluations')->where('id', $evaluation->id)->value('deleted_at'));
            self::assertEquals(12, DB::table('esbtp_notes')->where('id', $noteId)->value('note'));
            self::assertEquals(8, DB::table('esbtp_notes')->where('id', $autreNoteId)->value('note'));
            self::assertNull(DB::table('esbtp_notes')->where('id', $noteId)->value('deleted_at'));

            // Déplacement interne : même writer que CLI/Nanan, avec le
            // décor BTS -> BTS réservé aux tests du recalcul.
            $sourceEval = $this->evaluationDe($matiere);
            $destination = $this->matiereConfiguree();
            ESBTPNote::withoutEvents(fn () => $this->noter($eleve, $sourceEval, 0));
            $idDeplace = ESBTPNote::where('evaluation_id', $sourceEval->id)->where('etudiant_id', $eleve->id)->value('id');
            $rebascule = app(RebasculeDeMatiere::class);
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $eleve->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => $rebascule->appliquer($sourceEval, $destination, $acteur->id));
                    self::assertEquals($matiere->id, DB::table('esbtp_evaluations')->where('id', $sourceEval->id)->value('matiere_id'));
                    self::assertEquals($matiere->id, DB::table('esbtp_notes')->where('id', $idDeplace)->value('matiere_id'));
                } finally {
                    $b->rollBack();
                }
            }
            try {
                $rebascule->appliquer($sourceEval, $destination, $acteur->id, true);
                self::fail('Le garde de réparation doit refuser un déplacement BTS vers BTS.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('son systeme', $e->getMessage());
            }
            try {
                $rebascule->appliquer($sourceEval, $destination, $acteur->id, false, 2);
                self::fail('La proposition au compte de notes périmé doit être refusée.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('nombre de notes', $e->getMessage());
            }
            self::assertEquals($matiere->id, DB::table('esbtp_evaluations')->where('id', $sourceEval->id)->value('matiere_id'));
            $ancien = $sourceEval->fresh();
            $bilan = $rebascule->appliquer($sourceEval, $destination, $acteur->id, false, 1);
            self::assertSame(1, $bilan['notes']);
            self::assertEquals($destination->id, $sourceEval->fresh()->matiere_id);
            self::assertEquals($destination->id, DB::table('esbtp_notes')->where('id', $idDeplace)->value('matiere_id'));
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $idDeplace)->value('note'));
            try {
                $rebascule->appliquer($ancien, $destination, $acteur->id);
                self::fail('Le modèle périmé doit être refusé.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('a changé', $e->getMessage());
            }

            $secondeEval = $this->evaluationDe($destination);
            ESBTPNote::withoutEvents(fn () => $this->noter($autre, $secondeEval, 8));
            $deplacement = app(DeplacementDePeriode::class);
            [$lot] = $deplacement->apercu([$sourceEval->id, $secondeEval->id], 'semestre2');
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $autre->id)->lockForUpdate()->first();
                    $this->assertTimeout(fn () => $deplacement->appliquer($lot, 'semestre2', $acteur->id));
                    self::assertSame('semestre1', $sourceEval->fresh()->periode);
                    self::assertSame('semestre1', $secondeEval->fresh()->periode);
                } finally {
                    $b->rollBack();
                }
            }
            $perime = $lot;
            $perime[1]['nb_notes']++;
            try {
                $deplacement->appliquer($perime, 'semestre2', $acteur->id);
                self::fail('Un lot partiellement obsolète doit être refusé intégralement.');
            } catch (\DomainException $e) {
                self::assertStringContainsString('ont changé', $e->getMessage());
            }
            self::assertSame('semestre1', $sourceEval->fresh()->periode);
            self::assertSame('semestre1', $secondeEval->fresh()->periode);
            $r = $deplacement->appliquer($lot, 'semestre2', $acteur->id);
            self::assertCount(2, $r['traitees']);
            self::assertSame('semestre2', $sourceEval->fresh()->periode);
            self::assertSame('semestre2', $secondeEval->fresh()->periode);
            self::assertSame('2', DB::table('esbtp_notes')->where('id', $idDeplace)->value('semestre'));
            self::assertEquals(0, DB::table('esbtp_notes')->where('id', $idDeplace)->value('note'));

            $editeur = app(ESBTPEvaluationController::class);
            $rapideEvaluation = fn ($bareme) => Request::create('/', 'PATCH', [
                'titre' => 'Titre corrigé', 'bareme' => $bareme, 'coefficient' => 1,
            ], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $edition = fn () => Request::create('/', 'PUT', [
                'titre' => 'Évaluation déplacée', 'type' => 'devoir', 'date_evaluation' => now()->toDateString(),
                'heure_debut' => '08:00', 'heure_fin' => '10:00', 'classe_id' => $this->classe->id,
                'matiere_id' => $matiere->id, 'bareme' => 20, 'coefficient' => 1, 'periode' => 'semestre1',
            ], [], [], ['HTTP_ACCEPT' => 'application/json']);
            foreach (['REPEATABLE READ', 'READ COMMITTED'] as $isolation) {
                DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->statement('SET SESSION TRANSACTION ISOLATION LEVEL '.$isolation);
                $b->beginTransaction();
                try {
                    $b->table('esbtp_etudiants')->where('id', $autre->id)->lockForUpdate()->first();
                    $reponse = $editeur->quickUpdate($rapideEvaluation(20), $secondeEval->fresh());
                    self::assertSame(409, $reponse->getStatusCode(), $reponse->getContent());
                    $reponse = $editeur->update($edition(), $secondeEval->fresh());
                    self::assertSame(409, $reponse->getStatusCode(), $reponse->getContent());
                    self::assertSame('semestre2', $secondeEval->fresh()->periode);
                    self::assertEquals($destination->id, $secondeEval->fresh()->matiere_id);
                } finally {
                    $b->rollBack();
                }
            }
            try {
                $editeur->quickUpdate($rapideEvaluation(7), $secondeEval->fresh());
                self::fail('Le barème ne peut pas descendre sous 8.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                self::assertArrayHasKey('bareme', $e->errors());
            }
            self::assertEquals(20, $secondeEval->fresh()->bareme);
            $ancien = $secondeEval->fresh();
            self::assertSame(200, $editeur->quickUpdate($rapideEvaluation(10), $secondeEval->fresh())->getStatusCode());
            self::assertEquals(10, $secondeEval->fresh()->bareme);
            self::assertSame(409, $editeur->quickUpdate($rapideEvaluation(20), $ancien)->getStatusCode());
            $editeur->update($edition(), $secondeEval->fresh());
            self::assertSame('semestre1', $secondeEval->fresh()->periode);
            self::assertEquals($matiere->id, $secondeEval->fresh()->matiere_id);
            self::assertSame('1', DB::table('esbtp_notes')->where('evaluation_id', $secondeEval->id)->value('semestre'));
            self::assertEquals(8, DB::table('esbtp_notes')->where('evaluation_id', $secondeEval->id)->value('note'));
        } finally {
            while ($b->transactionLevel() > 0) {
                $b->rollBack();
            }
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            DB::purge($nomB);
            DB::purge($source);
            // Ne laisser ni fixtures commises ni réglages de session.
            $this->artisan('migrate:fresh', ['--force' => true])->assertSuccessful();
        }
    }

    private function assertTimeout(callable $action): void
    {
        try {
            $action();
            self::fail('Le writer devait attendre le verrou étudiant.');
        } catch (QueryException $exception) {
            self::assertSame(1205, (int) ($exception->errorInfo[1] ?? 0), $exception->getMessage());
        }
    }
}
