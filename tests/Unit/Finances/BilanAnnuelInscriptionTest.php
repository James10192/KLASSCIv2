<?php

namespace Tests\Unit\Finances;

use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPPaiement;
use App\Services\Finances\BilanAnnuelInscription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\DossiersAuditFinancier;

final class BilanAnnuelInscriptionTest extends TestCase
{
    private function frais(int $id, int $montant, array $extra = []): ESBTPFraisSubscription
    {
        return (new ESBTPFraisSubscription())->setRawAttributes($extra + [
            'frais_category_id' => $id, 'amount' => $montant,
            'is_active' => true, 'satisfied_in_kind' => false,
        ]);
    }

    private function paiement(int $montant, array $extra = []): ESBTPPaiement
    {
        return (new ESBTPPaiement())->setRawAttributes($extra + [
            'montant' => $montant, 'status' => 'validé', 'nature' => 'encaissement',
        ]);
    }

    #[DataProvider('temoins')]
    public function test_les_ventilations_reproduisent_le_solde_signe_de_la_fiche(
        int $attendu, int $valide, int $impute, int $reste, int $signe, int $annuel, int $credit, int $ventilation
    ): void {
        // Deux postes synthétiques séparent la part couverte et le versement excédentaire.
        $b = BilanAnnuelInscription::calculer(
            [$this->frais(1, $impute), $this->frais(2, $attendu - $impute)],
            [$this->paiement($valide)], [1 => $valide]
        );
        self::assertEquals($attendu, $b['attendu']);
        self::assertEquals($valide, $b['net_valide']);
        self::assertEquals($impute, $b['regle']);
        self::assertEquals($reste, $b['reste_par_frais']);
        self::assertEquals($signe, $b['solde_annuel']);
        self::assertEquals($annuel, $b['reste_annuel']);
        self::assertEquals($credit, $b['credit']);
        self::assertEquals($ventilation, $b['a_ventiler']);
    }

    public static function temoins(): \Generator
    {
        yield from DossiersAuditFinancier::versements();
    }

    public function test_frais_non_souscrit_et_ventilation_a_controler(): void
    {
        $b = BilanAnnuelInscription::calculer(
            [$this->frais(1, 120000), $this->frais(2, 40000), $this->frais(4, 3000), $this->frais(5, 500)],
            [$this->paiement(163500)],
            [1 => 100000, 2 => 40000, 3 => 20000, 4 => 3000, 5 => 500]
        );
        self::assertSame(163500.0, $b['attendu']);
        self::assertSame(163500.0, $b['net_valide']);
        self::assertSame(143500.0, $b['regle']);
        self::assertSame(0.0, $b['solde_annuel']);
        self::assertSame(20000.0, $b['a_ventiler']);
        self::assertSame(20000.0, $b['reste_par_frais']);
        self::assertEquals(20000, $b['hors_souscription']);
    }

    public function test_credit_affiche_meme_si_le_reste_est_nul(): void
    {
        $b = BilanAnnuelInscription::calculer(
            [$this->frais(1, 210000), $this->frais(2, 60000)],
            [$this->paiement(280000)], [1 => 220000, 2 => 60000]
        );
        self::assertSame(-10000.0, $b['solde_annuel']);
        self::assertSame(10000.0, $b['credit']);
        self::assertSame(0.0, $b['reste_annuel']);
        self::assertSame(270000.0, $b['regle']);
    }

    public function test_un_reglement_de_report_ne_reduit_pas_le_solde_annuel(): void
    {
        $b = BilanAnnuelInscription::calculer(
            [$this->frais(1, 220000), $this->frais(2, 60000, ['is_active' => false]),
                $this->frais(3, 40000, ['satisfied_in_kind' => true])],
            [$this->paiement(200000), $this->paiement(20000, ['nature' => 'avoir']),
                $this->paiement(9000, ['status' => 'en_attente']), $this->paiement(45000, ['status' => 'rejeté']),
                $this->paiement(30000, ['type_paiement' => 'reliquat'])],
            [1 => 180000]
        );
        self::assertSame(220000.0, $b['attendu']);
        self::assertSame(180000.0, $b['net_valide']);
        self::assertSame(40000.0, $b['reste_annuel']);
        self::assertSame(0.0, $b['credit']);
        self::assertSame(0.0, $b['a_ventiler']);
    }

    public function test_une_categorie_creditrice_ne_masque_pas_les_postes_debiteurs(): void
    {
        $b = BilanAnnuelInscription::calculer(
            [$this->frais(1, 120000), $this->frais(2, 40000), $this->frais(3, 3500)],
            [$this->paiement(153500)], [1 => 90000, 2 => 60000, 3 => 3500]
        );
        self::assertSame(30000.0, $b['reste_par_frais']);
        self::assertSame(10000.0, $b['solde_annuel']);
        self::assertSame(20000.0, $b['a_ventiler']);
    }
}
