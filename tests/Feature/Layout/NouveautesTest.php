<?php

namespace Tests\Feature\Layout;

use App\Models\User;
use App\Support\Nouveautes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * La fenêtre « Nouveautés » ne montre à chacun que ce qui le concerne, et
 * n'apparaît pas du tout pour un compte à qui aucune entrée ne s'adresse.
 */
class NouveautesTest extends TestCase
{
    use DatabaseTransactions;

    private const CONTENU = [
        'titre' => 'Septembre 2026',
        'entrees' => [
            ['titre' => 'Pour tous', 'texte' => 'a'],
            ['titre' => 'Pour la caisse', 'texte' => 'b', 'permissions' => ['paiements.create', 'paiements.create.non_cash']],
            ['titre' => 'Pour la scolarité', 'texte' => 'c', 'permissions' => ['students.view']],
        ],
    ];

    public function test_la_verification_de_versement_est_visible_selon_les_droits_de_caisse(): void
    {
        $contenu = require resource_path('data/nouveautes.php');
        $titre = 'Retrouver le reçu sur un autre poste';
        $agent = User::factory()->create();
        $titres = fn () => array_column(Nouveautes::pour($agent, $contenu)['entrees'], 'titre');
        foreach (['paiements.create', 'paiements.create.non_cash', 'paiements.create.mobile_money', 'paiements.create.prise_en_charge'] as $droit) {
            $permission = Permission::findOrCreate($droit, 'web');
            self::assertNotContains($titre, $titres());
            $agent->givePermissionTo($permission);
            self::assertContains($titre, $titres());
            $agent->revokePermissionTo($permission);
            self::assertNotContains($titre, $titres());
        }
    }

    public function test_le_plafond_est_annonce_aux_deux_guichets_de_remboursement(): void
    {
        $contenu = require resource_path('data/nouveautes.php');
        $titre = 'Vérifier le montant disponible avant de rembourser';
        $agent = User::factory()->create();
        $titres = fn () => array_column(Nouveautes::pour($agent, $contenu)['entrees'], 'titre');
        foreach (['paiements.rembourser_trop_percu', 'paiements.avoir'] as $droit) {
            $permission = Permission::findOrCreate($droit, 'web');
            self::assertNotContains($titre, $titres());
            $agent->givePermissionTo($permission);
            self::assertContains($titre, $titres());
            $agent->revokePermissionTo($permission);
            self::assertNotContains($titre, $titres());
        }
    }

    public function test_la_notice_de_decharge_suit_le_droit_de_remboursement_et_son_retrait(): void
    {
        $agent = User::factory()->create();
        $contenu = require resource_path('data/nouveautes.php');
        $titre = 'Rembourser un trop-perçu et imprimer la décharge';
        $permission = Permission::findOrCreate('paiements.rembourser_trop_percu', 'web');
        $this->assertNotContains($titre, array_column(Nouveautes::pour($agent, $contenu)['entrees'], 'titre'));
        $agent->givePermissionTo($permission);
        $this->assertContains($titre, array_column(Nouveautes::pour($agent, $contenu)['entrees'], 'titre'));
        $agent->revokePermissionTo($permission);
        $this->assertNotContains($titre, array_column(Nouveautes::pour($agent, $contenu)['entrees'], 'titre'));
    }

    public function test_les_annonces_lmd_suivent_les_droits_du_registre_et_des_departements(): void
    {
        $compte = User::factory()->create();
        $titres = fn () => array_column(Nouveautes::pour($compte)['entrees'], 'titre');
        $jury = 'Préparer les documents de la bonne année';
        $arbre = 'Retrouver les parcours incomplets';
        foreach (['lmd.bulletins.export.bulk', 'lmd.departements.view', 'module.lmd.access', 'lmd.jury.view'] as $droit) {
            $compte->givePermissionTo(Permission::findOrCreate($droit, 'web'));
            self::assertNotContains($jury, $titres());
        }
        self::assertContains($arbre, $titres());
        $diagnostic = 'Repérer les classes d’une autre année';
        self::assertNotContains($diagnostic, $titres());
        $compte->givePermissionTo(Permission::findOrCreate('lmd.departements.manage', 'web'));
        self::assertContains($diagnostic, $titres());
        $compte->givePermissionTo(Permission::findOrCreate('lmd.bulletins.view', 'web'));
        self::assertNotContains($jury, $titres());
        $compte->givePermissionTo(Permission::findOrCreate('identity.registrar', 'web'));
        self::assertContains($jury, $titres());
    }

    public function test_une_entree_n_apparait_qu_a_qui_a_une_de_ses_permissions(): void
    {
        foreach (['paiements.create', 'paiements.create.non_cash', 'students.view'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $comptable = User::factory()->create();
        $comptable->givePermissionTo('paiements.create.non_cash');

        $titres = array_column(Nouveautes::pour($comptable, self::CONTENU)['entrees'], 'titre');

        $this->assertSame(['Pour tous', 'Pour la caisse'], $titres);
    }

    public function test_seules_les_dernieres_entrees_qui_le_concernent_sont_montrees(): void
    {
        Permission::findOrCreate('students.view', 'web');
        $entrees = [['titre' => 'Pour la scolarite', 'texte' => 'x', 'permissions' => ['students.view']]];
        for ($i = 1; $i <= Nouveautes::LIMITE + 4; $i++) {
            $entrees[] = ['titre' => 'Pour tous '.$i, 'texte' => 'x'];
        }

        $titres = array_column(Nouveautes::pour(null, ['titre' => 'T', 'entrees' => $entrees])['entrees'], 'titre');

        $this->assertCount(Nouveautes::LIMITE, $titres);
        $this->assertSame('Pour tous 1', $titres[0]);
        $this->assertNotContains('Pour la scolarite', $titres);
    }

    public function test_sans_compte_seules_les_entrees_sans_permission_restent(): void
    {
        $titres = array_column(Nouveautes::pour(null, self::CONTENU)['entrees'], 'titre');

        $this->assertSame(['Pour tous'], $titres);
    }

    public function test_une_entree_conditionnee_suit_l_ecran_qu_elle_annonce(): void
    {
        $contenu = ['titre' => 'T', 'entrees' => [
            ['titre' => 'Reclamations', 'texte' => 'x', 'si' => 'reclamations'],
            ['titre' => 'Inconnue', 'texte' => 'x', 'si' => 'nimporte'],
            ['titre' => 'Pour tous', 'texte' => 'x'],
        ]];

        \App\Models\Setting::updateOrCreate(['key' => 'notes.reclamations.enabled'], ['value' => '0', 'type' => 'boolean', 'group' => 'notes', 'is_required' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame(['Pour tous'], array_column(Nouveautes::pour(null, $contenu)['entrees'], 'titre'));

        \App\Models\Setting::where('key', 'notes.reclamations.enabled')->update(['value' => '1']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame(['Reclamations', 'Pour tous'], array_column(Nouveautes::pour(null, $contenu)['entrees'], 'titre'));
    }

    /** Le bandeau de requalification est fermé à l'enseignant seul : son annonce aussi. */
    public function test_la_requalification_n_est_annoncee_qu_a_qui_peut_l_ouvrir(): void
    {
        foreach (['lmd.notes.manage', 'evaluations.edit', 'identity.teach', 'identity.coordinate'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $contenu = ['titre' => 'T', 'entrees' => [
            ['titre' => 'Requalification', 'texte' => 'x', 'si' => 'requalification_examen', 'permissions' => ['lmd.notes.manage']],
        ]];

        $enseignant = User::factory()->create();
        $enseignant->givePermissionTo(['lmd.notes.manage', 'evaluations.edit', 'identity.teach']);
        $coordinateur = User::factory()->create();
        $coordinateur->givePermissionTo(['lmd.notes.manage', 'evaluations.edit', 'identity.teach', 'identity.coordinate']);
        $sansEdition = User::factory()->create();
        $sansEdition->givePermissionTo('lmd.notes.manage');

        $this->assertSame([], Nouveautes::pour($enseignant, $contenu)['entrees']);
        $this->assertSame([], Nouveautes::pour($sansEdition, $contenu)['entrees']);
        $this->assertSame(['Requalification'], array_column(Nouveautes::pour($coordinateur, $contenu)['entrees'], 'titre'));
    }

    public function test_le_centre_technique_est_reserve_au_super_admin(): void
    {
        $contenu = ['titre' => 'T', 'entrees' => [
            ['titre' => 'Technique', 'texte' => 'x', 'si' => 'super_admin'],
            ['titre' => 'Pour tous', 'texte' => 'x'],
        ]];
        $standard = User::factory()->create();
        $admin = User::factory()->create();
        $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superAdmin', 'web'));
        $this->assertSame(['Pour tous'], array_column(Nouveautes::pour($standard, $contenu)['entrees'], 'titre'));
        $this->assertSame(['Technique', 'Pour tous'], array_column(Nouveautes::pour($admin, $contenu)['entrees'], 'titre'));
    }

    public function test_le_contenu_livre_est_valide_et_ses_captures_existent(): void
    {
        $contenu = require resource_path('data/nouveautes.php');

        $this->assertNotEmpty($contenu['entrees']);
        foreach ($contenu['entrees'] as $entree) {
            $this->assertNotEmpty($entree['titre']);
            $this->assertNotEmpty($entree['texte']);
            if (isset($entree['captures'])) {
                // L'apres est toujours la ; l'avant manque seulement pour un ecran nouveau.
                $this->assertFileExists(public_path($entree['captures']['apres']));
                if (isset($entree['captures']['avant'])) {
                    $this->assertFileExists(public_path($entree['captures']['avant']));
                }
            }
        }
    }

    public function test_la_fenetre_rend_ses_entrees_et_garde_les_identifiants_lus_par_le_layout(): void
    {
        Permission::findOrCreate('bulletins.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('bulletins.view');
        $this->actingAs($user);

        $html = view('layouts.partials.nouveautes', ['cleVersion' => 'whatsNew.v2026_10_02'])->render();

        $this->assertStringContainsString('id="whatsNewModal"', $html);
        $this->assertStringContainsString('whatsNew.v2026_10_02.user.'.$user->id, $html);
        $this->assertStringContainsString('Résultats BTS : rang de la cohorte', $html);
        $this->assertStringNotContainsString('Centre de contrôle technique ADC', $html);
        $this->assertStringNotContainsString('Les bulletins se génèrent même si vous quittez la page', $html);
        $entrees = Nouveautes::pour($user)['entrees'];
        $comparaisons = count(array_filter($entrees, static fn (array $e): bool => ! empty($e['captures']['avant'])));
        $this->assertSame($comparaisons, substr_count($html, 'aria-label="Comparer avant et après"'));
        foreach ($entrees as $entree) {
            if (isset($entree['captures']['apres'])) {
                $this->assertStringContainsString(basename($entree['captures']['apres']), $html);
            }
        }
        foreach (['whatsNewCloseBtn', 'whatsNewRemindLaterBtn', 'whatsNewDismissBtn'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }

    public function test_les_annonces_modales_suivent_les_permissions_et_les_captures_ci(): void
    {
        foreach (['students.view', 'students.edit', 'inscriptions.create', 'inscriptions.edit', 'paiements.create'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $contenu = require resource_path('data/nouveautes.php');
        $titresAttendus = [
            'Dossiers étudiants : édition rapide et sélecteurs premium',
            'Inscription : choisir la classe et confirmer le transfert',
            'Inscription : vérifier les doublons',
            'Exporter les étudiants depuis un téléphone',
            'Réinscription groupée : sélectionner les étudiants',
            'Réinscription groupée : examiner le diagnostic',
            'Modification d’une inscription : préserver les informations',
        ];
        $nouvelles = array_values(array_filter($contenu['entrees'], static fn (array $e): bool => in_array($e['titre'], $titresAttendus, true)));
        $this->assertCount(count($titresAttendus), $nouvelles);
        $parTitre = array_column($nouvelles, null, 'titre');
        $this->assertSame(['students.edit'], $parTitre[$titresAttendus[0]]['permissions']);
        $this->assertSame(['inscriptions.edit'], $parTitre[$titresAttendus[6]]['permissions']);
        $lecteur = User::factory()->create();
        $lecteur->givePermissionTo('students.view');
        $this->assertSame(['Exporter les étudiants depuis un téléphone'], array_column(Nouveautes::pour($lecteur, ['titre' => 'T', 'entrees' => $nouvelles])['entrees'], 'titre'));
        $inscripteur = User::factory()->create();
        $inscripteur->givePermissionTo('inscriptions.create');
        $this->assertCount(4, Nouveautes::pour($inscripteur, ['titre' => 'T', 'entrees' => $nouvelles])['entrees']);
        $caissier = User::factory()->create();
        $caissier->givePermissionTo('paiements.create');
        $this->assertSame([], Nouveautes::pour($caissier, ['titre' => 'T', 'entrees' => $nouvelles])['entrees']);
        foreach ($nouvelles as $entree) {
            if (!isset($entree['captures'])) {
                continue;
            }
            $this->assertStringContainsString('CI', $entree['captures']['legende']);
            foreach (['avant', 'apres'] as $cle) {
                if (isset($entree['captures'][$cle])) {
                    $fichier = public_path($entree['captures'][$cle]);
                    $this->assertFileExists($fichier);
                    $this->assertLessThanOrEqual(200000, filesize($fichier));
                }
            }
        }
    }

    public function test_un_compte_sans_permission_ne_voit_que_les_entrees_pour_tous(): void
    {
        $this->actingAs(User::factory()->create());

        $html = view('layouts.partials.nouveautes', ['cleVersion' => 'whatsNew.v2026_10_02'])->render();

        $this->assertStringContainsString('Des pages plus rapides', $html);
        $this->assertStringNotContainsString('Les résultats refaits', $html);
        $this->assertStringNotContainsString('Nanan fait davantage pour vous', $html);
    }
}
