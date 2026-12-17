<?php

namespace Tests\Unit;

use App\Http\Requests\Resultat\ResultatsFilterRequest;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

final class PerimetreListeResultatsTest extends TestCase
{
    public function test_liste_et_defilement_limitent_aux_inscriptions_actives_de_l_annee_de_travail(): void
    {
        foreach ([[], ['classe_id' => '65'], ['annee_universitaire_id' => '', 'include_all_statuses' => '0']] as $params) {
            $request = Request::create('/esbtp/resultats', 'GET', $params);
            self::assertSame([5, false], ResultatsFilterRequest::perimetreListe($request, static fn () => 5));
        }
    }

    public function test_annee_historique_explicite_et_inclusion_volontaire_des_inactifs(): void
    {
        $request = Request::create('/esbtp/resultats', 'GET', [
            'annee_universitaire_id' => '4',
            'include_all_statuses' => '1',
            'page' => '2',
        ]);

        self::assertSame([4, true], ResultatsFilterRequest::perimetreListe(
            $request, static fn () => throw new \LogicException('Lecture inutile de la configuration')
        ));
    }

    public function test_sans_annee_configuree_la_resolution_ne_devine_pas_un_identifiant(): void
    {
        $request = Request::create('/esbtp/resultats');
        self::assertSame([null, false], ResultatsFilterRequest::perimetreListe($request, static fn () => null));
    }
}
