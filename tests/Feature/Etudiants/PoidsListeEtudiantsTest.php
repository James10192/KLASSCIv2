<?php

namespace Tests\Feature\Etudiants;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\Mobile\MobileProfileResolver;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * La liste des etudiants pesait pres d'un mega-octet et 1,5 s de serveur
 * (presentation, octobre 2026) : feuille de style et script de la page recopies
 * dans chaque reponse, etudiants eligibles a la reinscription groupee calcules et
 * serialises pour un modal rarement ouvert, grille de cartes rendue sous la liste
 * du telephone qui la cache, et six requetes par ligne pour le badge BTS.
 */
class PoidsListeEtudiantsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('superAdmin', 'web');
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        Permission::findOrCreate('admin.access', 'web');
        Permission::findOrCreate('students.view', 'web');
        Cache::flush();
        MobileProfileResolver::oublier();
        $this->beforeApplicationDestroyed(fn () => MobileProfileResolver::oublier());
        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', 'students.view']);
        $this->actingAs($user);
    }

    /**
     * 40 etudiants inscrits cette annee, 60 eligibles a la reinscription.
     *
     * @return \Illuminate\Support\Collection<int, ESBTPEtudiant> les eligibles
     */
    private function semer()
    {
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $precedente = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2024-2025', 'start_date' => '2024-09-01', 'end_date' => '2025-07-31',
        ]);
        $courante = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2025-2026', 'start_date' => '2025-09-01', 'end_date' => '2026-07-31', 'is_current' => true,
        ]);
        $classes = ESBTPClasse::factory()->count(3)->create();
        $inscrire = function (ESBTPEtudiant $e, int $i, ESBTPAnneeUniversitaire $annee) use ($classes): void {
            $classe = $classes[$i % 3];
            ESBTPInscription::factory()->create([
                'etudiant_id' => $e->id, 'annee_universitaire_id' => $annee->id, 'classe_id' => $classe->id,
                'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
            ]);
        };

        ESBTPEtudiant::factory()->count(40)->create()->each(fn ($e, $i) => $inscrire($e, $i, $courante));

        return ESBTPEtudiant::factory()->count(60)->create()->each(fn ($e, $i) => $inscrire($e, $i, $precedente));
    }

    private function compterRequetes(callable $appel): int
    {
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $appel();

        return $n;
    }

    public function test_edition_embarquee_ne_charge_pas_les_referentiels_inutilises(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $view = app(\App\Http\Controllers\ESBTPStudentController::class)->edit(
                \Illuminate\Http\Request::create('/edit', 'GET', ['embedded' => 1]),
                $etudiant
            );
            $queries = collect(DB::getQueryLog())->pluck('query')->implode("\n");
        } finally {
            DB::disableQueryLog();
        }

        $this->assertSame('esbtp.etudiants.embed.edit', $view->name());
        $this->assertFalse($etudiant->relationLoaded('inscriptions'));
        foreach (['esbtp_filieres', 'esbtp_niveau_etudes', 'esbtp_classes', 'esbtp_annee_universitaires'] as $table) {
            $this->assertStringNotContainsString($table, $queries);
        }
    }

    public function test_fragment_et_page_embarquee_partagent_le_formulaire_et_les_permissions(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $url = route('esbtp.etudiants.edit', ['etudiant' => $etudiant->id, 'fragment' => 1]);
        $headers = ['X-Requested-With' => 'XMLHttpRequest'];
        $this->get($url, $headers)->assertForbidden();

        foreach (['students.edit', 'students.accessibility.view', 'students.accessibility.edit', 'students.accessibility.view_full'] as $permission) {
            Permission::findOrCreate($permission, 'web');
            auth()->user()->givePermissionTo($permission);
        }

        $fragment = $this->get($url, $headers)->assertOk()
            ->assertSee('data-quick-edit-form', false)->getContent();
        $embedded = $this->get(route('esbtp.etudiants.edit', ['etudiant' => $etudiant->id, 'embedded' => 1]))
            ->assertOk()->getContent();

        $page = $this->get(route('esbtp.etudiants.edit', $etudiant))->assertOk()->getContent();

        $contract = function (string $html): array {
            $dom = new \DOMDocument();
            @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
            $xpath = new \DOMXPath($dom);
            $result = [];
            foreach ($xpath->query('//form[@id="editEtudiantForm" or @id="acc-form"]') as $form) {
                $fields = [];
                foreach ($xpath->query('.//input[@name]|.//select[@name]|.//textarea[@name]|.//button[@name]', $form) as $field) {
                    $fields[] = [$field->tagName, $field->getAttribute('name'), $field->getAttribute('type'), $field->hasAttribute('required'), $field->hasAttribute('disabled'), $field->hasAttribute('readonly')];
                }
                $result[] = [$form->getAttribute('action'), $fields];
            }

            return $result;
        };

        $this->assertNotEmpty($contract($fragment));
        $this->assertSame($contract($embedded), $contract($fragment));
        $this->assertSame($contract($page), $contract($fragment));
        $this->assertStringContainsString('id="acc-form"', $fragment);
        $this->assertStringNotContainsString('<iframe', $fragment);
        $this->assertStringNotContainsString('<html', $fragment);
    }

    public function test_edition_rapide_validation_json_et_aucune_iframe_dans_le_modal(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $url = route('esbtp.etudiants.update', $etudiant);
        $this->putJson($url, ['quick_edit' => 1])->assertForbidden();

        Permission::findOrCreate('students.edit', 'web');
        auth()->user()->givePermissionTo('students.edit');

        $this->putJson($url, ['quick_edit' => 1, 'statut' => 'invalide', 'form_submit_token' => 'test-quick-edit'])
            ->assertUnprocessable()->assertJsonValidationErrors('statut');
        $this->assertNull(session('form_submit_token'));

        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="quick-edit-form-host"]')->length);
        $this->assertSame(0, $xpath->query('//*[@id="etudiantEditModal"]//iframe')->length);
        $this->assertStringContainsString('js/quick-edit-student.js?v=', $html);
    }

    public function test_edition_rapide_etudiant_enregistre_une_mutation_reelle_et_refuse_le_doublon(): void
    {
        Permission::findOrCreate('students.edit', 'web');
        auth()->user()->givePermissionTo('students.edit');
        $etudiant = ESBTPEtudiant::factory()->create();
        $url = route('esbtp.etudiants.update', $etudiant);
        $payload = [
            'quick_edit' => 1, 'statut' => 'actif',
            'telephone' => '0700123456', 'ville' => 'Abidjan',
            'nom' => $etudiant->nom, 'prenoms' => $etudiant->prenoms,
            'form_submit_token' => 'recette-mutation-etudiant',
        ];
        $this->putJson($url, $payload)->assertOk()->assertJsonPath('success', true);
        $this->assertSame('0700123456', $etudiant->fresh()->telephone);
        $this->assertSame('Abidjan', $etudiant->fresh()->ville);
        $this->putJson($url, array_replace($payload, ['telephone' => '0700654321']))
            ->assertStatus(409)->assertJsonPath('success', false);
        $this->assertSame('0700123456', $etudiant->fresh()->telephone);
    }

    public function test_recherche_parent_paginee_et_filtre_sur_toute_la_base(): void
    {
        Permission::findOrCreate('students.edit', 'web');
        auth()->user()->givePermissionTo('students.edit');
        $etudiant = ESBTPEtudiant::factory()->create();
        for ($i = 0; $i < 35; $i++) {
            \App\Models\ESBTPParent::create(['nom' => 'QPARENT', 'prenoms' => sprintf('N%03d', $i), 'telephone' => '070001' . sprintf('%04d', $i)]);
        }
        $parent = \App\Models\ESBTPParent::create(['nom' => 'QPARENT', 'prenoms' => 'ZZCIBLE', 'telephone' => '0700099999']);
        $base = ['modal_page' => 1, 'q' => 'QPARENT', 'filter' => 'nom', 'sort' => 'prenoms', 'etudiant_id' => $etudiant->id];
        $this->getJson(route('esbtp.parents.search', $base + ['page' => 1]))
            ->assertOk()->assertJsonCount(30, 'items')->assertJsonPath('pagination.more', true);
        $this->getJson(route('esbtp.parents.search', $base + ['page' => 2]))
            ->assertOk()->assertJsonCount(6, 'items')->assertJsonPath('pagination.more', false);
        $this->getJson(route('esbtp.parents.search', array_replace($base, ['q' => 'ZZCIBLE', 'filter' => 'prenoms'])))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $parent->id);
    }

    public function test_liste_ne_serialise_plus_les_historiques_du_modal(): void
    {
        Permission::findOrCreate('students.edit', 'web');
        auth()->user()->givePermissionTo('students.edit');
        $this->semer();
        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        $xpath = new \DOMXPath($dom);
        $buttons = $xpath->query('//*[@data-student]');
        $this->assertGreaterThan(0, $buttons->length);
        foreach ($buttons as $button) {
            $data = json_decode($button->getAttribute('data-student'), true, 512, JSON_THROW_ON_ERROR);
            $this->assertArrayNotHasKey('inscriptions', $data);
            $this->assertArrayHasKey('edit_url', $data);
        }
    }

    public function test_page_complete_et_fragment_inscription_partagent_les_champs_bts_et_lmd(): void
    {
        Permission::findOrCreate('inscriptions.edit', 'web');
        Permission::findOrCreate('inscriptions.view', 'web');
        auth()->user()->givePermissionTo(['inscriptions.edit', 'inscriptions.view']);
        foreach (['BTS', 'LMD'] as $systeme) {
            $attributs = ['systeme_academique' => $systeme];
            if ($systeme === 'LMD') {
                $niveau = \App\Models\ESBTPNiveauEtude::factory()->create(['type' => 'Licence', 'year' => 1]);
                $filiere = ESBTPFiliere::factory()->create();
                $domaine = \App\Models\ESBTPLMDDomaine::create(['name' => 'Domaine recette édition', 'code' => 'QE-DOM', 'is_active' => true]);
                $mention = \App\Models\ESBTPLMDMention::create(['name' => 'Mention recette édition', 'code' => 'QE-MEN', 'domaine_id' => $domaine->id, 'is_active' => true]);
                $parcours = \App\Models\ESBTPLMDParcours::create(['name' => 'Parcours recette édition', 'code' => 'QE-PAR', 'mention_id' => $mention->id, 'filiere_id' => $filiere->id, 'is_active' => true]);
                $attributs += ['niveau_etude_id' => $niveau->id, 'filiere_id' => $filiere->id, 'parcours_id' => $parcours->id];
            }
            $classe = ESBTPClasse::factory()->create($attributs);
            $inscription = ESBTPInscription::factory()->create([
                'status' => 'en_attente',
                'classe_id' => $classe->id,
                'filiere_id' => $classe->filiere_id,
                'niveau_id' => $classe->niveau_etude_id,
                'annee_universitaire_id' => $classe->annee_universitaire_id,
            ]);
            $url = route('esbtp.inscriptions.edit', $inscription);
            $fragment = $this->get($url . '?fragment=1', ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()->assertSee('data-quick-edit-form', false)->getContent();
            $page = $this->get($url)->assertOk()->getContent();
            $contract = static function (string $html): array {
                $dom = new \DOMDocument();
                @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
                $xpath = new \DOMXPath($dom);
                $fields = [];
                foreach ($xpath->query('//form[@data-places-info-target]//*[@name and (self::input or self::select or self::textarea)]') as $field) {
                    $fields[] = [$field->tagName, $field->getAttribute('name'), $field->getAttribute('type'), $field->hasAttribute('required'), $field->hasAttribute('disabled'), $field->hasAttribute('readonly')];
                }
                return $fields;
            };
            $this->assertNotEmpty($contract($fragment), $systeme);
            $this->assertSame($contract($page), $contract($fragment), $systeme);
            $this->assertStringContainsString('data-mode="' . strtolower($systeme) . '"', $fragment);
            if ($systeme === 'LMD') {
                $this->assertStringContainsString('lmd_filter_mention_id', $fragment);
                $this->assertStringContainsString('lmd_filter_parcours_id', $fragment);
                $this->ecrireFixtureNavigateur($inscription, $fragment);
            }
            $this->assertStringNotContainsString('<iframe', $fragment);
            $this->putJson(route('esbtp.inscriptions.update', $inscription), ['quick_edit' => 1, 'status' => 'invalide'])
                ->assertUnprocessable()->assertJsonValidationErrors('status');

            $payload = [
                'quick_edit' => 1, 'niveau_id' => $inscription->niveau_id,
                'classe_id' => $inscription->classe_id,
                'date_inscription' => $inscription->date_inscription->format('Y-m-d'),
                'type_inscription' => $inscription->type_inscription,
                'status' => 'en_attente', 'statut_etablissement' => 'ancien',
                'observations' => 'Recette édition rapide ' . $systeme,
            ];
            if ($systeme === 'BTS') {
                $payload['filiere_id'] = $inscription->filiere_id;
            }
            $this->putJson(route('esbtp.inscriptions.update', $inscription), $payload)
                ->assertOk()->assertJsonPath('success', true);
            $this->assertSame($payload['observations'], $inscription->fresh()->observations);
            $this->assertSame('affecté', $inscription->fresh()->affectation_status);
            unset($payload['observations']);
            $this->putJson(route('esbtp.inscriptions.update', $inscription), $payload + ['affectation_status' => 'non_affecté'])
                ->assertOk()->assertJsonPath('success', true);
            $this->assertSame('non_affecté', $inscription->fresh()->affectation_status);
            $this->assertSame('Recette édition rapide ' . $systeme, $inscription->fresh()->observations);
        }
    }

    // Export opt-in de HTML réellement rendu par Laravel sur données de test.
    // Aucun contenu de production ni authentification réelle n'est utilisé.
    private function ecrireFixtureNavigateur(ESBTPInscription $inscription, string $fragment): void
    {
        $dir = getenv('QUICK_EDIT_BROWSER_FIXTURES');
        if (!$dir) {
            return;
        }
        Permission::findOrCreate('students.edit', 'web');
        auth()->user()->givePermissionTo('students.edit');
        $etudiant = $inscription->etudiant;
        $index = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();
        $studentUrl = route('esbtp.etudiants.edit', $etudiant);
        $studentFragment = $this->get($studentUrl . '?fragment=1', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent();
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $index);
        $modal = $dom->getElementById('etudiantEditModal');
        $this->assertNotNull($modal);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $lecteur = User::factory()->create();
        $lecteur->assignRole('superAdmin');
        $utilisateur = auth()->user();
        try {
            $this->actingAs($lecteur);
            $nouveautes = view('layouts.partials.nouveautes', ['cleVersion' => 'recette'])->render();
            self::assertStringContainsString('id="whatsNewModal"', $nouveautes);
            file_put_contents($dir . '/nouveautes.html', $nouveautes);
        } finally {
            $this->actingAs($utilisateur);
        }
        file_put_contents($dir . '/modal.html', $dom->saveHTML($modal));
        foreach (['exportModal', 'bulkReinscriptionModal'] as $id) {
            $node = $dom->getElementById($id);
            $this->assertNotNull($node, $id);
            file_put_contents($dir . '/' . $id . '.html', $dom->saveHTML($node));
        }
        // Conserver les scripts de configuration Blade réellement rendus.
        $xpath = new \DOMXPath($dom);
        $picker = $dom->getElementById('km-premium-select-template');
        $this->assertNotNull($picker);
        file_put_contents($dir . '/premium-template.html', $dom->saveHTML($picker));
        foreach (['//style[contains(., ".au-select-native")]' => 'au-select.css', '//script[contains(., "window.auSelect = function")]' => 'au-select.js'] as $query => $file) {
            $asset = $xpath->query($query)->item(0);
            $this->assertNotNull($asset, $file);
            file_put_contents($dir . '/' . $file, $asset->textContent);
        }
        foreach (['window.etuIndexConfig' => 'export-config', 'window.reinscriptionBulkModal_bulkReinscriptionModal' => 'bulk-config'] as $needle => $name) {
            $script = $xpath->query('//script[contains(., "' . $needle . '")]')->item(0);
            $this->assertNotNull($script, $name);
            file_put_contents($dir . '/' . $name . '.js', $script->textContent);
        }
        Permission::findOrCreate('inscriptions.create', 'web');
        auth()->user()->givePermissionTo('inscriptions.create');
        $create = $this->get(route('esbtp.inscriptions.create'))->assertOk()->getContent();
        $createDom = new \DOMDocument();
        @$createDom->loadHTML('<?xml encoding="UTF-8">' . $create);
        foreach (['classeSelectorModal', 'transfertConfirmationModal', 'duplicateModal'] as $id) {
            $node = $createDom->getElementById($id);
            $this->assertNotNull($node, $id);
            file_put_contents($dir . '/' . $id . '.html', $createDom->saveHTML($node));
        }
        // Utiliser le vrai déclencheur et les champs du formulaire de création.
        $classInput = $createDom->getElementById('classe_id');
        $this->assertNotNull($classInput);
        // Le parcours complet garde le formulaire, le stepper, les dialogs et
        // leurs scripts Blade, sans les widgets globaux sans rapport avec la recette.
        $createXPath = new \DOMXPath($createDom);
        $createContent = $createXPath->query('ancestor::div[contains(concat(" ", normalize-space(@class), " "), " dashboard-acasi ")][1]', $classInput)->item(0);
        $this->assertNotNull($createContent);
        $createScript = $createXPath->query('//script[contains(., "const duplicateCheckUrl") and contains(., "function updateFraisContainer")]')->item(0);
        $this->assertNotNull($createScript);
        $this->assertNotNull($createDom->getElementById('inscriptionForm'));
        $this->assertNotNull($createDom->getElementById('km-premium-select-template'));
        file_put_contents($dir . '/creation-content.html', $createDom->saveHTML($createContent));
        file_put_contents($dir . '/creation-page.js', $createScript->textContent);
        $classGroup = $classInput->parentNode->parentNode;
        $classMarkup = $createDom->saveHTML($classGroup);
        foreach (['est_transfert', 'etablissement_origine'] as $id) {
            $field = $createDom->getElementById($id);
            $this->assertNotNull($field, $id);
            $classMarkup .= $createDom->saveHTML($field);
        }
        file_put_contents($dir . '/class-fields.html', $classMarkup);
        $selector = (new \DOMXPath($createDom))->query('//script[contains(., "function selectClasse(classeId, classeName)")]')->item(0);
        $this->assertNotNull($selector);
        file_put_contents($dir . '/class-selector.js', $selector->textContent);
        file_put_contents($dir . '/student.html', $studentFragment);
        file_put_contents($dir . '/inscription.html', $fragment);
        file_put_contents($dir . '/meta.json', json_encode([
            'eligible_url' => route('esbtp.etudiants.reinscription-eligibles'),
            'student' => ['id' => $etudiant->id, 'name' => $etudiant->nom . ' ' . $etudiant->prenoms, 'matricule' => $etudiant->matricule, 'edit_url' => $studentUrl],
            'inscription' => ['id' => $inscription->id, 'annee' => 'Année de test', 'classe' => $inscription->classe->name, 'status' => 'en_attente', 'edit_url' => route('esbtp.inscriptions.edit', $inscription)],
        ], JSON_THROW_ON_ERROR));
    }

    public function test_la_page_charge_sa_feuille_et_ses_scripts_au_lieu_de_les_recopier(): void
    {
        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();

        foreach (['css/etudiants-index.css', 'js/etudiants-index.js', 'css/reinscription-bulk-modal.css', 'js/reinscription-bulk-modal.js'] as $fichier) {
            $this->assertMatchesRegularExpression('#' . preg_quote($fichier, '#') . '\?v=\d+#', $html, $fichier . ' doit etre charge et versionne');
            $this->assertFileExists(public_path($fichier));
        }

        // Plus de copie en ligne : la feuille, le script de la page, la fabrique du modal.
        $this->assertStringNotContainsString('.students-grid {', $html);
        $this->assertStringNotContainsString('function exportModal()', $html);
        $this->assertStringNotContainsString('window.__brmSharedFactory = function', $html);
        $this->assertStringNotContainsString('.brm-modal {', $html);

        // Ce qui depend du serveur arrive par la configuration de la page.
        $this->assertStringContainsString('window.etuIndexConfig = ', $html);
        $this->assertStringContainsString('function exportModal()', file_get_contents(public_path('js/etudiants-index.js')));
    }

    public function test_les_etudiants_eligibles_se_chargent_a_l_ouverture_du_modal(): void
    {
        $eligibles = $this->semer();

        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();

        // Le modal est toujours la, vide, avec l'adresse de ses etudiants.
        $this->assertStringContainsString('id="bulkReinscriptionModal"', $html);
        $this->assertMatchesRegularExpression('/__brmSharedFactory\(\s*"bulkReinscriptionModal",\s*\[\],/', $html);
        $this->assertStringContainsString(json_encode(route('esbtp.etudiants.reinscription-eligibles')), $html);

        $lignes = $this->getJson(route('esbtp.etudiants.reinscription-eligibles'))
            ->assertOk()
            ->assertJsonStructure(['students' => [['id', 'matricule', 'nom_complet', 'classe', 'telephone', 'email', 'fiche_complete']]])
            ->json('students');

        $this->assertEqualsCanonicalizing($eligibles->pluck('id')->all(), array_column($lignes, 'id'));
    }

    public function test_les_eligibles_demandent_le_droit_de_voir_la_liste(): void
    {
        $sansDroit = User::factory()->create();
        $sansDroit->givePermissionTo('admin.access');

        $this->actingAs($sansDroit)
            ->getJson(route('esbtp.etudiants.reinscription-eligibles'))
            ->assertForbidden();
    }

    public function test_dashboard_reinscriptions_ne_charge_pas_les_eligibles_avant_ouverture(): void
    {
        $this->semer();
        auth()->user()->givePermissionTo(Permission::findOrCreate('inscriptions.create', 'web'));
        $this->mock(\App\Services\Reinscription\BulkReinscriptionService::class, function ($mock) {
            $mock->shouldNotReceive('listEligibleStudents');
        });

        $html = $this->get(route('esbtp.reinscription.index'))->assertOk()->getContent();
        $this->assertStringContainsString('id="bulkReinscriptionAllModal"', $html);
        $this->assertMatchesRegularExpression('/__brmSharedFactory\(\s*"bulkReinscriptionAllModal",\s*\[\],/', $html);
        $this->assertStringContainsString(json_encode(route('esbtp.reinscription.bulk-eligibles')), $html);
    }

    public function test_dashboard_eligibles_garde_les_droits_et_la_meme_selection(): void
    {
        $eligibles = $this->semer();
        $this->getJson(route('esbtp.reinscription.bulk-eligibles'))->assertForbidden();

        $user = User::factory()->create();
        $user->givePermissionTo(['admin.access', Permission::findOrCreate('inscriptions.create', 'web')]);
        $this->actingAs($user);
        $lignes = $this->getJson(route('esbtp.reinscription.bulk-eligibles'))
            ->assertOk()
            ->assertJsonStructure(['students' => [['id', 'matricule', 'nom_complet', 'classe', 'telephone', 'email', 'fiche_complete']]])
            ->json('students');
        $this->assertEqualsCanonicalizing($eligibles->pluck('id')->all(), array_column($lignes, 'id'));

        $sansPorte = User::factory()->create();
        $sansPorte->givePermissionTo('inscriptions.create');
        $this->actingAs($sansPorte)->getJson(route('esbtp.reinscription.bulk-eligibles'))->assertForbidden();
    }

    public function test_execution_groupee_exige_la_permission_du_bouton(): void
    {
        $permission = Permission::findOrCreate('inscriptions.create', 'web');
        $etudiant = ESBTPEtudiant::factory()->create();
        $classe = ESBTPClasse::factory()->create();
        $items = [['etudiant_id' => $etudiant->id, 'classe_id' => $classe->id, 'decision' => 'passage']];
        $url = route('esbtp.reinscription.api.bulk-execute');

        // L'autorisation est vérifiée côté serveur avant tout appel d'écriture.
        $this->mock(\App\Services\Reinscription\BulkReinscriptionService::class, function ($mock) use ($items) {
            $mock->shouldReceive('executeBulk')->once()->with($items)->andReturn([
                'success' => true, 'success_count' => 1, 'error_count' => 0,
            ]);
        });
        $this->postJson($url, ['items' => $items])->assertForbidden();

        $autorise = User::factory()->create();
        $autorise->givePermissionTo(['admin.access', $permission]);
        $this->actingAs($autorise);
        $this->postJson($url, ['items' => []])->assertUnprocessable();
        $this->postJson($url, ['items' => $items])->assertOk()->assertJsonPath('success_count', 1);
    }

    public function test_shell_mobile_actif_la_grille_de_cartes_n_est_pas_rendue(): void
    {
        $this->semer();

        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();

        // La liste du telephone est la ; la grille qu'elle remplace ne l'est pas.
        $this->assertStringContainsString('eim-screen', $html);
        $this->assertStringNotContainsString('id="etudiants-grid-mobile"', $html);
        $this->assertStringContainsString('eu-vue-unique', $html);
        $this->assertStringContainsString('id="etudiants-table"', $html);

        $tranche = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson(route('esbtp.etudiants.index', ['page' => 2]))
            ->assertOk()
            ->json('html');
        $this->assertStringNotContainsString('class="etm-card', $tranche);
        $this->assertStringContainsString('id="etudiants-tbody"', $tranche);
    }

    public function test_le_nombre_de_requetes_ne_depend_plus_du_nombre_de_lignes(): void
    {
        $this->semer();

        // Mesure avant ce chantier sur ce jeu : 297 requetes (badge BTS et
        // inscriptions en attente lus ligne par ligne, eligibles calcules).
        $html = '';
        $requetes = $this->compterRequetes(function () use (&$html) {
            $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();
        });

        // Mesure locale du poids : ETUDIANTS_HTML_DUMP=/chemin/page.html
        if ($chemin = env('ETUDIANTS_HTML_DUMP')) {
            file_put_contents($chemin, $html);
            file_put_contents($chemin . '.requetes', (string) $requetes);
        }

        $this->assertLessThan(90, $requetes, "{$requetes} requetes pour 30 lignes");
    }

    public function test_le_badge_bts_lit_toujours_une_inscription_de_tronc_commun_d_une_autre_annee(): void
    {
        $this->semer();
        $tc = ESBTPFiliere::factory()->create(['is_tronc_commun' => true, 'parent_id' => null]);
        $ancienne = ESBTPAnneeUniversitaire::factory()->create([
            'name' => '2023-2024', 'start_date' => '2023-09-01', 'end_date' => '2024-07-31',
        ]);
        $etudiant = ESBTPEtudiant::factory()->create();
        ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id, 'annee_universitaire_id' => $ancienne->id, 'filiere_id' => $tc->id,
        ]);

        $html = $this->get(route('esbtp.etudiants.index'))->assertOk()->getContent();

        // Seul cet etudiant a un parcours de tronc commun : un badge, sur sa ligne.
        $this->assertSame(1, substr_count($html, 'class="bts-mini-badge '));
        $ligne = substr($html, strpos($html, 'data-li-cle="' . $etudiant->id . '"'));
        $this->assertStringContainsString('bts-mini-badge', substr($ligne, 0, strpos($ligne, '</tr>')));
    }
}
