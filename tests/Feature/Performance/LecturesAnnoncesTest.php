<?php

namespace Tests\Feature\Performance;

use App\Http\Controllers\ESBTPAnnonceController;
use App\Models\ESBTPAnnonce;
use App\Models\ESBTPEtudiant;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\TestCase;

class LecturesAnnoncesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lectures_par_type_et_par_etudiant_en_deux_requetes_au_plus(): void
    {
        $etudiant = ESBTPEtudiant::factory()->create();
        $autre = ESBTPEtudiant::factory()->create();
        $date = '2026-12-01 08:00:00';
        $ids = [];
        $attendu = [];

        // Trois types, pivot personnel non lu, lecture collective absente et
        // lecture d'un autre étudiant : aucun état ne doit fuiter.
        foreach (range(1, 12) as $i) {
            $type = ['general', 'classe', 'etudiant'][($i - 1) % 3];
            $id = DB::table('esbtp_annonces')->insertGetId([
                'titre' => 'Annonce test '.$i, 'contenu' => 'Test',
                'type' => $type, 'date_publication' => now(),
                'is_published' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $ids[] = $id;
            $lu = $i % 2 === 0;
            $attendu[$id] = [$lu, $lu ? $date : null];
            if ($type === 'etudiant') {
                DB::table('esbtp_annonce_etudiant')->insert([
                    ['annonce_id' => $id, 'etudiant_id' => $etudiant->id, 'is_read' => $lu, 'read_at' => $lu ? $date : null],
                    ['annonce_id' => $id, 'etudiant_id' => $autre->id, 'is_read' => true, 'read_at' => $date],
                ]);
            } else {
                DB::table('esbtp_annonce_lectures')->insert([
                    'annonce_id' => $id, 'etudiant_id' => $autre->id, 'read_at' => $date,
                ]);
                if ($lu) {
                    DB::table('esbtp_annonce_lectures')->insert([
                        'annonce_id' => $id, 'etudiant_id' => $etudiant->id, 'read_at' => $date,
                    ]);
                }
            }
        }

        $controleur = new ESBTPAnnonceController($this->createMock(NotificationService::class));
        $methode = new ReflectionMethod($controleur, 'marquerLecture');
        foreach ([[], array_slice($ids, 0, 1), array_slice($ids, 0, 3), $ids] as $selection) {
            $tranche = $selection === [] ? new Collection() : ESBTPAnnonce::query()
                ->whereIn('id', $selection)->orderBy('id')->get();
            $page = new LengthAwarePaginator($tranche, count($selection), 12);
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $methode->invoke($controleur, $page, $etudiant);
                $requetes = DB::getQueryLog();
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $this->assertCount(match (count($selection)) { 0 => 0, 1 => 1, default => 2 }, $requetes);
            foreach ($tranche as $annonce) {
                $this->assertSame($attendu[$annonce->id], [
                    $annonce->is_read, $annonce->read_at === null ? null : (string) $annonce->read_at,
                ]);
                $this->assertFalse($annonce->relationLoaded('etudiants'));
            }
        }
    }

    public function test_marquer_tout_preserve_la_premiere_lecture_et_exclut_les_annonces_invisibles(): void
    {
        $user = \App\Models\User::factory()->create();
        $etudiant = ESBTPEtudiant::factory()->create(['user_id' => $user->id]);
        $autre = ESBTPEtudiant::factory()->create();
        \App\Models\ESBTPAnneeUniversitaire::factory()->create(['is_current' => true]);
        $this->actingAs($user);
        request()->headers->set('X-Requested-With', 'XMLHttpRequest');
        $controleur = new ESBTPAnnonceController($this->createMock(NotificationService::class));
        $date = '2026-12-01 08:00:00';
        $creer = fn (array $attributs) => DB::table('esbtp_annonces')->insertGetId(array_merge([
            'titre' => 'Test lecture', 'contenu' => 'Test', 'type' => 'general',
            'is_published' => true, 'date_publication' => now()->subDay(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attributs));

        $general = $creer([]);
        $dejaLu = $creer([]);
        $expire = $creer(['date_expiration' => now()->subHour()]);
        $futur = $creer(['date_publication' => now()->addDay()]);
        $brouillon = $creer(['is_published' => false]);
        $classeInaccessible = $creer(['type' => 'classe']);
        $personnel = $creer(['type' => 'etudiant']);
        $personnelLu = $creer(['type' => 'etudiant']);
        $personnelAutre = $creer(['type' => 'etudiant']);
        $personnelExpire = $creer(['type' => 'etudiant', 'date_expiration' => now()->subHour()]);

        DB::table('esbtp_annonce_lectures')->insert([
            'annonce_id' => $dejaLu, 'etudiant_id' => $etudiant->id, 'read_at' => $date,
        ]);
        foreach ([[$personnel, $etudiant->id, false], [$personnelLu, $etudiant->id, true],
            [$personnelAutre, $autre->id, false], [$personnelExpire, $etudiant->id, false]] as [$id, $eleve, $lu]) {
            DB::table('esbtp_annonce_etudiant')->insert([
                'annonce_id' => $id, 'etudiant_id' => $eleve, 'is_read' => $lu, 'read_at' => $lu ? $date : null,
            ]);
        }

        for ($i = 0; $i < 2; $i++) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $response = $controleur->markAllAsRead();
                $writes = array_filter(DB::getQueryLog(), fn ($q) => preg_match('/^\s*(update|insert)\b/i', $q['query']));
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $this->assertSame(200, $response->getStatusCode(), $response->getContent());
            $this->assertCount(2, $writes);
        }
        $this->assertSame($date, DB::table('esbtp_annonce_lectures')->where('annonce_id', $dejaLu)->where('etudiant_id', $etudiant->id)->value('read_at'));
        $this->assertSame($date, DB::table('esbtp_annonce_etudiant')->where('annonce_id', $personnelLu)->value('read_at'));
        $this->assertDatabaseHas('esbtp_annonce_lectures', ['annonce_id' => $general, 'etudiant_id' => $etudiant->id]);
        $this->assertDatabaseHas('esbtp_annonce_etudiant', ['annonce_id' => $personnel, 'is_read' => true]);
        foreach ([$expire, $futur, $brouillon, $classeInaccessible] as $id) {
            $this->assertDatabaseMissing('esbtp_annonce_lectures', ['annonce_id' => $id, 'etudiant_id' => $etudiant->id]);
        }
        foreach ([$personnelAutre, $personnelExpire] as $id) {
            $this->assertDatabaseHas('esbtp_annonce_etudiant', ['annonce_id' => $id, 'is_read' => false]);
        }

        foreach ([$expire, $futur, $brouillon, $classeInaccessible, $personnelAutre] as $id) {
            try {
                $controleur->markAsRead($id);
                $this->fail('Une annonce invisible ne doit pas être accessible par son ID.');
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $this->assertTrue(true);
            }
        }
        foreach ([$personnelLu, $dejaLu] as $id) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $response = $controleur->markAsRead($id);
                $writes = array_filter(DB::getQueryLog(), fn ($q) => preg_match('/^\s*(update|insert)\b/i', $q['query']));
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $this->assertSame(200, $response->getStatusCode());
            $this->assertCount(1, $writes);
        }
        $this->assertSame($date, DB::table('esbtp_annonce_etudiant')->where('annonce_id', $personnelLu)->value('read_at'));
        $this->assertSame($date, DB::table('esbtp_annonce_lectures')->where('annonce_id', $dejaLu)->where('etudiant_id', $etudiant->id)->value('read_at'));
    }

    public function test_notification_generale_traverse_deux_lots_sans_requete_utilisateur_par_etudiant(): void
    {
        $auteur = \App\Models\User::factory()->create();
        ESBTPEtudiant::factory()->create(['user_id' => $auteur->id]);
        ESBTPEtudiant::factory()->create(['user_id' => null]);
        $destinataires = [];
        for ($i = 0; $i < 201; $i++) {
            $user = \App\Models\User::factory()->create();
            ESBTPEtudiant::factory()->create(['user_id' => $user->id]);
            $destinataires[] = $user->id;
        }

        $annonce = ESBTPAnnonce::create([
            'titre' => 'Budget SQL notifications', 'contenu' => 'Test sans transport externe',
            'type' => 'general', 'date_publication' => now(), 'is_published' => true, 'priorite' => 0,
        ]);
        $service = new NotificationService();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $service->notifyNewAnnouncement($annonce, $auteur);
            $requetes = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $lignes = DB::table('custom_notifications')->where('title', 'Nouvelle annonce: '.$annonce->titre)
            ->orderBy('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        sort($destinataires);
        $this->assertSame($destinataires, $lignes);
        $lecturesUtilisateurs = array_filter($requetes, fn ($q) => preg_match('/^\s*select\s+[\x60"]?id[\x60"]?\s+from\s+[\x60"]?users[\x60"]?\s/i', $q['query']));
        $this->assertCount(2, $lecturesUtilisateurs, 'Une seule lecture des utilisateurs par lot de 200.');
    }
}
