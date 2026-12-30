<?php

namespace Tests\Unit\Paiements;

use App\Services\PaymentStatsService;
use PHPUnit\Framework\TestCase;

final class SuiviSouscriptionsTest extends TestCase
{
    private function suivi(?int $filtre = null): array
    {
        // Cas de ventilation avec identifiants fictifs.
        return (new PaymentStatsService)->rapprocher(
            collect([(object) ['id' => 1], (object) ['id' => 2], (object) ['id' => 3], (object) ['id' => 4]]),
            collect([(object) ['id' => 10], (object) ['id' => 20], (object) ['id' => 30]]),
            [1 => [10 => 120000, 20 => 43500], 2 => [10 => 120000, 20 => 43500], 3 => [10 => 210000, 20 => 60000]],
            [1 => [10 => 100000, 20 => 43500, 30 => 20000], 2 => [10 => 90000, 20 => 63500], 3 => [10 => 220000, 20 => 60000]],
            [1 => 163500, 2 => 153500, 3 => 280000],
            $filtre
        );
    }

    public function test_les_soldes_sont_calcules_separement_par_dossier_et_par_frais(): void
    {
        $totaux = $this->suivi()['vueEnsemble'];
        self::assertEquals(597000, $totaux['montant_total_attendu']);
        self::assertEquals(597000, $totaux['net_valide']);
        self::assertEquals(547000, $totaux['montant_total_recu']);
        self::assertEquals(50000, $totaux['a_ventiler']);
        self::assertEquals(10000, $totaux['reste_annuel']);
        self::assertEquals(10000, $totaux['credit']);
        self::assertSame(2, $totaux['etudiants_en_regle']);
        self::assertSame(1, $totaux['etudiants_en_retard']);
        self::assertSame(0, $totaux['etudiants_non_payes']);
    }

    public function test_la_liste_et_les_kpi_plafonnent_les_montants_avant_addition(): void
    {
        $suivi = $this->suivi(10);
        $details = $suivi['detailsCategorie'];
        $ligne = $details['etudiants_a_jour']->sole();
        self::assertEquals(210000, $ligne['montant_paye']);
        self::assertEquals(10000, $ligne['credit']);
        self::assertEquals(0, $ligne['solde']);
        self::assertEquals(100, $ligne['pourcentage']);
        self::assertEquals(400000, $details['montant_total_recu']);
        self::assertEquals(50000, $suivi['vueEnsemble']['reste_annuel']);
        self::assertEquals(10000, $suivi['vueEnsemble']['credit']);
        self::assertEquals(50000, $details['etudiants_en_retard']->sum('solde'));
    }

    public function test_souscription_manquante_exclue_de_la_dette_et_versement_signale(): void
    {
        $suivi = $this->suivi(30);
        self::assertEquals(0, $suivi['detailsCategorie']['montant_total_attendu']);
        self::assertCount(0, $suivi['detailsCategorie']['etudiants_non_payes']);
        self::assertCount(0, $suivi['detailsCategorie']['etudiants_a_jour']);
        self::assertEquals(20000, $suivi['vueEnsemble']['a_ventiler']);
        self::assertEquals(20000, $suivi['aVerifier']->sole()['credit']);
    }

    public function test_un_versement_non_ventile_reduit_uniquement_le_solde_annuel(): void
    {
        $suivi = (new PaymentStatsService)->rapprocher(
            collect([(object) ['id' => 1]]),
            collect([(object) ['id' => 10]]),
            [1 => [10 => 120000]],
            [1 => [10 => 90000]],
            [1 => 110000]
        );

        self::assertEquals(90000, $suivi['vueEnsemble']['montant_total_recu']);
        self::assertEquals(90000, $suivi['statistiquesCategories']->sole()['montant_total_recu']);
        self::assertEquals(10000, $suivi['vueEnsemble']['reste_annuel']);
        self::assertEquals(20000, $suivi['aVerifier']->sole()['montant']);
        self::assertEquals(0, $suivi['vueEnsemble']['credit']);
    }
}
