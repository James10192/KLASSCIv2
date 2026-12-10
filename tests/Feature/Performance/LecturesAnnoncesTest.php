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
}
