<?php

namespace Tests\Unit\Workflows;

use PHPUnit\Framework\TestCase;

class LaravelCIPathCoverageTest extends TestCase
{
    public function test_les_suites_metier_performance_sont_executees_sur_mariadb(): void
    {
        $workflow = file_get_contents(dirname(__DIR__, 3).'/.github/workflows/laravel-ci.yml');
        $this->assertNotFalse($workflow);
        $position = strpos($workflow, '  performance-mariadb:');
        $this->assertNotFalse($position);
        $job = substr($workflow, $position);
        $this->assertStringContainsString('image: mariadb:10.11', $job);
        $this->assertStringContainsString('DB_DATABASE: klassci_testing', $job);
        foreach ([
            'tests/Feature/Paiements/PerimetreAnneeDettePaiementsTest.php',
            'tests/Feature/Performance/FicheEtudiantRequetesTest.php',
            'tests/Feature/Etudiants/FicheEtudiantFinancesMasqueesTest.php',
            'tests/Feature/Finances/SituationFinanciereEtudiantTest.php',
            'tests/Feature/Paiements/ReliquatCaisseAjaxTest.php',
            'tests/Feature/Paiements/EtatRecuPaiementTest.php',
            'tests/Feature/Performance/SeriesMensuellesDashboardTest.php',
            'tests/Feature/Bts/PreflightBulletinVideTest.php',
            'tests/Feature/LMD/LiveResultsPreflightFlowTest.php',
            'tests/Feature/RendezVous/RechercheRdvTest.php',
            'tests/Feature/Navbar/ActionsRapidesSelonLesDroitsTest.php',
        ] as $suite) {
            $this->assertStringContainsString('run: php artisan test '.$suite.' --stop-on-failure', $job);
        }
    }

    public function test_each_artisan_test_invocation_has_at_most_one_positional_test_file(): void
    {
        $workflow = file_get_contents(dirname(__DIR__, 3).'/.github/workflows/laravel-ci.yml');
        $this->assertNotFalse($workflow);

        preg_match_all('/^\\s*(?:run:\\s*)?php artisan test ([^\\r\\n]+)$/m', $workflow, $commands);
        $this->assertGreaterThanOrEqual(20, count($commands[1]), 'Les commandes de la CI doivent etre inspectees.');

        foreach ($commands[1] as $arguments) {
            preg_match_all('~tests/[^\\s]+?\\.php\\b~', $arguments, $paths);
            $this->assertLessThanOrEqual(
                1,
                count($paths[0]),
                'PHPUnit ignore les chemins positionnels suivants : '.$arguments
            );
        }
    }
}
