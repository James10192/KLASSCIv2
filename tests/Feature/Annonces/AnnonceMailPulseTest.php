<?php

namespace Tests\Feature\Annonces;

use App\Jobs\Annonces\DiffuserAnnonceParCourriel;
use App\Jobs\Annonces\EnvoyerAnnonceCourriel;
use App\Models\ESBTPAnnonce;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Services\Annonces\CiblageCourrielsAnnonce;
use App\Mail\Transport\CadenceMailPulse;
use App\Services\MailPulse\MailPulseClient;
use App\Services\MailPulse\MailPulseStatutsMessages;
use App\Services\Annonces\SynchroniserCourrielsAnnonce;
use App\Services\MailPulse\MailPulseResult;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class AnnonceMailPulseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['app.tenant_code' => 'presentation', 'queue.default' => 'database']);
    }

    private function annonce(string $type = 'general', bool $courriel = true): ESBTPAnnonce
    {
        return ESBTPAnnonce::create([
            'titre' => 'Annonce test',
            'contenu' => 'Informations importantes pour les étudiants.',
            'type' => $type,
            'priorite' => 0,
            'date_publication' => now(),
            'date_expiration' => now()->addDay(),
            'is_published' => true,
            'email_notification_enabled' => $courriel,
        ]);
    }

    public function test_journal_tentatives_conserve_identites_et_evenements_apres_suppression(): void
    {
        Bus::fake();
        $annonce = $this->annonce();
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'journal@example.test',
            'status' => 'failed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = \App\Services\Annonces\ReferenceCourrielAnnonce::class;
        $v3 = $reference::tentative('presentation', $annonce->id, $delivery, 2);
        $this->assertNotNull($v3);
        $this->assertNull($reference::tentative('default', $annonce->id, $delivery, 2));
        $this->assertNull($reference::tentative('presentation', $annonce->id, $delivery, 1));
        $this->assertNull($reference::tentative('presentation', $annonce->id, $delivery, 9007199254740992));
        $this->assertSame(['annonce_id' => $annonce->id, 'livraison_id' => $delivery, 'tentative' => 2],
            $reference::extraireTentative($v3, 'presentation'));

        $row = [
            'annonce_id' => $annonce->id, 'delivery_id' => $delivery,
            'live_annonce_id' => $annonce->id, 'live_delivery_id' => $delivery,
            'attempt_number' => 2, 'external_reference' => $v3,
            'previous_reference' => $reference::nouvelle('presentation', $annonce->id, $delivery),
            'recipient_fingerprint' => str_repeat('a', 64), 'status' => 'queued',
            'proof_code' => 'email_sender_not_configured', 'proof_checked_at' => now(),
            'request_token' => 'f26eec0d-a2c0-4f47-9af0-3c67985c2784',
            'created_at' => now(), 'updated_at' => now(),
        ];
        $attempt = DB::table('esbtp_annonce_email_attempts')->insertGetId($row);
        $event = [
            'attempt_id' => $attempt, 'event' => 'requested',
            'provider_event_id' => 'evt-journal-1', 'created_at' => now(),
        ];
        DB::table('esbtp_annonce_email_attempt_events')->insert($event);
        foreach ([
            ['esbtp_annonce_email_attempts', array_replace($row, [
                'external_reference' => $v3.'-duplicate',
                'request_token' => '40a26164-c3c6-470f-99d7-b79fafb1e718',
            ])],
            ['esbtp_annonce_email_attempts', array_replace($row, [
                'external_reference' => $reference::tentative('presentation', $annonce->id, $delivery, 3),
                'attempt_number' => 3,
            ])],
            ['esbtp_annonce_email_attempt_events', $event],
        ] as [$table, $duplicate]) {
            try {
                DB::transaction(fn () => DB::table($table)->insert($duplicate));
                $this->fail('Une identité ou un événement dupliqué a été accepté.');
            } catch (\Illuminate\Database\QueryException $exception) {
                $this->assertSame('23000', (string) $exception->getCode());
            }
        }

        $annonce->delete();
        $this->assertSoftDeleted('esbtp_annonces', ['id' => $annonce->id]);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', [
            'id' => $attempt, 'live_annonce_id' => $annonce->id, 'live_delivery_id' => $delivery,
        ]);

        $annonce->forceDelete();
        $this->assertDatabaseMissing('esbtp_annonce_email_deliveries', ['id' => $delivery]);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', [
            'id' => $attempt, 'annonce_id' => $annonce->id, 'delivery_id' => $delivery,
            'live_annonce_id' => null, 'live_delivery_id' => null, 'external_reference' => $v3,
        ]);
        $this->assertDatabaseHas('esbtp_annonce_email_attempt_events', [
            'attempt_id' => $attempt, 'provider_event_id' => 'evt-journal-1',
        ]);
        try {
            DB::transaction(fn () => DB::table('esbtp_annonce_email_attempts')->where('id', $attempt)->delete());
            $this->fail('La suppression accidentelle de la tentative et de son journal doit être refusée.');
        } catch (\Illuminate\Database\QueryException $exception) {
            $this->assertSame('23000', (string) $exception->getCode());
        }
        $this->assertSame(1, DB::table('esbtp_annonce_email_attempt_events')->count());
        Bus::assertNothingDispatched();
    }

    public function test_historique_operateur_pagine_sans_reseau_ni_identifiants_sensibles(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        Bus::fake();
        $annonce = $this->annonce();
        $autre = $this->annonce();
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'history@example.test',
            'status' => 'failed', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attempt = DB::table('esbtp_annonce_email_attempts')->insertGetId([
            'annonce_id' => $annonce->id, 'delivery_id' => $delivery,
            'live_annonce_id' => $annonce->id, 'live_delivery_id' => $delivery,
            'attempt_number' => 2, 'status' => 'reserved', 'external_reference' => 'private-ref',
            'recipient_fingerprint' => str_repeat('a', 64), 'provider_message_id' => 'private-provider',
            'request_token' => 'f26eec0d-a2c0-4f47-9af0-3c67985c2784',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        for ($i = 0; $i < 26; $i++) {
            DB::table('esbtp_annonce_email_attempt_events')->insert([
                'attempt_id' => $attempt, 'event' => 'reserved', 'provider_event_id' => 'private-event-'.$i,
                'actor_id' => 42, 'created_at' => now(),
            ]);
        }
        $operator = \App\Models\User::factory()->create();
        $operator->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('annonces.email_retry', 'web'));
        $controller = app(\App\Http\Controllers\AnnonceRelanceCourrielController::class);
        $request = \Illuminate\Http\Request::create('/', 'GET');
        $this->actingAs(\App\Models\User::factory()->create());
        try {
            $controller->historique($request, $annonce, $delivery);
            $this->fail('Historique sans droit.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            $this->assertTrue(true);
        }
        $this->actingAs($operator);
        config(['services.mailpulse.announcement_retry_operator_enabled' => false]);
        try {
            $controller->historique($request, $annonce, $delivery);
            $this->fail('Historique désactivé.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        config(['services.mailpulse.announcement_retry_operator_enabled' => true]);
        foreach (['historique', 'evenements'] as $nom) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('esbtp.annonces.courriels.'.$nom);
            $this->assertContains('can:annonces.email_retry', $route->gatherMiddleware());
            $this->assertContains('auth', $route->gatherMiddleware());
        }
        $history = $controller->historique($request, $annonce, $delivery);
        $this->assertStringContainsString('no-store', $history->headers->get('Cache-Control'));
        $this->assertSame(2, (int) $history->getData(true)['tentatives'][0]['attempt_number']);
        $this->assertTrue($history->getData(true)['journal_partiel']);
        $this->assertStringNotContainsString('private-', $history->getContent());
        $this->assertStringNotContainsString('recipient_fingerprint', $history->getContent());
        $first = $controller->evenements($request, $annonce, $delivery, $attempt);
        $page = $first->getData(true);
        $this->assertCount(25, $page['evenements']);
        $this->assertNotNull($page['apres']);
        $this->assertStringNotContainsString('private-', $first->getContent());
        $this->assertStringNotContainsString('actor_id', $first->getContent());
        $next = $controller->evenements(\Illuminate\Http\Request::create('/', 'GET', ['apres' => $page['apres']]), $annonce, $delivery, $attempt)->getData(true);
        $this->assertCount(1, $next['evenements']);
        $this->assertNull($next['apres']);
        $this->assertGreaterThan($page['apres'], $next['evenements'][0]['id']);
        foreach ([[$autre, $attempt], [$annonce, $attempt + 1]] as [$campagne, $id]) {
            try {
                $controller->evenements($request, $campagne, $delivery, $id);
                $this->fail('Journal hors périmètre.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 26);
        Bus::assertNothingDispatched();
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_reservation_v3_atomique_sans_job_et_sans_mutation_parent(): void
    {
        Bus::fake();
        $annonce = $this->annonce();
        $email = 'reservation@etudiants-ecole.ci';
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => $email,
            'status' => 'failed', 'error_code' => 'email_sender_not_configured',
            'mailpulse_message_id' => 'mp-reservation',
            'provider_failed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $delivery);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['mailpulse_request_id' => $reference]);
        $avant = DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first();
        $token = 'f26eec0d-a2c0-4f47-9af0-3c67985c2784';
        $autre = '40a26164-c3c6-470f-99d7-b79fafb1e718';
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $service = new \App\Services\Annonces\RelanceCourrielsAnnonce($reader);
        config([
            'services.mailpulse.announcement_retry_reservation_enabled' => false,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('k', 32)),
        ]);
        $this->assertSame('unavailable', $service->reserver($annonce->id, $delivery, 42, $token));
        config(['services.mailpulse.announcement_retry_reservation_enabled' => true]);
        $preuve = [
            'id' => 'mp-reservation', 'recipient' => $email, 'status' => 'failed',
            'error_code' => 'email_sender_not_configured', 'pre_dispatch_failure' => true,
        ];
        $reader->shouldReceive('lireParReference')->with($reference, 'presentation')->times(3)
            ->andReturnUsing(
                fn () => array_replace($preuve, ['pre_dispatch_failure' => null]),
                function () use ($delivery, $preuve) {
                    DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['email' => 'changed@etudiants-ecole.ci']);
                    return $preuve;
                },
                fn () => $preuve
            );
        $this->assertSame('ineligible', $service->reserver($annonce->id, $delivery, 42, $token));
        $this->assertSame('changed', $service->reserver($annonce->id, $delivery, 42, $token));
        $this->assertDatabaseCount('esbtp_annonce_email_attempts', 0);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['email' => $email]);
        $this->assertSame('reserved', $service->reserver($annonce->id, $delivery, 42, $token));
        $this->assertSame('duplicate', $service->reserver($annonce->id, $delivery, 42, $token));
        $this->assertSame('ineligible', $service->reserver($annonce->id, $delivery, 43, $autre));
        $this->assertDatabaseCount('esbtp_annonce_email_attempts', 2);
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 2);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', [
            'delivery_id' => $delivery, 'attempt_number' => 1, 'status' => 'failed',
            'external_reference' => $reference, 'proof_code' => 'email_sender_not_configured',
        ]);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', [
            'delivery_id' => $delivery, 'attempt_number' => 2, 'status' => 'reserved',
            'recipient_key_id' => 'test-key', 'request_token' => $token,
            'recipient_fingerprint' => hash_hmac('sha256', implode("\0", ['announcement-email-v1', 'presentation', $annonce->id, $delivery, $email]), str_repeat('k', 32)),
        ]);
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first());
        Bus::assertNothingDispatched();
    }

    public function test_producteur_v3_file_sql_et_journal_atomiques_sans_transport(): void
    {
        // Real database queue, no Bus/Queue fake and no worker execution.
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $annonce = $this->annonce();
        $email = 'producer-v3@etudiants-ecole.ci';
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => $email, 'status' => 'failed',
            'error_code' => 'email_sender_not_configured', 'mailpulse_message_id' => 'mp-producer',
            'provider_failed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $v2 = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $delivery);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['mailpulse_request_id' => $v2]);
        $avant = DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first();
        config([
            'services.mailpulse.announcement_retry_reservation_enabled' => true,
            'services.mailpulse.announcement_retry_dispatch_enabled' => true,
            'services.mailpulse.announcement_retry_reconcile_enabled' => true,
            'services.mailpulse.announcement_retry_enqueue_enabled' => false,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('k', 32)),
            'queue.connections.database.after_commit' => false,
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->with($v2, 'presentation')->twice()->andReturn([
            'id' => 'mp-producer', 'recipient' => $email, 'status' => 'failed',
            'error_code' => 'email_sender_not_configured', 'pre_dispatch_failure' => true,
        ]);
        $service = new \App\Services\Annonces\RelanceCourrielsAnnonce($reader);
        $token = 'f26eec0d-a2c0-4f47-9af0-3c67985c2784';
        $this->assertSame('unavailable', $service->programmer($annonce->id, $delivery, 42, $token));
        config(['services.mailpulse.announcement_retry_enqueue_enabled' => true, 'queue.connections.database.after_commit' => true]);
        $this->assertSame('unavailable', $service->programmer($annonce->id, $delivery, 42, $token));
        config(['queue.connections.database.after_commit' => false, 'queue.connections.database.connection' => 'other']);
        $this->assertSame('unavailable', $service->programmer($annonce->id, $delivery, 42, $token));
        config(['queue.connections.database.connection' => null]);
        $nbJobs = DB::table('jobs')->count();
        DB::beginTransaction();
        try {
            $this->assertSame('reserved', $service->programmer($annonce->id, $delivery, 42, $token));
            $this->assertDatabaseCount('esbtp_annonce_email_attempts', 2);
            $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 3);
            $this->assertDatabaseCount('jobs', $nbJobs + 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('esbtp_annonce_email_attempts', 0);
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 0);
        $this->assertDatabaseCount('jobs', $nbJobs);
        $this->assertSame('reserved', $service->programmer($annonce->id, $delivery, 42, $token));
        $this->assertSame('duplicate', $service->programmer($annonce->id, $delivery, 42, strtoupper($token)));
        $this->assertDatabaseCount('jobs', $nbJobs + 1);
        $id = DB::table('esbtp_annonce_email_attempts')->where('delivery_id', $delivery)->where('attempt_number', 2)->value('id');
        $this->assertDatabaseHas('esbtp_annonce_email_attempt_events', ['attempt_id' => $id, 'event' => 'enqueued', 'actor_id' => 42]);
        $payload = json_decode(DB::table('jobs')->where('queue', 'annonces')->orderByDesc('id')->value('payload'), true);
        $this->assertSame(\App\Jobs\Annonces\EnvoyerTentativeAnnonceCourriel::class, $payload['displayName']);
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first());
        // A still queued job is not proof of submission; recover the local
        // reservation once, fencing the old generation instead of scanning jobs.
        $this->assertSame('ineligible', $service->recuperer($annonce->id, $delivery, $id, 42));
        DB::table('esbtp_annonce_email_attempts')->where('id', $id)->update(['updated_at' => now()->subHours(3)]);
        $this->assertSame('ineligible', $service->recuperer($annonce->id, $delivery, $id, 43));
        DB::beginTransaction();
        try {
            $this->assertSame('recovered', $service->recuperer($annonce->id, $delivery, $id, 42));
            $this->assertDatabaseCount('jobs', $nbJobs + 2);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('jobs', $nbJobs + 1);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'queue_generation' => 1, 'status' => 'reserved']);
        $this->assertSame('recovered', $service->recuperer($annonce->id, $delivery, $id, 42));
        $this->assertSame('ineligible', $service->recuperer($annonce->id, $delivery, $id, 42));
        $this->assertDatabaseCount('jobs', $nbJobs + 2);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'queue_generation' => 2, 'status' => 'reserved']);
        $this->assertDatabaseHas('esbtp_annonce_email_attempt_events', ['attempt_id' => $id, 'event' => 'recovery_enqueued', 'actor_id' => 42]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldNotReceive('getSetting');
        $client->shouldNotReceive('sendEmailMessage');
        (new \App\Jobs\Annonces\EnvoyerTentativeAnnonceCourriel($id, 1))->handle($client, new CadenceMailPulse, $reader);
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first());
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_operateur_relance_droit_dedie_diagnostic_local_et_quota(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $annonce = $this->annonce();
        $autreAnnonce = $this->annonce();
        $registry = app(\App\Services\PermissionRegistry::class);
        $this->assertTrue($registry->isCanonical('annonces.email_retry'));
        $permission = \Spatie\Permission\Models\Permission::findOrCreate('annonces.email_retry', 'web');
        $lecteur = \App\Models\User::factory()->create();
        $lecteur->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('annonces.view', 'web'));
        $operateur = \App\Models\User::factory()->create();
        $operateur->givePermissionTo($permission);
        foreach (['diagnostic-relance', 'relance', 'recuperer', 'relances'] as $nom) {
            $route = \Illuminate\Support\Facades\Route::getRoutes()->getByName('esbtp.annonces.courriels.'.$nom);
            $this->assertNotNull($route);
            $this->assertContains('can:annonces.email_retry', $route->gatherMiddleware());
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('web', $route->gatherMiddleware());
        }
        config([
            'services.mailpulse.announcement_retry_operator_enabled' => false,
            'services.mailpulse.announcement_retry_reservation_enabled' => true,
            'services.mailpulse.announcement_retry_dispatch_enabled' => true,
            'services.mailpulse.announcement_retry_reconcile_enabled' => true,
            'services.mailpulse.announcement_retry_enqueue_enabled' => true,
            'services.mailpulse.announcement_retry_campaign_hourly_limit' => 1,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('k', 32)),
            'queue.connections.database.after_commit' => false,
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $ids = [];
        foreach (['first', 'second'] as $nom) {
            $email = $nom.'-operator@etudiants-ecole.ci';
            $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => $email, 'status' => 'failed',
                'error_code' => 'email_sender_not_configured', 'mailpulse_message_id' => 'mp-'.$nom,
                'provider_failed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ref = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $id);
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update(['mailpulse_request_id' => $ref]);
            $reader->shouldReceive('lireParReference')->with($ref, 'presentation')->once()->andReturn([
                'id' => 'mp-'.$nom, 'recipient' => $email, 'status' => 'failed',
                'error_code' => 'email_sender_not_configured', 'pre_dispatch_failure' => true,
            ]);
            $ids[] = $id;
        }
        $service = new \App\Services\Annonces\RelanceCourrielsAnnonce($reader);
        $controller = app(\App\Http\Controllers\AnnonceRelanceCourrielController::class);
        $this->actingAs($lecteur);
        try {
            $controller->diagnostic($annonce, $ids[0], $service);
            $this->fail('Permission de lecture insuffisante.');
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            $this->assertFalse($lecteur->can('annonces.email_retry'));
        }
        $this->actingAs($operateur);
        $request = \Illuminate\Http\Request::create('/', 'POST', ['request_token' => 'f26eec0d-a2c0-4f47-9af0-3c67985c2784', 'confirmation' => true]);
        $request->setUserResolver(fn () => $operateur);
        $diagnostic = $controller->diagnostic($annonce, $ids[0], $service)->getData(true);
        $this->assertTrue($diagnostic['candidat_local']);
        $this->assertFalse($diagnostic['preuve_fournisseur_verifiee']);
        $this->assertFalse($diagnostic['service_disponible']);
        $this->assertSame(503, $controller->relancer($request, $annonce, $ids[0], $service)->getStatusCode());
        config(['services.mailpulse.announcement_retry_operator_enabled' => true]);
        try {
            $controller->diagnostic($autreAnnonce, $ids[0], $service);
            $this->fail('Livraison étrangère à la campagne.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $jobs = DB::table('jobs')->count();
        $lot = [
            ['id' => $ids[0], 'request_token' => $request->input('request_token')],
            ['id' => $ids[1], 'request_token' => '40a26164-c3c6-470f-99d7-b79fafb1e718'],
        ];
        $lotRequest = function (array $items) use ($operateur) {
            $r = \Illuminate\Http\Request::create('/', 'POST', ['confirmation' => true, 'livraisons' => $items]);
            $r->setUserResolver(fn () => $operateur);
            return $r;
        };
        $this->assertSame(503, $controller->relancerLot($lotRequest($lot), $annonce, $service)->getStatusCode());
        config(['services.mailpulse.announcement_retry_batch_enabled' => true]);
        try {
            $controller->relancerLot($lotRequest($lot), $autreAnnonce, $service);
            $this->fail('Lot hors campagne.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        foreach ([[$lot[0], $lot[0]], [$lot[0], $lot[1], $lot[0]]] as $invalid) {
            try {
                $controller->relancerLot($lotRequest($invalid), $annonce, $service);
                $this->fail('Lot invalide.');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertDatabaseCount('jobs', $jobs);
        $reponse = $controller->relancerLot($lotRequest($lot), $annonce, $service);
        $this->assertSame(200, $reponse->getStatusCode());
        $this->assertSame([
            'resultats' => [
                ['livraison_id' => $ids[0], 'resultat' => 'reserved'],
                ['livraison_id' => $ids[1], 'resultat' => 'quota'],
            ],
            'emission_confirmee' => false,
        ], $reponse->getData(true));
        $this->assertSame(200, $controller->relancer($request, $annonce, $ids[0], $service)->getStatusCode());
        $this->assertDatabaseCount('jobs', $jobs + 1);
        $this->assertDatabaseCount('esbtp_annonce_email_attempts', 2);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_worker_v3_frontiere_atomique_et_aucune_reemission_apres_429(): void
    {
        Bus::fake();
        $annonce = $this->annonce();
        $email = 'worker-v3@etudiants-ecole.ci';
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => $email, 'status' => 'failed',
            'error_code' => 'email_sender_not_configured', 'mailpulse_message_id' => 'mp-old',
            'provider_failed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $v2 = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $delivery);
        $v3 = \App\Services\Annonces\ReferenceCourrielAnnonce::tentative('presentation', $annonce->id, $delivery, 2);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['mailpulse_request_id' => $v2]);
        config([
            'services.mailpulse.announcement_retry_reservation_enabled' => true,
            'services.mailpulse.announcement_retry_dispatch_enabled' => false,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('k', 32)),
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $preuve = ['id' => 'mp-old', 'recipient' => $email, 'status' => 'failed',
            'error_code' => 'email_sender_not_configured', 'pre_dispatch_failure' => true];
        $reader->shouldReceive('lireParReference')->with($v2, 'presentation')->times(3)
            ->andReturn($preuve, array_replace($preuve, ['pre_dispatch_failure' => false]), $preuve);
        $service = new \App\Services\Annonces\RelanceCourrielsAnnonce($reader);
        $this->assertSame('reserved', $service->reserver($annonce->id, $delivery, 42, 'f26eec0d-a2c0-4f47-9af0-3c67985c2784'));
        $id = DB::table('esbtp_annonce_email_attempts')->where('delivery_id', $delivery)->where('attempt_number', 2)->value('id');
        $job = new \App\Jobs\Annonces\EnvoyerTentativeAnnonceCourriel($id);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->times(4)->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()->withArgs(function ($charge, $ref) use ($id, $delivery, $email, $v2, $v3) {
            $this->assertSame($v3, $ref);
            $this->assertSame($v3, $charge['metadata']['external_reference']);
            $this->assertSame($v2, $charge['metadata']['retry_of']);
            $this->assertSame($email, $charge['recipient']['value']);
            $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'awaiting_dispatch']);
            $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
                'id' => $delivery, 'mailpulse_request_id' => $v3, 'status' => 'awaiting_dispatch',
                'mailpulse_message_id' => null, 'provider_failed_at' => null,
            ]);
            $this->assertDatabaseHas('esbtp_annonce_email_attempt_events', ['attempt_id' => $id, 'event' => 'dispatch_boundary']);
            return true;
        })->andReturn(new MailPulseResult(false, 'rate_limited', 429, 'http-429'));
        $job->handle($client, new CadenceMailPulse, $reader); // disabled
        config([
            'services.mailpulse.announcement_attempt_previous_keys' => json_encode(['test-key' => base64_encode(str_repeat('k', 32))]),
            'services.mailpulse.announcement_attempt_key_id' => 'rotated',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('n', 32)),
            'services.mailpulse.announcement_retry_dispatch_enabled' => true,
        ]);
        $job->handle($client, new CadenceMailPulse, $reader); // negative proof
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'reserved']);
        $job->handle($client, new CadenceMailPulse, $reader); // fresh proof, one simulated POST
        $job->handle($client, new CadenceMailPulse, $reader); // no second POST
        $job->failed(new \RuntimeException('late callback'));
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'awaiting_dispatch']);
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 3);

        $reconciler = new \App\Services\Annonces\RapprocherTentativeAnnonceCourriel($reader);
        $sent = ['id' => 'mp-v3', 'recipient' => $email, 'status' => 'sent', 'delivery_delays' => []];
        $delay = array_replace($sent, ['delivery_delays' => [['occurred_at' => '2026-12-10T13:00:00Z']]]);
        $delivered = array_replace($sent, ['status' => 'delivered', 'delivered_at' => '2026-12-10T14:00:00Z']);
        $reader->shouldReceive('lireParReference')->with($v3, 'presentation')->times(8)
            ->andReturnUsing(
                fn () => 'introuvable',
                fn () => array_replace($sent, ['recipient' => 'wrong@etudiants-ecole.ci']),
                function () use ($delivery, $sent) {
                    DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['attempts' => 99]);
                    return $sent;
                },
                fn () => $sent,
                fn () => $delay,
                fn () => $sent,
                fn () => array_replace($delivered, ['delivered_at' => 'tomorrow']),
                fn () => $delivered
            );
        $this->assertSame('introuvable', $reconciler->rapprocher($id));
        $this->assertSame('invalid', $reconciler->rapprocher($id));
        $this->assertSame('conflict', $reconciler->rapprocher($id));
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 3);
        $this->assertSame('changed', $reconciler->rapprocher($id));
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'submitted', 'provider_message_id' => 'mp-v3']);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', ['id' => $delivery, 'status' => 'submitted', 'mailpulse_message_id' => 'mp-v3']);
        $this->assertSame('changed', $reconciler->rapprocher($id));
        $this->assertSame('unchanged', $reconciler->rapprocher($id));
        $this->assertSame('invalid', $reconciler->rapprocher($id));
        $this->assertSame('changed', $reconciler->rapprocher($id));
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'delivered']);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', ['id' => $delivery, 'status' => 'delivered']);
        $this->assertSame('invalid', $reconciler->rapprocher($id)); // terminal: no GET
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 6);
        Bus::assertNothingDispatched();
    }

    public function test_rapprochement_v3_par_lots_partage_budget_et_ne_rejoue_pas_404(): void
    {
        Bus::fake();
        $annonce = $this->annonce();
        $key = str_repeat('k', 32);
        config([
            'services.mailpulse.announcement_retry_reconcile_enabled' => false,
            'services.mailpulse.announcement_retry_reservation_enabled' => false,
            'services.mailpulse.announcement_retry_dispatch_enabled' => false,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode($key),
        ]);
        $historique = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'ancien-lot@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now()->subDay(), 'updated_at' => now()->subHour(),
        ]);
        $histRef = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $historique);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $historique)->update(['mailpulse_request_id' => $histRef]);
        $ids = $refs = $livraisons = [];
        foreach (['a', 'b', 'c'] as $nom) {
            $email = 'lot-v3-'.$nom.'@etudiants-ecole.ci';
            $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => $email, 'status' => 'awaiting_dispatch',
                'error_code' => 'submission_outcome_unknown', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $livraisons[$nom] = $delivery;
            $ref = $refs[$nom] = \App\Services\Annonces\ReferenceCourrielAnnonce::tentative('presentation', $annonce->id, $delivery, 2);
            DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['mailpulse_request_id' => $ref]);
            $ids[$nom] = DB::table('esbtp_annonce_email_attempts')->insertGetId([
                'annonce_id' => $annonce->id, 'delivery_id' => $delivery,
                'live_annonce_id' => $annonce->id, 'live_delivery_id' => $delivery,
                'attempt_number' => 2, 'external_reference' => $ref, 'status' => 'awaiting_dispatch',
                'recipient_key_id' => 'test-key',
                'recipient_fingerprint' => \App\Services\Annonces\RelanceCourrielsAnnonce::empreinte('presentation', $annonce->id, $delivery, $email, $key),
                'dispatch_started_at' => now(), 'reconcile_due_at' => now()->subMinute(),
                'error_code' => 'submission_outcome_unknown', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->with($histRef, 'presentation')->once()->andReturn('introuvable');
        $reader->shouldReceive('lireParReference')->with($refs['a'], 'presentation')->once()->andReturn('introuvable');
        $reader->shouldReceive('lireParReference')->with($refs['b'], 'presentation')->once()->andReturn([
            'id' => 'mp-failed-v3', 'recipient' => 'lot-v3-b@etudiants-ecole.ci', 'status' => 'failed',
            'error_code' => 'email_bounced', 'pre_dispatch_failure' => false,
        ]);
        $reader->shouldReceive('lireParReference')->with($refs['c'], 'presentation')->once()->andReturn('rate_limited');
        $service = new SynchroniserCourrielsAnnonce($reader);
        $this->assertArrayNotHasKey('v3_examines', $service->synchroniser(1));
        config(['services.mailpulse.announcement_retry_reconcile_enabled' => true]);
        $v3 = new \App\Services\Annonces\RapprocherTentativeAnnonceCourriel($reader);
        $ancienCandidat = $v3->candidats(1)->first();
        $bilan = $service->synchroniser(2);
        $this->assertSame(2, $bilan['v3_examines']);
        $this->assertSame(1, $bilan['v3_sans_preuve']);
        $this->assertSame(1, $bilan['v3_modifies']);
        $this->assertSame('conflict', $v3->rapprocherPlanifie($ancienCandidat));
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $ids['a'], 'status' => 'awaiting_dispatch', 'provider_message_id' => null]);
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $ids['b'], 'status' => 'failed', 'error_code' => 'email_bounced', 'reconcile_due_at' => null, 'proof_code' => null]);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', ['id' => $livraisons['b'], 'status' => 'failed', 'error_code' => 'email_bounced', 'mailpulse_message_id' => 'mp-failed-v3']);
        $this->assertTrue(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee('lot-v3-b@etudiants-ecole.ci'));
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 1);
        $bilan = $service->synchroniser(3);
        $this->assertSame('rate_limited', $bilan['bloque']);
        $this->assertSame(1, $bilan['v3_examines']);
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 1);
        Bus::assertNothingDispatched();
    }

    public function test_registre_cles_annonces_borne_et_preuve_recente(): void
    {
        $classe = \App\Services\Annonces\ClesTentativesAnnonce::class;
        $old = base64_encode(str_repeat('a', 32));
        $new = base64_encode(str_repeat('b', 32));
        config([
            'services.mailpulse.announcement_attempt_key_id' => 'v2',
            'services.mailpulse.announcement_attempt_key' => $new,
            'services.mailpulse.announcement_attempt_previous_keys' => json_encode(['v1' => $old]),
        ]);
        $this->assertSame(['id' => 'v2', 'key' => str_repeat('b', 32)], $classe::active());
        $this->assertSame(str_repeat('a', 32), $classe::pourVersion('v1'));
        $this->assertNull($classe::pourVersion('unknown'));
        foreach (['[]', '{"V2":"'.$old.'"}', '{"v1":"bad"}', '{"v1":"'.$new.'"}', json_encode(array_fill_keys(['a','b','c','d','e'], $old))] as $invalid) {
            config(['services.mailpulse.announcement_attempt_previous_keys' => $invalid]);
            $this->assertNull($classe::registre());
        }
        $this->assertTrue(\App\Services\Annonces\RelanceCourrielsAnnonce::preuveRecente(hrtime(true)));
        $this->assertFalse(\App\Services\Annonces\RelanceCourrielsAnnonce::preuveRecente(hrtime(true) - 31_000_000_000));
        $this->assertFalse(\App\Services\Annonces\RelanceCourrielsAnnonce::preuveRecente(hrtime(true) + 1_000_000_000));
    }

    public function test_une_nouvelle_campagne_ne_samorce_pas_avec_la_queue_sync(): void
    {
        \Illuminate\Support\Facades\Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['queue.default' => 'sync']);
        $annonce = $this->annonce();

        (new DiffuserAnnonceParCourriel($annonce->id))->handle();

        $this->assertSame(0, DB::table('esbtp_annonce_email_deliveries')->count());
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_brouillon_et_case_decochee_n_envoient_rien(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        ESBTPEtudiant::factory()->create(['email' => 'exemple@etudiants-ecole.ci']);

        $annonce = $this->annonce('general', false);
        (new DiffuserAnnonceParCourriel($annonce->id))->handle();
        $this->assertSame(0, DB::table('esbtp_annonce_email_deliveries')->count());

        $annonce->update(['email_notification_enabled' => true, 'is_published' => false]);
        (new DiffuserAnnonceParCourriel($annonce->id))->handle();
        $this->assertSame(0, DB::table('esbtp_annonce_email_deliveries')->count());
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_cible_nominative_une_adresse_unique_meme_si_deux_etudiants_la_partagent(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        // Le champ email est unique en base, mais email_personnel peut être partagé.
        $a = ESBTPEtudiant::factory()->create(['email_personnel' => 'partage@etudiants-ecole.ci']);
        $b = ESBTPEtudiant::factory()->create(['email_personnel' => 'partage@etudiants-ecole.ci']);
        ESBTPEtudiant::factory()->create(['email' => 'hors-cible@etudiants-ecole.ci']);

        $annonce = $this->annonce('etudiant');
        $annonce->etudiants()->attach([$a->id, $b->id]);
        (new DiffuserAnnonceParCourriel($annonce->id))->handle();

        $this->assertSame(['partage@etudiants-ecole.ci'],
            DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)->pluck('email')->all());
        Bus::assertDispatchedTimes(EnvoyerAnnonceCourriel::class, 1);
    }

    public function test_cible_classe_n_inclut_pas_les_autres_classes_ni_les_anciennes_inscriptions(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $ancienne = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        ESBTPAnneeUniversitaire::flushCurrentCache();

        $classe = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $autre = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $a = ESBTPEtudiant::factory()->create(['email' => 'bonne@etudiants-ecole.ci']);
        $b = ESBTPEtudiant::factory()->create(['email' => 'autre@etudiants-ecole.ci']);
        $c = ESBTPEtudiant::factory()->create(['email' => 'ancienne@etudiants-ecole.ci']);
        ESBTPInscription::factory()->create(['etudiant_id' => $a->id, 'annee_universitaire_id' => $annee->id, 'classe_id' => $classe->id]);
        ESBTPInscription::factory()->create(['etudiant_id' => $b->id, 'annee_universitaire_id' => $annee->id, 'classe_id' => $autre->id]);
        ESBTPInscription::factory()->create(['etudiant_id' => $c->id, 'annee_universitaire_id' => $ancienne->id, 'classe_id' => $classe->id]);

        $annonce = $this->annonce('classe');
        $annonce->classes()->attach($classe->id);
        (new DiffuserAnnonceParCourriel($annonce->id))->handle();

        $this->assertSame(['bonne@etudiants-ecole.ci'],
            DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)->pluck('email')->all());
    }

    public function test_une_livraison_soumise_n_est_jamais_envoyee_deux_fois(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'etudiant@exemple.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->withArgs(function ($charge, $cle) use ($id, $annonce) {
                $this->assertSame('email', $charge['channel']);
                $this->assertSame('etudiant@exemple.ci', $charge['recipient']['value']);
                $this->assertStringContainsString('Annonce test', $charge['content']['text']);
                $this->assertSame("klassci-v2-presentation-annonce-{$annonce->id}-courriel-{$id}", $cle);
                $this->assertSame($cle, $charge['metadata']['external_reference']);
                return true;
            })->andReturn(new MailPulseResult(
                true, 'accepted', 201, 'r-test', 'mp-test', null, null, null, 'accepted'
            ));

        $job = new EnvoyerAnnonceCourriel($id);
        $job->handle($client, new CadenceMailPulse);
        $job->handle($client, new CadenceMailPulse);

        $this->assertSame('submitted', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertNotNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('submitted_at'));
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('provider_delivered_at'));
        $this->assertSame('mp-test', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('mailpulse_message_id'));
    }

    public function test_refus_terminal_mailpulse_conserve_uniquement_identifiant_durable(): void
    {
        $annonce = $this->annonce();
        config([
            'services.mailpulse.enabled' => true,
            'services.mailpulse.api_key' => 'test-key',
            'services.mailpulse.base_url' => 'https://mailpulse.test',
            'services.mailpulse.messages_endpoint' => '/api/v1/messages',
        ]);
        $payload = [
            'id' => 'http-request-not-message',
            'dispatch' => ['state' => 'failed', 'sms_fallback_eligible' => false],
            'code' => 'email_sender_not_configured',
            'message' => ['id' => 'mp-durable', 'status' => 'failed', 'error_code' => 'email_sender_not_configured'],
        ];
        $cas = [
            [$payload, 'failed', 'mp-durable'],
            [array_replace($payload, ['message' => ['status' => 'failed']]), 'awaiting_dispatch', null],
            [array_replace($payload, ['message' => ['id' => 'mp-not-failed', 'status' => 'sent']]), 'awaiting_dispatch', null],
            [array_replace($payload, ['message' => ['id' => 123, 'status' => 'failed']]), 'awaiting_dispatch', null],
        ];
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $sequence = \Illuminate\Support\Facades\Http::fakeSequence('mailpulse.test/api/v1/messages');
        foreach ($cas as [$reponse]) {
            $sequence->push($reponse, 422);
        }
        foreach ($cas as $i => [$reponse, $statut, $messageId]) {
            Cache::flush();
            $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => 'refus'.$i.'@etudiants-ecole.ci',
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $client = app(MailPulseClient::class);
            $job = new EnvoyerAnnonceCourriel($id);
            $job->handle($client, new CadenceMailPulse);
            $job->handle($client, new CadenceMailPulse);
            $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
            $this->assertSame($statut, $ligne->status);
            $this->assertSame($messageId, $ligne->mailpulse_message_id);
            $this->assertSame($statut === 'failed' ? 'email_sender_not_configured' : 'submission_outcome_unknown', $ligne->error_code);
            $this->assertSame($statut === 'failed', $ligne->provider_failed_at !== null);
            $this->assertNull($ligne->submitted_at);
            $this->assertSame("klassci-v2-presentation-annonce-{$annonce->id}-courriel-{$id}", $ligne->mailpulse_request_id);
            \Illuminate\Support\Facades\Http::assertSentCount($i + 1);
        }
    }

    public function test_refus_terminal_tardif_ne_modifie_pas_un_contexte_change(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'ancien@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()->andReturnUsing(function () use ($id) {
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
                'email' => 'nouveau@etudiants-ecole.ci',
            ]);

            return new MailPulseResult(false, 'provider_error', 422, 'http-id', 'mp-obsolete',
                'email_sender_not_configured', null, null, 'failed');
        });
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('nouveau@etudiants-ecole.ci', $ligne->email);
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertNull($ligne->mailpulse_message_id);
        $this->assertNull($ligne->provider_failed_at);
    }

    public function test_ancien_worker_ne_peut_pas_franchir_frontiere_apres_nouvelle_prise(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'prise@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturnUsing(function () use ($id) {
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update(['attempts' => 2]);
            return '';
        });
        $client->shouldNotReceive('sendEmailMessage');
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('processing', $ligne->status);
        $this->assertSame(2, (int) $ligne->attempts);
        $this->assertNotNull($ligne->processing_at);
    }

    public function test_reponses_obsoletes_ne_peuvent_pas_modifier_prise_suivante(): void
    {
        $annonce = $this->annonce();
        $cas = [
            new MailPulseResult(true, 'accepted', 201, 'req', 'mp-old', null, null, null, 'accepted'),
            new MailPulseResult(false, 'rate_limited', 429, 'req'),
            new MailPulseResult(false, 'provider_unavailable', 503, 'req'),
            new MailPulseResult(false, 'auth_failed', 401, 'req'),
            new \RuntimeException('lost response'),
        ];
        foreach ($cas as $i => $reponse) {
            Cache::flush();
            $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => 'ancienne-prise'.$i.'@etudiants-ecole.ci',
                'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
            $client = Mockery::mock(MailPulseClient::class);
            $client->shouldReceive('getSetting')->twice()->andReturn('');
            $client->shouldReceive('sendEmailMessage')->once()->andReturnUsing(function () use ($id, $reponse) {
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
                    'attempts' => 2, 'status' => 'awaiting_dispatch',
                    'error_code' => 'submission_outcome_unknown',
                ]);
                if ($reponse instanceof \Throwable) {
                    throw $reponse;
                }
                return $reponse;
            });
            (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
            $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
            $this->assertSame(2, (int) $ligne->attempts);
            $this->assertSame('awaiting_dispatch', $ligne->status);
            $this->assertSame('submission_outcome_unknown', $ligne->error_code);
            $this->assertNull($ligne->mailpulse_message_id);
            $this->assertNull($ligne->submitted_at);
        }
    }

    public function test_mailpulse_pending_reconciliation_n_est_jamais_compte_comme_delivre(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'exemple@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andReturn(new MailPulseResult(
                true, 'accepted', 202, 'r-reconcile', null, null, null, null, 'pending_reconciliation'
            ));
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);

        $livraison = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $livraison->status);
        $this->assertNull($livraison->submitted_at);
        $this->assertNull($livraison->provider_delivered_at);
    }

    public function test_le_filtre_annuel_ne_touche_que_les_inscriptions_actives_de_l_annee_choisie(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $ancienne = ESBTPAnneeUniversitaire::factory()->create(['is_current' => false]);
        ESBTPAnneeUniversitaire::flushCurrentCache();

        $active = ESBTPEtudiant::factory()->create(['email' => 'actif@etudiants-ecole.ci']);
        $annule = ESBTPEtudiant::factory()->create(['email' => 'annule@etudiants-ecole.ci']);
        $archive = ESBTPEtudiant::factory()->create(['email' => 'archive@etudiants-ecole.ci']);
        ESBTPInscription::factory()->create(['etudiant_id' => $active->id, 'annee_universitaire_id' => $annee->id, 'status' => 'active']);
        ESBTPInscription::factory()->create(['etudiant_id' => $annule->id, 'annee_universitaire_id' => $annee->id, 'status' => 'annulée']);
        ESBTPInscription::factory()->create(['etudiant_id' => $archive->id, 'annee_universitaire_id' => $ancienne->id, 'status' => 'active']);

        $annonce = $this->annonce();
        $annonce->update(['email_audience_scope' => CiblageCourrielsAnnonce::ACTIVES_ANNEE, 'email_target_year_id' => $annee->id]);

        (new DiffuserAnnonceParCourriel($annonce->id))->handle();

        $this->assertSame(['actif@etudiants-ecole.ci'],
            DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)->pluck('email')->all());
    }

    public function test_une_classe_inactive_dans_l_annee_cible_ne_recoit_pas_par_une_autre_inscription_active(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annee = ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        ESBTPAnneeUniversitaire::flushCurrentCache();
        $cible = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $autre = ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        $etudiant = ESBTPEtudiant::factory()->create(['email' => 'invalide@etudiants-ecole.ci']);
        ESBTPInscription::factory()->create(['etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $annee->id, 'classe_id' => $cible->id, 'status' => 'annulée']);
        ESBTPInscription::factory()->create(['etudiant_id' => $etudiant->id,
            'annee_universitaire_id' => $annee->id, 'classe_id' => $autre->id, 'status' => 'active']);

        $annonce = $this->annonce('classe');
        $annonce->classes()->attach($cible->id);
        $annonce->update(['email_audience_scope' => CiblageCourrielsAnnonce::ACTIVES_ANNEE, 'email_target_year_id' => $annee->id]);
        (new DiffuserAnnonceParCourriel($annonce->id))->handle();
        $this->assertSame(0, DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)->count());
    }

    public function test_signature_mailpulse_et_protection_contre_statuts_dans_le_desordre(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'test@etudiants-ecole.ci',
            'status' => 'submitted', 'submitted_at' => now(),
            'mailpulse_message_id' => 'mp-webhook-target',
            'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckInstalled::class);
        $payload = ['external_reference' => "klassci-annonce-{$annonce->id}-courriel-{$id}", 'state' => 'delivered', 'message_id' => 'mp-webhook-target',
            'occurred_at' => '2026-10-29T12:30:00+00:00'];
        config(['services.mailpulse.announcement_webhook_secret' => 'test-signature-longue']);
        $this->postJson('/api/v1/mailpulse/announcement-events', $payload)->assertUnauthorized();

        $envoyer = function ($data) {
            $contenu = json_encode($data);
            $stamp = (string) time();
            $sig = hash_hmac('sha256', $stamp.'.'.$contenu, 'test-signature-longue');
            return $this->call('POST', '/api/v1/mailpulse/announcement-events', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_MAILPULSE_TIMESTAMP' => $stamp,
                'HTTP_X_MAILPULSE_SIGNATURE' => $sig,
            ], $contenu);
        };
        $this->assertSame(422, $envoyer(array_diff_key($payload, ['message_id' => true]))->getStatusCode());
        $this->assertSame(202, $envoyer(array_replace($payload, ['message_id' => 'mp-other-tenant']))->getStatusCode());
        $this->assertSame('submitted', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame(200, $envoyer($payload)->getStatusCode());
        $horodatage = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('provider_delivered_at');
        $this->assertSame('2026-10-29 12:30:00', $horodatage);
        $this->assertSame(200, $envoyer($payload + ['ignored' => 'not stored'])->getStatusCode());
        $this->assertSame(200, $envoyer(array_replace($payload, ['state' => 'delivery_delayed']))->getStatusCode());
        $this->assertSame(200, $envoyer(array_replace($payload, ['state' => 'bounced']))->getStatusCode());
        $this->assertSame('delivered', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame($horodatage, DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('provider_delivered_at'));
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('provider_failed_at'));
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('error_code'));
    }
    public function test_callback_standard_mailpulse_v1_controle_ecole_et_message_et_replay(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'test@etudiants-ecole.ci',
            'status' => 'submitted', 'submitted_at' => now(),
            'mailpulse_message_id' => 'mp-standard', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckInstalled::class);
        config([
            'app.tenant_code' => 'esbtp-abidjan',
            'services.mailpulse.external_organization_id' => 'org-mailpulse-esbtp',
            'services.mailpulse.announcement_webhook_secret' => 'secret-webhook-standard',
        ]);
        $event = [
            'event_id' => 'evt-001', 'tenant_id' => 'org-mailpulse-esbtp',
            'type' => 'message.delivered', 'created_at' => '2026-10-29T12:33:00+00:00',
            'data' => [
                'occurred_at' => '2026-10-29T12:30:00+00:00',
                'message' => [
                    'id' => 'mp-standard', 'channel' => 'email', 'status' => 'delivered',
                    'external_tenant_id' => 'esbtp-abidjan',
                    'recipient' => ['type' => 'email', 'value' => 'test@etudiants-ecole.ci'],
                    'metadata' => [
                        'source' => 'klassci', 'workflow_event' => 'announcement_email',
                        'external_reference' => "klassci-annonce-{$annonce->id}-courriel-{$id}",
                    ],
                ],
            ],
        ];
        $post = function (array $payload) {
            $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
            $stamp = (string) time();
            $signature = 'v1='.hash_hmac('sha256', $stamp.'.'.$body, 'secret-webhook-standard');
            return $this->call('POST', '/api/v1/mailpulse/announcement-events', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_MAILPULSE_TIMESTAMP' => $stamp,
                'HTTP_X_MAILPULSE_SIGNATURE' => 'v1='.str_repeat('0', 64).','.$signature,
            ], $body);
        };
        config(['app.tenant_code' => 'default']);
        $this->assertSame(202, $post($event)->getStatusCode());
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $this->assertSame(202, $post(array_replace($event, ['tenant_id' => 'other-org']))->getStatusCode());
        $this->assertSame(202, $post(array_replace_recursive($event, ['data' => ['message' => ['external_tenant_id' => 'other-school']]]))->getStatusCode());
        $this->assertSame(202, $post(array_replace_recursive($event, ['data' => ['message' => ['id' => 'other-message']]]))->getStatusCode());
        $this->assertSame(202, $post(array_replace_recursive($event, ['data' => ['message' => ['recipient' => ['value' => 'wrong@etudiants-ecole.ci']]]]))->getStatusCode());
        $this->assertSame('submitted', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $retard = array_replace_recursive($event, [
            'type' => 'message.delivery_delayed',
            'data' => ['occurred_at' => '2026-10-29T12:20:00+00:00', 'message' => ['status' => 'sent']],
        ]);
        $post($retard)->assertOk();
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
            ->update(['updated_at' => '2026-10-29 12:21:00']);
        $post($retard)->assertOk();
        $post(array_replace_recursive($retard, [
            'data' => ['occurred_at' => '2026-10-29T12:10:00+00:00'],
        ]))->assertOk();
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $id, 'status' => 'delayed', 'provider_delayed_at' => '2026-10-29 12:20:00',
            'updated_at' => '2026-10-29 12:21:00',
        ]);
        $post(array_replace_recursive($retard, [
            'data' => ['occurred_at' => '2026-10-29T12:25:00+00:00'],
        ]))->assertOk();
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $id, 'status' => 'delayed', 'provider_delayed_at' => '2026-10-29 12:25:00',
        ]);
        $this->assertSame(200, $post($event)->getStatusCode());
        $this->assertSame(200, $post($event)->getStatusCode());
        $this->assertSame('delivered', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame('2026-10-29 12:30:00', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('provider_delivered_at'));
    }

    public function test_webhook_v3_dedoublonne_et_conserve_preuve_de_remise_apres_plainte(): void
    {
        Bus::fake();
        $this->withoutMiddleware(\App\Http\Middleware\CheckInstalled::class);
        $annonce = $this->annonce();
        $email = 'webhook-v3@etudiants-ecole.ci';
        $key = str_repeat('k', 32);
        config([
            'services.mailpulse.external_organization_id' => 'org-v3',
            'services.mailpulse.announcement_webhook_secret' => 'secret-v3',
            'services.mailpulse.announcement_retry_reconcile_enabled' => false,
            'services.mailpulse.announcement_attempt_key_id' => 'test-key',
            'services.mailpulse.announcement_attempt_key' => base64_encode($key),
        ]);
        $delivery = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => $email, 'status' => 'awaiting_dispatch',
            'error_code' => 'submission_outcome_unknown', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = \App\Services\Annonces\ReferenceCourrielAnnonce::tentative('presentation', $annonce->id, $delivery, 2);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update(['mailpulse_request_id' => $reference]);
        $id = DB::table('esbtp_annonce_email_attempts')->insertGetId([
            'annonce_id' => $annonce->id, 'delivery_id' => $delivery, 'live_annonce_id' => $annonce->id,
            'live_delivery_id' => $delivery, 'attempt_number' => 2, 'external_reference' => $reference,
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'recipient_key_id' => 'test-key', 'recipient_fingerprint' => \App\Services\Annonces\RelanceCourrielsAnnonce::empreinte('presentation', $annonce->id, $delivery, $email, $key),
            'dispatch_started_at' => now()->subHour(), 'reconcile_due_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $event = [
            'event_id' => 'delay-1', 'tenant_id' => 'org-v3', 'type' => 'message.delivery_delayed',
            'created_at' => now()->toIso8601String(), 'data' => [
                'occurred_at' => now()->subMinutes(20)->toIso8601String(),
                'message' => ['id' => 'mp-v3', 'channel' => 'email', 'status' => 'sent',
                    'external_tenant_id' => 'presentation', 'recipient' => ['type' => 'email', 'value' => $email],
                    'metadata' => ['source' => 'klassci', 'workflow_event' => 'announcement_email', 'external_reference' => $reference]],
            ],
        ];
        $post = function (array $payload, string $secret = 'secret-v3') {
            $body = json_encode($payload);
            $stamp = (string) time();
            return $this->call('POST', '/api/v1/mailpulse/announcement-events', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_MAILPULSE_TIMESTAMP' => $stamp,
                'HTTP_X_MAILPULSE_SIGNATURE' => 'v1='.hash_hmac('sha256', $stamp.'.'.$body, $secret),
            ], $body);
        };
        $post($event)->assertStatus(202);
        config([
            'services.mailpulse.announcement_attempt_previous_keys' => json_encode(['test-key' => base64_encode($key)]),
            'services.mailpulse.announcement_attempt_key_id' => 'rotated',
            'services.mailpulse.announcement_attempt_key' => base64_encode(str_repeat('n', 32)),
            'services.mailpulse.announcement_retry_reconcile_enabled' => true,
        ]);
        $post($event, 'bad')->assertUnauthorized();
        $post(array_replace($event, ['tenant_id' => 'wrong-org']))->assertStatus(202);
        $post(array_replace_recursive($event, ['data' => ['message' => ['recipient' => ['value' => 'wrong@etudiants-ecole.ci']]]]))->assertStatus(202);
        $post($event)->assertOk();
        $post($event)->assertOk();
        $post(array_replace_recursive($event, ['event_id' => 'delay-old', 'data' => ['occurred_at' => now()->subMinutes(30)->toIso8601String()]]))->assertOk();
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 1);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', ['id' => $delivery, 'status' => 'delayed', 'mailpulse_message_id' => 'mp-v3']);
        $delivered = array_replace_recursive($event, ['event_id' => 'delivered-1', 'type' => 'message.delivered',
            'data' => ['occurred_at' => now()->subMinutes(10)->toIso8601String(), 'message' => ['status' => 'delivered']]]);
        $post(array_replace_recursive($delivered, ['data' => ['message' => ['id' => 'mp-wrong']]]))->assertStatus(202);
        $post($delivered)->assertOk();
        $date = DB::table('esbtp_annonce_email_attempts')->where('id', $id)->value('delivered_at');
        $this->assertNotNull($date);
        $complaint = array_replace_recursive($delivered, ['event_id' => 'complaint-1', 'type' => 'message.complained',
            'data' => ['occurred_at' => now()->toIso8601String(), 'message' => ['status' => 'failed']]]);
        $post($complaint)->assertOk();
        $post($complaint)->assertOk();
        $post($delivered)->assertOk();
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $id, 'status' => 'failed',
            'error_code' => 'complained', 'delivered_at' => $date, 'reconcile_due_at' => null]);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', ['id' => $delivery, 'status' => 'failed',
            'error_code' => 'complained', 'provider_delivered_at' => $date]);
        $this->assertTrue(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee($email));
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 3);

        // A journaled v2 predecessor belongs to the OLD recipient, not to
        // the current delivery. Its safety signal survives address edits.
        $ancien = 'ancien-v3@etudiants-ecole.ci';
        $v2 = \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle('presentation', $annonce->id, $delivery);
        $idAncien = DB::table('esbtp_annonce_email_attempts')->insertGetId([
            'annonce_id' => $annonce->id, 'delivery_id' => $delivery,
            'live_annonce_id' => $annonce->id, 'live_delivery_id' => $delivery,
            'attempt_number' => 1, 'external_reference' => $v2, 'status' => 'failed',
            'provider_message_id' => 'mp-v2', 'error_code' => 'email_sender_not_configured',
            'recipient_key_id' => 'test-key',
            'recipient_fingerprint' => \App\Services\Annonces\RelanceCourrielsAnnonce::empreinte('presentation', $annonce->id, $delivery, $ancien, $key),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->update([
            'email' => 'nouveau-v3@etudiants-ecole.ci',
            'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::tentative('presentation', $annonce->id, $delivery, 3),
            'mailpulse_message_id' => 'mp-current',
            'status' => 'submitted', 'submitted_at' => now(), 'error_code' => null,
            'provider_failed_at' => null, 'provider_delivered_at' => null, 'provider_delayed_at' => null,
        ]);
        $avant = DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first();
        $historique = array_replace_recursive($complaint, [
            'event_id' => 'old-complaint', 'data' => ['message' => [
                'id' => 'mp-v2', 'recipient' => ['value' => $ancien],
                'metadata' => ['external_reference' => $v2],
            ]],
        ]);
        $post(array_replace_recursive($historique, ['data' => ['message' => ['recipient' => ['value' => 'nouveau-v3@etudiants-ecole.ci']]]]))->assertStatus(202);
        $post($historique)->assertOk();
        $post($historique)->assertOk();
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->where('id', $delivery)->first());
        $this->assertDatabaseHas('esbtp_annonce_email_attempts', ['id' => $idAncien, 'error_code' => 'email_sender_not_configured']);
        $this->assertDatabaseHas('esbtp_annonce_email_attempt_events', ['attempt_id' => $idAncien, 'event' => 'historical_suppression', 'provider_event_id' => 'old-complaint']);
        $this->assertTrue(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee($ancien));
        $this->assertTrue(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee($email));
        $this->assertFalse(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee('nouveau-v3@etudiants-ecole.ci'));
        $this->assertDatabaseCount('esbtp_annonce_email_attempt_events', 4);
        config(['services.mailpulse.announcement_retry_reconcile_enabled' => false]);
        $this->assertTrue(\App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee($ancien));
        config(['services.mailpulse.announcement_attempt_previous_keys' => json_encode(['TEST-KEY' => base64_encode($key)])]);
        try {
            \App\Services\Annonces\SuppressionCourrielAnnonce::estBloquee('nouveau-v3@etudiants-ecole.ci');
            $this->fail('Une clé historique manquante doit interrompre le contrôle, sans inventer un rebond.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Vérification des suppressions annonces indisponible.', $exception->getMessage());
        }
        Bus::assertNothingDispatched();
    }

    public function test_reconciliation_par_id_ne_touche_pas_un_destinataire_modifie_pendant_get(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'origine@etudiants-ecole.ci',
            'status' => 'submitted', 'submitted_at' => now(),
            'mailpulse_message_id' => 'mp-course-email', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lire')->once()->with('mp-course-email')
            ->andReturnUsing(function () use ($id) {
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
                    ->update(['email' => 'nouveau@etudiants-ecole.ci']);

                return [
                    'status' => 'delivered', 'error_code' => null,
                    'delivered_at' => now()->toIso8601String(), 'delivery_delays' => [],
                ];
            });
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(0, $result['delivrees']);
        $this->assertSame(1, $result['lues']);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('submitted', $row->status);
        $this->assertSame('nouveau@etudiants-ecole.ci', $row->email);
        $this->assertNull($row->provider_delivered_at);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_reconciliation_par_reference_ne_change_pas_un_destinataire_modifie_pendant_get(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'origine@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-v2-esbtp-abidjan-annonce-{$annonce->id}-courriel-{$id}";
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
            ->update(['mailpulse_request_id' => $reference]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with($reference, 'esbtp-abidjan')
            ->andReturnUsing(function () use ($id) {
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
                    ->update(['email' => 'nouveau@etudiants-ecole.ci']);

                return [
                    'id' => 'mp-course-reference', 'recipient' => 'origine@etudiants-ecole.ci',
                    'status' => 'delivered', 'delivered_at' => now()->toIso8601String(),
                    'error_code' => null, 'delivery_delays' => [],
                ];
            });
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(0, $result['delivrees']);
        $this->assertSame(1, $result['lues']);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $row->status);
        $this->assertSame('nouveau@etudiants-ecole.ci', $row->email);
        $this->assertNull($row->mailpulse_message_id);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_un_webhook_concurrent_ne_peut_pas_regresser_en_echec_fournisseur(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'preuve@etudiants-ecole.ci',
            'status' => 'submitted', 'submitted_at' => now(),
            'mailpulse_message_id' => 'mp-preuve', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lire')->once()->with('mp-preuve')
            ->andReturnUsing(function () use ($id) {
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
                    ->update(['status' => 'delivered', 'provider_delivered_at' => now()]);

                return [
                    'status' => 'failed', 'error_code' => 'email_bounced',
                    'delivered_at' => null, 'delivery_delays' => [],
                ];
            });
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(0, $result['echecs']);
        $this->assertSame(1, $result['lues']);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('delivered', $row->status);
        $this->assertNull($row->provider_failed_at);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_la_modification_du_destinataire_avant_http_empêche_toute_soumission(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'origine@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()
            ->andReturnUsing(function () use ($id) {
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
                    ->update(['email' => 'nouveau@etudiants-ecole.ci']);

                return '';
            });
        $client->shouldNotReceive('sendEmailMessage');
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $row->status);
        $this->assertSame('pre_submission_context_changed', $row->error_code);
        $this->assertNull($row->submitted_at);
        $this->assertNull($row->mailpulse_message_id);
        $this->assertSame('nouveau@etudiants-ecole.ci', $row->email);
    }

    public function test_rapprochement_mailpulse_distingue_delivre_retarde_et_rebond_sans_renvoyer(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $ids = [];
        foreach (['delivered', 'delayed', 'failed'] as $type) {
            $ids[$type] = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => "{$type}@etudiants-ecole.ci",
                'status' => 'submitted', 'submitted_at' => now(),
                'mailpulse_message_id' => "mailpulse-{$type}",
                'error_code' => 'submission_outcome_unknown',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lire')->once()->with('mailpulse-delivered')
            ->andReturn(['status' => 'delivered', 'error_code' => null,
                'delivered_at' => now()->toIso8601String(), 'delivery_delays' => []]);
        $reader->shouldReceive('lire')->once()->with('mailpulse-delayed')
            ->andReturn(['status' => 'sent', 'error_code' => null,
                'delivered_at' => null, 'delivery_delays' => [
                    ['occurred_at' => now()->toIso8601String()],
                ]]);
        $reader->shouldReceive('lire')->once()->with('mailpulse-failed')
            ->andReturn(['status' => 'failed', 'error_code' => 'email_bounced',
                'delivered_at' => null, 'delivery_delays' => []]);

        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(3);
        $this->assertSame(3, $result['lues']);
        $this->assertSame(1, $result['delivrees']);
        $this->assertSame(1, $result['retardees']);
        $this->assertSame(1, $result['echecs']);
        foreach ($ids as $type => $id) {
            $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
            $this->assertSame($type, $ligne->status);
        }
        $this->assertSame('email_bounced',
            DB::table('esbtp_annonce_email_deliveries')->where('id', $ids['failed'])->value('error_code'));
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $ids['delivered'])->value('error_code'));
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')->where('id', $ids['delayed'])->value('error_code'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_reconciliation_par_cle_retourne_la_livraison_sans_reexpedier_un_message_incertain(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'retrouve@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-annonce-{$annonce->id}-courriel-{$id}";
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with($reference, 'esbtp-abidjan')
            ->andReturn([
                'id' => 'mp-retrouve', 'recipient' => 'retrouve@etudiants-ecole.ci',
                'status' => 'delivered', 'delivered_at' => '2026-10-30T01:00:00+00:00',
                'error_code' => null, 'delivery_delays' => [],
            ]);
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(1, $result['lues']);
        $this->assertSame(1, $result['delivrees']);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('mp-retrouve', $ligne->mailpulse_message_id);
        $this->assertSame('delivered', $ligne->status);
        $this->assertSame('2026-10-30 01:00:00', $ligne->provider_delivered_at);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_reconciliation_sans_preuve_ou_mauvais_destinataire_ne_relance_pas(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'original@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'queue_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-annonce-{$annonce->id}-courriel-{$id}";
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->twice()->with($reference, 'esbtp-abidjan')
            ->andReturn('introuvable', [
                'id' => 'mp-ailleurs', 'recipient' => 'autre@etudiants-ecole.ci',
                'status' => 'delivered', 'delivered_at' => now()->toIso8601String(),
            ]);
        $service = new SynchroniserCourrielsAnnonce($reader);
        $this->assertSame(1, $service->synchroniser(2)['sans_preuve']);
        $this->assertSame(1, $service->synchroniser(2)['erreurs']);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertNull($ligne->mailpulse_message_id);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_synchronisation_ne_devine_pas_la_livraison_et_ignore_un_ancien_envoi_sans_id_mailpulse(): void
    {
        $annonce = $this->annonce();
        foreach (['legacy', 'current'] as $kind) {
            DB::table('esbtp_annonce_email_deliveries')->insert([
                'annonce_id' => $annonce->id, 'email' => "{$kind}@etudiants-ecole.ci",
                'status' => 'submitted', 'submitted_at' => now(),
                'mailpulse_message_id' => $kind === 'current' ? 'mailpulse-current' : null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lire')->once()->with('mailpulse-current')
            ->andReturn(['status' => 'sent', 'error_code' => null,
                'delivered_at' => null, 'delivery_delays' => []]);
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(10);
        $this->assertSame(1, $result['lues']);
        $this->assertSame(0, $result['delivrees']);
        $this->assertSame(2, DB::table('esbtp_annonce_email_deliveries')->where('status', 'submitted')->count());
    }

    public function test_une_reponse_reseau_incertaine_met_en_quarantaine_sans_renvoi(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'incertain@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andReturn(new MailPulseResult(false, 'connection_failed', null, 'reference-incertaine'));
        $job = new EnvoyerAnnonceCourriel($id);
        $job->handle($client, new CadenceMailPulse);
        $job->handle($client, new CadenceMailPulse);

        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertSame('submission_outcome_unknown', $ligne->error_code);
        $this->assertSame("klassci-v2-presentation-annonce-{$annonce->id}-courriel-{$id}", $ligne->mailpulse_request_id);
        $this->assertNull($ligne->provider_failed_at);
        $this->assertNull($ligne->submitted_at);
        $this->assertSame(1, (int) $ligne->attempts);
    }

    public function test_exception_pendant_le_transport_ne_reexpedie_pas_un_email_incertain(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'exception@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andThrow(new \RuntimeException('remote response lost'));
        $job = new EnvoyerAnnonceCourriel($id);
        $job->handle($client, new CadenceMailPulse);
        $job->handle($client, new CadenceMailPulse);
        $this->assertSame('awaiting_dispatch',
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame('submission_outcome_unknown',
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('error_code'));
    }

    public function test_acceptation_sans_identifiant_message_ne_devient_pas_faussement_soumise(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'sans-id@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andReturn(new MailPulseResult(true, 'accepted', 201, 'r-sans-id', null, null, null, null, 'accepted'));
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertNull($ligne->submitted_at);
        $this->assertSame('submission_outcome_unknown', $ligne->error_code);
    }

    public function test_avant_http_le_job_est_deja_en_quarantaine_et_ne_regresse_pas_un_terminal(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'sans-doublon@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andReturnUsing(function () use ($id) {
                $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
                $this->assertSame('awaiting_dispatch', $ligne->status);
                $this->assertSame('submission_outcome_unknown', $ligne->error_code);
                $this->assertNull($ligne->submitted_at);
                // A concurrent confirmed provider outcome wins over a stale
                // response from this worker; never regress a terminal state.
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
                    'status' => 'delivered', 'provider_delivered_at' => now(),
                ]);
                return new MailPulseResult(true, 'accepted', 202, 'req-test', 'mp-1', null, null, null, 'accepted');
            });
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $this->assertSame('delivered', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
    }

    public function test_un_worker_perdu_est_isole_sans_relance_mais_un_worker_actif_reste_intact(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan', 'services.mailpulse.announcement_stale_minutes' => 15]);
        $annonce = $this->annonce();
        $ids = [];
        foreach (['ancien' => 20, 'recent' => 5] as $nom => $minutes) {
            $ids[$nom] = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => "{$nom}@etudiants-ecole.ci",
                'status' => 'processing', 'processing_at' => now()->subMinutes($minutes),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with("klassci-annonce-{$annonce->id}-courriel-{$ids['ancien']}", 'esbtp-abidjan')
            ->andReturn('introuvable');
        $bilan = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(5);
        $this->assertSame(1, $bilan['quarantaines']);
        $this->assertSame(1, $bilan['sans_preuve']);
        $this->assertSame('awaiting_dispatch', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids['ancien'])->value('status'));
        $this->assertSame('processing', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids['recent'])->value('status'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_quarantaine_workers_est_bornee_par_le_budget_de_lot(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan', 'services.mailpulse.announcement_stale_minutes' => 15]);
        $annonce = $this->annonce();
        for ($i = 0; $i < 3; $i++) {
            DB::table('esbtp_annonce_email_deliveries')->insert([
                'annonce_id' => $annonce->id, 'email' => "bloque-{$i}@etudiants-ecole.ci",
                'status' => 'processing', 'processing_at' => now()->subMinutes(20),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()->andReturn('introuvable');
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(1);
        $this->assertSame(1, $result['quarantaines']);
        $this->assertSame(1, $result['sans_preuve']);
        $this->assertSame(2, DB::table('esbtp_annonce_email_deliveries')->where('status', 'processing')->count());
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_code_tenant_non_configure_bloque_avant_tout_appel_mailpulse(): void
    {
        config(['app.tenant_code' => 'default']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'protection@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldNotReceive('sendEmailMessage');
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertSame('tenant_unconfigured', $ligne->error_code);
        $this->assertNull($ligne->provider_failed_at);
        $this->assertSame(0, (int) $ligne->attempts);
    }

    public function test_un_refus_local_de_configuration_n_est_pas_un_echec_fournisseur(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'cle-absente@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->andReturn(new MailPulseResult(false, 'missing_api_key', null, 'req-manquante'));
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $ligne->status);
        $this->assertSame('missing_api_key', $ligne->error_code);
        $this->assertNull($ligne->provider_failed_at);
        $this->assertNull($ligne->submitted_at);
    }

    public function test_references_versionnees_sont_isolees_par_ecole_et_legacy_reste_identique(): void
    {
        $ligne = (object) ['annonce_id' => 12, 'id' => 581, 'attempts' => 0, 'mailpulse_request_id' => null];
        $abidjan = \App\Services\Annonces\ReferenceCourrielAnnonce::pourEnvoi($ligne, 'esbtp-abidjan');
        $yakro = \App\Services\Annonces\ReferenceCourrielAnnonce::pourEnvoi($ligne, 'esbtp-yakro');
        $this->assertSame('klassci-v2-esbtp-abidjan-annonce-12-courriel-581', $abidjan);
        $this->assertSame('klassci-v2-esbtp-yakro-annonce-12-courriel-581', $yakro);
        $this->assertNotSame($abidjan, $yakro);
        $this->assertSame('klassci-annonce-12-courriel-581',
            \App\Services\Annonces\ReferenceCourrielAnnonce::pourEnvoi((object) ['annonce_id' => 12, 'id' => 581, 'attempts' => 1, 'mailpulse_request_id' => null], 'esbtp-abidjan'));
        $ligne->mailpulse_request_id = $abidjan;
        $ligne->attempts = 3;
        $this->assertSame($abidjan, \App\Services\Annonces\ReferenceCourrielAnnonce::pourEnvoi($ligne, 'esbtp-abidjan'));
        $this->assertNull(\App\Services\Annonces\ReferenceCourrielAnnonce::pourEnvoi($ligne, 'esbtp-yakro'));
        $this->assertSame($abidjan, \App\Services\Annonces\ReferenceCourrielAnnonce::pourRapprochement($ligne, 'esbtp-abidjan'));
        $this->assertNull(\App\Services\Annonces\ReferenceCourrielAnnonce::pourRapprochement($ligne, 'esbtp-yakro'));
    }

    public function test_les_anciens_workers_et_le_rapprochement_ignorent_les_tentatives_v3(): void
    {
        $annonce = $this->annonce();
        $ids = [];
        foreach (['retrying', 'processing', 'submitted', 'awaiting_dispatch'] as $statut) {
            $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => $statut.'@example.test',
                'status' => $statut, 'attempts' => 2,
                'error_code' => 'submission_outcome_unknown',
                'processing_at' => $statut === 'processing' ? now()->subHours(2) : null,
                'mailpulse_message_id' => $statut === 'submitted' ? 'mp-v3' : null,
                'created_at' => now(), 'updated_at' => now()->subHours(2),
            ]);
            DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
                'mailpulse_request_id' => "klassci-v3-presentation-annonce-{$annonce->id}-courriel-{$id}-essai-2",
            ]);
            $ids[] = $id;
        }
        $avant = DB::table('esbtp_annonce_email_deliveries')->whereIn('id', $ids)->orderBy('id')->get()->toArray();
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldNotReceive('getSetting');
        $client->shouldNotReceive('sendEmailMessage');
        $job = new EnvoyerAnnonceCourriel($ids[0]);
        $job->handle($client, new CadenceMailPulse);
        $job->failed(new \RuntimeException('old worker'));
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldNotReceive('lire');
        $reader->shouldNotReceive('lireParReference');
        $bilan = (new SynchroniserCourrielsAnnonce($reader))->synchroniser();
        $this->assertSame(0, $bilan['lues']);
        $this->assertSame(0, $bilan['quarantaines']);
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->whereIn('id', $ids)->orderBy('id')->get()->toArray());
        $service = \App\Services\Annonces\ReferenceCourrielAnnonce::class;
        $this->assertNull($service::pourEnvoi($avant[0], 'presentation'));
        $this->assertNull($service::pourRapprochement($avant[0], 'presentation'));
    }

    public function test_lecture_v3_stricte_et_preuve_fournisseur_sans_autorisation_de_relance(): void
    {
        $tenant = 'esbtp-abidjan';
        $ref = 'klassci-v3-esbtp-abidjan-annonce-12-courriel-581-essai-2';
        $service = \App\Services\Annonces\ReferenceCourrielAnnonce::class;
        $this->assertSame(['annonce_id' => 12, 'livraison_id' => 581, 'tentative' => 2],
            $service::extraireTentative($ref, $tenant));
        $this->assertNull($service::extraire($ref, $tenant));
        $api = Mockery::mock(\App\Services\MailPulse\MailPulseApi::class);
        $reader = new MailPulseStatutsMessages($api);
        $path = '/api/v1/messages/by-idempotency-key?key='.rawurlencode($ref).'&tenant='.$tenant;
        $message = [
            'id' => 'mp-v3', 'recipient' => ['type' => 'email', 'value' => 'A@example.test'],
            'external_tenant_id' => $tenant, 'external_reference' => $ref,
            'status' => 'failed', 'error_code' => 'email_sender_not_configured',
        ];
        $response = static fn (array $payload, int $status = 200) =>
            new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(
                $status, ['Content-Type' => 'application/json'], json_encode($payload, JSON_THROW_ON_ERROR)
            ));
        $api->shouldReceive('appeler')->with('GET', $path, null, 'announcement_lookup', 10, 2)
            ->times(7)->andReturn(
                $response(['message' => $message]),
                $response(['message' => $message + ['pre_dispatch_failure' => true]]),
                $response(['message' => $message + ['pre_dispatch_failure' => 'true']]),
                $response(['message' => array_replace($message, ['status' => 'sent', 'pre_dispatch_failure' => true])]),
                $response(['message' => $message + ['pre_dispatch_failure' => false]]),
                $response(['message' => array_replace($message, ['external_tenant_id' => 'esbtp-yakro', 'pre_dispatch_failure' => true])]),
                $response([], 404)
            );
        foreach ([
            str_replace('essai-2', 'essai-1', $ref),
            str_replace('essai-2', 'essai-02', $ref),
            str_replace('essai-2', 'essai-9007199254740992', $ref),
            str_replace('annonce-12', 'annonce-9007199254740992', $ref),
            str_replace('courriel-581', 'courriel-0581', $ref),
            str_replace($tenant, 'esbtp-yakro', $ref),
            $ref."\n",
        ] as $invalide) {
            $this->assertNull($service::extraireTentative($invalide, $tenant));
            $this->assertSame('invalid_dispatch_contract', $reader->lireParReference($invalide, $tenant));
        }
        $this->assertSame('invalid_dispatch_contract', $reader->lireParReference($ref, 'default'));
        $this->assertSame('invalid_dispatch_contract', $reader->lireParReference($ref, 'esbtp-yakro'));
        $this->assertNull($reader->lireParReference($ref, $tenant)['pre_dispatch_failure']);
        $preuve = $reader->lireParReference($ref, $tenant);
        $this->assertTrue($preuve['pre_dispatch_failure']);
        $this->assertSame('a@example.test', $preuve['recipient']);
        $this->assertNull($reader->lireParReference($ref, $tenant)['pre_dispatch_failure']);
        $this->assertFalse($reader->lireParReference($ref, $tenant)['pre_dispatch_failure']);
        $this->assertFalse($reader->lireParReference($ref, $tenant)['pre_dispatch_failure']);
        $this->assertSame('invalid_dispatch_contract', $reader->lireParReference($ref, $tenant));
        $this->assertSame('introuvable', $reader->lireParReference($ref, $tenant));
    }

    public function test_ref_v2_est_stockee_avant_http_et_reste_stable_apres_une_reponse_incertaine(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'v2@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-v2-presentation-annonce-{$annonce->id}-courriel-{$id}";
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->twice()->andReturn('');
        $client->shouldReceive('sendEmailMessage')->once()
            ->withArgs(function ($charge, $key) use ($id, $reference) {
                $this->assertSame($reference, $key);
                $this->assertSame($reference, $charge['metadata']['external_reference']);
                $this->assertSame($reference,
                    DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('mailpulse_request_id'));
                return true;
            })->andReturn(new MailPulseResult(false, 'connection_failed', null, 'external-request-id'));
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $row->status);
        $this->assertSame($reference, $row->mailpulse_request_id);
        $this->assertSame(1, (int) $row->attempts);
    }

    public function test_le_rapprochement_v2_consulte_la_cle_originale_sans_post(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'v2@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-v2-esbtp-abidjan-annonce-{$annonce->id}-courriel-{$id}";
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update(['mailpulse_request_id' => $reference]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with($reference, 'esbtp-abidjan')->andReturn([
                'id' => 'mp-v2', 'recipient' => 'v2@etudiants-ecole.ci',
                'status' => 'delivered', 'delivered_at' => '2026-10-30T01:00:00+00:00',
                'error_code' => null, 'delivery_delays' => [],
            ]);
        $outcome = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(1, $outcome['delivrees']);
        $this->assertSame('delivered', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame($reference, DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('mailpulse_request_id'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_les_references_generiques_ou_a_identifiants_debordants_sont_rejetees(): void
    {
        $service = \App\Services\Annonces\ReferenceCourrielAnnonce::class;
        $this->assertNull($service::extraire('klassci-annonce-1-courriel-1', 'default'));
        $this->assertNull($service::extraire('klassci-annonce-1-courriel-1', ''));
        $this->assertNull($service::extraire('klassci-annonce-999999999999999999999-courriel-1', 'presentation'));
        $this->assertNull($service::extraire('klassci-v2-presentation-annonce-1-courriel-999999999999999999999', 'presentation'));
        $this->assertSame(['annonce_id' => 1, 'livraison_id' => 1, 'v2' => false],
            $service::extraire('klassci-annonce-1-courriel-1', 'presentation'));
    }

    public function test_le_refus_429_utilise_la_meme_reference_v2_au_second_essai(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'deux-essais@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $reference = "klassci-v2-presentation-annonce-{$annonce->id}-courriel-{$id}";
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldReceive('getSetting')->times(4)->andReturn('');
        $client->shouldReceive('sendEmailMessage')->twice()
            ->withArgs(function ($charge, $key) use ($reference) {
                $this->assertSame($reference, $key);
                $this->assertSame($reference, $charge['metadata']['external_reference']);
                return true;
            })
            ->andReturn(
                new MailPulseResult(false, 'rate_limited', 429, 'req-429'),
                new MailPulseResult(true, 'accepted', 201, 'req-ok', 'mp-apres-429', null, null, null, 'accepted')
            );
        $job = new EnvoyerAnnonceCourriel($id);
        $job->handle($client, new CadenceMailPulse);
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame($reference, DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('mailpulse_request_id'));
        $job->handle($client, new CadenceMailPulse);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('submitted', $row->status);
        $this->assertSame($reference, $row->mailpulse_request_id);
        $this->assertSame('mp-apres-429', $row->mailpulse_message_id);
        $this->assertSame(2, (int) $row->attempts);
    }

    public function test_callback_v2_refuse_autre_tenant_et_reference_ancienne_sur_ligne_v2(): void
    {
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'v2-signature@etudiants-ecole.ci',
            'status' => 'submitted', 'submitted_at' => now(),
            'mailpulse_message_id' => 'mp-signature',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ref = "klassci-v2-esbtp-abidjan-annonce-{$annonce->id}-courriel-{$id}";
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update(['mailpulse_request_id' => $ref]);
        config([
            'app.tenant_code' => 'esbtp-abidjan',
            'services.mailpulse.external_organization_id' => 'org-test',
            'services.mailpulse.announcement_webhook_secret' => 'secret-v2',
        ]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckInstalled::class);
        $event = [
            'event_id' => 'evt-v2', 'tenant_id' => 'org-test',
            'type' => 'message.delivered', 'created_at' => '2026-10-30T02:00:00+00:00',
            'data' => ['message' => [
                'id' => 'mp-signature', 'channel' => 'email', 'status' => 'delivered',
                'external_tenant_id' => 'esbtp-abidjan',
                'recipient' => ['type' => 'email', 'value' => 'v2-signature@etudiants-ecole.ci'],
                'metadata' => [
                    'source' => 'klassci', 'workflow_event' => 'announcement_email',
                    'external_reference' => $ref,
                ],
            ]],
        ];
        $post = function (array $body) {
            $raw = json_encode($body, JSON_UNESCAPED_SLASHES);
            $timestamp = (string) time();
            return $this->call('POST', '/api/v1/mailpulse/announcement-events', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_MAILPULSE_TIMESTAMP' => $timestamp,
                'HTTP_X_MAILPULSE_SIGNATURE' => 'v1='.hash_hmac('sha256', $timestamp.'.'.$raw, 'secret-v2'),
            ], $raw);
        };
        $legacy = "klassci-annonce-{$annonce->id}-courriel-{$id}";
        $this->assertSame(202, $post(array_replace_recursive($event, ['data' => ['message' => ['metadata' => ['external_reference' => $legacy]]]]))->getStatusCode());
        $wrong = "klassci-v2-esbtp-yakro-annonce-{$annonce->id}-courriel-{$id}";
        $this->assertSame(202, $post(array_replace_recursive($event, ['data' => ['message' => ['metadata' => ['external_reference' => $wrong]]]]))->getStatusCode());
        $this->assertSame('submitted', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        $this->assertSame(200, $post($event)->getStatusCode());
        $this->assertSame(200, $post($event)->getStatusCode());
        $this->assertSame('delivered', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));

        $v3 = "klassci-v3-esbtp-abidjan-annonce-{$annonce->id}-courriel-{$id}-essai-2";
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
            'status' => 'submitted', 'mailpulse_request_id' => $v3,
            'provider_delivered_at' => null,
        ]);
        foreach ([$legacy, $ref, $v3] as $reference) {
            $post(array_replace_recursive($event, ['data' => ['message' => ['metadata' => ['external_reference' => $reference]]]]))->assertStatus(202);
        }
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $id, 'status' => 'submitted', 'mailpulse_request_id' => $v3,
            'provider_delivered_at' => null,
        ]);
    }

    public function test_un_get_ancien_n_ecrase_pas_une_reference_modifiee_pendant_le_reseau(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'race@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ref = "klassci-v2-esbtp-abidjan-annonce-{$annonce->id}-courriel-{$id}";
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update(['mailpulse_request_id' => $ref]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with($ref, 'esbtp-abidjan')
            ->andReturnUsing(function () use ($id) {
                // A competing administrative correction changed ownership
                // while MailPulse was being queried.
                DB::table('esbtp_annonce_email_deliveries')->where('id', $id)
                    ->update(['mailpulse_request_id' => 'klassci-v2-esbtp-yakro-annonce-9-courriel-9']);
                return [
                    'id' => 'mp-foreign', 'recipient' => 'race@etudiants-ecole.ci',
                    'status' => 'delivered', 'delivered_at' => now()->toIso8601String(),
                    'error_code' => null, 'delivery_delays' => [],
                ];
            });
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(2);
        $this->assertSame(0, $result['delivrees']);
        $row = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('awaiting_dispatch', $row->status);
        $this->assertNull($row->mailpulse_message_id);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_callback_failed_ne_possede_pas_la_prise_courante(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['services.mailpulse.announcement_stale_minutes' => 15]);
        $annonce = $this->annonce();
        $ids = [];
        foreach ([
            'retrying' => ['status' => 'retrying', 'error_code' => 'local_rate_limit'],
            'active' => ['status' => 'processing', 'processing_at' => now()->subMinute()],
            'stale' => ['status' => 'processing', 'processing_at' => now()->subMinutes(20)],
            'uncertain' => ['status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown'],
        ] as $nom => $attributs) {
            $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId($attributs + [
                'annonce_id' => $annonce->id, 'email' => $nom.'@etudiants-ecole.ci',
                'attempts' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[$nom] = $id;
            $avant = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
            // A recreated job only knows the delivery ID, not the active lease.
            (new EnvoyerAnnonceCourriel($id))->failed(new \RuntimeException('worker timeout'));
            $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first());
        }

        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        foreach (['stale', 'uncertain'] as $nom) {
            $reader->shouldReceive('lireParReference')->once()
                ->with("klassci-annonce-{$annonce->id}-courriel-{$ids[$nom]}", 'presentation')
                ->andReturn('introuvable');
        }
        $result = (new SynchroniserCourrielsAnnonce($reader))->synchroniser(5);
        $this->assertSame(1, $result['quarantaines']);
        $this->assertSame(2, $result['sans_preuve']);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $ids['stale'], 'status' => 'awaiting_dispatch', 'error_code' => 'queue_outcome_unknown',
            'provider_failed_at' => null,
        ]);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $ids['active'], 'status' => 'processing', 'attempts' => 2,
        ]);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $ids['retrying'], 'status' => 'retrying', 'error_code' => 'local_rate_limit',
        ]);
        Bus::assertNothingDispatched();
    }

    public function test_la_reprise_de_queue_sync_est_une_simulation_par_defaut(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['queue.default' => 'database']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'locale@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->artisan('annonces:recuperer-file', ['--annonce' => $annonce->id])
            ->assertExitCode(0);
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_la_reprise_est_bornee_et_ne_remet_pas_en_file_les_messages_incertain_ou_rebondis(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['queue.default' => 'database', 'app.tenant_code' => 'presentation']);
        $annonce = $this->annonce();
        $ids = [];
        foreach ([
            ['email' => 'a@etudiants-ecole.ci', 'status' => 'retrying', 'error_code' => 'local_rate_limit'],
            ['email' => 'b@etudiants-ecole.ci', 'status' => 'retrying', 'error_code' => 'local_rate_limit'],
            ['email' => 'c@etudiants-ecole.ci', 'status' => 'retrying', 'error_code' => 'local_rate_limit'],
            ['email' => 'd@etudiants-ecole.ci', 'status' => 'retrying', 'error_code' => 'pre_submission_exception'],
            ['email' => 'e@etudiants-ecole.ci', 'status' => 'failed', 'error_code' => 'email_bounced'],
            ['email' => 'f@etudiants-ecole.ci', 'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown'],
        ] as $row) {
            $ids[] = DB::table('esbtp_annonce_email_deliveries')->insertGetId($row + [
                'annonce_id' => $annonce->id, 'attempts' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        foreach (array_slice($ids, 0, 3) as $idLivraison) {
            DB::table('esbtp_annonce_email_deliveries')->where('id', $idLivraison)->update([
                'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle(
                    'presentation', $annonce->id, $idLivraison
                ),
            ]);
        }

        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true, '--limit' => 2,
        ])->assertExitCode(0);
        $this->assertSame('pending', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[0])->value('status'));
        $this->assertSame('pending', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[1])->value('status'));
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[2])->value('status'));
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[3])->value('status'));
        $this->assertSame('failed', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[4])->value('status'));
        $this->assertSame('awaiting_dispatch', DB::table('esbtp_annonce_email_deliveries')->where('id', $ids[5])->value('status'));
        Bus::assertDispatchedTimes(EnvoyerAnnonceCourriel::class, 2);

        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true, '--limit' => 2,
        ])->assertExitCode(0);
        Bus::assertDispatchedTimes(EnvoyerAnnonceCourriel::class, 3);
    }

    public function test_la_reprise_refuse_une_queue_sync_ou_un_autre_tenant(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        DB::table('esbtp_annonce_email_deliveries')->insert([
            'annonce_id' => $annonce->id, 'email' => 'locale@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        config(['queue.default' => 'sync']);
        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation', '--execute' => true,
        ])->assertExitCode(1);
        config(['queue.default' => 'database']);
        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'esbtp-abidjan', '--execute' => true,
        ])->assertExitCode(1);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }


    public function test_la_reprise_ignore_une_mauvaise_reference_v2_en_tete_de_lot(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $premier = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'mauvais@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'mailpulse_request_id' => 'klassci-v2-autre-ecole-annonce-1-courriel-1',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $second = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'bon@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $second)->update([
            'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle(
                'presentation', $annonce->id, $second
            ),
        ]);

        $this->artisan('annonces:recuperer-file', ['--annonce' => $annonce->id])
            ->expectsOutputToContain('1 strictement récupérables')
            ->assertExitCode(0);
        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true, '--limit' => 1,
        ])->assertExitCode(0);
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $premier)->value('status'));
        $this->assertSame('pending', DB::table('esbtp_annonce_email_deliveries')->where('id', $second)->value('status'));
        Bus::assertDispatchedTimes(EnvoyerAnnonceCourriel::class, 1);
    }

    public function test_la_reprise_refuse_un_dispatch_differe_apres_commit(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['queue.connections.database.after_commit' => true]);
        $annonce = $this->annonce();

        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true,
        ])->assertExitCode(1);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_un_rebond_precedent_bloque_le_nouvel_envoi_sans_http(): void
    {
        $ancienne = $this->annonce();
        DB::table('esbtp_annonce_email_deliveries')->insert([
            'annonce_id' => $ancienne->id, 'email' => 'rebond@etudiants-ecole.ci',
            'status' => 'failed', 'error_code' => 'email_bounced',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $nouvelle = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $nouvelle->id, 'email' => 'rebond@etudiants-ecole.ci',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $client = Mockery::mock(MailPulseClient::class);
        $client->shouldNotReceive('sendEmailMessage');
        (new EnvoyerAnnonceCourriel($id))->handle($client, new CadenceMailPulse);

        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->first();
        $this->assertSame('failed', $ligne->status);
        $this->assertSame('suppressed_by_history', $ligne->error_code);
        $this->assertNull($ligne->provider_failed_at);
    }

    public function test_la_reprise_exclut_une_adresse_deja_rebondie_sur_une_autre_annonce(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $ancienne = $this->annonce();
        DB::table('esbtp_annonce_email_deliveries')->insert([
            'annonce_id' => $ancienne->id, 'email' => 'historique@etudiants-ecole.ci',
            'status' => 'failed', 'error_code' => 'email_bounced',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'historique@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
            'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle(
                'presentation', $annonce->id, $id
            ),
        ]);
        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true,
        ])->assertExitCode(0);
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_la_reprise_insere_un_vrai_job_database_sans_emettre_de_courriel(): void
    {
        // Contrairement à Bus::fake, ce cas vérifie la file SQL réelle.
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false]);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'queue-reelle@etudiants-ecole.ci',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
            'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle(
                'presentation', $annonce->id, $id
            ),
        ]);
        $avant = DB::table('jobs')->where('queue', 'annonces')->count();

        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true, '--limit' => 1,
        ])->assertExitCode(0);

        $this->assertSame('pending', DB::table('esbtp_annonce_email_deliveries')
            ->where('id', $id)->value('status'));
        $this->assertSame($avant + 1, DB::table('jobs')->where('queue', 'annonces')->count());
        $this->assertNull(DB::table('esbtp_annonce_email_deliveries')
            ->where('id', $id)->value('submitted_at'));
    }

    public function test_la_reprise_refuse_une_file_database_sur_une_autre_connexion(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        config(['queue.connections.database.connection' => 'base-autre-instance']);

        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation',
            '--execute' => true,
        ])->assertExitCode(1);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_la_reprise_et_le_ciblage_ecartent_les_domaines_factices_centraux(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'compte@esbtp.edu',
            'status' => 'retrying', 'error_code' => 'local_rate_limit',
            'attempts' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->update([
            'mailpulse_request_id' => \App\Services\Annonces\ReferenceCourrielAnnonce::nouvelle(
                'presentation', $annonce->id, $id
            ),
        ]);

        $this->artisan('annonces:recuperer-file', ['--annonce' => $annonce->id])
            ->expectsOutputToContain('0 strictement récupérables')
            ->assertExitCode(0);
        $this->artisan('annonces:recuperer-file', [
            '--annonce' => $annonce->id, '--tenant' => 'presentation', '--execute' => true,
        ])->assertExitCode(0);
        $this->assertSame('retrying', DB::table('esbtp_annonce_email_deliveries')->where('id', $id)->value('status'));
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);

        $etudiant = new \App\Models\ESBTPEtudiant(['email_personnel' => 'Eleve@ESBTP.edu.ci', 'email' => 'vrai@etudiants-ecole.ci']);
        $this->assertSame('vrai@etudiants-ecole.ci', CiblageCourrielsAnnonce::adresse($etudiant));
    }

    public function test_retard_retrouve_par_reference_est_compte_sans_reexpedition_et_date_stable(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $id = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'retard@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()
            ->with("klassci-annonce-{$annonce->id}-courriel-{$id}", 'esbtp-abidjan')
            ->andReturn([
                'id' => 'mp-retard', 'recipient' => 'retard@etudiants-ecole.ci',
                'status' => 'sent', 'delivered_at' => null, 'error_code' => null,
                'delivery_delays' => [
                    ['occurred_at' => '2026-12-01T01:00:00+00:00'],
                    ['occurred_at' => '2026-12-01T02:00:00+00:00'],
                ],
            ]);
        $reader->shouldReceive('lire')->once()->with('mp-retard')->andReturn([
            'status' => 'sent', 'delivered_at' => null, 'error_code' => null,
            'delivery_delays' => [['occurred_at' => '2026-12-01T01:00:00+00:00']],
        ]);
        $service = new SynchroniserCourrielsAnnonce($reader);
        $this->assertSame(1, $service->synchroniser(2)['retardees']);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $id, 'mailpulse_message_id' => 'mp-retard', 'status' => 'delayed',
            'provider_delayed_at' => '2026-12-01 02:00:00', 'error_code' => null,
        ]);
        $service->synchroniser(2);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $id, 'status' => 'delayed', 'provider_delayed_at' => '2026-12-01 02:00:00',
        ]);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_un_message_introuvable_ne_monopolise_pas_le_prochain_lot(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $ids = [];
        foreach ([1, 2] as $i) {
            $ids[$i] = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => "rotation{$i}@etudiants-ecole.ci",
                'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
                'created_at' => now()->subDays(2), 'updated_at' => now()->subHours(3 - $i),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        foreach ($ids as $id) {
            $reader->shouldReceive('lireParReference')->once()->ordered()
                ->with("klassci-annonce-{$annonce->id}-courriel-{$id}", 'esbtp-abidjan')
                ->andReturn('introuvable');
        }
        $service = new SynchroniserCourrielsAnnonce($reader);
        $this->assertSame(1, $service->synchroniser(1)['sans_preuve']);
        $this->assertSame(1, $service->synchroniser(1)['sans_preuve']);
        foreach ($ids as $id) {
            $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
                'id' => $id, 'status' => 'awaiting_dispatch', 'mailpulse_message_id' => null,
                'error_code' => 'submission_outcome_unknown',
            ]);
        }
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_rapprochement_partage_le_budget_par_anciennete_sans_priorite_aux_ids(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        config(['app.tenant_code' => 'esbtp-abidjan']);
        $annonce = $this->annonce();
        $unknown = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
            'annonce_id' => $annonce->id, 'email' => 'ancien@etudiants-ecole.ci',
            'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'created_at' => now()->subDays(2), 'updated_at' => now()->subHours(4),
        ]);
        foreach ([1, 2] as $i) {
            DB::table('esbtp_annonce_email_deliveries')->insert([
                'annonce_id' => $annonce->id, 'email' => "connu{$i}@etudiants-ecole.ci",
                'status' => 'submitted', 'mailpulse_message_id' => "mp-connu{$i}",
                'created_at' => now()->subDays(2), 'updated_at' => now()->subHours(3 - $i),
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldReceive('lireParReference')->once()->ordered()
            ->with("klassci-annonce-{$annonce->id}-courriel-{$unknown}", 'esbtp-abidjan')->andReturn('introuvable');
        $reader->shouldReceive('lire')->once()->ordered()->with('mp-connu1')->andReturn([
            'status' => 'sent', 'error_code' => null, 'delivered_at' => null, 'delivery_delays' => [],
        ]);
        $reader->shouldReceive('lire')->once()->ordered()->with('mp-connu2')->andReturn([
            'status' => 'sent', 'error_code' => null, 'delivered_at' => null, 'delivery_delays' => [],
        ]);
        $service = new SynchroniserCourrielsAnnonce($reader);
        $premier = $service->synchroniser(1);
        $this->assertSame(1, $premier['sans_preuve']);
        $this->assertSame(0, $premier['lues']);
        $second = $service->synchroniser(2);
        $this->assertSame(2, $second['lues']);
        $this->assertSame(2, $second['en_transit']);
        $this->assertDatabaseHas('esbtp_annonce_email_deliveries', [
            'id' => $unknown, 'status' => 'awaiting_dispatch', 'error_code' => 'submission_outcome_unknown',
            'mailpulse_message_id' => null,
        ]);
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }

    public function test_diagnostic_ancien_est_pagine_local_et_sans_effet_sur_les_livraisons(): void
    {
        Bus::fake([EnvoyerAnnonceCourriel::class]);
        $annonce = $this->annonce();
        $autre = $this->annonce();
        $ancien = now()->subDays(31);
        $ids = [];
        foreach (['pending', 'awaiting_dispatch', 'delayed', 'delivered', 'failed'] as $statut) {
            $ids[$statut] = DB::table('esbtp_annonce_email_deliveries')->insertGetId([
                'annonce_id' => $annonce->id, 'email' => "{$statut}@etudiants-ecole.ci",
                'status' => $statut, 'created_at' => $ancien, 'updated_at' => $ancien,
            ]);
        }
        foreach ([[$autre->id, $ancien], [$annonce->id, now()->subDays(29)]] as $i => [$idAnnonce, $date]) {
            DB::table('esbtp_annonce_email_deliveries')->insert([
                'annonce_id' => $idAnnonce, 'email' => "hors-perimetre{$i}@etudiants-ecole.ci",
                'status' => 'delayed', 'created_at' => $date, 'updated_at' => $date,
            ]);
        }
        $reader = Mockery::mock(MailPulseStatutsMessages::class);
        $reader->shouldNotReceive('lire');
        $reader->shouldNotReceive('lireParReference');
        $this->app->instance(MailPulseStatutsMessages::class, $reader);
        $service = app(SynchroniserCourrielsAnnonce::class);
        $avant = DB::table('esbtp_annonce_email_deliveries')->orderBy('id')->get()->toArray();

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $page = $service->diagnostiquerAnciennes($annonce->id, 0, 2);
            $sql = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(1, $sql);
        $this->assertStringNotContainsString('count(', strtolower($sql[0]['query']));
        $this->assertSame(['total_page' => 2, 'statuts' => ['awaiting_dispatch' => 1, 'pending' => 1],
            'apres_id' => $ids['awaiting_dispatch']], $page);

        $this->artisan('annonces:synchroniser-courriels', [
            '--diagnostic' => true, '--annonce' => $annonce->id, '--apres-id' => $page['apres_id'], '--max' => 2,
        ])->expectsOutput('Livraisons anciennes non terminales — lignes de cette page : 1')
            ->expectsOutput('delayed : 1')->expectsOutput('Fin de la sélection.')->assertExitCode(0);
        $this->artisan('annonces:synchroniser-courriels', ['--diagnostic' => true])->assertExitCode(2);
        $this->artisan('annonces:synchroniser-courriels', ['--annonce' => $annonce->id])->assertExitCode(2);
        $this->assertEquals($avant, DB::table('esbtp_annonce_email_deliveries')->orderBy('id')->get()->toArray());
        Bus::assertNotDispatched(EnvoyerAnnonceCourriel::class);
    }
}
