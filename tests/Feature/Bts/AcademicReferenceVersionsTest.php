<?php

namespace Tests\Feature\Bts;

use App\Domain\AcademicPilotage\Services\AcademicReferenceVersions;
use App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiereFilierNiveau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

class AcademicReferenceVersionsTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    public function test_rapprochement_absences_sessions_et_priorites_sans_double_appel(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $etudiant = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $edt = DB::table('esbtp_emploi_temps')->insertGetId([
            'titre' => 'EDT audit', 'classe_id' => $this->classe->id, 'semestre' => 'semestre1',
            'date_debut' => today()->subMonth()->toDateString(), 'date_fin' => today()->addMonth()->toDateString(),
            'annee_universitaire_id' => $this->annee->id, 'is_active' => 1, 'is_current' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $jour = today()->toDateString();
        $seance = DB::table('esbtp_seance_cours')->insertGetId([
            'emploi_temps_id' => $edt, 'classe_id' => $this->classe->id, 'jour' => 'lundi',
            'date_seance' => $jour, 'heure_debut' => '08:00:00', 'heure_fin' => '09:30:00',
            'annee_universitaire_id' => $this->annee->id, 'type' => 'course', 'is_recurring' => 0,
            'priority' => 0, 'is_active' => 1, 'type_seance' => 'CM', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $ligne = [
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id, 'seance_cours_id' => $seance,
            'annee_universitaire_id' => $this->annee->id, 'matiere_id' => $matiere->id,
            'date' => $jour, 'statut' => 'absent', 'call_type' => 'merged',
            'heure_debut' => '08:00:00', 'heure_fin' => '09:30:00', 'justification_status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ];
        $absence = DB::table('esbtp_attendances')->insertGetId($ligne);
        $dossier = ['etudiant_id' => (int) $etudiant->id, 'classe_id' => (int) $this->classe->id,
            'annee_universitaire_id' => (int) $this->annee->id, 'periode' => 'semestre1',
            'compteurs_absences' => ['justifiees' => 1.5, 'non_justifiees' => 0]];
        $lecteur = app(\App\Services\Reinscription\BtsRetainedAbsenceEvidence::class);
        $lire = fn (array $dossier, bool $commune = false) => DB::transaction(fn () => $lecteur->lire($dossier, $commune));

        self::assertTrue($lire($dossier)['concordance']);
        self::assertTrue($lire($dossier, true)['concordance']);
        self::assertSame('emploi_du_temps_lie', $lire($dossier, true)['fenetre']);
        DB::table('esbtp_emploi_temps')->where('id', $edt)->update(['semestre' => 'Année complète']);
        self::assertSame('seances_non_ventilees_par_semestre', $lire($dossier, true)['motif']);
        DB::table('esbtp_emploi_temps')->where('id', $edt)->update(['semestre' => 'Semestre 1']);
        DB::table('esbtp_attendances')->where('id', $absence)->update(['justification_status' => 'pending']);
        self::assertSame('compteurs_absences_divergents', $lire($dossier)['motif']);
        $dossier['compteurs_absences'] = ['justifiees' => 0, 'non_justifiees' => 1.5];
        self::assertTrue($lire($dossier)['concordance']);

        $debut = DB::table('esbtp_attendances')->insertGetId(array_replace($ligne, [
            'call_type' => 'start', 'justification_status' => null,
        ]));
        self::assertTrue($lire($dossier)['concordance']);
        $service = app(\App\Services\ESBTP\ESBTPAbsenceService::class);
        $dateDebut = $this->annee->start_date->toDateString();
        $dateFin = $this->annee->end_date->toDateString();
        $unitaire = fn () => $service->calculerDetailAbsences($etudiant->id, $this->classe->id, $dateDebut, $dateFin, $this->annee->id, 'semestre1');
        $groupe = fn () => $service->calculerTotauxAbsencesPourCohorte([$etudiant->id], $this->classe->id, $dateDebut, $dateFin, $this->annee->id, 'semestre1')[$etudiant->id];
        $matieres = fn () => $service->calculerAbsencesParMatiere($etudiant->id, $this->classe->id, $dateDebut, $dateFin, $this->annee->id, 'semestre1');
        self::assertSame(1.5, $unitaire()['non_justifiees']);
        self::assertSame(1.5, $groupe()['non_justifiees']);
        self::assertSame(1.5, $matieres()['total_heures']);
        // Un absent au début mais présent au relevé final ne compte plus.
        DB::table('esbtp_attendances')->where('id', $absence)->update(['statut' => 'present', 'justification_status' => null]);
        self::assertSame(0.0, $unitaire()['total']);
        self::assertSame(0.0, $groupe()['total']);
        self::assertSame(0.0, $matieres()['total_heures']);
        self::assertTrue($lire(array_replace($dossier, ['compteurs_absences' => ['justifiees' => 0, 'non_justifiees' => 0]]))['concordance']);
        DB::table('esbtp_attendances')->where('id', $absence)->update(['statut' => 'absent', 'justification_status' => 'pending']);
        DB::table('esbtp_attendances')->where('id', $debut)->update(['deleted_at' => now()]);
        self::assertTrue($lire($dossier)['concordance']);

        // Même classe, même matière, deux semestres explicitement liés.
        $edt2 = DB::table('esbtp_emploi_temps')->insertGetId([
            'titre' => 'EDT S2', 'classe_id' => $this->classe->id, 'semestre' => 'S2',
            'date_debut' => today()->addMonths(2)->toDateString(), 'date_fin' => today()->addMonths(5)->toDateString(),
            'annee_universitaire_id' => $this->annee->id, 'is_active' => 1, 'is_current' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $jour2 = today()->addMonths(3)->toDateString();
        $seance2 = DB::table('esbtp_seance_cours')->insertGetId([
            'emploi_temps_id' => $edt2, 'classe_id' => $this->classe->id, 'jour' => 'lundi',
            'date_seance' => $jour2, 'heure_debut' => '08:00:00', 'heure_fin' => '10:00:00',
            'annee_universitaire_id' => $this->annee->id, 'type' => 'course', 'is_recurring' => 0,
            'priority' => 0, 'is_active' => 1, 'type_seance' => 'CM', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $absence2 = DB::table('esbtp_attendances')->insertGetId(array_replace($ligne, [
            'seance_cours_id' => $seance2, 'date' => $jour2, 'heure_fin' => '10:00:00', 'justification_status' => null,
        ]));
        self::assertSame(1.5, $unitaire()['total']);
        self::assertSame(1.5, $groupe()['total']);
        self::assertSame(1.5, $matieres()['total_heures']);
        self::assertTrue($lire($dossier, true)['concordance']);
        $dossier2 = array_replace($dossier, ['periode' => 'semestre2', 'compteurs_absences' => ['justifiees' => 0, 'non_justifiees' => 2]]);
        self::assertTrue($lire($dossier2, true)['concordance']);
        self::assertSame(2.0, $service->calculerDetailAbsences($etudiant->id, $this->classe->id, $dateDebut, $dateFin, $this->annee->id, 'semestre2')['total']);
        self::assertSame(3.5, $service->calculerDetailAbsences($etudiant->id, $this->classe->id, $dateDebut, $dateFin, $this->annee->id, 'annuel')['total']);
        self::assertSame(3.5, $service->calculerTotauxAnnuelsPourCohorte([$etudiant->id], $this->classe->id, $dateDebut, $dateFin, $this->annee->id)[$etudiant->id]['total']);
        DB::table('esbtp_attendances')->where('id', $absence2)->update(['deleted_at' => now()]);

        $manuel = \App\Models\ESBTPAttendanceManualHours::create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id, 'matiere_id' => $matiere->id,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
            'heures_presence' => 0, 'heures_absence_justifiees' => 0, 'heures_absence_non_justifiees' => 2,
        ]);
        $dossier['compteurs_absences']['non_justifiees'] = 2;
        self::assertTrue($lire($dossier, true)['concordance']);
        $global = \App\Models\ESBTPAttendanceManualHours::create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id, 'matiere_id' => null,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
            'heures_presence' => 0, 'heures_absence_justifiees' => 0, 'heures_absence_non_justifiees' => 0,
        ]);
        $dossier['compteurs_absences']['non_justifiees'] = 0;
        $rapport = $lire($dossier, true);
        self::assertTrue($rapport['concordance']);
        self::assertSame('manuel_global', $rapport['source']);
        self::assertFalse($rapport['provenance_historique_verifiee']);
        $global->delete();
        $manuel->delete();
        DB::table('esbtp_attendances')->where('id', $absence)->update(['heure_fin' => '07:30:00']);
        self::assertSame('horaire_absence_invalide', $lire($dossier)['motif']);
        DB::table('esbtp_attendances')->where('id', $absence)->update(['deleted_at' => now()]);
        self::assertTrue($lire($dossier)['concordance']);
    }

    public function test_capture_explicite_immutable_et_lecture_sans_reconstruction(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
        ]);
        $service = app(AcademicReferenceVersions::class);
        $args = ['--classe' => (string) $this->classe->id, '--annee' => (string) $this->annee->id,
            '--periode' => 'S1', '--motif' => 'Validation du programme'];
        $this->artisan('academique:conserver-referentiel', $args)->assertExitCode(2);
        self::assertSame(0, DB::table('esbtp_academic_reference_versions')->count());
        $this->artisan('academique:conserver-referentiel', $args + ['--confirmer' => true])->assertSuccessful();

        $id = (int) DB::table('esbtp_academic_reference_versions')->value('id');
        $initiale = $service->pourCouverture($this->classe, $this->annee->id, 'semestre1');
        self::assertSame($id, $initiale['reference_id']);
        self::assertContains((int) $matiere->id, $initiale['subjects']->pluck('id')->all());
        $nom = $matiere->name;
        $coefficient = $initiale['subjects']->firstWhere('id', $matiere->id)->getAttribute('reference_bts');
        self::assertEquals(2, $coefficient['coefficient_classe']);
        self::assertEquals(2, $coefficient['coefficient_filiere']);
        self::assertSame('classe', $coefficient['origine']);
        self::assertNull($coefficient['coefficient_autre_semestre']);
        self::assertSame($id, $service->capturer($this->classe->id, $this->annee->id, '1', 'Relance identique'));
        $matiere->update(['name' => 'Nom modifié après capture']);
        \App\Models\ESBTPConfigMatiere::where('matiere_id', $matiere->id)->firstOrFail()
            ->update(['config' => ['type' => 'general', 'coefficient' => 4]]);
        $conservee = $service->pourCouverture($this->classe, $this->annee->id, 'S1');
        self::assertSame($nom, $conservee['subjects']->firstWhere('id', $matiere->id)->name);
        self::assertEquals(2, $conservee['subjects']->firstWhere('id', $matiere->id)->getAttribute('reference_bts')['coefficient_classe']);
        self::assertArrayNotHasKey('reference_id', $service->pourCouverture($this->classe, $this->annee->id, 'S2'));

        $this->app->forgetScopedInstances();
        try {
            app(AcademicReferenceVersions::class)->capturer($this->classe->id, $this->annee->id, 'S1', 'Autre programme');
            self::fail('La référence ne doit pas être écrasée.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('déjà conservée', $exception->getMessage());
        }
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());

        $etudiant = $this->etudiantInscrit();
        $inscription = ESBTPInscription::where('etudiant_id', $etudiant->id)->firstOrFail();
        $coverage = app(AcademicNoteCoverageService::class);
        $individuel = $coverage->summarize($this->annee->id, 'semestre1', null, $this->classe->id, null, $inscription);
        self::assertTrue($individuel['ok']);
        self::assertSame($id, $individuel['maquette']['reference_id']);
        self::assertSame($nom, collect($individuel['subjects'])->firstWhere('id', $matiere->id)['name']);

        $groupe = $coverage->summarize($this->annee->id, 'semestre1', null, $this->classe->id, null, collect([$inscription]));
        self::assertTrue($groupe['ok']);
        self::assertSame($id, $groupe['maquette']['reference_id']);

        $this->annee->update(['is_current' => false]);
        $this->artisan('academique:conserver-referentiel', array_replace($args, ['--periode' => 'S2', '--confirmer' => true]))->assertExitCode(1);
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());
    }

    public function test_politique_bts_conservee_rejoue_le_conseil_sans_reglages_actuels(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 2, 'semestre_renseigne' => true,
        ]);
        \App\Models\ESBTPRegleAcademique::create([
            'niveau' => $this->niveau->name, 'filiere' => $this->filiere->name,
            'moyenne_passage' => 10, 'moyenne_rattrapage' => 8, 'max_matieres_rattrapage' => 3,
            'autoriser_redoublement' => true, 'max_redoublements' => 2, 'actif' => true,
        ]);
        foreach ([
            'bulletin_bts1_semester1_weight' => '1', 'bulletin_bts1_semester2_weight' => '2',
            'bulletin_bts1_council_mode' => 'threshold', 'bulletin_bts1_council_average_source' => 'both',
            'bulletin_bts1_council_threshold' => '10', 'bulletin_bts1_council_below_text' => 'Redouble',
            'bulletin_bts1_council_at_or_above_text' => 'Admis',
        ] as $cle => $valeur) {
            \App\Helpers\SettingsHelper::setOrCreate($cle, $valeur);
        }
        $service = app(AcademicReferenceVersions::class);
        $id = $service->capturer($this->classe->id, $this->annee->id, 'S2', 'Conseil de classe');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_bts1_council_threshold', '12');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_bts1_semester2_weight', '1');
        \App\Models\ESBTPRegleAcademique::where('niveau', $this->niveau->name)->update(['moyenne_passage' => 15]);
        $avant = DB::table('esbtp_academic_reference_versions')->where('id', $id)->first();
        $politique = $service->politiqueDecisionBts($this->classe->id, $this->annee->id, $id);
        $simulation = $politique->simuler(0.0, 15.0, false, 0);
        self::assertSame(10.0, $simulation['moyenne_annuelle']);
        self::assertSame('Admis', $simulation['conseil_automatique']);
        self::assertSame('passage', $simulation['decision_reinscription_simulee']);
        self::assertSame('a_verifier', $politique->simuler(null, 15.0, false, 0)['decision_reinscription_simulee']);
        self::assertNull($politique->simuler(null, 15.0, false, 0)['conseil_automatique']);
        $this->artisan('academique:simuler-decision-bts', [
            '--classe' => (string) $this->classe->id, '--annee' => (string) $this->annee->id,
            '--reference' => (string) $id, '--s1' => '0', '--s2' => '15', '--oriente' => 'non', '--echecs' => '0',
        ])->assertSuccessful();
        self::assertEquals($avant, DB::table('esbtp_academic_reference_versions')->where('id', $id)->first());
        $this->expectException(\RuntimeException::class);
        $service->politiqueDecisionBts($this->classe->id, $this->annee->id + 1000, $id);
    }

    public function test_rejeu_bts_des_lignes_enregistrees_sous_reference_approuvee(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_moyenne_mode', 'ponderee');
        $matieres = [$this->matiereConfiguree(), $this->matiereConfiguree()];
        foreach ($matieres as $matiere) {
            $matiere->update(['is_active' => true]);
            ESBTPMatiereFilierNiveau::create([
                'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
                'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
            ]);
        }
        $id = app(AcademicReferenceVersions::class)->capturer($this->classe->id, $this->annee->id, 'S1', 'Programme BTS vérifié');
        \Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web');
        $maker = \App\Models\User::factory()->create(['is_active' => true]);
        $checker = \App\Models\User::factory()->create(['is_active' => true]);
        $maker->assignRole('superAdmin');
        $checker->assignRole('superAdmin');
        $approvals = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $empreinte = $approvals->apercu($id)['empreinte'];
        $approval = $approvals->demander($id, $empreinte, 'Validation de la maquette BTS');
        $this->actingAs($checker);
        $approvals->trancher($id, $approval, $empreinte, 'approved', 'Vérification indépendante');
        $preuve = $approvals->approuvee($id, $this->classe->id, $this->annee->id, 'semestre1', 'BTS');
        self::assertSame($approval, $preuve['approval_id']);
        $reference = $preuve['reference']['contenu'];

        $etudiant = $this->etudiantInscrit();
        $bulletin = \App\Models\ESBTPBulletin::factory()->create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre1',
            'moyenne_generale' => 7.5, 'note_assiduite' => 1,
        ]);
        foreach ($matieres as $index => $matiere) {
            \App\Models\ESBTPResultatMatiere::poserSurLeBulletin($bulletin->id, $matiere->id, [
                'moyenne' => $index === 0 ? 0 : 15, 'coefficient' => 2, 'statut' => 'note',
            ]);
        }
        $lignes = DB::table('esbtp_resultats_matieres')->where('bulletin_id', $bulletin->id)
            ->whereNull('deleted_at')->orderBy('matiere_id')->get();
        $verificateur = new \App\Services\Reinscription\BtsRetainedAggregateVerifier;
        $moyenne = $bulletin->fresh()->getRawOriginal('moyenne_generale');
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame(['concordance' => true, 'motif' => null, 'moyenne_rejouee' => 7.5],
                $verificateur->verifier($reference, $lignes, $moyenne));
            self::assertSame('moyenne_brute_divergente', $verificateur->verifier($reference, $lignes, 8.5)['motif']);
            self::assertSame('couverture_ou_moyenne_incomplete', $verificateur->verifier($reference, [$lignes[0]], 0)['motif']);
            self::assertSame('matiere_hors_maquette_ou_dupliquee', $verificateur->verifier($reference, [$lignes[0], $lignes[0]], 0)['motif']);
            $invalide = clone $lignes[1];
            $invalide->coefficient = 3;
            self::assertSame('coefficient_divergent', $verificateur->verifier($reference, [$lignes[0], $invalide], 9)['motif']);
            $invalide = clone $lignes[1];
            $invalide->moyenne = null;
            $invalide->statut = 'non_note';
            self::assertSame('note_manquante_ou_etat_invalide', $verificateur->verifier($reference, [$lignes[0], $invalide], 0)['motif']);
            $invalide->statut = 'dispense';
            self::assertSame(0.0, $verificateur->verifier($reference, [$lignes[0], $invalide], 0)['moyenne_rejouee']);
            self::assertSame('couverture_ou_moyenne_incomplete', $verificateur->verifier($reference, $lignes, null)['motif']);
            $autreMode = clone $reference;
            $autreMode->regles_observees = clone $reference->regles_observees;
            $autreMode->regles_observees->mode_moyenne = 'inconnu';
            self::assertSame('reference_non_prise_en_charge', $verificateur->verifier($autreMode, $lignes, 7.5)['motif']);
            self::assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        self::assertEquals(7.5, $bulletin->fresh()->moyenne_generale);
        self::assertEquals(1, $bulletin->fresh()->note_assiduite);

        $lecteur = app(\App\Services\Reinscription\BtsApprovedSemesterEvidence::class);
        $lire = fn (int $student, int $class, string $period, string $hash, int $validation) =>
            $lecteur->lire($student, $class, $this->annee->id, $period, $id, $validation, $hash);
        $avantBulletin = $bulletin->fresh()->getAttributes();
        DB::transaction(function () use ($lire, $etudiant, $empreinte, $approval, $bulletin): void {
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $preuve = $lire($etudiant->id, $this->classe->id, 'semestre1', $empreinte, $approval);
                self::assertCount(4, DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
            self::assertSame($bulletin->id, $preuve['bulletin_id']);
            self::assertSame($approval, $preuve['approval_id']);
            self::assertSame(7.5, $preuve['moyenne_brute_rejouee']);
            self::assertEquals(1, $preuve['note_assiduite_enregistree']);
            self::assertFalse($preuve['sources_notes_verifiees']);
            self::assertFalse($preuve['assiduite_verifiee']);
            self::assertFalse($preuve['decision_officielle']);
            foreach ([
                [$etudiant->id, $this->classe->id, 'semestre1', str_repeat('0', 64), $approval],
                [$etudiant->id, $this->classe->id, 'semestre1', $empreinte, $approval + 1],
                [$etudiant->id, $this->classe->id + 1000, 'semestre1', $empreinte, $approval],
                [$etudiant->id, $this->classe->id, 'semestre2', $empreinte, $approval],
                [$etudiant->id + 1000, $this->classe->id, 'semestre1', $empreinte, $approval],
                [$etudiant->id, $this->classe->id, 'S1', $empreinte, $approval],
            ] as $arguments) {
                try {
                    $lire(...$arguments);
                    self::fail('Une preuve hors périmètre ou périmée doit être refusée.');
                } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
                    self::assertSame(409, $exception->getStatusCode());
                }
            }
        });
        self::assertSame($avantBulletin, $bulletin->fresh()->getAttributes());

        // Une modification réelle des lignes est relue, jamais masquée par
        // une preuve conservée en mémoire ou la moyenne du bulletin.
        DB::table('esbtp_resultats_matieres')->where('id', $lignes[0]->id)->update(['moyenne' => 2]);
        try {
            DB::transaction(fn () => $lire($etudiant->id, $this->classe->id, 'semestre1', $empreinte, $approval));
            self::fail('Les lignes modifiées ne concordent plus.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertStringContainsString('moyenne_brute_divergente', $exception->getMessage());
        }
        self::assertSame($avantBulletin, $bulletin->fresh()->getAttributes());
    }

    public function test_preuves_annuelles_bts_suivent_les_classes_physiques_des_phases(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_moyenne_mode', 'ponderee');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_show_attendance_note', '0');
        \App\Helpers\SettingsHelper::setOrCreate('tronc_commun_mga_include_s1', '1');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_bts1_semester1_weight', '1');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_bts1_semester2_weight', '1');
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_bts1_council_mode', 'manual');
        $specialite = \App\Models\ESBTPFiliere::factory()->create(['parent_id' => $this->filiere->id, 'is_tronc_commun' => false]);
        $classe2 = \App\Models\ESBTPClasse::factory()->create([
            'filiere_id' => $specialite->id, 'niveau_etude_id' => $this->niveau->id,
            'annee_universitaire_id' => $this->annee->id,
        ]);
        $m1 = $this->matiereConfiguree();
        $m2 = \App\Models\ESBTPMatiere::factory()->create(['unite_enseignement_id' => null, 'is_active' => true]);
        $m1->update(['is_active' => true]);
        $m3 = \App\Models\ESBTPMatiere::factory()->create(['unite_enseignement_id' => null, 'is_active' => true]);
        foreach ([[$m1, $this->filiere, $this->classe, 1], [$m2, $specialite, $classe2, 2], [$m3, $specialite, $classe2, 2]] as [$m, $f, $c, $n]) {
            ESBTPMatiereFilierNiveau::create([
                'matiere_id' => $m->id, 'filiere_id' => $f->id, 'niveau_etude_id' => $this->niveau->id,
                'semestre' => $n, 'semestre_renseigne' => true,
            ]);
            if ($n === 2) {
                \App\Models\ESBTPConfigMatiere::create([
                    'matiere_id' => $m->id, 'classe_id' => $c->id, 'annee_universitaire_id' => $this->annee->id,
                    'periode' => 'semestre2', 'config' => ['type' => 'general', 'coefficient' => 2],
                ]);
            }
        }
        \Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web');
        $maker = \App\Models\User::factory()->create(['is_active' => true]);
        $checker = \App\Models\User::factory()->create(['is_active' => true]);
        $maker->assignRole('superAdmin');
        $checker->assignRole('superAdmin');
        $approvals = app(\App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals::class);
        $references = [];
        foreach ([1 => $this->classe, 2 => $classe2] as $n => $c) {
            $id = app(AcademicReferenceVersions::class)->capturer($c->id, $this->annee->id, 'S'.$n, 'Programme BTS vérifié');
            $this->actingAs($maker);
            $hash = $approvals->apercu($id)['empreinte'];
            $approval = $approvals->demander($id, $hash, 'Validation de la maquette BTS');
            $this->actingAs($checker);
            $approvals->trancher($id, $approval, $hash, 'approved', 'Vérification indépendante');
            $references[$n] = ['reference_id' => $id, 'approval_id' => $approval, 'empreinte' => $hash];
        }
        $etudiant = $this->etudiantInscrit();
        $inscription = ESBTPInscription::where('etudiant_id', $etudiant->id)->firstOrFail();
        $inscription->update(['classe_id' => $classe2->id, 'filiere_id' => $specialite->id]);
        $bulletins = [];
        foreach ([[$this->classe, $this->filiere, $m1, 1, 0], [$classe2, $specialite, $m2, 2, 15]] as [$c, $f, $m, $n, $note]) {
            \App\Models\ESBTPInscriptionPhase::create([
                'inscription_id' => $inscription->id, 'classe_id' => $c->id, 'filiere_id' => $f->id,
                'type_phase' => $n === 1 ? 'tronc_commun' : 'specialisation',
                'semestre_debut' => $n, 'semestre_fin' => $n, 'is_active' => $n === 2,
            ]);
            $bulletin = \App\Models\ESBTPBulletin::factory()->create([
                'etudiant_id' => $etudiant->id, 'classe_id' => $c->id, 'annee_universitaire_id' => $this->annee->id,
                'periode' => 'semestre'.$n, 'moyenne_generale' => $note, 'note_assiduite' => 0,
                'absences_justifiees' => 0, 'absences_non_justifiees' => 0,
            ]);
            \App\Models\ESBTPResultatMatiere::poserSurLeBulletin($bulletin->id, $m->id, [
                'moyenne' => $note, 'coefficient' => 2, 'statut' => 'note',
            ]);
            \App\Models\ESBTPResultat::create([
                'etudiant_id' => $etudiant->id, 'classe_id' => $c->id, 'matiere_id' => $m->id,
                'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre'.$n,
                'moyenne' => $note, 'coefficient' => 2,
            ]);
            $bulletins[$n] = $bulletin;
        }
        $dispense = app(\App\Domain\Dispenses\DispenseService::class)->accorder(
            $etudiant->id, $m3->id, $this->annee->id, null, 'Dispense annuelle documentée', $checker);
        \App\Models\ESBTPResultatMatiere::poserSurLeBulletin($bulletins[2]->id, $m3->id, [
            'moyenne' => null, 'coefficient' => 2, 'statut' => 'dispense',
            'dispense_id' => $dispense->id, 'motif_dispense' => $dispense->motif,
        ]);
        $lecteur = app(\App\Services\Reinscription\BtsApprovedAnnualEvidence::class);
        $lire = fn ($a, $b) => DB::transaction(fn () => $lecteur->lire($inscription->id, $this->annee->id, $a, $b));
        $preuve = $lire($references[1], $references[2]);
        self::assertTrue($preuve['oriente']);
        self::assertSame($this->classe->id, $preuve['classe_s1']);
        self::assertSame($classe2->id, $preuve['classe_s2']);
        self::assertSame($bulletins[1]->id, $preuve['semestre1']['bulletin_id']);
        self::assertSame($bulletins[2]->id, $preuve['semestre2']['bulletin_id']);
        self::assertSame(0.0, $preuve['semestre1']['moyenne_brute_rejouee']);
        self::assertSame(15.0, $preuve['semestre2']['moyenne_brute_rejouee']);
        self::assertFalse($preuve['decision_officielle']);
        $args = ['--inscription' => (string) $inscription->id, '--annee' => (string) $this->annee->id];
        foreach ([1, 2] as $n) {
            $args['--reference-s'.$n] = (string) $references[$n]['reference_id'];
            $args['--approval-s'.$n] = (string) $references[$n]['approval_id'];
            $args['--empreinte-s'.$n] = $references[$n]['empreinte'];
        }
        $avant = $bulletins[2]->fresh()->getAttributes();
        self::assertSame(0, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $args));
        $audit = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('diagnostic_bts_non_officiel', $audit['scope']);
        self::assertEquals(7.5, $audit['simulation_moyennes']['moyenne_annuelle']);
        self::assertFalse($audit['sources_notes_verifiees']);
        self::assertFalse($audit['assiduite_verifiee']);
        self::assertFalse($audit['decision_officielle']);
        self::assertArrayNotHasKey('conseil_automatique', $audit['simulation_moyennes']);
        self::assertArrayNotHasKey('lignes', $audit['semestre1']);
        self::assertTrue($audit['semestre1']['concordance_resultats_actifs']['concordance']);
        self::assertSame(1, $audit['semestre1']['concordance_resultats_actifs']['rapproches']);
        self::assertFalse($audit['semestre1']['concordance_resultats_actifs']['provenance_verifiee']);
        self::assertFalse($audit['semestre1']['concordance_evaluations_vivantes']['concordance']);
        self::assertContains('moyenne_sans_evaluation_comptable', $audit['semestre1']['concordance_evaluations_vivantes']['anomalies']);
        self::assertTrue($audit['semestre1']['concordance_absences_actuelles']['concordance']);
        self::assertTrue($audit['semestre2']['concordance_absences_actuelles']['concordance']);
        $strictAbsences = $args + ['--exiger-absences' => true];
        $manuel = \App\Models\ESBTPAttendanceManualHours::create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $classe2->id,
            'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre2',
            'matiere_id' => null, 'heures_presence' => 0,
            'heures_absence_justifiees' => 1.5, 'heures_absence_non_justifiees' => 2,
        ]);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strictAbsences));
        $absences = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('semestre2:compteurs_absences_divergents', $absences['blocages']);
        self::assertSame('manuel_global', $absences['semestre2']['concordance_absences_actuelles']['source']);
        self::assertNull($absences['simulation_moyennes']);
        self::assertTrue($absences['semestre1']['concordance_absences_actuelles']['concordance']);
        // Une lecture fraîche voit immédiatement la correction de la saisie.
        $manuel->update(['heures_absence_justifiees' => 0, 'heures_absence_non_justifiees' => 0]);
        $codeAbsences = \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strictAbsences);
        $sortieAbsences = \Illuminate\Support\Facades\Artisan::output();
        self::assertSame(0, $codeAbsences, $sortieAbsences);
        $absences = json_decode(trim($sortieAbsences), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($absences['semestre2']['concordance_absences_actuelles']['concordance']);
        self::assertFalse($absences['assiduite_verifiee']);
        self::assertFalse($absences['semestre2']['concordance_absences_actuelles']['provenance_historique_verifiee']);
        $manuel->delete();
        $strict = $args + ['--exiger-evaluations' => true];
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strict));

        // Ces notes constituent le jeu de données de l'audit, pas un test
        // du writer de recalcul. Celui-ci peut toucher le bulletin et les
        // résultats au moment du save, même dans un test transactionnel.
        $ancienMute = \App\Observers\ESBTPNoteObserver::$muted;
        \App\Observers\ESBTPNoteObserver::$muted = true;
        try {
            $evaluation1 = $this->evaluationDe($m1);
            $this->noter($etudiant, $evaluation1, 0);
            // 15/30 de coefficient 1 et 20/20 de coefficient 1 = 15/20.
            $evaluation2 = \App\Models\ESBTPEvaluation::factory()->create([
                'matiere_id' => $m2->id, 'classe_id' => $classe2->id,
                'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre2',
                'status' => 'published', 'bareme' => 30, 'coefficient' => 1,
            ]);
            $this->noter($etudiant, $evaluation2, 15, $classe2);
            $evaluation3 = \App\Models\ESBTPEvaluation::factory()->create([
                'matiere_id' => $m2->id, 'classe_id' => $classe2->id,
                'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre2',
                'status' => 'published', 'bareme' => 20, 'coefficient' => 1,
            ]);
            $this->noter($etudiant, $evaluation3, 20, $classe2);
            $evaluationAbsente = \App\Models\ESBTPEvaluation::factory()->create([
                'matiere_id' => $m2->id, 'classe_id' => $classe2->id,
                'annee_universitaire_id' => $this->annee->id, 'periode' => 'semestre2',
                'status' => 'published', 'bareme' => 20, 'coefficient' => 5,
            ]);
            \App\Models\ESBTPNote::create([
                'evaluation_id' => $evaluationAbsente->id, 'etudiant_id' => $etudiant->id,
                'matiere_id' => $m2->id, 'classe_id' => $classe2->id,
                'note' => 0, 'is_absent' => true,
            ]);
        } finally {
            \App\Observers\ESBTPNoteObserver::$muted = $ancienMute;
        }
        $this->assertDatabaseHas('esbtp_resultats', [
            'etudiant_id' => $etudiant->id, 'classe_id' => $classe2->id, 'matiere_id' => $m2->id,
            'periode' => 'semestre2', 'moyenne' => 15, 'coefficient' => 2, 'deleted_at' => null,
        ]);
        self::assertSame($avant, $bulletins[2]->fresh()->getAttributes());
        $this->assertDatabaseHas('esbtp_notes', [
            'evaluation_id' => $evaluation2->id, 'etudiant_id' => $etudiant->id,
            'matiere_id' => $m2->id, 'classe_id' => $classe2->id, 'note' => 15, 'is_absent' => false,
        ]);
        $this->assertDatabaseHas('esbtp_notes', [
            'evaluation_id' => $evaluationAbsente->id, 'etudiant_id' => $etudiant->id, 'is_absent' => true,
        ]);
        $this->assertDatabaseHas('esbtp_evaluations', ['id' => $evaluation2->id, 'bareme' => 30, 'coefficient' => 1]);

        $code = \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strict);
        // BufferedOutput::fetch() vide le tampon : conserver une seule lecture.
        $sortie = \Illuminate\Support\Facades\Artisan::output();
        self::assertSame(0, $code, $sortie);
        $rejeu = json_decode(trim($sortie), true, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($rejeu['semestre1']['concordance_evaluations_vivantes']['concordance']);
        self::assertTrue($rejeu['semestre2']['concordance_evaluations_vivantes']['concordance']);
        self::assertSame(1, $rejeu['semestre2']['concordance_evaluations_vivantes']['dispenses_hors_rejeu']);
        self::assertTrue($rejeu['semestre2']['concordance_dispenses_actives']['concordance']);
        self::assertSame(1, $rejeu['semestre2']['concordance_dispenses_actives']['dispenses_rapprochees']);
        self::assertSame(0, $rejeu['semestre1']['concordance_dispenses_actives']['dispenses_rapprochees']);
        self::assertFalse($rejeu['semestre2']['concordance_dispenses_actives']['provenance_historique_verifiee']);
        DB::table('esbtp_resultats_matieres')->where('bulletin_id', $bulletins[2]->id)->where('matiere_id', $m3->id)
            ->update(['motif_dispense' => 'Motif divergent']);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $args));
        $motif = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('semestre2:preuve_dispense_divergente_ou_incomplete', $motif['blocages']);
        DB::table('esbtp_resultats_matieres')->where('bulletin_id', $bulletins[2]->id)->where('matiere_id', $m3->id)
            ->update(['motif_dispense' => $dispense->motif]);
        app(\App\Domain\Dispenses\DispenseService::class)->revoquer($dispense, 'Contrôle de révocation', $checker);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strict));
        $revoquee = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('semestre2:dispense_active_absente', $revoquee['blocages']);
        self::assertNull($revoquee['simulation_moyennes']);
        // Rétablir le jeu de données pour les scénarios indépendants suivants.
        DB::table('esbtp_dispenses')->where('id', $dispense->id)->update([
            'revoquee_le' => null, 'revoquee_par' => null, 'motif_revocation' => null,
        ]);

        self::assertSame(1, $rejeu['semestre2']['concordance_evaluations_vivantes']['notes_absentes']);
        self::assertFalse($rejeu['sources_notes_verifiees']);
        self::assertFalse($rejeu['decision_officielle']);
        DB::table('esbtp_notes')->where('evaluation_id', $evaluation2->id)->where('etudiant_id', $etudiant->id)->update(['note' => 12]);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $strict));
        $ecart = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('semestre2:moyenne_evaluations_divergente', $ecart['blocages']);
        self::assertNull($ecart['simulation_moyennes']);
        DB::table('esbtp_notes')->where('evaluation_id', $evaluation2->id)->where('etudiant_id', $etudiant->id)->update(['note' => 15]);

        $source = \App\Models\ESBTPResultat::where('etudiant_id', $etudiant->id)->where('matiere_id', $m2->id)->firstOrFail();
        $source->update(['moyenne' => 14]);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $args));
        $divergence = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertNull($divergence['simulation_moyennes']);
        self::assertContains('semestre2:resultat_actif_divergent', $divergence['blocages']);
        $source->update(['moyenne' => 15]);
        $source->delete();
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $args));
        $manquant = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertContains('semestre2:resultat_actif_manquant', $manquant['blocages']);
        $source->restore();

        self::assertSame($avant, $bulletins[2]->fresh()->getAttributes());
        self::assertSame(2, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', array_replace($args, ['--empreinte-s2' => 'invalide'])));
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', array_replace($args, ['--empreinte-s2' => str_repeat('0', 64)])));
        DB::table('esbtp_bulletins')->where('id', $bulletins[2]->id)->update(['note_assiduite' => 1]);
        self::assertSame(1, \Illuminate\Support\Facades\Artisan::call('academique:auditer-dossier-bts', $args));
        $bloque = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertNull($bloque['simulation_moyennes']);
        self::assertContains('semestre2:note_assiduite_divergente', $bloque['blocages']);
        DB::table('esbtp_bulletins')->where('id', $bulletins[2]->id)->update(['note_assiduite' => 0]);

        try {
            $lire($references[2], $references[1]);
            self::fail('Les références inversées doivent être refusées.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        // Le changement de parcours est relu même dans la même requête.
        $inscription->phases()->where('semestre_debut', 1)->delete();
        try {
            $lire($references[1], $references[2]);
            self::fail('Le parcours devenu incomplet doit être refusé.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        // Même dossier, représentation legacy réellement persistée.
        $inscription->phases()->delete();
        $this->filiere->update(['semestres_tronc_commun' => 1]);
        $inscription->update(['niveau_id' => $this->niveau->id]);
        $origine = ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id, 'classe_id' => $this->classe->id,
            'filiere_id' => $this->filiere->id, 'niveau_id' => $this->niveau->id,
            'annee_universitaire_id' => $this->annee->id, 'status' => 'terminée',
        ]);
        $inscription->update(['inscription_origine_id' => $origine->id, 'type_changement' => 'specialisation']);
        $legacy = $lire($references[1], $references[2]);
        self::assertSame('legacy_dual_inscription', $legacy['source_parcours']);
        self::assertSame($origine->id, $legacy['inscription_origine_id']);
        self::assertSame($bulletins[1]->id, $legacy['semestre1']['bulletin_id']);
        self::assertSame($bulletins[2]->id, $legacy['semestre2']['bulletin_id']);
        self::assertFalse($legacy['decision_officielle']);
        $origine->update(['status' => 'active']);
        try {
            $lire($references[1], $references[2]);
            self::fail('Une origine non terminée doit être refusée.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        $origine->update(['status' => 'terminée']);
        $origine->update(['etudiant_id' => \App\Models\ESBTPEtudiant::factory()->create()->id]);
        try {
            $lire($references[1], $references[2]);
            self::fail('Une origine appartenant à un autre étudiant doit être refusée.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        self::assertEquals(0, $bulletins[1]->fresh()->moyenne_generale);
        self::assertEquals(15, $bulletins[2]->fresh()->moyenne_generale);
    }

    public function test_assiduite_rejouee_depuis_bareme_conserve_sans_reglages_actuels(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
        ]);
        $bareme = ['zero_bonus' => 1, 'unjustified' => [
            ['min' => 0, 'max' => 2, 'note' => 0], ['min' => 2, 'max' => null, 'note' => -0.5],
        ], 'justified' => [['min' => 0, 'max' => null, 'note' => -0.25]]];
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_show_attendance_note', '1');
        \App\Helpers\SettingsHelper::setOrCreate('attendance_note_rules', json_encode($bareme, JSON_THROW_ON_ERROR));
        $id = app(AcademicReferenceVersions::class)->capturer($this->classe->id, $this->annee->id, 'S1', 'Barème assiduité explicite');
        $contenu = DB::table('esbtp_academic_reference_versions')->where('id', $id)->value('contenu');
        $reference = json_decode($contenu, false, 512, JSON_THROW_ON_ERROR);
        self::assertTrue($reference->regles_observees->assiduite->active);
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_show_attendance_note', '0');
        \App\Helpers\SettingsHelper::setOrCreate('attendance_note_rules', json_encode(array_replace($bareme, ['zero_bonus' => 2]), JSON_THROW_ON_ERROR));

        $verifier = new \App\Services\Reinscription\BtsRetainedAttendanceVerifier;
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame(1.0, $verifier->verifier($reference, 0, 0, 1, 20.0)['note_rejouee']);
            self::assertSame(21.0, $verifier->verifier($reference, 0, 0, 1, 20.0)['moyenne_avec_assiduite']);
            self::assertSame(9.25, $verifier->verifier($reference, 1, 2, -0.75, 10.0)['moyenne_avec_assiduite']);
            self::assertSame('note_assiduite_divergente', $verifier->verifier($reference, 0, 0, 0, 10.0)['motif']);
            self::assertSame('compteurs_ou_note_assiduite_invalides', $verifier->verifier($reference, null, 0, 1, 10.0)['motif']);
            self::assertSame('compteurs_ou_note_assiduite_invalides', $verifier->verifier($reference, -1, 0, 1, 10.0)['motif']);
            $reference->regles_observees->assiduite->active = false;
            self::assertSame(10.0, $verifier->verifier($reference, 0, 0, 0, 10.0)['moyenne_avec_assiduite']);
            self::assertSame('note_assiduite_divergente', $verifier->verifier($reference, 0, 0, 1, 10.0)['motif']);
            unset($reference->regles_observees->assiduite);
            self::assertSame('politique_assiduite_non_conservee', $verifier->verifier($reference, 0, 0, 0, 10.0)['motif']);
            self::assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        self::assertSame($contenu, DB::table('esbtp_academic_reference_versions')->where('id', $id)->value('contenu'));
    }

    public function test_calcul_bts_par_blocs_sous_classification_locale_conservee(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matieres = [$this->matiereConfiguree(), $this->matiereConfiguree()];
        foreach ($matieres as $index => $matiere) {
            $matiere->update(['is_active' => true]);
            ESBTPMatiereFilierNiveau::create([
                'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
                'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
            ]);
            \App\Models\ESBTPConfigMatiere::where('matiere_id', $matiere->id)->firstOrFail()
                ->update(['config' => ['type' => $index === 0 ? 'general' : 'technique', 'coefficient' => 2]]);
        }
        foreach (['bulletin_moyenne_mode' => 'blocs', 'bulletin_bloc_general_coef' => '1', 'bulletin_bloc_professionnel_coef' => '3'] as $key => $value) {
            \App\Helpers\SettingsHelper::setOrCreate($key, $value);
        }
        $id = app(AcademicReferenceVersions::class)->capturer($this->classe->id, $this->annee->id, 'S1', 'Classification par blocs');
        $contenu = DB::table('esbtp_academic_reference_versions')->where('id', $id)->value('contenu');
        $reference = json_decode($contenu, false, 512, JSON_THROW_ON_ERROR);
        $blocs = collect($reference->subjects)->keyBy('id');
        self::assertSame('generale', $blocs[$matieres[0]->id]->reference_bts->bloc_classe_explicite);
        self::assertSame('technologique_professionnelle', $blocs[$matieres[1]->id]->reference_bts->bloc_classe_explicite);
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_moyenne_mode', 'ponderee');
        \App\Models\ESBTPConfigMatiere::where('matiere_id', $matieres[1]->id)->firstOrFail()
            ->update(['config' => ['type' => 'general', 'coefficient' => 2]]);
        $lignes = [(object) ['matiere_id' => $matieres[0]->id, 'moyenne' => 0, 'coefficient' => 2, 'statut' => 'note'],
            (object) ['matiere_id' => $matieres[1]->id, 'moyenne' => 16, 'coefficient' => 2, 'statut' => 'note']];
        $verifier = new \App\Services\Reinscription\BtsRetainedAggregateVerifier;
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            self::assertSame(12.0, $verifier->verifier($reference, $lignes, 12)['moyenne_rejouee']);
            self::assertSame('moyenne_brute_divergente', $verifier->verifier($reference, $lignes, 8)['motif']);
            $dispense = clone $lignes[1];
            $dispense->statut = 'dispense';
            $dispense->moyenne = null;
            self::assertSame(0.0, $verifier->verifier($reference, [$lignes[0], $dispense], 0)['moyenne_rejouee']);
            $reference->regles_observees->coef_bloc_general = 0;
            self::assertSame(16.0, $verifier->verifier($reference, $lignes, 16)['moyenne_rejouee']);
            $reference->regles_observees->coef_bloc_professionnel = 0;
            self::assertSame(8.0, $verifier->verifier($reference, $lignes, 8)['moyenne_rejouee']);
            $reference->regles_observees->coef_bloc_general = -1;
            self::assertSame('poids_blocs_invalides', $verifier->verifier($reference, $lignes, 8)['motif']);
            $reference->regles_observees->coef_bloc_general = 1;
            unset($reference->subjects[0]->reference_bts->bloc_classe_explicite);
            self::assertSame('classification_blocs_non_conservee', $verifier->verifier($reference, $lignes, 8)['motif']);
            self::assertCount(0, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
        self::assertSame($contenu, DB::table('esbtp_academic_reference_versions')->where('id', $id)->value('contenu'));
    }

    public function test_revision_explicite_sans_ecrasement_et_refus_reference_obsolete(): void
    {
        $this->monterLaClasse();
        $this->annee->update(['is_current' => true, 'start_date' => today()->subMonth(), 'end_date' => today()->addMonths(6)]);
        $matiere = $this->matiereConfiguree();
        $matiere->update(['is_active' => true]);
        ESBTPMatiereFilierNiveau::create([
            'matiere_id' => $matiere->id, 'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $this->niveau->id, 'semestre' => 1, 'semestre_renseigne' => true,
        ]);
        $service = app(AcademicReferenceVersions::class);
        $id = $service->capturer($this->classe->id, $this->annee->id, 'S1', 'Première capture');
        $avant = DB::table('esbtp_academic_reference_versions')->where('id', $id)->first();
        $nom = $matiere->name;
        $matiere->update(['name' => 'Matière révisée']);
        $this->app->forgetScopedInstances();

        $args = ['--classe' => (string) $this->classe->id, '--annee' => (string) $this->annee->id,
            '--periode' => 'S1', '--motif' => 'Correction de maquette', '--precedente' => (string) $id, '--confirmer' => true];
        $this->artisan('academique:conserver-referentiel', $args)->assertExitCode(1);
        self::assertSame(1, DB::table('esbtp_academic_reference_versions')->count());
        $this->artisan('academique:conserver-referentiel', $args + ['--validation' => 'PV scolarité 42'])->assertSuccessful();
        $service = app(AcademicReferenceVersions::class);
        $derniere = $service->pourCouverture($this->classe, $this->annee->id, 'S1');
        self::assertSame(2, $derniere['reference_version']);
        self::assertSame('Matière révisée', $derniere['subjects']->firstWhere('id', $matiere->id)->name);
        $this->assertDatabaseHas('esbtp_academic_reference_versions', [
            'id' => $derniere['reference_id'], 'version' => 2, 'reference_precedente_id' => $id,
            'justificatif_validation' => 'PV scolarité 42',
        ]);
        self::assertEquals($avant, DB::table('esbtp_academic_reference_versions')->where('id', $id)->first());
        self::assertSame($nom, $service->pourCouverture($this->classe, $this->annee->id, 'S1', $id)['subjects']->firstWhere('id', $matiere->id)->name);
        $this->artisan('academique:conserver-referentiel', $args + ['--validation' => 'PV scolarité 42'])->assertExitCode(1);
        self::assertSame(2, DB::table('esbtp_academic_reference_versions')->count());
        try {
            $service->pourCouverture($this->classe, $this->annee->id, 'S2', $id);
            self::fail('Référence hors périmètre acceptée.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('hors périmètre', $exception->getMessage());
        }
    }

}
