<?php

namespace Tests\Unit\Academique;

use App\Domain\Academique\ResolveurInscriptions;
use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPInscription as Inscription;
use Tests\TestCase;

class ResolveurInscriptionsTest extends TestCase
{
    public function test_import_tardif_annulation_futur_et_conflit(): void
    {
        $ligne = function ($id, $offset, $status) {
            $debut = today()->addYears($offset);
            $annee = (new Annee)->forceFill(['id' => $id, 'start_date' => $debut, 'end_date' => $debut->copy()->addMonths(9)]);
            return (new Inscription)->forceFill(['id' => $id, 'annee_universitaire_id' => $id,
                'status' => $status, 'created_at' => now()->subYears($offset + 3)])
                ->setRelation('anneeUniversitaire', $annee);
        };
        $a = $ligne(9, -2, 'active');
        $b = $ligne(1, -1, 'terminée');
        $lignes = collect([$b, $ligne(2, 1, 'active'), $a, $ligne(4, 0, 'annulée')]);
        $r = new ResolveurInscriptions($lignes);
        $this->assertSame([9, 1, 4, 2], $r->parcours()->pluck('id')->all());
        $this->assertSame($b, $r->dernierePertinente());
        $this->assertCount(1, $r->futures(today()->toDateString()));
        $r = new ResolveurInscriptions($lignes->push($ligne(3, -1, 'active')));
        $this->assertTrue($r->conflit($b));
        $this->assertNull($r->dernierePertinente());
        $a->anneeUniversitaire->start_date = null;
        $this->assertNull(ResolveurInscriptions::debut($a));
    }
}
