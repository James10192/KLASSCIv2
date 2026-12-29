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

    public function test_nouvelle_conversation_distingue_apercu_et_bilan_mixte(): void
    {
        $this->loginDemo(true);
        $decision = new Decision([new ModeleIa('demo', 'demo', 'test', 'demo', 'Demo', true, true, 'test', '')], null, 'test');
        $this->mock(Routeur::class)->shouldReceive('decider')->twice()->andReturn($decision);
        $this->mock(JournalDeConsommation::class)->shouldReceive('enregistrer')->twice()->andReturn([]);
        config(['assistant.adaptateurs.test' => 'demo.provider']);
        $this->app->instance('demo.provider', new class
        {
            public function diffuser($query, $model, $stop): iterable
            {
                Assert::assertCount(1, $query->messages);
                Assert::assertStringNotContainsString('secret-ticket', $query->systeme);
                $context = json_decode(substr($query->systeme, strrpos($query->systeme, "\n") + 1), true);
                Assert::assertSame(37, $context['formations confirmées']['bts']['places']);
                $review = $query->messages[0]['texte'] === 'Aperçu';
                Assert::assertSame($review, isset($context['récapitulatif à confirmer']));
                $lmd = $review ? $context['récapitulatif à confirmer'] : $context['formations confirmées']['lmd'];
                Assert::assertSame('CYB-L3', $lmd['code_classe']);
                Assert::assertSame('CYB', $lmd['code_parcours']);
                Assert::assertSame(29, $lmd['places']);
                yield EvenementModele::texte('{"texte":"Classe relue","champs":{}}');
            }
        });
        $this->withSession(['demo_nanan_42' => [
            'mode' => 'mixte', 'ticket' => 'secret-ticket', 'classes' => ['bts' => 'Logistique'],
            'formations' => ['bts' => ['classe' => 'Logistique', 'places' => 37]],
            'draft' => ['branche' => 'lmd', 'classe' => 'L3', 'code_classe' => 'CYB-L3', 'places' => 29, 'code_parcours' => 'CYB'],
        ]]);
        $this->postJson('/onboarding/demo/dialogue', ['nouveau' => true, 'step' => 'academique', 'recap' => true, 'message' => 'Aperçu'])->assertOk();
        $this->post('/onboarding/demo/confirmer', ['ticket' => 'secret-ticket'])->assertRedirect();
        $this->postJson('/onboarding/demo/dialogue', ['nouveau' => true, 'step' => 'bilan', 'message' => 'Bilan'])->assertOk();
    }

    public function test_lecture_sans_suggestion_et_saisie_explicite(): void
    {
        $valeurs = ['mode' => 'mixte', 'annee' => '2026-2027', 'debut' => '2026-09-01', 'fin' => '2027-07-01',
            'filiere' => 'Logistique', 'code_filiere' => 'LOG', 'domaine' => 'Sciences', 'code_domaine' => 'ST',
            'mention' => 'Informatique', 'code_mention' => 'INFO', 'parcours' => 'Réseaux', 'code_parcours' => 'RES',
            'niveau' => 'LMD-L3', 'classe' => 'L3 Réseaux', 'code_classe' => 'RES3', 'places' => '29', 'staff' => 'Comptable'];
        foreach ($valeurs as $cle => $valeur) {
            $formulaire = [$cle => null];
            $reponse = ['texte' => 'Voici votre choix.', 'champs' => [$cle => $valeur]];
            foreach (['Quel est le domaine saisi ici et quelle classe est déjà confirmée ?', 'Relis le formulaire', 'Que dois-je remplir ?', 'Fais le bilan sans rien modifier'] as $question) {
                $this->assertSame([], ReponseDemo::adapter($reponse, $formulaire, $question)['champs'], $cle);
            }
            $this->assertSame([$cle => $valeur], ReponseDemo::adapter($reponse, $formulaire, 'Peux-tu préremplir avec '.$valeur.' ?')['champs']);
            $reponse['champs'][$cle] = $cle;
            $this->assertSame([], ReponseDemo::adapter($reponse, $formulaire, 'Préremplis les champs.')['champs']);
        }
        $resultat = ReponseDemo::adapter(['texte' => 'Vérifiez le code_mention.', 'champs' => [
            'code_mention' => 'INFO', 'classe' => 'code_classe', 'places' => 'à compléter',
        ]], ['code_mention' => '', 'classe' => '', 'places' => ''], 'Ajoute INFO.');
        $this->assertSame(['texte' => 'Vérifiez le code de la mention.', 'champs' => ['code_mention' => 'INFO']], $resultat);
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
        $this->assertEquals($input, session('demo_nanan_42.formations.bts'));
        $this->get($url)->assertSee('Simuler l’inscription');
        $this->post("$url/apercu", $input)->assertOk()->assertSee('2026-2027 · Courante');
        $this->post("$url/inscription", ['student' => 1]);
        $this->get($url)->assertSee('Simuler l’invitation');
        $this->post("$url/personnel", ['staff' => 'Comptable']);
        $this->get($url)->assertSee('Bâtiment 1A')->assertSee('Comptable')->assertSee('À compléter');
        $this->post("$url/reset")->assertSessionMissing('demo_nanan_42');
    }
}
