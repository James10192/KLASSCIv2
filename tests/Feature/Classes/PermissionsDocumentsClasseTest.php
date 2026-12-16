<?php

namespace Tests\Feature\Classes;

use App\Exports\ClassesExport;
use App\Exports\ClasseEtudiantsExport;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use Carbon\Carbon;
use App\Helpers\InstallationHelper;
use App\Models\ESBTPClasse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PermissionsDocumentsClasseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);

        foreach ([
            'classes.view', 'classes.students.view',
            'classes.liste_appel.view', 'classes.liste_appel.export',
            'classes.liste_complete.view', 'classes.liste_complete.export',
            'classes.export', 'bulletins.generate', 'identity.teach', 'admin.access',
        ] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        InstallationHelper::flushCachedStatus();
    }

    public function test_une_permission_de_lecture_de_classe_ne_donne_pas_automatiquement_acces_aux_documents(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view');

        foreach ([
            'esbtp.classes.liste-appel.preview-pdf',
            'esbtp.classes.liste-complete.preview-pdf',
            'esbtp.classes.liste-appel',
            'esbtp.classes.liste-appel.pdf',
            'esbtp.classes.liste-complete',
            'esbtp.classes.liste-complete.pdf',
            'esbtp.classes.liste-complete.excel',
            'esbtp.classes.export.listes-completes',
            'esbtp.classes.student-table-html',
        ] as $route) {
            $this->actingAs($user)->get(route($route, $classe))->assertForbidden();
        }
    }

    public function test_le_droit_de_voir_la_liste_d_appel_n_autorise_pas_son_export_pdf(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view', 'classes.liste_appel.view');

        $this->actingAs($user)
            ->get(route('esbtp.classes.liste-appel.pdf', $classe))
            ->assertForbidden();
    }

    public function test_un_droit_sur_une_liste_ne_donne_pas_l_autre_liste(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view', 'classes.liste_complete.view');

        $this->actingAs($user)
            ->get(route('esbtp.classes.liste-appel', $classe))
            ->assertForbidden();
    }

    public function test_export_des_classes_ne_depend_pas_de_classes_view(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('classes.view');

        foreach (['excel', 'csv', 'pdf'] as $format) {
            $this->actingAs($user)
                ->get(route('esbtp.classes.export.'.$format))
                ->assertForbidden();
        }
    }

    public function test_export_groupe_est_autorise_par_son_droit_dedie_sans_classes_view(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo('classes.liste_complete.export');
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);

        // Sans année courante, le contrôleur doit franchir l'ACL puis refuser
        // proprement le périmètre métier (422), pas la permission (403).
        $this->actingAs($user)
            ->get(route('esbtp.classes.export.listes-completes'))
            ->assertStatus(422);
    }

    public function test_index_expose_uniquement_les_exports_autorises(): void
    {
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        $user->givePermissionTo('admin.access', 'classes.view');
        $urlGroupe = route('esbtp.classes.export.listes-completes');
        $urlExcel = route('esbtp.classes.export.excel');

        $this->actingAs($user)->get(route('esbtp.classes.index'))
            ->assertOk()
            ->assertDontSee('data-export-url="'.$urlGroupe.'"', false)
            ->assertDontSee('data-export-url="'.$urlExcel.'"', false);

        $user->givePermissionTo('classes.liste_complete.export');
        $this->get(route('esbtp.classes.index'))
            ->assertOk()
            ->assertSee('data-export-url="'.$urlGroupe.'"', false)
            ->assertDontSee('data-export-url="'.$urlExcel.'"', false);
    }

    public function test_index_reste_accessible_si_la_route_export_groupe_manque(): void
    {
        $user = User::factory()->create(['must_change_password' => false, 'password_changed_at' => now()]);
        $user->givePermissionTo('admin.access', 'classes.view', 'classes.export');
        $routesInitiales = Route::getRoutes();
        $routes = new RouteCollection();
        foreach ($routesInitiales->getRoutes() as $route) {
            if ($route->getName() !== 'esbtp.classes.export.listes-completes') {
                $routes->add($route);
            }
        }

        $urlGroupe = route('esbtp.classes.export.listes-completes');
        Route::setRoutes($routes);
        app('url')->setRoutes($routes);

        try {
            $this->assertFalse(Route::has('esbtp.classes.export.listes-completes'));

            $this->actingAs($user)->get(route('esbtp.classes.index'))
                ->assertOk()
                ->assertDontSee('Listes complètes — export indisponible')
                ->assertDontSee('data-export-url="'.$urlGroupe.'"', false);

            $user->givePermissionTo('classes.liste_complete.export');
            $response = $this->get(route('esbtp.classes.index'))
                ->assertOk()
                ->assertSee('Listes complètes — export indisponible')
                ->assertDontSee('data-export-url="'.$urlGroupe.'"', false);

            foreach (['excel', 'csv', 'pdf'] as $format) {
                $response->assertSee('data-export-url="'.route('esbtp.classes.export.'.$format).'"', false);
            }
        } finally {
            Route::setRoutes($routesInitiales);
            app('url')->setRoutes($routesInitiales);
        }
    }

    public function test_la_date_inscription_excel_utilise_la_date_de_l_inscription(): void
    {
        $classe = new ESBTPClasse(['name' => 'L2 Bâtiment et Urbanisme']);
        $classe->setRelation('filiere', null);
        $classe->setRelation('niveau', null);

        $etudiant = new ESBTPEtudiant([
            'matricule' => 'LMD-TEST-01',
            'nom' => 'KONE',
            'prenoms' => 'Aminata',
        ]);
        $etudiant->setAttribute('created_at', Carbon::parse('2022-09-01'));
        $etudiant->setAttribute('date_inscription_export', Carbon::parse('2024-09-15'));
        $etudiant->setRelation('parents', collect());
        $etudiant->setRelation('user', null);

        $annee = new ESBTPAnneeUniversitaire(['name' => '2024-2025']);
        $export = new ClasseEtudiantsExport($classe, collect([$etudiant]), $annee);

        $this->assertSame('15/09/2024', $export->map($etudiant)[16]);
        $etudiant->setAttribute('date_inscription_export', null);
        $this->assertSame('N/A', $export->map($etudiant)[16]);
    }

    public function test_les_coordonnees_des_listes_utilisent_la_residence_et_le_mail_personnel_sans_repli(): void
    {
        $classe = new ESBTPClasse(['name' => 'Classe test']);
        $classe->setRelation('filiere', null);
        $classe->setRelation('niveau', null);
        $etudiant = new ESBTPEtudiant([
            'ville' => ' Abidjan ', 'commune' => ' Cocody ',
            'adresse' => 'Ancienne adresse', 'email' => 'ancien@example.invalid',
            'email_personnel' => 'personnel@example.invalid', 'user_id' => 1,
        ]);
        $etudiant->setRelation('parents', collect());
        $etudiant->setRelation('user', new User(['email' => 'connexion@example.invalid']));
        $export = new ClasseEtudiantsExport($classe, collect([$etudiant]), null);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertSame(['personnel@example.invalid', 'Abidjan, Cocody'], array_slice($export->map($etudiant), 8, 2));
        $etudiant->commune = ' ';
        $this->assertSame('Abidjan', $export->map($etudiant)[9]);
        $etudiant->ville = null;
        $etudiant->commune = 'Yopougon';
        $this->assertSame('Yopougon', $export->map($etudiant)[9]);
        $etudiant->commune = null;
        $etudiant->email_personnel = ' ';
        $this->assertSame(['Non renseigné', 'Non renseigné'], array_slice($export->map($etudiant), 8, 2));
        $etudiant->email_personnel = null;
        $this->assertSame('connexion@example.invalid', $etudiant->email_personnel);
        $this->assertSame('Non renseigné', $export->map($etudiant)[8]);
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_les_deux_exports_excel_utilisent_la_date_metier_de_l_inscription(): void
    {
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $classe = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $etudiant = ESBTPEtudiant::factory()->create();
        \App\Models\ESBTPInscription::factory()->create([
            'etudiant_id' => $etudiant->id,
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'annee_universitaire_id' => $annee->id,
            'date_inscription' => '2024-09-15',
            'created_at' => '2026-12-01 09:00:00',
        ]);

        $user = User::factory()->create();
        $user->givePermissionTo('classes.liste_complete.export');
        $this->actingAs($user);
        \Maatwebsite\Excel\Facades\Excel::fake();

        $this->get(route('esbtp.classes.liste-complete.excel', $classe))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded(
            'liste-complete-'.\Illuminate\Support\Str::slug($classe->name).'-'.date('Y-m-d').'.xlsx',
            fn (ClasseEtudiantsExport $export) => $export->map($export->collection()->first())[16] === '15/09/2024'
        );

        $this->get(route('esbtp.classes.export.listes-completes', ['search' => $classe->code]))->assertOk();
        \Maatwebsite\Excel\Facades\Excel::assertDownloaded(
            'listes-completes-'.now()->format('Y-m-d').'.xlsx',
            function (\App\Exports\ListesCompletesClasseurExport $export) {
                $sheets = $export->sheets();

                return count($sheets) === 1
                    && $sheets[0]->map($sheets[0]->collection()->first())[16] === '15/09/2024';
            }
        );
    }

    public function test_les_lignes_excel_ne_partagent_pas_la_date_d_un_etudiant(): void
    {
        $etudiant = new ESBTPEtudiant(['nom' => 'TEST', 'prenoms' => 'Exemple']);
        $premiere = new \App\Models\ESBTPInscription(['date_inscription' => '2024-09-15']);
        $seconde = new \App\Models\ESBTPInscription(['date_inscription' => '2025-09-20']);
        $premiere->setRelation('etudiant', $etudiant);
        $seconde->setRelation('etudiant', $etudiant);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $ligne1 = ClasseEtudiantsExport::etudiantsPourExport(collect([$premiere]))->first();
        $ligne2 = ClasseEtudiantsExport::etudiantsPourExport(collect([$seconde]))->first();
        $this->assertSame('2024-09-15', $ligne1->date_inscription_export->format('Y-m-d'));
        $this->assertSame('2025-09-20', $ligne2->date_inscription_export->format('Y-m-d'));
        $this->assertArrayNotHasKey('date_inscription_export', $etudiant->getAttributes());
        $this->assertSame([], DB::getQueryLog());
    }

    public function test_le_vrai_classeur_excel_preserve_le_gabarit_et_les_dates_par_feuille(): void
    {
        foreach (['school_name' => 'École de démonstration', 'pdf_header_bg_color' => '#123456'] as $key => $value) {
            \App\Models\Setting::oublier($key);
            \Illuminate\Support\Facades\Cache::put('setting_'.$key, $value, 3600);
        }

        $etudiant = new ESBTPEtudiant(['nom' => 'TEST', 'prenoms' => 'Exemple', 'matricule' => 'FICTIF-01']);
        $etudiant->setRelation('parents', collect());
        $etudiant->setRelation('user', null);
        $annee = new ESBTPAnneeUniversitaire(['name' => '2024-2025']);
        $exports = [];
        foreach (['2024-09-15', '2025-01-20'] as $i => $date) {
            $classe = new ESBTPClasse(['name' => 'Classe exemple']);
            $classe->setAttribute('id', $i + 1);
            $classe->setRelation('filiere', null);
            $classe->setRelation('niveau', null);
            $inscription = new \App\Models\ESBTPInscription(['date_inscription' => $date]);
            $inscription->setRelation('etudiant', $etudiant);
            $exports[] = new ClasseEtudiantsExport(
                $classe, ClasseEtudiantsExport::etudiantsPourExport(collect([$inscription])), $annee
            );
        }

        $chemin = tempnam(sys_get_temp_dir(), 'classes_');
        try {
            file_put_contents($chemin, \Maatwebsite\Excel\Facades\Excel::raw(
                new \App\Exports\ListesCompletesClasseurExport($exports),
                \Maatwebsite\Excel\Excel::XLSX
            ));
            $classeur = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($chemin);
            try {
                $this->assertSame(2, $classeur->getSheetCount());
                $this->assertCount(2, array_unique($classeur->getSheetNames()));
                $entete = \App\Domain\Exports\GabaritExcelEtablissement::LIGNES_BANDEAU + 1;
                foreach (['15/09/2024', '20/01/2025'] as $i => $date) {
                    $sheet = $classeur->getSheet($i);
                    $this->assertSame('École de démonstration', $sheet->getCell('B1')->getValue());
                    $this->assertSame('Date inscription', $sheet->getCell('Q'.$entete)->getValue());
                    $this->assertSame($date, $sheet->getCell('Q'.($entete + 1))->getValue());
                    $this->assertSame('123456', $sheet->getStyle('Q'.$entete)->getFill()->getStartColor()->getRGB());
                    $this->assertSame('C'.($entete + 1), $sheet->getFreezePane());
                    $this->assertSame(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
                }
            } finally {
                $classeur->disconnectWorksheets();
            }
        } finally {
            unlink($chemin);
            \App\Models\Setting::oublier('school_name');
            \App\Models\Setting::oublier('pdf_header_bg_color');
        }
    }

    public function test_le_selecteur_etudiants_des_bulletins_garde_son_droit_d_acces(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo('bulletins.generate');

        $this->actingAs($user)
            ->getJson(route('esbtp.classes.etudiants', $classe))
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_api_generale_des_classes_est_refusee_sans_permission_view(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/classes')
            ->assertForbidden();
    }

    public function test_admin_access_seul_ne_permet_pas_a_un_enseignant_de_contourner_ses_classes(): void
    {
        $classe = ESBTPClasse::factory()->create();
        $user = User::factory()->create();
        $user->givePermissionTo(
            'identity.teach', 'admin.access', 'classes.view', 'classes.liste_appel.view'
        );

        // Aucun profil/séance affectée : même si le rôle enseignant possède
        // admin.access pour ouvrir le back-office, la classe reste hors périmètre.
        $this->actingAs($user)
            ->get(route('esbtp.classes.liste-appel', $classe))
            ->assertNotFound();
    }

    public function test_mappage_excel_sans_requete_par_classe(): void
    {
        $classes = collect();
        foreach ([17, 3, 0] as $effectif) {
            $classe = new ESBTPClasse([
                'name' => 'Classe test', 'code' => 'TST', 'places_totales' => 30,
            ]);
            $classe->setAttribute('effectif_export', $effectif);
            $classe->setRelation('filiere', null);
            $classe->setRelation('niveau', null);
            $classes->push($classe);
        }

        $export = new ClassesExport($classes, null, [], ['nom' => 'KLASSCI']);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rows = $classes->map(fn ($classe) => $export->map($classe));
        $this->assertSame([17, 3, 0], $rows->pluck(5)->all());
        $this->assertSame([], DB::getQueryLog(), 'Un mapping Excel ne doit déclencher aucune requête SQL.');
    }
}
