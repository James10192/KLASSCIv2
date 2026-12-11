<?php

namespace Tests\Feature\Bts;

use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Feature\Bts\Concerns\MonteUneClasseBts;
use Tests\TestCase;

final class AcademicReferenceApprovalTest extends TestCase
{
    use MonteUneClasseBts, RefreshDatabase;

    private function acteurs(): array
    {
        $this->monterLaClasse();
        Role::findOrCreate('superAdmin', 'web');
        $maker = User::findOrFail(1);
        $maker->update(['is_active' => true]);
        $maker->assignRole('superAdmin');
        $checker = User::factory()->create(['is_active' => true]);
        $checker->assignRole('superAdmin');

        return [$maker, $checker];
    }

    private function reference(string $periode = 'semestre1'): int
    {
        $contenu = json_encode(['schema' => 1, 'subjects' => [['id' => 42, 'name' => 'Maths']],
            'regles_observees' => ['seuil' => 10, 'ponderation' => [1, 2]]], JSON_THROW_ON_ERROR);

        return DB::table('esbtp_academic_reference_versions')->insertGetId([
            'classe_id' => $this->classe->id, 'annee_universitaire_id' => $this->annee->id,
            'periode' => $periode, 'systeme' => 'BTS', 'version' => 1,
            'contenu' => $contenu, 'empreinte' => hash('sha256', $contenu),
            'motif' => 'Programme observé', 'capturee_le' => now(),
        ]);
    }

    public function test_separation_des_acteurs_et_reference_exacte(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference();
        $autre = $this->reference('semestre2');
        $service = app(AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $hash = $service->apercu($reference)['empreinte'];
        $id = $service->demander($reference, $hash, 'Validation du programme');
        $this->refus(409, fn () => $service->demander($reference, $hash, 'Demande en double'));
        $this->refus(403, fn () => $service->trancher($reference, $id, $hash, 'approved', 'Auto validation interdite'));
        $this->refus(409, fn () => $service->approuvee($reference, $this->classe->id, $this->annee->id, 'semestre1', 'BTS'));
        $this->actingAs($checker);
        $this->refus(404, fn () => $service->trancher($autre, $id, $hash, 'approved', 'Périmètre incorrect'));
        $service->trancher($reference, $id, $hash, 'approved', 'Vérification indépendante');
        $resultat = $service->approuvee($reference, $this->classe->id, $this->annee->id, 'semestre1', 'BTS');
        self::assertSame($id, $resultat['approval_id']);
        $this->refus(409, fn () => $service->approuvee($reference, $this->classe->id, $this->annee->id, 'semestre2', 'BTS'));
        $this->refus(409, fn () => $service->trancher($reference, $id, $hash, 'rejected', 'Décision déjà définitive'));
        $this->refus(409, fn () => $service->demander($reference, $hash, 'Nouvelle demande interdite'));
        $this->assertDatabaseHas('esbtp_academic_reference_approvals', [
            'id' => $id, 'requested_by' => $maker->id, 'decided_by' => $checker->id, 'status' => 'approved',
        ]);
    }

    public function test_empreinte_semantique_et_refus_peremption(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference();
        $service = app(AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $hash = $service->apercu($reference)['empreinte'];
        $id = $service->demander($reference, $hash, 'Validation du programme');
        $ligne = DB::table('esbtp_academic_reference_versions')->where('id', $reference);
        $ligne->update(['contenu' => '{"regles_observees":{"ponderation":[1,2],"seuil":10.0},"subjects":[{"name":"Maths","id":42}],"schema":1}']);
        self::assertSame($hash, $service->apercu($reference)['empreinte']);
        $ligne->update(['contenu' => '{"schema":1,"subjects":[{"id":42,"name":"Maths"}],"regles_observees":{"seuil":12,"ponderation":[1,2]}}']);
        $this->actingAs($checker);
        $this->refus(409, fn () => $service->trancher($reference, $id, $hash, 'approved', 'Vérification indépendante'));
        self::assertSame('pending', DB::table('esbtp_academic_reference_approvals')->where('id', $id)->value('status'));
        $nouvelleEmpreinte = $service->apercu($reference)['empreinte'];
        $this->refus(409, fn () => $service->trancher($reference, $id, $nouvelleEmpreinte, 'approved', 'Référence devenue différente'));
        $service->trancher($reference, $id, $nouvelleEmpreinte, 'rejected', 'Référence devenue différente');
        $this->assertDatabaseHas('esbtp_academic_reference_approvals', ['id' => $id, 'status' => 'rejected', 'empreinte' => $hash]);
    }

    public function test_refus_reprise_et_comptes_non_habilites(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference();
        $service = app(AcademicReferenceApprovals::class);
        $this->actingAs(User::factory()->create(['is_active' => true]));
        $this->refus(403, fn () => $service->apercu($reference));
        $this->actingAs($maker);
        $hash = $service->apercu($reference)['empreinte'];
        $id = $service->demander($reference, $hash, 'Validation du programme');
        $maker->update(['is_active' => false]);
        $this->actingAs($checker);
        $this->refus(409, fn () => $service->trancher($reference, $id, $hash, 'approved', 'Demandeur désactivé'));
        $service->trancher($reference, $id, $hash, 'rejected', 'Demandeur désactivé');
        $this->actingAs($maker);
        $this->refus(403, fn () => $service->demander($reference, $hash, 'Demandeur désactivé'));
        $maker->update(['is_active' => true]);
        $nouvelle = $service->demander($reference, $hash, 'Nouvelle justification');
        self::assertNotSame($id, $nouvelle);
        self::assertSame(2, DB::table('esbtp_academic_reference_approvals')->count());
    }

    public function test_endpoints_roles_separation_et_identites_non_fournies(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference();
        // Neutraliser uniquement les préconditions d'installation de la fixture,
        // jamais auth, rôle, ni le contrôle serveur des acteurs.
        $this->withoutMiddleware([
            \App\Http\Middleware\EnsureInstalled::class,
            \App\Http\Middleware\ForcePasswordChange::class,
            \App\Http\Middleware\PaywallMiddleware::class,
        ]);
        $url = route('esbtp.academic-references.approval.show', ['reference' => $reference]);
        $catalogue = route('esbtp.academic-references.catalogue', ['annee' => $this->annee->id]);
        $this->getJson($catalogue)->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_active' => true]))->getJson($url)->assertForbidden();
        $this->actingAs($maker);
        $this->getJson($catalogue)->assertOk()->assertJsonPath('references.0.id', $reference)->assertJsonMissingPath('references.0.contenu');
        $hash = $this->getJson($url)->assertOk()->json('empreinte');
        $id = $this->postJson($url, ['empreinte' => $hash, 'motif' => 'Validation du programme',
            'requested_by' => $checker->id])->assertCreated()->json('id');
        $decision = route('esbtp.academic-references.approval.decide', ['reference' => $reference, 'approval' => $id]);
        $payload = ['empreinte' => $hash, 'decision' => 'approved', 'motif' => 'Vérification indépendante', 'decided_by' => $checker->id];
        $this->postJson($decision, $payload)->assertForbidden();
        $this->actingAs($checker)->postJson($decision, $payload)->assertOk();
        $this->assertDatabaseHas('esbtp_academic_reference_approvals', ['id' => $id,
            'requested_by' => $maker->id, 'decided_by' => $checker->id, 'status' => 'approved']);
    }

    public function test_catalogue_borne_et_actions_selon_acteur(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference();
        $autre = $this->reference('semestre2');
        $service = app(AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $catalogue = $service->catalogue($this->annee->id, null, null);
        self::assertSame([$autre, $reference], $catalogue['references']->pluck('id')->map(fn ($id) => (int) $id)->all());
        self::assertNull($catalogue['suivant']);
        self::assertFalse(property_exists($catalogue['references']->first(), 'contenu'));
        self::assertSame([$reference], $service->catalogue($this->annee->id, null, $autre)['references']->pluck('id')->map(fn ($id) => (int) $id)->all());
        self::assertCount(0, $service->catalogue($this->annee->id + 999, null, null)['references']);
        $detail = $service->apercu($reference);
        self::assertTrue($detail['actions']['demander']);
        $id = $service->demander($reference, $detail['empreinte'], 'Validation du programme');
        self::assertFalse($service->apercu($reference)['actions']['approuver']);
        $this->actingAs($checker);
        self::assertTrue($service->apercu($reference)['actions']['approuver']);
        $service->trancher($reference, $id, $detail['empreinte'], 'approved', 'Vérification indépendante');
        self::assertFalse($service->apercu($reference)['actions']['demander']);
        self::assertSame('approved', $service->catalogue($this->annee->id, null, null)['references']->last()->statut);
    }

    public function test_politique_approuvee_verrouillee_et_preuve_exacte(): void
    {
        [$maker, $checker] = $this->acteurs();
        $reference = $this->reference('semestre2');
        $regles = ['conseil_bts' => [
            'niveau' => 1, 'source' => 'annual', 'inclure_s1_tronc_commun' => true,
            'mode' => 'threshold', 'seuil' => 10, 'texte_sous_seuil' => 'Redouble',
            'texte_au_seuil' => 'Admis', 'poids' => ['semester1' => 1, 'semester2' => 2],
        ]];
        $ligne = DB::table('esbtp_academic_reference_versions')->where('id', $reference);
        $contenu = ['schema' => 1, 'subjects' => [['id' => 42, 'name' => 'Maths']], 'regles_observees' => $regles];
        $ligne->update(['contenu' => json_encode($contenu, JSON_THROW_ON_ERROR)]);
        $service = app(AcademicReferenceApprovals::class);
        $this->actingAs($maker);
        $hash = $service->apercu($reference)['empreinte'];
        $id = $service->demander($reference, $hash, 'Validation du programme');
        $calcul = fn (int $approval, string $empreinte, string $periode = 'semestre2', string $usage = 'decision_bts')
            => DB::transaction(fn () => $service->politiquePourCalcul(
                $reference, $approval, $empreinte, $this->classe->id, $this->annee->id, $periode, $usage
            ));
        $this->refus(409, fn () => $calcul($id, $hash));
        $this->actingAs($checker);
        $service->trancher($reference, $id, $hash, 'approved', 'Vérification indépendante');
        $this->refus(409, fn () => $calcul($id + 999, $hash));
        $this->refus(409, fn () => $calcul($id, str_repeat('0', 64)));
        $this->refus(409, fn () => $calcul($id, $hash, 'semestre1'));
        $this->refus(409, fn () => $calcul($id, $hash, 'semestre2', 'jury_lmd'));

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $preuve = $calcul($id, $hash);
            $simulation = $preuve['politique']->simuler(0.0, 15.0, false);
            $lectures = collect(DB::getQueryLog())->filter(fn ($q) => str_starts_with(strtolower(ltrim($q['query'])), 'select'));
        } finally {
            DB::disableQueryLog();
        }
        self::assertCount(2, $lectures);
        self::assertSame($id, $preuve['approval_id']);
        self::assertSame($hash, $preuve['empreinte']);
        self::assertSame(10.0, $simulation['moyenne_annuelle']);
        self::assertSame('Admis', $simulation['conseil_automatique']);

        $contenu['regles_observees']['conseil_bts']['seuil'] = 12;
        $ligne->update(['contenu' => json_encode($contenu, JSON_THROW_ON_ERROR)]);
        $this->refus(409, fn () => $calcul($id, $hash));
        self::assertSame('approved', DB::table('esbtp_academic_reference_approvals')->where('id', $id)->value('status'));
    }

    private function refus(int $status, callable $action): void
    {
        try {
            $action();
            self::fail('Le refus HTTP '.$status.' était attendu.');
        } catch (HttpExceptionInterface $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }
}
