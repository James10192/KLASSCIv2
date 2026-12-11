<?php

namespace Tests\Feature\Reinscription;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPRegleAcademique;
use App\Models\User;
use App\Services\ReeinscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le redoublement n'existait qu'en apparence : les bulletins affichaient une
 * mention « Redoublant » alimentee par une colonne absente de la base. Ces
 * tests verrouillent la seule definition fiable du domaine — rester sur le
 * meme niveau d'etude — en executant reellement la reinscription.
 */
class MarquageRedoublementTest extends TestCase
{
    use RefreshDatabase;

    private ESBTPFiliere $filiere;

    private ESBTPNiveauEtude $premiereAnnee;

    private ESBTPNiveauEtude $deuxiemeAnnee;

    private ESBTPAnneeUniversitaire $anneeEnCours;

    private ESBTPAnneeUniversitaire $anneeSuivante;

    protected function setUp(): void
    {
        parent::setUp();

        // La factory des evaluations pointe en dur sur l'utilisateur 1.
        User::factory()->create(['id' => 1]);
        $this->actingAs(User::find(1));

        $this->filiere = ESBTPFiliere::factory()->create();
        $this->premiereAnnee = ESBTPNiveauEtude::factory()->create(['name' => 'BTS 1ere ANNEE', 'year' => 1]);
        $this->deuxiemeAnnee = ESBTPNiveauEtude::factory()->create(['name' => 'BTS 2eme ANNEE', 'year' => 2]);

        // Dates explicites : la factory tire une annee au hasard entre 2020 et
        // 2030, ce qui rendrait la chronologie des scenarios non deterministe.
        $this->anneeEnCours = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2024-2025',
            'start_date' => '2024-09-01',
            'end_date' => '2025-07-31',
            'is_current' => false,
        ]);
        $this->anneeSuivante = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2025-2026',
            'start_date' => '2025-09-01',
            'end_date' => '2026-07-31',
            'is_current' => true,
        ]);
    }

    public function test_la_garde_academique_est_configurable_et_la_derogation_est_tracee(): void
    {
        $garde = \App\Services\Reinscription\GardeDossierAcademique::class;
        [$etudiant] = $this->etudiantInscritEn($this->premiereAnnee);
        $cible = $this->classeDe($this->deuxiemeAnnee, 'BTS2 cible');
        $source = ESBTPInscription::where('etudiant_id', $etudiant->id)->firstOrFail();
        $acteur = User::findOrFail(1);
        $executer = fn ($motif = null) => app(ReeinscriptionService::class)->effectuerReinscription(
            etudiantId: $etudiant->id, nouvelleClasseId: $cible->id, decision: 'passage',
            observations: $motif, anneeUniversitaireId: $this->anneeSuivante->id, sendNotification: false,
        );

        $this->assertSame($garde::AVERTISSEMENT, $garde::mode());
        $this->assertTrue(\App\Models\Setting::setOrCreate($garde::CLE, $garde::JUSTIFICATION, 'scolarite'));
        try {
            $executer();
            $this->fail('Un dossier non vérifiable exige une justification.');
        } catch (\App\Exceptions\ReinscriptionRefuseeException $e) {
            $this->assertStringContainsString('justification', $e->getMessage());
        }
        $this->assertSame(1, ESBTPInscription::where('etudiant_id', $etudiant->id)->count());

        $this->assertTrue(\App\Models\Setting::setOrCreate($garde::CLE, $garde::BLOCAGE, 'scolarite'));
        \Spatie\Permission\Models\Permission::findOrCreate($garde::DEROGATION, 'web');
        try {
            $executer('Décision du conseil.');
            $this->fail('La justification seule ne suffit pas en mode blocage.');
        } catch (\App\Exceptions\ReinscriptionRefuseeException $e) {
            $this->assertStringContainsString('permission de dérogation', $e->getMessage());
        }
        $this->assertSame(1, ESBTPInscription::where('etudiant_id', $etudiant->id)->count());
        $acteur->givePermissionTo($garde::DEROGATION);
        $this->actingAs($acteur);
        $nouvelle = $executer('Décision du conseil.');
        $this->assertStringContainsString('Décision du conseil.', $nouvelle->fresh()->reinscription_observations);
        $this->assertStringContainsString('derogation_motivee', $nouvelle->fresh()->reinscription_observations);
        $this->assertStringContainsString('source='.$source->id, $nouvelle->fresh()->reinscription_observations);
    }

    public function test_rester_sur_le_meme_niveau_marque_le_redoublement(): void
    {
        [$etudiant, $classeActuelle] = $this->etudiantInscritEn($this->deuxiemeAnnee);
        $memeNiveau = $this->classeDe($this->deuxiemeAnnee, 'BTS2 B');

        app(ReeinscriptionService::class)->effectuerReinscription(
            etudiantId: $etudiant->id,
            nouvelleClasseId: $memeNiveau->id,
            decision: 'redoublement',
            anneeUniversitaireId: $this->anneeSuivante->id,
            sendNotification: false,
        );

        $nouvelle = $this->derniereInscription($etudiant);

        $this->assertTrue(
            (bool) $nouvelle->is_redoublant,
            'Une reinscription sur le meme niveau doit etre marquee comme un redoublement.'
        );
        $this->assertSame($this->deuxiemeAnnee->id, (int) $nouvelle->niveau_id);
    }

    public function test_passer_au_niveau_superieur_ne_marque_pas_le_redoublement(): void
    {
        [$etudiant] = $this->etudiantInscritEn($this->premiereAnnee);
        $niveauSuperieur = $this->classeDe($this->deuxiemeAnnee, 'BTS2 A');

        app(ReeinscriptionService::class)->effectuerReinscription(
            etudiantId: $etudiant->id,
            nouvelleClasseId: $niveauSuperieur->id,
            decision: 'passage',
            anneeUniversitaireId: $this->anneeSuivante->id,
            sendNotification: false,
        );

        $nouvelle = $this->derniereInscription($etudiant);

        $this->assertFalse(
            (bool) $nouvelle->is_redoublant,
            'Un passage en annee superieure ne doit jamais etre marque comme un redoublement.'
        );
    }

    public function test_changer_de_classe_au_sein_du_meme_niveau_reste_un_redoublement(): void
    {
        // Une reorientation vers une autre classe du meme niveau reste un
        // redoublement : c'est le niveau qui compte, pas la classe.
        [$etudiant] = $this->etudiantInscritEn($this->deuxiemeAnnee);
        $autreFiliere = ESBTPFiliere::factory()->create();
        $autreClasse = ESBTPClasse::factory()->create([
            'filiere_id' => $autreFiliere->id,
            'niveau_etude_id' => $this->deuxiemeAnnee->id,
            'is_active' => true,
        ]);

        app(ReeinscriptionService::class)->effectuerReinscription(
            etudiantId: $etudiant->id,
            nouvelleClasseId: $autreClasse->id,
            decision: 'redoublement',
            anneeUniversitaireId: $this->anneeSuivante->id,
            sendNotification: false,
        );

        $this->assertTrue((bool) $this->derniereInscription($etudiant)->is_redoublant);
    }

    public function test_les_modifications_de_regle_academique_conservent_les_valeurs_precedentes(): void
    {
        config(['audit.enabled' => true, 'audit.console' => true, 'audit.queue.enable' => false]);
        $regle = ESBTPRegleAcademique::create([
            'niveau' => $this->premiereAnnee->name,
            'filiere' => $this->filiere->name,
            'moyenne_passage' => 10,
            'moyenne_rattrapage' => 8,
            'max_matieres_rattrapage' => 3,
            'autoriser_redoublement' => true,
            'max_redoublements' => 2,
            'actif' => true,
        ]);
        $regle->update(['moyenne_passage' => 12, 'max_matieres_rattrapage' => 2]);
        $audit = $regle->audits()->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(10.0, (float) $audit->old_values['moyenne_passage']);
        $this->assertSame(12.0, (float) $audit->new_values['moyenne_passage']);
        $this->assertSame(3, (int) $audit->old_values['max_matieres_rattrapage']);
        $this->assertSame(2, (int) $audit->new_values['max_matieres_rattrapage']);
        $this->assertSame(1, (int) $audit->user_id);
    }

    public function test_analyser_une_situation_ne_cree_aucune_regle_en_base(): void
    {
        // Consulter la situation d'un etudiant est une lecture. Le service
        // creait auparavant une regle academique a chaque consultation d'un
        // couple niveau/filiere non configure.
        [$etudiant] = $this->etudiantInscritEn($this->deuxiemeAnnee);

        $this->assertSame(0, ESBTPRegleAcademique::count());

        // On exige que le chemin de repli soit REELLEMENT atteint : sans cette
        // assertion, un echec precoce de l'analyse laisserait le compteur a zero
        // et le test passerait sans rien prouver.
        $analyse = app(ReeinscriptionService::class)
            ->analyserSituationEtudiant($etudiant->id, $this->anneeEnCours->name);

        $this->assertInstanceOf(
            ESBTPRegleAcademique::class,
            $analyse['regle'],
            'Le repli doit fournir une regle exploitable par les vues.'
        );
        $this->assertFalse(
            $analyse['regle']->exists,
            "La regle de repli ne doit pas etre persistee : c'est une lecture."
        );
        $this->assertSame(
            0,
            ESBTPRegleAcademique::count(),
            "Une lecture ne doit creer aucune regle academique : l'ecole reste seule a les definir."
        );
    }

    public function test_la_reference_suit_la_chronologie_et_non_l_ordre_des_identifiants(): void
    {
        // Cas reel observe chez ESBTP Abidjan : l'annee d'identifiant 1 est
        // 2024-2025, celle d'identifiant 3 est 2023-2024. Trier les inscriptions
        // par identifiant d'annee designerait donc la mauvaise annee de
        // reference, et le redoublement serait juge contre le mauvais niveau.
        $anneeAncienneMaisIdEleve = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2023-2024',
            'start_date' => '2023-09-01',
            'end_date' => '2024-07-31',
            'is_current' => false,
        ]);

        $etudiant = ESBTPEtudiant::factory()->create();

        // Il y a deux ans : premiere annee. Identifiant le PLUS ELEVE.
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $this->filiere->id,
            'niveau_id' => $this->premiereAnnee->id,
            'classe_id' => $this->classeDe($this->premiereAnnee, 'BTS1 ancien')->id,
            'annee_universitaire_id' => $anneeAncienneMaisIdEleve->id,
            'status' => 'active',
        ]);

        // L'an dernier : deuxieme annee. C'est LA bonne reference.
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $this->filiere->id,
            'niveau_id' => $this->deuxiemeAnnee->id,
            'classe_id' => $this->classeDe($this->deuxiemeAnnee, 'BTS2 recent')->id,
            'annee_universitaire_id' => $this->anneeEnCours->id,
            'status' => 'active',
        ]);

        $this->assertGreaterThan(
            $this->anneeEnCours->id,
            $anneeAncienneMaisIdEleve->id,
            "Le scenario n'a de sens que si l'annee la plus ancienne porte l'identifiant le plus eleve."
        );

        // Il se reinscrit en deuxieme annee : c'est un redoublement par rapport
        // a l'an dernier, mais un passage par rapport a l'annee d'il y a deux ans.
        app(ReeinscriptionService::class)->effectuerReinscription(
            etudiantId: $etudiant->id,
            nouvelleClasseId: $this->classeDe($this->deuxiemeAnnee, 'BTS2 cible')->id,
            decision: 'redoublement',
            anneeUniversitaireId: $this->anneeSuivante->id,
            sendNotification: false,
        );

        $this->assertTrue(
            (bool) $this->derniereInscription($etudiant)->is_redoublant,
            "La reference doit etre l'annee chronologiquement precedente, pas celle au plus grand identifiant."
        );
    }

    /** @return array{0: ESBTPEtudiant, 1: ESBTPClasse} */
    private function etudiantInscritEn(ESBTPNiveauEtude $niveau): array
    {
        $classe = $this->classeDe($niveau, 'Classe '.$niveau->id);
        $etudiant = ESBTPEtudiant::factory()->create();

        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'filiere_id' => $this->filiere->id,
            'niveau_id' => $niveau->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $this->anneeEnCours->id,
            'status' => 'active',
        ]);

        return [$etudiant, $classe];
    }

    private function classeDe(ESBTPNiveauEtude $niveau, string $nom): ESBTPClasse
    {
        return ESBTPClasse::factory()->create([
            'name' => $nom,
            'filiere_id' => $this->filiere->id,
            'niveau_etude_id' => $niveau->id,
            'is_active' => true,
        ]);
    }

    private function derniereInscription(ESBTPEtudiant $etudiant): ESBTPInscription
    {
        return ESBTPInscription::where('etudiant_id', $etudiant->id)
            ->where('annee_universitaire_id', $this->anneeSuivante->id)
            ->latest('id')
            ->firstOrFail();
    }
}
