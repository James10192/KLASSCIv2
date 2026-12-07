<?php

namespace Tests\Feature\Performance;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPInscription;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class RafraichissementInscriptionCompteursTest extends TestCase
{
    use DatabaseTransactions;

    public function test_rafraichissement_conserve_le_perimetre_et_regroupe_les_six_compteurs(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckInstalled::class,
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        foreach (['admin.access', 'inscriptions.view'] as $nom) {
            Permission::findOrCreate($nom, 'web');
        }
        $acteur = User::factory()->create();
        $acteur->givePermissionTo(['admin.access', 'inscriptions.view']);

        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        $autre = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        $inscription = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee->id,
            'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ]);
        ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee->id,
            'status' => 'en_attente', 'workflow_step' => 'documents_complets',
        ]);
        ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $autre->id,
            'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ]);
        $supprimee = ESBTPInscription::factory()->create([
            'annee_universitaire_id' => $annee->id,
            'status' => 'active', 'workflow_step' => 'etudiant_cree',
        ]);
        DB::table('esbtp_inscriptions')->where('id', $supprimee->id)->update(['deleted_at' => now()]);

        // Fixer l'année après les factories, qui peuvent créer d'autres années.
        ESBTPAnneeUniversitaire::query()->update(['is_current' => false]);
        ESBTPAnneeUniversitaire::whereKey($annee->id)->update(['is_current' => true]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->actingAs($acteur)->getJson(route('esbtp.inscriptions.refresh-ligne', $inscription));
            $queries = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $response->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('inscription_id', $inscription->id);
        $this->assertStringContainsString('data-inscription-id="'.$inscription->id.'"', $response->json('html'));
        $this->assertEquals([
            'total' => 2, 'actives' => 1, 'en_attente' => 1, 'non_validees' => 1,
            'annulees' => 0, 'terminees' => 0,
        ], $response->json('stats'));
        $compteurs = array_filter($queries, static fn (array $q): bool =>
            str_contains(strtolower($q['query']), 'count(*) as total')
            && str_contains(strtolower($q['query']), 'esbtp_inscriptions'));
        $this->assertCount(1, $compteurs);
    }
}
