<?php

namespace Tests\Feature\LMD;

use App\Domain\AcademicPilotage\Services\AcademicReferenceVersions;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPNote;
use App\Models\ESBTPPlanificationAcademique;
use App\Models\User;
use App\Services\LMD\LMDImportService;
use App\Services\Reinscription\MoyennesEcueReinscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Spatie\Permission\Models\Role;

class AcademicReferenceLmdTest extends TestCase
{
    use RefreshDatabase;

    public function test_jury_refuse_une_reference_partielle(): void
    {
        $this->expectException(\RuntimeException::class);
        \App\Services\LMD\LmdJuryDecisionPolicy::depuisReference(['validation' => 10, 'eliminatoire' => 5]);
    }

    public function test_jury_refuse_un_bareme_ambigu(): void
    {
        $this->expectException(\RuntimeException::class);
        \App\Services\LMD\LmdJuryDecisionPolicy::depuisReference([
            'validation' => 10, 'eliminatoire' => 5,
            'bareme_mentions' => [
                ['min' => 0, 'max' => 14, 'label' => 'Passable', 'slug' => 'passable'],
                ['min' => 14, 'max' => 20, 'label' => 'Bien', 'slug' => 'bien'],
            ],
        ]);
    }

    public function test_capture_du_parcours_et_calcul_avec_les_regles_conservees(): void
    {
        $enseignant = User::factory()->create(['id' => 1]);
        Role::findOrCreate('enseignant', 'web');
        $enseignant->assignRole('enseignant');
        $annee = ESBTPAnneeUniversitaire::factory()->create([
            'is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6),
        ]);
        foreach (['LPA' => 'ECUE-PA', 'LPV' => 'ECUE-PV'] as $code => $ecue) {
            app(LMDImportService::class)->import([
                'domaine' => ['name' => 'Sciences Agronomiques', 'code' => 'SA'],
                'mention' => ['name' => 'Productions', 'code' => 'PVA'],
                'parcours' => ['name' => $code, 'code' => $code, 'credits_licence' => 180],
                'filiere' => ['name' => $code, 'code' => 'F'.$code],
                'niveaux' => [['name' => 'Licence 2', 'year' => 2]],
                'ues' => [[
                    'code' => 'UE-COMMUNE', 'name' => 'Unite partagee', 'credit' => 6,
                    'niveau_year' => 2, 'semestre' => 3,
                    'ecues' => [['code' => $ecue, 'name' => 'Element '.$ecue, 'credit_ecue' => 3]],
                ], [
                    'code' => 'UE-S4-'.$code, 'name' => 'Unite semestre 4', 'credit' => 12,
                    'niveau_year' => 2, 'semestre' => 4,
                    'ecues' => [['code' => $ecue.'-S4', 'name' => 'Element S4', 'credit_ecue' => 3]],
                ]],
            ]);
        }

        $parcours = ESBTPLMDParcours::where('code', 'LPA')->firstOrFail();
        $niveau = ESBTPNiveauEtude::where('year', 2)->where('type', 'Licence')->firstOrFail();
        $classe = ESBTPClasse::factory()->create([
            'filiere_id' => $parcours->filiere_id, 'parcours_id' => $parcours->id,
            'niveau_etude_id' => $niveau->id, 'annee_universitaire_id' => $annee->id,
        ])->fresh();
        self::assertTrue($classe->isLMD());
        self::assertEquals($parcours->id, $classe->parcours_id);

        SettingsHelper::setOrCreate('lmd_ponderation_cc_examen', '1');
        SettingsHelper::setOrCreate('lmd_cc_weight', '25');
        SettingsHelper::setOrCreate('lmd_exam_weight', '75');
        SettingsHelper::setOrCreate('lmd_rattrapage_replace', '1');
        SettingsHelper::setOrCreate('lmd_validation_threshold', '10');
        SettingsHelper::setOrCreate('lmd_note_eliminatoire', '5');
        SettingsHelper::setOrCreate('appreciation_scale_lmd', json_encode([
            ['min' => 0, 'max' => 13.99, 'label' => 'Passable'],
            ['min' => 14, 'max' => 20, 'label' => 'Bien'],
        ], JSON_THROW_ON_ERROR));
        SettingsHelper::setOrCreate('lmd_compensation_inter_ue', '1');
        SettingsHelper::setOrCreate('lmd_compensation_inter_ue_minimum', '8');

        $versions = app(AcademicReferenceVersions::class);
        $id = $versions->capturer($classe->id, $annee->id, 'S3', 'Validation de la maquette');
        $idS4 = $versions->capturer($classe->id, $annee->id, 'S4', 'Validation de la maquette S4');
        $reference = $versions->pourCouverture($classe, $annee->id, 'semestre3');
        self::assertSame($id, $reference['reference_id']);
        self::assertSame(['ECUE-PA'], $reference['subjects']->pluck('code')->all());
        $matiere = ESBTPMatiere::where('code', 'ECUE-PA')->firstOrFail();
        $parametres = $reference['subjects']->first()->getAttribute('reference_lmd');
        self::assertSame(6, $parametres['credit_ue']);
        self::assertSame(3, $parametres['credit_ecue']);
        self::assertEquals(3, $parametres['coefficient_ecue']);
        self::assertSame('pivot', $parametres['origine']);

        // Un ECUE ne peut être évalué sans enseignant confirmé dans le planning.
        ESBTPPlanificationAcademique::updateOrCreate([
            'annee_universitaire_id' => $annee->id, 'filiere_id' => $classe->filiere_id,
            'niveau_etude_id' => $classe->niveau_etude_id, 'matiere_id' => $matiere->id, 'semestre' => 3,
        ], [
            'volume_horaire_total' => 30, 'coefficient' => 3, 'credits_ects' => 3,
            'enseignant_principal_id' => $enseignant->id,
            'statut' => ESBTPPlanificationAcademique::STATUT_PLANIFIE, 'is_active' => true,
            'created_by' => $enseignant->id,
        ]);

        $etudiant = ESBTPEtudiant::factory()->create();
        foreach (['devoir' => 0, 'examen' => 20] as $type => $note) {
            $evaluation = ESBTPEvaluation::factory()->create([
                'matiere_id' => $matiere->id, 'classe_id' => $classe->id,
                'annee_universitaire_id' => $annee->id, 'periode' => 'semestre3',
                'status' => ESBTPEvaluation::STATUS_COMPLETED, 'type' => $type, 'bareme' => 20, 'coefficient' => 1,
            ]);
            self::assertSame((int) $enseignant->id, (int) $evaluation->enseignant_id);
            ESBTPNote::withoutEvents(fn () => ESBTPNote::create([
                'evaluation_id' => $evaluation->id, 'etudiant_id' => $etudiant->id,
                'matiere_id' => $matiere->id, 'classe_id' => $classe->id,
                'note' => $note, 'is_absent' => false,
            ]));
        }

        SettingsHelper::setOrCreate('lmd_cc_weight', '75');
        SettingsHelper::setOrCreate('lmd_exam_weight', '25');
        SettingsHelper::setOrCreate('lmd_rattrapage_replace', '0');
        SettingsHelper::setOrCreate('lmd_validation_threshold', '12');
        SettingsHelper::setOrCreate('lmd_note_eliminatoire', '8');
        SettingsHelper::setOrCreate('appreciation_scale_lmd', json_encode([
            ['min' => 0, 'max' => 15.99, 'label' => 'Passable'],
            ['min' => 16, 'max' => 20, 'label' => 'Très Bien'],
        ], JSON_THROW_ON_ERROR));
        SettingsHelper::setOrCreate('lmd_compensation_inter_ue', '0');
        $this->app->forgetScopedInstances();

        $lecture = app(MoyennesEcueReinscription::class);
        $matieres = [['id' => $matiere->id, 'name' => $matiere->name]];
        $courante = $lecture->pour($etudiant->id, $classe->id, $annee->id, 3, $matieres)->get($matiere->id);
        $conservee = $lecture->pour($etudiant->id, $classe->id, $annee->id, 3, $matieres, $reference['regles_lmd_conservees'])->get($matiere->id);
        self::assertEquals(5, $courante['moyenne']);
        self::assertSame('calcul_lmd_courant', $courante['source']);
        self::assertEquals(15, $conservee['moyenne']);
        self::assertSame('calcul_lmd_regles_conservees', $conservee['source']);
        $historique = app(AcademicReferenceVersions::class)->politiqueAcquisitionLmd($classe->id, $annee->id, 'S3', $id);
        $actuelle = app(\App\Services\LMD\LmdAcademicRuleProfile::class)->politiqueAcquisitionUE();
        self::assertSame('APC', $historique->statut(8.0, 11.0));
        self::assertSame('NAQ', $actuelle->statut(8.0, 11.0));
        self::assertSame('AQ', $historique->statut(10.0, 11.0));
        self::assertSame('NAQ', $actuelle->statut(10.0, 11.0));
        self::assertSame('NAQ', $historique->statut(0.0, 15.0));
        self::assertNull($historique->statut(null, 15.0));
        $jury = app(AcademicReferenceVersions::class)->politiqueJuryLmd($classe->id, $annee->id, 'S3', $id);
        $simulation = $jury->simuler(14.0, 30, 30, 6.0);
        self::assertSame('admis', $simulation['decision_proposee']);
        self::assertSame('bien', $simulation['mention']);
        self::assertSame('ajourne', $jury->simuler(14.0, 30, 30, 0.0)['decision_proposee']);
        self::assertSame('admis_sous_condition', $jury->simuler(14.0, 24, 30, 6.0)['decision_proposee']);
        self::assertNull($jury->simuler(14.0, 30, 30, null)['decision_proposee']);
        self::assertNull($jury->simuler(null, 30, 30, 6.0)['decision_proposee']);
        // Le calcul fondé sur une référence approuvée réutilise exactement
        // le même contenu, même si les réglages ont changé depuis la capture.
        Role::findOrCreate('superAdmin', 'web');
        $maker = User::factory()->create(['is_active' => true]);
        $checker = User::factory()->create(['is_active' => true]);
        $maker->assignRole('superAdmin');
        $checker->assignRole('superAdmin');
        $approvals = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $empreinte = $approvals->apercu($id)['empreinte'];
        $approval = $approvals->demander($id, $empreinte, 'Validation de la maquette LMD');
        $this->actingAs($checker);
        $approvals->trancher($id, $approval, $empreinte, 'approved', 'Vérification indépendante');
        DB::transaction(function () use ($approvals, $classe, $annee, $id, $approval, $empreinte, $simulation): void {
            $acquisition = $approvals->politiquePourCalcul($id, $approval, $empreinte,
                $classe->id, $annee->id, 'semestre3', 'acquisition_lmd');
            self::assertSame('APC', $acquisition['politique']->statut(8.0, 11.0));
            self::assertNull($acquisition['politique']->statut(null, 15.0));
            $juryApprouve = $approvals->politiquePourCalcul($id, $approval, $empreinte,
                $classe->id, $annee->id, 'semestre3', 'jury_lmd');
            self::assertSame($simulation, $juryApprouve['politique']->simuler(14.0, 30, 30, 6.0));
            self::assertSame($approval, $juryApprouve['approval_id']);
            self::assertSame($empreinte, $juryApprouve['empreinte']);
        });
        // Génération explicitement approuvée : aucun réglage courant modifié.
        $generateur = app(\App\Services\LMDBulletinService::class);
        $this->actingAs($enseignant);
        try {
            $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 3, $id, $approval, $empreinte);
            self::fail('La permission de génération est requise.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            self::assertSame(403, $e->getStatusCode());
        }
        Role::findByName('superAdmin', 'web')->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('lmd.bulletins.generate', 'web'));
        $this->actingAs($checker->fresh());
        $certifie = $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 3, $id, $approval, $empreinte);
        self::assertEquals(15, $certifie->moyenne_generale);
        self::assertEquals(6, $certifie->credits_capitalises);
        self::assertTrue($certifie->generation_proof['reference_verified']);
        self::assertSame('effective_grades_and_credits', $certifie->generation_proof['reference_generation']['scope']);
        self::assertSame($id, $certifie->generation_proof['reference_generation']['reference_id']);
        self::assertSame($approval, $certifie->generation_proof['reference_generation']['approval_id']);
        self::assertSame($empreinte, $certifie->generation_proof['reference_generation']['empreinte']);
        self::assertEquals(75, SettingsHelper::get('lmd_cc_weight'));
        $avantRefus = $certifie->fresh()->getAttributes();
        try {
            $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 3, $id, $approval, str_repeat('0', 64));
            self::fail('Une empreinte incorrecte ne doit pas régénérer.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            self::assertSame(409, $e->getStatusCode());
        }
        self::assertSame($avantRefus, $certifie->fresh()->getAttributes());
        // Parcours HTTP individuel : sélection explicite et contrôle de cohorte.
        foreach (['admin.access', 'module.lmd.access'] as $permission) {
            Role::findByName('superAdmin', 'web')->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
        }
        $this->withoutMiddleware([\App\Http\Middleware\CheckInstalled::class, \App\Http\Middleware\PaywallMiddleware::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($checker->fresh());
        \App\Models\ESBTPInscription::withoutEvents(fn () => \App\Models\ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
            'filiere_id' => $classe->filiere_id, 'niveau_id' => $niveau->id,
        ]));
        $scope = ['classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id, 'semestre' => 3];
        $selectionHttp = ['reference_id' => $id, 'approval_id' => $approval, 'empreinte' => $empreinte];
        $payload = $scope + ['etudiant_id' => $etudiant->id, 'reference' => $selectionHttp];
        $this->getJson(route('esbtp.lmd.bulletins.select', $scope + ['references' => 1]))
            ->assertOk()->assertJsonCount(1, 'references')->assertJsonPath('references.0.reference_id', $id);
        $this->postJson(route('esbtp.lmd.bulletins.preflight'), $payload + ['mode' => 'etudiant'])
            ->assertOk()->assertJsonPath('can_generate', true)->assertJsonPath('requires_incomplete_reason', false);
        $urlTache = route('esbtp.lmd.bulletins.generer-classe.tache');
        $lot = $scope + ['reference' => $selectionHttp];
        $this->postJson(route('esbtp.lmd.bulletins.preflight'), $lot + ['mode' => 'classe'])
            ->assertOk()->assertJsonPath('can_generate', true)->assertJsonPath('requires_incomplete_reason', false);
        $this->postJson($urlTache, $lot + ['seulement_prets' => true])->assertUnprocessable();
        $this->postJson($urlTache, $lot + ['incomplete_reason' => 'Motif provisoire interdit'])->assertUnprocessable();
        $this->postJson($urlTache, $scope + ['reference' => array_replace($selectionHttp, ['empreinte' => str_repeat('0', 64)])])->assertConflict();
        $tacheId = $this->postJson($urlTache, $lot)->assertCreated()->json('tache.id');
        // MySQL peut réordonner les clés JSON ; reproduire aussi le cas sur MariaDB.
        $tacheReordonnee = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail($tacheId);
        $parametresTache = $tacheReordonnee->parametres;
        $parametresTache['reference'] = array_reverse($selectionHttp, true);
        $tacheReordonnee->forceFill(['parametres' => $parametresTache])->save();
        $this->postJson($urlTache, $lot)->assertCreated()->assertJsonPath('tache.id', $tacheId);
        $this->postJson($urlTache, $scope)->assertConflict();
        $tache = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail($tacheId);
        $selectionConservee = $tache->parametre('reference');
        ksort($selectionConservee);
        $selectionCanonique = $selectionHttp;
        ksort($selectionCanonique);
        self::assertSame($selectionCanonique, $selectionConservee);
        self::assertSame([$etudiant->id], $tache->elements);
        $executeur = app(\App\Domain\Bulletins\Taches\ExecuteurTachesBulletins::class);
        $executeur->avancer($tache, 20, 1);
        self::assertSame(1, $tache->fresh()->position);
        self::assertTrue($certifie->fresh()->generation_proof['reference_verified']);
        $executeur->avancer($tache->fresh(), 20, 1);
        self::assertSame('terminee', $tache->fresh()->statut);
        self::assertSame(1, $tache->fresh()->resultat['regenerated']);

        // Sept dossiers réels, deux tranches. Isoler les données supplémentaires
        // pour ne pas modifier le périmètre des scénarios de jury qui suivent.
        DB::beginTransaction();
        try {
            $notesInitiales = ESBTPNote::where('etudiant_id', $etudiant->id)->get();
            for ($i = 0; $i < 6; $i++) {
                $autre = ESBTPEtudiant::factory()->create();
                \App\Models\ESBTPInscription::withoutEvents(fn () => \App\Models\ESBTPInscription::factory()->create([
                    'etudiant_id' => $autre->id, 'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
                    'filiere_id' => $classe->filiere_id, 'niveau_id' => $niveau->id,
                ]));
                foreach ($notesInitiales as $source) {
                    ESBTPNote::withoutEvents(function () use ($source, $autre) {
                        // La colonne calculée est gérée uniquement par le moteur SQL.
                        $note = $source->replicate(['note_vivante']);
                        $note->etudiant_id = $autre->id;
                        $note->save();
                    });
                }
            }
            $this->actingAs($checker->fresh());
            $nouvelleTache = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail(
                $this->postJson($urlTache, $lot)->assertCreated()->json('tache.id'));
            self::assertSame(7, $nouvelleTache->total);
            $executeur->avancer($nouvelleTache, 20, 1);
            self::assertSame(6, $nouvelleTache->fresh()->position);
            $dernier = $nouvelleTache->fresh()->elements[6];
            $bulletinsLot = fn () => \App\Models\ESBTPLMDBulletin::where('classe_id', $classe->id)
                ->where('annee_universitaire_id', $annee->id)->where('semestre', 3);
            self::assertSame(6, $bulletinsLot()->count());
            self::assertFalse($bulletinsLot()->where('etudiant_id', $dernier)->exists());

            // Désactivation réelle du demandeur entre deux tranches.
            $checker->fresh()->forceFill(['is_active' => false])->save();
            $executeur->avancer($nouvelleTache->fresh(), 20, 1);
            self::assertSame('echouee', $nouvelleTache->fresh()->statut);
            self::assertSame(6, $nouvelleTache->fresh()->position);
            self::assertSame(6, $bulletinsLot()->count());
            self::assertFalse($bulletinsLot()->where('etudiant_id', $dernier)->exists());

            $checker->fresh()->forceFill(['is_active' => true])->save();
            $this->actingAs($checker->fresh());
            $reprise = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail(
                $this->postJson($urlTache, $lot)->assertCreated()->json('tache.id'));
            self::assertNotSame($nouvelleTache->id, $reprise->id);
            $executeur->avancer($reprise, 20, 1);
            self::assertSame(6, $reprise->fresh()->position);
            // Relecture du modèle comme lors d'un nouveau passage du planificateur.
            $executeur->avancer($reprise->fresh(), 20, 1);
            self::assertSame(7, $reprise->fresh()->position);
            $executeur->avancer($reprise->fresh(), 20, 1);
            self::assertSame('terminee', $reprise->fresh()->statut);
            self::assertSame(7, $bulletinsLot()->count());
            foreach ($bulletinsLot()->get() as $b) {
                self::assertTrue($b->generation_proof['reference_verified']);
                self::assertSame($id, $b->generation_proof['reference_generation']['reference_id']);
                self::assertEquals(15, $b->moyenne_generale);
                self::assertEquals(1, $b->rang);
                self::assertEquals(7, $b->effectif);
            }

            // Un acteur actif sans passe-droit superAdmin : la révocation d'une
            // permission effective doit interrompre la tâche, pas seulement sa désactivation.
            $operateur = User::factory()->create(['is_active' => true]);
            foreach (['admin.access', 'module.lmd.access', 'lmd.bulletins.generate'] as $permission) {
                $operateur->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
            }
            self::assertFalse($operateur->hasRole('superAdmin'));
            $this->actingAs($operateur->fresh());
            $tacheDroits = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail(
                $this->postJson($urlTache, $lot)->assertCreated()->json('tache.id'));
            self::assertSame($operateur->id, (int) $tacheDroits->user_id);
            $executeur->avancer($tacheDroits, 20, 1);
            self::assertSame(6, $tacheDroits->fresh()->position);
            $avantRevocation = $bulletinsLot()->orderBy('id')->get()->map(fn ($b) => $b->getAttributes())->all();
            $bilanAvantRevocation = $tacheDroits->fresh()->resultat;
            $operateur->revokePermissionTo('lmd.bulletins.generate');
            self::assertTrue((bool) $operateur->fresh()->is_active);
            self::assertTrue($operateur->fresh()->can('module.lmd.access'));
            self::assertFalse($operateur->fresh()->can('lmd.bulletins.generate'));
            // Ne pas changer l'utilisateur Auth : le moteur doit relire les droits,
            // même si le modèle du demandeur est déjà chargé par un passage précédent.
            $executeur->avancer($tacheDroits->fresh(), 20, 1);
            self::assertSame('echouee', $tacheDroits->fresh()->statut);
            self::assertSame(6, $tacheDroits->fresh()->position);
            self::assertSame($bilanAvantRevocation, $tacheDroits->fresh()->resultat);
            self::assertSame($avantRevocation, $bulletinsLot()->orderBy('id')->get()->map(fn ($b) => $b->getAttributes())->all());
            $this->actingAs($operateur->fresh());
            $this->postJson($urlTache, $lot)->assertForbidden();

            // Le classement est aussi une mutation : révocation après la dernière
            // tranche, avant la conclusion, sans altérer les bulletins déjà acquis.
            $operateur->givePermissionTo('lmd.bulletins.generate');
            $this->actingAs($operateur->fresh());
            $tacheClassement = \App\Domain\Bulletins\Taches\BulletinTache::findOrFail(
                $this->postJson($urlTache, $lot)->assertCreated()->json('tache.id'));
            $executeur->avancer($tacheClassement, 20, 1);
            $executeur->avancer($tacheClassement->fresh(), 20, 1);
            self::assertSame(7, $tacheClassement->fresh()->position);
            $avantClassement = $bulletinsLot()->orderBy('id')->get()->map(fn ($b) => $b->getAttributes())->all();
            $operateur->revokePermissionTo('lmd.bulletins.generate');
            self::assertFalse($operateur->fresh()->can('lmd.bulletins.generate'));
            $executeur->avancer($tacheClassement->fresh(), 20, 1);
            self::assertSame('echouee', $tacheClassement->fresh()->statut);
            self::assertSame(7, $tacheClassement->fresh()->position);
            self::assertSame($avantClassement, $bulletinsLot()->orderBy('id')->get()->map(fn ($b) => $b->getAttributes())->all());
        } finally {
            DB::rollBack();
            $this->actingAs($checker->fresh());
        }
        $this->postJson(route('esbtp.lmd.bulletins.generer-classe'), $payload)->assertUnprocessable();
        $this->postJson(route('esbtp.lmd.bulletins.generer'), array_replace($payload, ['reference' => ['reference_id' => $id]]))->assertUnprocessable();
        $this->postJson(route('esbtp.lmd.bulletins.generer'), array_replace($payload, ['reference' => array_replace($selectionHttp, ['empreinte' => str_repeat('0', 64)])]))->assertConflict();
        $this->postJson(route('esbtp.lmd.bulletins.generer'), $payload)->assertRedirect(route('esbtp.lmd.bulletins.show', $certifie));
        self::assertTrue($certifie->fresh()->generation_proof['reference_verified']);
        self::assertEquals(15, $certifie->fresh()->moyenne_generale);
        // Génération réelle sous les réglages courants : ne pas attribuer la référence approuvée.
        $bulletin = app(\App\Services\LMDBulletinService::class)->genererBulletinLMD(
            $etudiant->id, $classe->id, $annee->id, 3, true
        );
        $trace = $bulletin->fresh()->generation_proof;
        self::assertSame('generation_lmd_agregats_effectifs', $trace['source']);
        self::assertFalse($trace['reference_verified']);
        self::assertArrayNotHasKey('reference_generation', $trace);
        self::assertSame((int) $bulletin->id, $trace['bulletin_id']);
        self::assertEquals(5, $trace['moyenne']);
        self::assertEquals(5, $trace['unites'][0]['ecues'][0]['note_effective']);
        self::assertEquals(3, $trace['unites'][0]['ecues'][0]['coefficient']);
        self::assertSame(2, $trace['schema']);
        $session = $trace['unites'][0]['ecues'][0]['session_normale'];
        self::assertSame('cc_examen', $session['mode']);
        self::assertEquals(['cc' => 75, 'examen' => 25], $session['ponderation']);
        self::assertCount(2, $session['notes']);
        self::assertEquals([0, 20], array_column($session['notes'], 'valeur'));
        self::assertSame([true, true], array_column($session['notes'], 'comptee'));
        self::assertSame([false, false], array_column($session['notes'], 'absent'));
        self::assertEquals([20, 20], array_column($session['notes'], 'bareme_effectif'));
        self::assertEquals([1, 1], array_column($session['notes'], 'coefficient_effectif'));
        self::assertNull($trace['unites'][0]['ecues'][0]['rattrapage']);
        self::assertEquals(12, $trace['acquisition']['validation']);
        self::assertFalse($trace['acquisition']['compensation_inter_ue']);
        self::assertArrayNotHasKey('generation_proof', $bulletin->toArray());
        self::assertNotContains('generation_proof', $bulletin->getFillable());
        // Une seconde session n'est pas une évaluation normale. La trace du
        // générateur doit conserver la source et la règle effectivement rejouée.
        DB::table('esbtp_lmd_resultats_ecues')
            ->where('bulletin_id', $bulletin->id)->where('matiere_id', $matiere->id)
            ->update(['note_rattrapage' => 0]);
        $regenere = app(\App\Services\LMDBulletinService::class)->genererBulletinLMD(
            $etudiant->id, $classe->id, $annee->id, 3, true
        );
        $ecue = $regenere->fresh()->generation_proof['unites'][0]['ecues'][0];
        self::assertEquals(0, $ecue['rattrapage']['note']);
        self::assertFalse($ecue['rattrapage']['remplacement']);
        self::assertEquals(5, $ecue['rattrapage']['note_finale']);
        self::assertEquals(5, $ecue['note_effective']);
        self::assertEquals($session, $ecue['session_normale']);
        self::assertFalse($regenere->generation_proof['reference_verified']);
        $sources = \App\Services\LMD\LmdGenerationSourceFreshness::class;
        DB::transaction(function () use ($sources, $regenere, $matiere): void {
            $service = app(\App\Services\LMDBulletinService::class);
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $actuelles = $sources::charger(collect([$regenere]), [(int) $matiere->id], $service);
                self::assertCount(1, DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $trace = $regenere->generation_proof;
            self::assertSame(['status' => 'current_sources_match', 'ecue_count' => 1], $sources::verifier($trace, $actuelles[$regenere->id]));
            $noteId = $trace['unites'][0]['ecues'][0]['session_normale']['notes'][0]['note_id'];
            DB::table('esbtp_notes')->where('id', $noteId)->update(['note' => 4]);
            try {
                $actuelles = $sources::charger(collect([$regenere]), [(int) $matiere->id], $service);
                $sources::verifier($trace, $actuelles[$regenere->id]);
                self::fail('Une correction de note non répercutée doit être détectée.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('ont changé', $e->getMessage());
            } finally {
                DB::table('esbtp_notes')->where('id', $noteId)->update(['note' => 0]);
            }
        });
        $controle = \App\Services\LMD\LmdGenerationTraceCheck::class;
        $resultats = \App\Models\ESBTPLMDResultatECUE::where('bulletin_id', $regenere->id)->get();
        $ecues = [['matiere_id' => (int) $matiere->id, 'note' => 5.0]];
        self::assertSame(['status' => 'current_sources_match', 'ecue_count' => 1],
            $controle::verifier($regenere, $ecues, null, null, $resultats)['retake_source_freshness']);
        foreach ([1, null] as $correction) {
            // Le max(5, 1) reste 5 ; zéro effacé n'est pas non plus un zéro.
            $resultats->first()->note_rattrapage = $correction;
            try {
                $controle::verifier($regenere, $ecues, null, null, $resultats);
                self::fail('Une modification sans changement de moyenne doit être détectée.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('seconde session LMD ont changé', $e->getMessage());
            }
        }
        $resultats->first()->note_rattrapage = 0;
        // Deux colonnes erronées concordent entre elles et la finale n'a pas bougé.
        $resultats->first()->moyenne = 4;
        $resultats->first()->note_session_normale = 4;
        try {
            $controle::verifier($regenere, $ecues, null, null, $resultats);
            self::fail('Le rattrapage ne doit pas masquer une moyenne normale erronée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('moyenne de session normale enregistrée', $e->getMessage());
        }
        $rejeu = \App\Services\LMD\LmdGenerationEvaluationReplay::class;
        self::assertSame(['status' => 'replay_match', 'ecue_count' => 1], $rejeu::verifier($regenere->generation_proof));
        $traceAlteree = $regenere->generation_proof;
        $traceAlteree['unites'][0]['ecues'][0]['session_normale']['notes'][0]['valeur'] = 4;
        try {
            $rejeu::verifier($traceAlteree);
            self::fail('Une note source modifiée sans recalcul doit être détectée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('diverge', $e->getMessage());
        }
        $traceAlteree = $regenere->generation_proof;
        $traceAlteree['unites'][0]['ecues'][0]['rattrapage']['remplacement'] = true;
        try {
            $rejeu::verifier($traceAlteree);
            self::fail('Une règle de seconde session modifiée doit être détectée.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('rattrapage LMD diverge', $e->getMessage());
        }

        // La vraie génération courante ne doit pas être assimilée à la référence approuvée.
        $contenu = DB::transaction(fn () => $approvals->politiquePourCalcul($id, $approval, $empreinte,
            $classe->id, $annee->id, 'semestre3', 'jury_lmd')['reference']['contenu']);
        $verificateur = \App\Services\LMD\LmdRetainedAggregateVerifier::depuisReference($contenu);
        $comparaison = $verificateur->comparerParametresGeneration($regenere->generation_proof);
        self::assertSame('different', $comparaison['status']);
        self::assertSame(['acquisition', 'ponderation', 'rattrapage'], $comparaison['differences']);
        // Contre-épreuve synthétique : mêmes paramètres et zéro conservé, sans prétendre
        // que le bulletin a été généré sous une référence approuvée.
        $traceConforme = $regenere->generation_proof;
        $traceConforme['acquisition'] = ['validation' => 10, 'compensation_inter_ue' => true, 'minimum_inter_ue' => 8];
        $traceConforme['unites'][0]['ecues'][0]['session_normale']['ponderation'] = ['cc' => 25, 'examen' => 75];
        $traceConforme['unites'][0]['ecues'][0]['rattrapage']['remplacement'] = true;
        self::assertSame(['status' => 'parameters_match', 'differences' => []], $verificateur->comparerParametresGeneration($traceConforme));
        $traceConforme['unites'][0]['ecues'][0]['coefficient'] = 4;
        self::assertSame(['status' => 'different', 'differences' => ['coefficients_ecue']], $verificateur->comparerParametresGeneration($traceConforme));

        // Revue annuelle réelle de Licence 2 : S3 et S4, pas S1/S2.
        $this->actingAs($maker);
        $empreinteS4 = $approvals->apercu($idS4)['empreinte'];
        $approvalS4 = $approvals->demander($idS4, $empreinteS4, 'Validation S4');
        $this->actingAs($checker);
        $approvals->trancher($idS4, $approvalS4, $empreinteS4, 'approved', 'Vérification S4');
        Role::findByName('superAdmin', 'web')->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('lmd.jury.deliberate', 'web'));
        $matiereS4 = ESBTPMatiere::where('code', 'ECUE-PA-S4')->firstOrFail();
        ESBTPPlanificationAcademique::updateOrCreate([
            'annee_universitaire_id' => $annee->id, 'filiere_id' => $classe->filiere_id,
            'niveau_etude_id' => $classe->niveau_etude_id, 'matiere_id' => $matiereS4->id, 'semestre' => 4,
        ], ['volume_horaire_total' => 30, 'coefficient' => 3, 'credits_ects' => 3,
            'enseignant_principal_id' => $enseignant->id, 'statut' => ESBTPPlanificationAcademique::STATUT_PLANIFIE,
            'is_active' => true, 'created_by' => $enseignant->id]);
        $evalS4 = ESBTPEvaluation::factory()->create([
            'matiere_id' => $matiereS4->id, 'classe_id' => $classe->id, 'annee_universitaire_id' => $annee->id,
            'periode' => 'semestre4', 'status' => ESBTPEvaluation::STATUS_COMPLETED, 'type' => 'examen', 'bareme' => 20, 'coefficient' => 1,
        ]);
        ESBTPNote::withoutEvents(fn () => ESBTPNote::create([
            'evaluation_id' => $evalS4->id, 'etudiant_id' => $etudiant->id, 'matiere_id' => $matiereS4->id,
            'classe_id' => $classe->id, 'note' => 20, 'is_absent' => false,
        ]));
        $juryAnnuel = \App\Models\ESBTPLMDJury::create(['annee_universitaire_id' => $annee->id,
            'classe_id' => $classe->id, 'parcours_id' => $parcours->id, 'semestre' => null, 'libelle' => 'Jury annuel L2']);
        $juryAnnuel->membres()->create(['user_id' => $maker->id, 'role' => 'president', 'present' => true]);
        $juryAnnuel->membres()->create(['user_id' => $checker->id, 'role' => 'assesseur', 'present' => true]);
        $selections = [
            ['semestre' => 4, 'reference_id' => $idS4, 'approval_id' => $approvalS4, 'empreinte' => $empreinteS4],
            ['semestre' => 3, 'reference_id' => $id, 'approval_id' => $approval, 'empreinte' => $empreinte],
        ];
        $serviceJury = app(\App\Services\JuryDeliberationService::class);
        foreach ([[$selections[0]], [$selections[0], $selections[0]]] as $incomplete) {
            try {
                $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $incomplete);
                self::fail('Une sélection annuelle incomplète ou dupliquée doit être refusée.');
            } catch (\LogicException $e) {
                self::assertMatchesRegularExpression('/référence approuvée|invalide ou dupliquée/', $e->getMessage());
            }
        }
        // Le choix d'une politique annuelle incompatible n'est jamais implicite.
        $regles = ['validation' => 10, 'eliminatoire' => 5, 'bareme_mentions' => [
            ['min' => 0, 'max' => 20, 'label' => 'Bien', 'slug' => 'bien'],
        ]];
        $politique = \App\Services\LMD\LmdJuryDecisionPolicy::depuisReference($regles);
        try {
            \App\Services\LMD\ApprovedAnnualJuryEvidence::politiqueCommune([$politique,
                \App\Services\LMD\LmdJuryDecisionPolicy::depuisReference(array_replace($regles, ['validation' => 11]))]);
            self::fail('Deux politiques divergentes doivent être refusées.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('politique annuelle explicite', $e->getMessage());
        }
        try {
            $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
            self::fail('Un bulletin S4 manquant doit bloquer la revue annuelle.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('incomplet', $e->getMessage());
        }
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 4, true);
        // Un seul semestre généré sous référence ne suffit pas à certifier l'année.
        $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 4, $idS4, $approvalS4, $empreinteS4);
        $mixte = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertFalse($mixte['bulletin_generation_verified']);
        self::assertSame(0, $mixte['generation_verified_count']);
        self::assertTrue($mixte['exemples'][0]['sources'][1]['bulletin_generation_verified']);
        self::assertArrayNotHasKey('bulletin_generation_verified', $mixte['exemples'][0]['sources'][0]);
        $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 3, $id, $approval, $empreinte);
        $certifiee = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertTrue($certifiee['bulletin_generation_verified']);
        self::assertSame(1, $certifiee['generation_verified_count']);
        self::assertSame([true, true], array_column($certifiee['exemples'][0]['sources'], 'bulletin_generation_verified'));
        self::assertSame(0, $juryAnnuel->decisions()->count());
        // Revenir au scénario historique : génération courante, aucune certification.
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 3, true);
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 4, true);
        $revue = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        // Contrat HTTP réel avec permission, sélection, projection et jeton annuel dédié.
        foreach (['admin.access', 'module.lmd.access'] as $permission) {
            Role::findByName('superAdmin', 'web')->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
        }
        // Fixture académique, sans dépendance au statut d'installation ou à Master.
        // Les protections auth, permissions, liaison de modèle et throttle restent actives.
        $this->withoutMiddleware([\App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($checker->fresh());
        config(['cache.default' => 'array']);
        $url = fn ($name) => route('esbtp.lmd.jurys.decisions.'.$name, $juryAnnuel);
        $this->actingAs($enseignant);
        $this->getJson($url('references'))->assertForbidden();
        $this->actingAs($checker->fresh());
        $this->getJson($url('references'))->assertOk()->assertJsonPath('annuel', true)
            ->assertJsonPath('groupes.0.semestre', 3)->assertJsonPath('groupes.1.semestre', 4);
        $this->postJson($url('revue-reference'), ['references' => [$selections[0]]])->assertUnprocessable();
        $http = $this->postJson($url('revue-reference'), ['references' => $selections])->assertOk()
            ->assertJsonPath('effectif', 1)->assertJsonPath('exemples.0.decision', 'admis_sous_condition')->json();
        $this->postJson($url('revue-reference.page'), ['jeton' => $http['jeton'], 'page' => 1])->assertOk()
            ->assertJsonPath('lignes.0.etudiant_id', $etudiant->id);
        $this->postJson($url('auto'), ['confirmed' => true, 'jeton_revue' => $http['jeton'], 'references' => $selections])->assertUnprocessable();
        self::assertSame(0, $juryAnnuel->decisions()->count());
        self::assertSame([3, 4], $revue['semestres']);
        self::assertSame(1, $revue['effectif']);
        self::assertEquals(15, $revue['exemples'][0]['moyenne']);
        self::assertSame(12, $revue['exemples'][0]['credits_obtenus']);
        self::assertSame(18, $revue['exemples'][0]['credits_attendus']);
        self::assertSame('admis_sous_condition', $revue['exemples'][0]['decision_auto']);
        self::assertSame([$id, $idS4], array_column($revue['exemples'][0]['sources'], 'reference_id'));
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $revue['empreinte_revue']);
        self::assertSame($revue['empreinte_revue'], $serviceJury->revoirDecisionsAnnuellesAvecReferences(
            $juryAnnuel, array_reverse($selections))['empreinte_revue']);
        self::assertSame('replay_match', $revue['exemples'][0]['sources'][0]['generation_trace_check']['evaluation_replay']['status']);
        // La correction de rattrapage ne change pas le max, mais change la preuve annuelle.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', $regenere->id)->where('matiere_id', $matiere->id)
            ->update(['note_rattrapage' => 1]);
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 3, true);
        $revueModifiee = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertSame($revue['exemples'][0]['moyenne'], $revueModifiee['exemples'][0]['moyenne']);
        self::assertNotSame($revue['empreinte_revue'], $revueModifiee['empreinte_revue']);
        self::assertFalse($revue['bulletin_generation_verified']);
        self::assertSame(0, $juryAnnuel->decisions()->count());
        self::assertSame('preparation', $juryAnnuel->fresh()->status);
        try {
            $serviceJury->confirmerDecisionsAnnuellesAvecReferences($juryAnnuel, $revue['jeton']);
            self::fail('Une revue annuelle obsolète ne doit écrire aucune décision.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('changé depuis la revue annuelle', $e->getMessage());
        }
        self::assertSame(0, $juryAnnuel->decisions()->count());
        self::assertSame('preparation', $juryAnnuel->fresh()->status);
        $this->postJson($url('auto'), ['confirmed' => true, 'jeton_revue' => $http['jeton']])->assertUnprocessable();
        $httpModifie = $this->postJson($url('revue-reference'), ['references' => $selections])->assertOk()->json();
        $this->postJson($url('auto'), ['confirmed' => true, 'jeton_revue' => $httpModifie['jeton']])
            ->assertOk()->assertJsonPath('created_count', 1);
        $this->getJson($url('references'))->assertOk()->assertJsonPath('reference_epinglee', true);
        $decision = $juryAnnuel->decisions()->sole();
        self::assertSame('approved_annual_jury_policy', $decision->academic_calculation_proof['source']);
        self::assertSame([$id, $idS4], array_column($decision->academic_calculation_proof['references'], 'reference_id'));
        self::assertCount(2, $decision->academic_calculation_proof['semester_evidence']);
        self::assertEquals(15, $decision->moyenne_generale);
        self::assertSame('en_cours', $juryAnnuel->fresh()->status);
        // La route PATCH réelle doit valider les données et respecter la garde annuelle.
        $vote = ['decision' => 'ajourne', 'motif' => 'Délibération motivée du jury', 'vote_resultat' => 'majorite'];
        $urlVoteAnnuel = route('esbtp.lmd.jurys.decisions.override', [$juryAnnuel, $etudiant]);
        $this->patchJson($urlVoteAnnuel, ['decision' => 'invalide'])->assertUnprocessable()
            ->assertJsonValidationErrors(['decision', 'motif']);
        $this->patchJson($urlVoteAnnuel, array_replace($vote, ['vote_resultat' => null]))->assertUnprocessable();
        self::assertFalse($decision->fresh()->override_par_jury);
        $this->patchJson($urlVoteAnnuel, $vote)->assertOk()
            ->assertJsonPath('decision.decision', 'ajourne')->assertJsonPath('decision.override_par_jury', true);
        self::assertSame($decision->academic_calculation_proof, $decision->fresh()->academic_calculation_proof);
        self::assertTrue($decision->fresh()->override_par_jury);
        $preservee = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertSame(1, $preservee['derogations_preservees']);
        self::assertSame(0, $preservee['a_calculer']);
        self::assertSame('ajourne', $preservee['exemples'][0]['decision']);
        self::assertSame(0, $serviceJury->confirmerDecisionsAnnuellesAvecReferences($juryAnnuel, $preservee['jeton'])['ecrites']);
        self::assertSame($vote['motif'], $decision->fresh()->motif_override);

        // Même contrat HTTP sur le parcours semestriel historique : mutation et projection.
        $jurySemestriel = \App\Models\ESBTPLMDJury::create(['annee_universitaire_id' => $annee->id,
            'classe_id' => $classe->id, 'parcours_id' => $parcours->id, 'semestre' => 3, 'libelle' => 'Jury semestriel S3']);
        $jurySemestriel->membres()->create(['user_id' => $maker->id, 'role' => 'president', 'present' => true]);
        $jurySemestriel->membres()->create(['user_id' => $checker->id, 'role' => 'assesseur', 'present' => true]);
        $urlVoteSemestriel = route('esbtp.lmd.jurys.decisions.override', [$jurySemestriel, $etudiant]);
        $this->actingAs($enseignant);
        $this->patchJson($urlVoteSemestriel, $vote)->assertForbidden();
        self::assertSame(0, $jurySemestriel->decisions()->count());
        $this->actingAs($checker->fresh());
        $this->patchJson($urlVoteSemestriel, $vote)->assertOk()
            ->assertJsonPath('success', true)->assertJsonPath('decision.decision', 'ajourne')
            ->assertJsonPath('decision.override_par_jury', true)->assertJsonPath('decision.vote_resultat', 'majorite');
        $decisionSemestrielle = $jurySemestriel->decisions()->sole();
        self::assertSame('ajourne', $decisionSemestrielle->decision);
        self::assertSame($vote['motif'], $decisionSemestrielle->motif_override);
        self::assertSame('majorite', $decisionSemestrielle->vote_resultat);
        self::assertTrue($decisionSemestrielle->override_par_jury);
        try {
            $serviceJury->appliquerDecisionsAuto($juryAnnuel);
            self::fail('Le repli sur les réglages actuels doit être refusé.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('sans repli', $e->getMessage());
        }
        try {
            \App\Services\LMD\ApprovedJuryEvidence::selection($juryAnnuel->decisions()->get());
            self::fail('Le garde semestriel ne doit pas ignorer la preuve annuelle.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('rectification annuelle dédiée', $e->getMessage());
        }
        $garde = app(\App\Domain\OfficialDocuments\Services\JuryPvIssuanceGuard::class);
        self::assertSame([], $garde->raisonsParEtape($juryAnnuel)['decisions']);
        $snapshot = app(\App\Domain\OfficialDocuments\Services\JuryPvSnapshotBuilder::class)->build([
            'jury' => $juryAnnuel->fresh(), 'members' => collect(), 'sheets' => collect(),
            'decisions' => $juryAnnuel->decisions()->with('etudiant')->get(),
        ], ['reference' => 'PV-ANNUEL-TEST', 'version' => 1, 'number' => 'PV-ANNUEL-TEST'], $checker, now());
        self::assertSame(1, $snapshot['calculation_summary']['approved']);
        self::assertSame(1, $snapshot['calculation_summary']['aggregate_verified']);
        self::assertSame(0, $snapshot['calculation_summary']['generation_verified']);
        self::assertSame([$id, $idS4], array_column($snapshot['calculation_summary']['policies'][0]['references'], 'reference_id'));
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', $regenere->id)->where('matiere_id', $matiere->id)
            ->update(['note_rattrapage' => 2]);
        self::assertStringContainsString('preuve annuelle approuvée', implode(' ', $garde->raisonsParEtape($juryAnnuel)['decisions']));
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 3, true);
        $aRevoter = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertSame(1, $aRevoter['synthese']['a_revoir']);
        self::assertSame(0, $aRevoter['derogations_preservees']);
        self::assertSame([3, 4], array_values(array_unique(array_column($aRevoter['derogations_a_revoir'][0]['ecues_actuelles'], 'semestre'))));
        self::assertNull($aRevoter['exemples'][0]['decision']);
        $ancienne = $decision->fresh()->getAttributes();
        try {
            $serviceJury->confirmerDecisionsAnnuellesAvecReferences($juryAnnuel, $aRevoter['jeton']);
            self::fail('Un vote annuel obsolète ne doit pas être reconduit implicitement.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('nouveau vote annuel', $e->getMessage());
        }
        self::assertSame($ancienne, $decision->fresh()->getAttributes());
        $nouveauVote = ['etudiant_id' => $etudiant->id, 'decision' => 'admis', 'motif' => 'Nouveau vote après correction', 'vote_resultat' => 'unanime'];
        $this->travel(61)->seconds();
        $httpVote = $this->postJson($url('revue-reference'), ['references' => $selections])->assertOk()
            ->assertJsonPath('exemples.0.vote_obsolete', true)->assertJsonPath('derogations_a_revoir.0.etudiant_id', $etudiant->id)->json();
        $this->postJson($url('auto'), ['confirmed' => true, 'jeton_revue' => $httpVote['jeton'], 'votes' => [$nouveauVote]])
            ->assertOk()->assertJsonPath('created_count', 1);
        self::assertSame('admis', $decision->fresh()->decision);
        self::assertSame('unanime', $decision->fresh()->vote_resultat);
        self::assertSame($nouveauVote['motif'], $decision->fresh()->motif_override);
        self::assertSame([], $garde->raisonsParEtape($juryAnnuel)['decisions']);
        $this->travelBack();

        // Cycle officiel réel : émission, publication, correction de S3, revue et PV v2.
        \Illuminate\Support\Facades\Storage::fake('local');
        Role::findByName('superAdmin', 'web')->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('lmd.jury.publish', 'web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([3 => $matiere, 4 => $matiereS4] as $semestre => $subject) {
            DB::table('esbtp_grade_sheets')->insert([
                'code' => 'TEST-PV-L2-S'.$semestre, 'obligation_key' => hash('sha256', 'TEST-PV-L2-S'.$semestre),
                'classe_id' => $classe->id, 'matiere_id' => $subject->id, 'annee_universitaire_id' => $annee->id,
                'academic_system' => 'LMD', 'semester' => (string) $semestre,
                'evaluation_type' => 'examen', 'status' => 'validated', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        DB::table('esbtp_grade_sheets')->where('classe_id', $classe->id)->where('annee_universitaire_id', $annee->id)
            ->update(['status' => 'validated']);
        $juryAnnuel->membres()->update(['signature_at' => now(), 'signature_data' =>
            'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=']);
        $this->actingAs($checker->fresh());
        // Émission positive : les deux bulletins ont réellement été générés
        // sous leur référence, puis la décision annuelle a été revue.
        $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 3, $id, $approval, $empreinte);
        $generateur->genererSousReferenceApprouvee($etudiant->id, $classe->id, $annee->id, 4, $idS4, $approvalS4, $empreinteS4);
        $revueCertifiee = $serviceJury->revoirDecisionsAnnuellesAvecReferences($juryAnnuel, $selections);
        self::assertSame(1, $revueCertifiee['generation_verified_count']);
        self::assertTrue($revueCertifiee['bulletin_generation_verified']);
        self::assertSame(1, $revueCertifiee['synthese']['a_revoir']);
        $voteEmission = array_replace($nouveauVote, ['motif' => 'Vote après génération sous références approuvées']);
        self::assertSame(1, $serviceJury->confirmerDecisionsAnnuellesAvecReferences($juryAnnuel, $revueCertifiee['jeton'], [$voteEmission])['ecrites']);
        self::assertTrue($decision->fresh()->academic_calculation_proof['bulletin_generation_verified']);
        self::assertSame([], $garde->raisonsParEtape($juryAnnuel)['decisions']);
        $this->postJson(route('esbtp.lmd.jurys.pv.generer', $juryAnnuel))->assertOk()->assertJsonPath('pv.version', 1);
        $officiels = app(\App\Domain\OfficialDocuments\Services\OfficialDocumentService::class);
        $pv1 = $officiels->existingJuryPv($juryAnnuel->fresh());
        $snapshot1 = $pv1->snapshot;
        self::assertSame(1, $snapshot1['calculation_summary']['generation_verified']);
        self::assertSame(1, $snapshot1['calculation_summary']['aggregate_verified']);
        self::assertTrue($snapshot1['decisions'][0]['calculation_proof']['bulletin_generation_verified']);
        self::assertSame([true, true], array_column($snapshot1['decisions'][0]['calculation_proof']['semester_evidence'], 'bulletin_generation_verified'));
        $this->postJson(route('esbtp.lmd.jurys.publier', $juryAnnuel))->assertOk();
        self::assertTrue($decision->fresh()->locked);
        $this->actingAs($maker->fresh());
        $routeRevue = route('esbtp.lmd.jurys.pv-revoir-rectification', $juryAnnuel);
        $routeRectifier = route('esbtp.lmd.jurys.pv-rectify', $juryAnnuel);
        $avantCorrection = $this->postJson($routeRevue)->assertOk()->assertJsonPath('requise', true)
            ->assertJsonCount(0, 'derogations_a_revoir')->json();
        // Le bulletin terminal S4 est publié ; le bulletin S3 reste la source corrigée.
        DB::table('esbtp_lmd_resultats_ecues')->where('bulletin_id', $regenere->id)->where('matiere_id', $matiere->id)
            ->update(['note_rattrapage' => 3]);
        app(\App\Services\LMDBulletinService::class)->genererBulletinLMD($etudiant->id, $classe->id, $annee->id, 3, true);
        $avant = $decision->fresh()->getAttributes();
        $motifRectif = 'Correction de la seconde session validée par le jury.';
        $this->postJson($routeRectifier, ['motif' => $motifRectif])->assertConflict();
        $this->postJson($routeRectifier, ['motif' => $motifRectif, 'jeton_rectification' => $avantCorrection['jeton']])->assertUnprocessable();
        self::assertSame($avant, $decision->fresh()->getAttributes());
        $revueRectif = $this->postJson($routeRevue)->assertOk()->assertJsonPath('version_pv', 1)
            ->assertJsonPath('derogations_a_revoir.0.etudiant_id', $etudiant->id)->json();
        $voteRectif = ['etudiant_id' => $etudiant->id, 'decision' => 'ajourne', 'motif' => 'Nouveau vote rectificatif explicite', 'vote_resultat' => 'majorite'];
        $this->postJson($routeRectifier, ['motif' => $motifRectif, 'jeton_rectification' => $revueRectif['jeton'], 'votes' => [$voteRectif]])
            ->assertOk()->assertJsonPath('document.version', 2)->assertJsonPath('document.supersedes_document_id', $pv1->id);
        $pv2 = $officiels->existingJuryPv($juryAnnuel->fresh());
        self::assertSame('superseded', $pv1->fresh()->status);
        self::assertSame($snapshot1, $pv1->fresh()->snapshot);
        self::assertSame('ajourne', $pv2->snapshot['decisions'][0]['decision']);
        self::assertSame(0, $pv2->snapshot['calculation_summary']['generation_verified']);
        self::assertFalse($pv2->snapshot['decisions'][0]['calculation_proof']['bulletin_generation_verified']);
        self::assertSame('publie', $juryAnnuel->fresh()->status);
        self::assertTrue($decision->fresh()->locked);
        self::assertSame('ajourne', DB::table('esbtp_lmd_bulletins')->where('id', $decision->fresh()->bulletin_id)->value('decision_deliberation'));
        self::assertSame(2, DB::table('esbtp_academic_reference_versions')->count());
        $this->expectException(\RuntimeException::class);
        app(AcademicReferenceVersions::class)->politiqueAcquisitionLmd($classe->id, $annee->id, 'S4', $id);
    }
}
