<?php

namespace Tests\Unit\Comptabilite;

use App\Domain\Comptabilite\SuiviClasses\SituationClasseMontants;
use App\Models\ESBTPInscription;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use Tests\Support\DossiersAuditFinancier;
use PHPUnit\Framework\TestCase;

final class SituationClasseMontantsTest extends TestCase
{
    private function echeances(): array
    {
        return [
            'total_paid' => 99999, // Le paiement brut de l'ancien moteur n'est pas retenu.
            'remaining_total' => 1,
            'due_lines' => [
                ['category_id' => 17, 'amount' => 90000, 'paid_amount' => 90000,
                    'remaining_amount' => 0, 'due_date' => '2000-02-01', 'grace_days' => 0],
                ['category_id' => 17, 'amount' => 10000, 'paid_amount' => 10000,
                    'remaining_amount' => 0, 'due_date' => '2099-01-01', 'grace_days' => 0],
            ],
        ];
    }

    public function test_les_avoirs_et_reliquats_ne_fausseront_pas_le_net_canonique(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        // Le montant 70000 est celui du moteur net par frais (après avoir,
        // hors paiement de reliquat). Il prime sur total_paid = 99999.
        $resultat = (new SituationClasseMontants())->calculer(
            $this->echeances(), $inscription, 0, [17 => 70000], 70000
        );

        $this->assertEquals(100000, $resultat['attendu']);
        $this->assertEquals(70000, $resultat['regle']);
        $this->assertEquals(30000, $resultat['restant']);
        $this->assertEquals(20000, $resultat['echu']);
        $this->assertEquals(70000, $resultat['ajustements']);
    }

    public function test_un_paiement_non_ventile_reduit_le_solde_annuel_sans_modifier_les_postes(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        $calc = new SituationClasseMontants();

        $global = $calc->calculer($this->echeances(), $inscription, 0, [17 => 70000], 90000);
        $categorie = $calc->calculer($this->echeances(), $inscription, 17, [17 => 70000], 90000);

        $this->assertEquals(90000, $global['net_valide']);
        $this->assertEquals(70000, $global['regle']);
        $this->assertEquals(30000, $global['restant']);
        $this->assertEquals(20000, $global['a_ventiler']);
        $this->assertEquals(10000, $global['reste_annuel']);
        $this->assertEquals(10000, $global['echu']);
        $this->assertEquals(70000, $categorie['regle']);
        $this->assertEquals(30000, $categorie['restant']);
        $this->assertEquals(0, $categorie['encaisse']);
    }

    public static function temoins(): iterable
    {
        // Montants reconstitués, sans matricule ni identité.
        yield 'scolarité sans souscription' => [
            [1 => 120000, 2 => 40000, 4 => 3000, 5 => 500],
            [1 => 100000, 2 => 40000, 3 => 20000, 4 => 3000, 5 => 500],
            143500, 20000, 0, 20000,
        ];
        yield 'crédit sur la tenue' => [
            [1 => 120000, 2 => 40000, 4 => 3000, 5 => 500],
            [1 => 90000, 2 => 60000, 4 => 3000, 5 => 500],
            133500, 30000, 10000, 20000,
        ];
        yield 'excédent de 56 000' => [
            [1 => 150000], [1 => 206000], 150000, 0, -56000, 56000,
        ];
        yield 'excédent de 10 000' => [
            [1 => 210000, 2 => 60000], [1 => 220000, 2 => 60000], 270000, 0, -10000, 10000,
        ];
        yield 'aucune dette monétaire' => [[], [], 0, 0, 0, 0];
    }

    #[DataProvider('temoins')]
    public function test_la_part_echue_ne_depasse_pas_le_solde_de_la_fiche(
        array $frais, array $versements, float $impute, float $resteFrais, float $solde, float $aVentiler
    ): void {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        $lignes = [];
        foreach ($frais as $id => $montant) {
            $lignes[] = ['category_id' => $id, 'amount' => $montant, 'due_date' => '2000-01-01'];
        }
        $resultat = (new SituationClasseMontants())->calculer(
            ['due_lines' => $lignes], $inscription, 0, $versements, array_sum($versements)
        );

        $this->assertEquals(array_sum($frais), $resultat['attendu']);
        $this->assertEquals($impute, $resultat['regle']);
        $this->assertEquals(array_sum($versements), $resultat['net_valide']);
        $this->assertEquals($resteFrais, $resultat['restant']);
        $this->assertEquals($solde, $resultat['solde_annuel']);
        $this->assertEquals(max(0, -$solde), $resultat['credit']);
        $this->assertEquals(max(0, $solde), $resultat['reste_annuel']);
        $this->assertEquals(max(0, $solde), $resultat['echu']);
        $this->assertEquals($aVentiler, $resultat['a_ventiler']);
    }

    public function test_le_filtre_conserve_la_dette_du_poste_sans_lui_affecter_un_credit_etranger(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        $montants = (new SituationClasseMontants())->calculer(
            $this->echeances(), $inscription, 17, [17 => 70000, 18 => 30000], 100000
        );
        $this->assertEquals(30000, $montants['restant']);
        $this->assertEquals(20000, $montants['echu']);
        $this->assertArrayNotHasKey('credit', $montants);
    }

    public function test_le_moteur_annuel_garde_ses_echeances_ciblees_et_ignore_les_reliquats_en_caisse(): void
    {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect([
            (object) ['type_paiement' => 'reliquat', 'montant' => 220000],
        ]));
        $montants = (new SituationClasseMontants())->calculer([
            'total_due' => 220000, 'total_paid' => 180000, 'remaining_by_fee' => 40000, 'overdue_amount' => 0,
        ], $inscription, 0, [17 => 180000], 180000);

        $this->assertEquals(40000, $montants['reste_annuel']);
        $this->assertEquals(0, $montants['encaisse']);
        $this->assertEquals(0, $montants['echu']);
    }

    #[DataProviderExternal(DossiersAuditFinancier::class, 'versements')]
    public function test_le_detail_des_frais_retrouve_les_25_ecarts(
        int $attendu, int $valide, int $impute, int $resteFrais,
        int $solde, int $resteAnnuel, int $credit, int $aVentiler
    ): void {
        $inscription = new ESBTPInscription();
        $inscription->setRelation('paiements', collect());
        // Le premier poste reçoit la part imputable. L’autre matérialise une
        // catégorie créditrice ou un paiement sur un poste non souscrit.
        $montants = (new SituationClasseMontants())->calculer([
            'due_lines' => [['category_id' => 1, 'amount' => $attendu, 'due_date' => '2000-01-01']],
        ], $inscription, 0, [1 => $impute, 2 => $valide - $impute], $valide);

        $this->assertEquals($impute, $montants['regle']);
        $this->assertEquals($resteFrais, $montants['restant']);
        $this->assertEquals($solde, $montants['solde_annuel']);
        $this->assertEquals($resteAnnuel, $montants['reste_annuel']);
        $this->assertEquals($credit, $montants['credit']);
        $this->assertEquals($aVentiler, $montants['a_ventiler']);
        $this->assertLessThanOrEqual($resteAnnuel, $montants['echu']);
    }
}
