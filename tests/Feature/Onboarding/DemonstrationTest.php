<?php

namespace Tests\Feature\Onboarding;

use App\Domain\Assistant\Consommation\JournalDeConsommation;
use App\Domain\Assistant\Fournisseurs\EvenementModele;
use App\Domain\Assistant\Modeles\ModeleIa;
use App\Domain\Assistant\Routage\Decision;
use App\Domain\Assistant\Routage\Routeur;
use App\Http\Controllers\Onboarding\ReponseDemo;
use App\Models\User;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

class DemonstrationTest extends TestCase
{
    private function loginDemo(bool $admin): void
    {
        config(['app.tenant_code' => 'presentation', 'session.driver' => 'array']);
        $this->withoutMiddleware();
        view()->share('errors', new ViewErrorBag);
        $user = \Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes(['id' => 42]);
        $user->shouldReceive('hasRole')->with('superAdmin')->andReturn($admin);
        $this->actingAs($user);
    }

    public function test_dialogue_is_session_only_and_cannot_execute_tools(): void
    {
        $this->loginDemo(true);
        $model = new ModeleIa('demo', 'demo', 'test', 'demo', 'Demo', true, true, 'test', '');
        $decision = new Decision([$model], null, 'test');
        $this->mock(Routeur::class)->shouldReceive('decider')->once()->with('BTS', null)->andReturn($decision);
        $this->mock(JournalDeConsommation::class)->shouldReceive('enregistrer')->once()->andReturn([]);
        config(['assistant.adaptateurs.test' => 'demo.provider']);
        $this->app->instance('demo.provider', new class
        {
            private int $tentatives = 0;

            public function diffuser($query, $model, $stop): iterable
            {
                Assert::assertSame([], $query->outils);
                Assert::assertStringContainsString(\App\Domain\Assistant\Harnais\ReglesClasses::STRUCTURE, $query->systeme);
                Assert::assertSame([['role' => 'user', 'texte' => 'BTS']], $query->messages);
                if (++$this->tentatives === 1) {
                    yield EvenementModele::texte('{"texte":"réponse tronquée');

                    return;
                }
                yield EvenementModele::texte('{"texte":"Voici le BTS","champs":{"mode":"bts","role":"admin"}}');
            }
        });
        $this->postJson('/onboarding/demo/dialogue', ['message' => 'BTS', 'step' => 'mode', 'fields' => ['mode' => '']])
            ->assertOk()->assertExactJson(['texte' => 'Voici le BTS', 'champs' => ['mode' => 'bts']]);
        $this->assertNull(session('demo_nanan_42.mode'));
        $this->post('/onboarding/demo/mode', ['mode' => 'bts']);
        $this->get('/onboarding/demo')->assertSee('Voici le BTS')->assertSee('ast-integrated')->assertDontSee('ast-launcher');
        $this->post('/onboarding/demo/reset')->assertSessionMissing('demo_nanan_42');
    }

    public function test_seules_les_modifications_utiles_sont_proposees(): void
    {
        $champs = ['staff' => 'Secrétaire'];
        $reponse = ReponseDemo::adapter(['texte' => 'Cliquez sur Préremplir.', 'champs' => $champs], $champs, 'Confirme ma sélection.');
        $this->assertSame([], $reponse['champs']);
        $this->assertStringContainsString('Secrétaire', $reponse['texte']);
        $this->assertStringContainsString('Simuler l’invitation', $reponse['texte']);
        $this->assertStringNotContainsString('Préremplir', $reponse['texte']);
        $autre = ReponseDemo::adapter(['texte' => 'La fonction a été mise à jour en Comptable.', 'champs' => ['staff' => 'Comptable']], $champs, 'Change pour Comptable.');
        $this->assertStringContainsString('Je propose', $autre['texte']);
        $this->assertStringContainsString('inchangé', $autre['texte']);
        $this->assertSame(['staff' => 'Comptable'], $autre['champs']);
        foreach ([[], ['staff' => 'Comptable']] as $ancienneSuggestion) {
            $lecture = ReponseDemo::adapter([
                'texte' => 'Camille est Comptable.', 'champs' => $ancienneSuggestion,
            ], $champs, 'Je viens de changer le choix à la main. Quelle fonction est cochée maintenant et quelle est la suite ?');
            $this->assertSame([], $lecture['champs']);
            $this->assertStringContainsString('Secrétaire', $lecture['texte']);
            $this->assertStringNotContainsString('Comptable', $lecture['texte']);
        }
        $classe = ReponseDemo::adapter([
            'texte' => 'La mention est renseignée. Cliquez sur Préremplir.',
            'champs' => ['mention' => 'Informatique', 'places' => 40, 'classe' => 'L1', 'autre' => 'x'],
        ], ['mention' => 'Informatique', 'places' => '40', 'classe' => null], 'Ajoute la classe L1.');
        $this->assertSame(['texte' => 'La mention est renseignée.', 'champs' => ['classe' => 'L1']], $classe);
    }

    public function test_no_access_for_staff_or_other_tenants(): void
    {
        $this->loginDemo(false);
        $this->getJson('/onboarding/demo')->assertForbidden();
        $this->postJson('/onboarding/demo/dialogue')->assertForbidden();
        $this->loginDemo(true);
        config(['app.tenant_code' => 'other']);
        $this->postJson('/onboarding/demo/mode', ['mode' => 'bts'])->assertForbidden();
    }

    public function test_lmd_draft_resumes_and_both_optional_steps_can_be_skipped(): void
    {
        $this->loginDemo(true);
        $url = '/onboarding/demo';
        $this->post("$url/mode", ['mode' => 'lmd']);
        $input = ['branche' => 'lmd', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'domaine' => 'Sciences', 'code_domaine' => 'ST', 'mention' => 'Informatique', 'code_mention' => 'INFO',
            'niveau' => 'LMD-L1', 'classe' => 'Informatique L1', 'code_classe' => 'INFO-L1', 'places' => 30];
        $this->post("$url/brouillon", $input + ['quitter' => 1])->assertRedirect(route('esbtp.settings.index'));
        $this->get($url)->assertSee('Informatique L1')->assertDontSee('onboarding/academique/apercu');
        $this->post("$url/apercu", $input)->assertOk()->assertSee('Tronc commun');
        $this->post("$url/confirmer", ['ticket' => session('demo_nanan_42.ticket')])->assertRedirect();
        $this->post("$url/inscription");
        $this->post("$url/personnel", ['skip' => 1, 'staff' => 'Comptable']);
        $this->get($url)->assertSee('Reportée')->assertDontSee('Comptable');
        $this->post("$url/finish")->assertRedirect(route('dashboard'))->assertSessionMissing('demo_nanan_42');
    }

    public function test_bilan_mixte_et_ancien_json_tronque(): void
    {
        $this->loginDemo(true);
        $this->withSession(['demo_nanan_42' => [
            'mode' => 'mixte', 'step' => 'bilan', 'year' => ['annee' => '2026-2027'],
            'classes' => ['bts' => 'BTS Bâtiment 1A', 'lmd' => 'L1 Informatique'],
            'student' => 'L1 Informatique', 'staff' => 'Secrétaire',
            'dialogue' => [['role' => 'assistant', 'texte' => '{"texte":"TRONQUE']],
        ]])->get('/onboarding/demo')->assertOk()->assertDontSee('TRONQUE')
            ->assertSee('Vos deux classes sont prêtes')->assertSee('BTS Bâtiment 1A')
            ->assertSee('L1 Informatique')->assertSee('Awa Exemple')->assertSee('Camille Exemple');
    }

    public function test_demo_works_without_business_tables_or_real_assistant(): void
    {
        $this->loginDemo(true);
        $url = '/onboarding/demo';
        $this->get($url)->assertOk()->assertSee('BTS et LMD')->assertSee('ast-integrated')->assertDontSee('ast-launcher')->assertSee('ast-nanan')->assertDontSee('messageStream');
        $this->post("$url/mode", ['mode' => 'mixte'])->assertRedirect();
        $this->get("$url?branche=bts")->assertOk()->assertSee('demo/apercu');
        $input = ['branche' => 'bts', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'filiere' => 'Bâtiment', 'code_filiere' => 'BAT', 'niveau' => '1A', 'classe' => 'Bâtiment 1A', 'code_classe' => 'BAT-1A', 'places' => 25];
        $this->post("$url/apercu", $input)->assertOk()->assertSee('demo/confirmer');
        $this->post("$url/confirmer", ['ticket' => session('demo_nanan_42.ticket')])->assertRedirect();
        $this->get($url)->assertSee('Simuler l’inscription');
        $this->post("$url/apercu", $input)->assertOk()->assertSee('2026-2027 · Courante');
        $this->post("$url/inscription", ['student' => 1]);
        $this->get($url)->assertSee('Simuler l’invitation');
        $this->post("$url/personnel", ['staff' => 'Comptable']);
        $this->get($url)->assertSee('Bâtiment 1A')->assertSee('Comptable')->assertSee('À compléter');
        $this->post("$url/reset")->assertSessionMissing('demo_nanan_42');
    }
}
