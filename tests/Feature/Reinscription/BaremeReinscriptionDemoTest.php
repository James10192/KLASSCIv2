<?php

namespace Tests\Feature\Reinscription;

use App\Http\Controllers\ESBTPInscriptionApiController;
use App\Models\ESBTPFraisConfiguration;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\ESBTPInscriptionService;
use Database\Seeders\Demo\AcademicDemoData;
use Database\Seeders\Demo\FraisDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class BaremeReinscriptionDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_bareme_lmd_est_lu_par_parcours_et_les_montants_sont_masques_sans_droit(): void
    {
        $this->actingAs(User::factory()->create());
        $academic = (new AcademicDemoData)->run();
        $classe = $academic['classes']->firstWhere('name', 'L3 Génie Civil');
        $this->assertNotNull($classe->parcours_id);
        $frais = (new FraisDemoData)->run($academic);
        (new FraisDemoData)->run($academic);
        $this->assertSame(5, ESBTPFraisConfiguration::where('parcours_id', $classe->parcours_id)
            ->where('niveau_id', $classe->niveau_etude_id)->count());

        $voir = true;
        Gate::before(function ($user, $ability) use (&$voir) {
            return $ability === 'finances.etudiants.voir' ? $voir : null;
        });
        $request = Request::create('/', 'GET', [
            'annee_universitaire_id' => $academic['annee']->id,
            'statut_etablissement' => 'ancien',
            'affectation_status' => 'affecté',
        ]);
        $api = app(ESBTPInscriptionApiController::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $visible = $api->getFraisByClasse($classe->id, $request)->getData(true);
        $requetes = collect(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(1, $requetes->filter(fn ($q) => str_contains($q['query'], 'from `esbtp_frais_configurations`'))->count());
        $this->assertEquals(1015000, collect($visible['frais'])->where('is_mandatory', true)->sum('configured_amount'));
        $voir = false;
        $masque = $api->getFraisByClasse($classe->id, $request)->getData(true);
        $this->assertTrue($masque['hide_amounts']);
        foreach ($masque['frais'] as $ligne) {
            $this->assertNull($ligne['configured_amount']);
            $this->assertNull($ligne['default_amount']);
            $this->assertNull($ligne['category_default_amount']);
            $this->assertArrayNotHasKey('default_amount', $ligne['category']);
        }

        $inscription = ESBTPInscription::factory()->create([
            'classe_id' => $classe->id,
            'filiere_id' => $classe->filiere_id,
            'niveau_id' => $classe->niveau_etude_id,
            'annee_universitaire_id' => $academic['annee']->id,
            'statut_etablissement' => 'ancien',
        ]);
        $bibliotheque = $frais['categories']->firstWhere('code', 'BIBLIO');
        $service = app(ESBTPInscriptionService::class);
        $lignes = $service->generateFeesForInscription($inscription, [
            $bibliotheque->id => ['variant_id' => 'default', 'amount' => 1],
        ]);
        $service->saveGeneratedFeesAsSubscriptions($inscription, $lignes);
        $souscriptions = ESBTPFraisSubscription::where('inscription_id', $inscription->id)->get();
        $this->assertEquals(25000, $souscriptions->firstWhere('frais_category_id', $bibliotheque->id)->amount);
        $this->assertEquals(1040000, $souscriptions->sum('amount'));
    }
}
