<?php

namespace Tests\Feature\Diplomes;

use App\Support\Recherche\IndexDesPages;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Tests\TestCase;

final class NavigationDiplomesLmdTest extends TestCase
{
    public function test_la_recherche_distingue_les_droits_lmd_du_registre_et_des_modeles(): void
    {
        $index = app(IndexDesPages::class);
        $registre = 'esbtp.diplomes.index';
        $modeles = 'esbtp.diplomes.modeles.index';

        foreach ([
            [['diplomes.view', 'diplomes.templates'], []],
            [['module.lmd.access', 'diplomes.view'], [$registre]],
            [['module.lmd.access', 'diplomes.templates'], [$modeles]],
            [['module.lmd.access', 'diplomes.view', 'diplomes.templates'], [$registre, $modeles]],
        ] as [$droits, $attendues]) {
            $agent = $this->createMock(Authorizable::class);
            $agent->method('can')->willReturnCallback(fn ($droit) => in_array($droit, $droits, true));
            $pages = $index->chercher('LMD', $agent, 100);
            $trouvees = array_intersect(array_column($pages, 'route'), [$registre, $modeles]);
            $this->assertEqualsCanonicalizing($attendues, $trouvees);
        }
    }
}
