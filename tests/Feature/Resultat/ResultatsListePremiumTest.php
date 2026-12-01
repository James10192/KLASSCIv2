<?php

namespace Tests\Feature\Resultat;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

/**
 * La liste /esbtp/resultats après sa refonte (namespace rsl-*) : la page garde
 * ses filtres et ses accès, et le défilement infini reçoit des pages qui se
 * rendent avec leurs actions par ligne.
 */
class ResultatsListePremiumTest extends TestCase
{
    use RefreshDatabase;
    use MonteUneClasseBts;

    public function test_la_page_garde_ses_filtres_ses_kpi_et_son_defilement(): void
    {
        $this->monterLaClasse();

        $reponse = $this->actingAs($this->unSuperAdmin())
            ->get(route('esbtp.resultats.index', ['classe_id' => $this->classe->id, 'annee_universitaire_id' => $this->annee->id]));

        $reponse->assertOk();
        $reponse->assertSee('Résultats des étudiants');
        $reponse->assertSee(route('esbtp.resultats.classes'), false);
        $reponse->assertSee(route('esbtp.bulletins.configuration'), false);
        foreach (['kpi-total-etudiants', 'kpi-moyenne-generale', 'kpi-taux-reussite', 'kpi-bulletins'] as $id) {
            $reponse->assertSee('id="' . $id . '"', false);
        }
        // Les trois filtres passent par le sélecteur premium : le select natif est caché.
        foreach (['classe_id', 'annee_universitaire_id', 'semestre'] as $id) {
            $this->assertSame(1, preg_match('/<select\b[^>]*\bid="' . $id . '"[^>]*>/', $reponse->getContent(), $balise), $id);
            $this->assertStringContainsString('au-select-native', $balise[0], $id . ' doit rester le select caché du composant');
        }
        $reponse->assertSee('id="include_all_statuses"', false);
        $reponse->assertSee('Inclure inscriptions inactives');
        // La suite passe par le mécanisme commun (x-liste-infinie), pas par un observateur fait main.
        $reponse->assertSee('liste-infinie:ajout', false);
        $reponse->assertDontSee('rsl-sentinel', false);
        // Pas de « N/A/20 » : le suffixe reste masqué tant que la moyenne n'est pas un nombre.
        $reponse->assertSee('<small id="kpi-moyenne-suffixe" hidden>/20</small>', false);
        $reponse->assertSee('Mode Moyenne');
        $reponse->assertSee('class="search-bar"', false);
        // La classe ne lance la liste qu'une fois sa proposition d'année revenue.
        $reponse->assertSee('function rechargerApresAnnee(classeId)', false);
        $reponse->assertSee("if (anneeRequest && this.id !== 'annee_universitaire_id') return;", false);
        $reponse->assertSee('rechargerApresAnnee(classeId);', false);
    }

    public function test_les_pages_du_defilement_se_rendent_avec_leurs_actions(): void
    {
        $this->monterLaClasse();
        $premier = $this->etudiantInscrit();
        $second = $this->etudiantInscrit();
        $admin = $this->unSuperAdmin();

        $filtres = [
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'include_all_statuses' => 0,
            'per_page' => 1,
        ];

        $page1 = $this->actingAs($admin)->getJson(route('esbtp.resultats.load-etudiants', $filtres + ['page' => 1]));
        $page1->assertOk();
        $page1->assertJson(['total' => 2, 'current_page' => 1, 'has_more' => true, 'loaded_count' => 1]);
        $html1 = $page1->json('html');
        $this->assertStringContainsString('id="select-all"', $html1);
        $this->assertSame(1, substr_count($html1, 'class="rsl-row"'));
        $this->assertStringContainsString('Détails', $html1);
        $this->assertStringContainsString('data-bs-toggle="dropdown"', $html1);
        $this->assertStringContainsString('Aperçu du bulletin', $html1);
        $this->assertStringContainsString('Télécharger le PDF', $html1);
        $this->assertStringContainsString('modalChoixPeriodeBulletin', $html1);
        $this->assertArrayHasKey('kpis', $page1->json());

        // Contrat App\Support\ListeInfinie : le bas de liste de la page 1 et la pagination.
        $this->assertStringContainsString('data-liste-infinie', $html1);
        $this->assertStringContainsString('data-cible="#rsl-tbody"', $html1);
        $this->assertStringContainsString('data-page-suivante="2"', $html1);
        $this->assertSame(1, preg_match('/data-query="([^"]*)"/', $html1, $requete));
        parse_str(html_entity_decode($requete[1]), $suite);
        $this->assertEquals($this->classe->id, $suite['classe_id'] ?? null);
        $this->assertEquals($this->annee->id, $suite['annee_universitaire_id'] ?? null);
        $this->assertArrayHasKey('include_all_statuses', $suite);
        $this->assertStringContainsString('<tbody id="rsl-tbody">', $html1);
        $page1->assertJson(['pagination' => ['current_page' => 1, 'next_page' => 2, 'has_more' => true, 'total' => 2, 'affiches' => 1, 'par_page' => 1]]);

        // Les actions de la ligne portent leurs filtres.
        $id1 = $this->premierIdRendu($html1);
        $this->assertStringContainsString('data-li-cle="' . $id1 . '"', $html1);
        $detail = route('esbtp.resultats.etudiant', [
            'etudiant' => $id1,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'annuel',
        ]);
        $this->assertStringContainsString('href="' . e($detail) . '"', $html1, 'Détails : classe, année, période');
        $bulletin = [
            'bulletin' => $id1,
            'classe_id' => $this->classe->id,
            'periode' => 'annuel',
            'annee_universitaire_id' => $this->annee->id,
        ];
        $this->assertStringContainsString('href="' . e(route('esbtp.bulletins.pdf-params-preview', $bulletin)) . '"', $html1);
        $this->assertStringContainsString('href="' . e(route('esbtp.bulletins.pdf-params', $bulletin)) . '"', $html1);

        $page2 = $this->actingAs($admin)->getJson(route('esbtp.resultats.load-etudiants', $filtres + ['page' => 2]));
        $page2->assertOk();
        $page2->assertJson(['total' => 2, 'current_page' => 2, 'has_more' => false, 'loaded_count' => 1]);
        $html2 = $page2->json('html');
        $this->assertStringNotContainsString('<thead>', $html2);
        $this->assertSame(1, substr_count($html2, 'class="rsl-row"'));
        $this->assertStringContainsString('student-checkbox', $html2);
        $this->assertStringContainsString('Télécharger le PDF', $html2);
        $this->assertSame($html2, $page2->json('rows_html'), 'liste-infinie.js lit rows_html');
        $page2->assertJson(['pagination' => ['current_page' => 2, 'next_page' => null, 'has_more' => false, 'affiches' => 2]]);

        // Avec les inscriptions inactives, le lien Détails le transmet.
        $inactives = $this->actingAs($admin)->getJson(route('esbtp.resultats.load-etudiants', ['include_all_statuses' => 1] + $filtres + ['page' => 1]));
        $idInactives = $this->premierIdRendu($inactives->json('html'));
        $this->assertStringContainsString('href="' . e(route('esbtp.resultats.etudiant', [
            'etudiant' => $idInactives,
            'classe_id' => $this->classe->id,
            'annee_universitaire_id' => $this->annee->id,
            'periode' => 'annuel',
            'include_all_statuses' => 1,
        ])) . '"', $inactives->json('html'));

        // Les deux pages ensemble couvrent les deux élèves, sans doublon.
        $ids = [];
        foreach ([$html1, $html2] as $html) {
            preg_match_all('/student-checkbox" type="checkbox" value="(\d+)"/', $html, $m);
            $ids = array_merge($ids, $m[1]);
        }
        sort($ids);
        $attendus = [(string) $premier->id, (string) $second->id];
        sort($attendus);
        $this->assertSame($attendus, $ids);
    }

    public function test_performance_grille_ajax_ne_relit_pas_les_options_des_filtres(): void
    {
        $this->monterLaClasse();
        $this->classe->update(['is_active' => true, 'systeme_academique' => 'BTS']);
        $this->etudiantInscrit();
        $this->actingAs($this->unSuperAdmin());

        $url = route('esbtp.resultats.classes', [
            'annee_universitaire_id' => $this->annee->id,
            'filiere_id' => $this->filiere->id,
            'niveau_id' => $this->niveau->id,
        ]);
        $page = $this->get($url)->assertOk();
        $page->assertViewHasAll(['filieres', 'niveaux', 'classes']);
        $this->assertFalse($page->viewData('classes')->first()->relationLoaded('anneeUniversitaire'));

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $ajax = $this->getJson($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
            $sql = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $ajax->assertJsonPath('kpis.totalClasses', 1)
            ->assertJsonPath('kpis.totalEtudiants', 1)
            ->assertJsonPath('selectedAnnee.id', $this->annee->id);
        $this->assertStringContainsString(e($this->classe->name), $ajax->json('html'));
        $this->assertFalse($sql->contains(fn ($q) => (str_contains($q, 'esbtp_filieres')
            || str_contains($q, 'esbtp_niveau_etudes')) && str_contains($q, 'is_active') && str_contains($q, 'order by')));
    }

    public function test_performance_compte_les_notes_par_etudiant_sans_changer_les_resultats(): void
    {
        $this->monterLaClasse();
        $premier = $this->etudiantInscrit();
        $sansNote = $this->etudiantInscrit();
        $matiere = $this->matiereConfiguree();
        $this->noter($premier, $this->evaluationDe($matiere), 12);
        $this->noter($premier, $this->evaluationDe($matiere), 16);

        $reponse = $this->actingAs($this->unSuperAdmin())
            ->get(route('esbtp.resultats.classe', [$this->classe->id,
                'annee_universitaire_id' => $this->annee->id, 'semestre' => '1']))->assertOk();
        $lignes = collect($reponse->viewData('resultats'))->keyBy(fn ($r) => $r['etudiant']->id);
        $this->assertSame(2, $lignes[$premier->id]['notes_count']);
        $this->assertSame(0, $lignes[$sansNote->id]['notes_count']);
        $this->assertSame($this->annee->id, $reponse->viewData('anneeUniversitaire')->id);
    }

    public function test_performance_resultats_reutilisent_le_classement_et_preservent_hors_cohorte(): void
    {
        $this->monterLaClasse();
        $actif = $this->etudiantInscrit();
        $inactif = $this->etudiantInscrit();
        \App\Models\ESBTPInscription::where('etudiant_id', $inactif->id)->update(['status' => 'annulée']);
        $matiere = $this->matiereConfiguree();
        $evaluation = $this->evaluationDe($matiere);
        $this->noter($actif, $evaluation, 14);
        $this->noter($inactif, $evaluation, 12);
        \App\Helpers\SettingsHelper::setOrCreate('bulletin_show_attendance_note', '1', 'bulletin', 'boolean');
        \Illuminate\Support\Facades\Cache::forget('setting_bulletin_show_attendance_note');

        $this->actingAs($this->unSuperAdmin());
        $classeId = $this->classe->id;
        $anneeId = $this->annee->id;
        $snapshotService = app(\App\Services\ESBTP\BtsCurrentResultSnapshotService::class);
        $attendus = [
            $actif->id => $snapshotService->getAnnualSnapshot($actif->id, $classeId, $anneeId),
            $inactif->id => $snapshotService->getAnnualSnapshot($inactif->id, $classeId, $anneeId),
        ];
        $classement = app(\App\Services\RankingService::class)->calculerRangsClasse($classeId, $anneeId, 'annuel');
        $this->assertFalse($classement['rows']->contains('etudiant_id', $inactif->id));
        $canonique = $classement['rows']->firstWhere('etudiant_id', $actif->id);
        $this->assertNotNull($canonique);

        $reponse = $this->get(route('esbtp.resultats.classe', [$classeId,
            'annee_universitaire_id' => $anneeId, 'include_all_statuses' => 1]))->assertOk();
        $lignes = collect($reponse->viewData('resultats'))->keyBy(fn ($r) => $r['etudiant']->id);
        foreach ($attendus as $id => $snapshot) {
            $this->assertSame($snapshot['state'], $lignes[$id]['annual_state']);
            $this->assertSame($snapshot['effective_total'] !== null, $lignes[$id]['has_average']);
        }
        $this->assertSame($canonique['rang'], $lignes[$actif->id]['rang_canonique']);
        $this->assertSame($canonique['moyenne_avec_assiduite'], $lignes[$actif->id]['moyenne_avec_assiduite']);
        $this->assertSame($canonique['note_assiduite'], $lignes[$actif->id]['note_assiduite']);
        $this->assertArrayNotHasKey('rang_canonique', $lignes[$inactif->id]);
        $this->assertSame($attendus[$inactif->id]['effective_total'], $lignes[$inactif->id]['moyenne']);
    }

    private function premierIdRendu(string $html): string
    {
        $this->assertSame(1, preg_match('/student-checkbox" type="checkbox" value="(\d+)"/', $html, $m));

        return $m[1];
    }

    private function unSuperAdmin(): User
    {
        Role::findOrCreate('superAdmin', 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = User::withoutEvents(fn () => User::factory()->create());
        $user->assignRole('superAdmin');

        return $user;
    }
}
