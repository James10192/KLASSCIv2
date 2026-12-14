<?php

namespace Tests\Feature\Academique;

use App\Domain\Academique\AnneesUniversitaires;
use App\Models\ESBTPAnneeUniversitaire as Annee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AnneeDeTravailTest extends TestCase
{
    use DatabaseTransactions;

    public function test_la_configuration_prime_meme_apres_les_cours_et_les_conflits_imposent_un_choix(): void
    {
        Annee::query()->update(['is_current' => false, 'is_active' => false]);
        $service = app(AnneesUniversitaires::class);
        $jour = today();
        $creer = fn ($debut, $fin, $courante = false) => Annee::create([
            'name' => uniqid('test-'),
            'start_date' => $debut,
            'end_date' => $fin,
            'is_current' => $courante,
            'is_active' => true,
        ]);

        $creer($jour->copy()->addYears(12), $jour->copy()->addYears(13));
        $this->assertNull($service->anneeDeTravail($jour));
        $ouverte = $creer($jour, $jour->copy()->addMonths(8));
        $this->assertTrue($ouverte->is($service->anneeDeTravail($jour)));
        $this->assertNull($service->idCourante());
        $creer($jour->copy()->subMonths(8), $jour);
        $this->assertNull($service->anneeDeTravail($jour));

        $ancienne = $creer($jour->copy()->subYears(2), $jour->copy()->subYear(), true);
        $this->assertTrue($ancienne->is($service->anneeDeTravail($jour)));
        Annee::flushCurrentCache();
        try {
            $this->assertTrue($ancienne->is(Annee::anneeCourante()));
            $this->assertTrue($ancienne->is(Annee::getCurrent()));
        } finally {
            Annee::flushCurrentCache();
        }
        $ouverte->update(['is_current' => true]);
        $this->assertNull($service->anneeDeTravail($jour));
        $this->assertNull($service->idCourante());
    }
}
