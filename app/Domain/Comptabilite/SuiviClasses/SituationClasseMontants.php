<?php

namespace App\Domain\Comptabilite\SuiviClasses;

use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Services\EcheancierPaymentAllocationService;
use App\Services\Finances\BilanAnnuelInscription;
use App\Services\Finances\SoldeAnnuel;
use Carbon\Carbon;

/** Calcule les montants sur les lignes d'échéancier à partir des règlements nets. */
final class SituationClasseMontants
{
    public function __construct(
        private readonly EcheancierPaymentAllocationService $ventilation = new EcheancierPaymentAllocationService(),
    ) {}

    /**
     * Les souscriptions fixent la dette et les tranches indiquent les échéances.
     * Le net signé de l’année reste distinct des règlements imputés aux frais.
     *
     * @param array<int, float> $payeParFrais
     * @return array<string, float> Les champs annuels concernent uniquement la vue sans filtre de frais.
     */
    public function calculer(
        array $state,
        ESBTPInscription $inscription,
        int $categoryId,
        array $payeParFrais,
        float $netGlobal
    ): array {
        // L’état annuel du moteur net respecte déjà les paiements ciblés.
        // Ne recalculer les tranches que pour un filtre ou un ancien état.
        if ($categoryId === 0 && isset($state['remaining_by_fee'], $state['total_due'], $state['total_paid'], $state['overdue_amount'])) {
            $attendu = $state['total_due'];
            $regle = $state['total_paid'];
            $restant = $state['remaining_by_fee'];
            $echu = $state['overdue_amount'];
        } else {
            [$attendu, $regle, $restant, $echu] = $this->surTranches($state, $inscription, $categoryId, $payeParFrais);
        }

        // Le montant de caisse est indépendant de l'imputation sur une tranche.
        // Une remise/avoir interne n'enlève de la caisse que s'il s'agit d'un refund.
        $encaisse = $categoryId > 0 ? 0.0 : ESBTPPaiement::netCashFrom(
            BilanAnnuelInscription::paiementsAnnee($inscription->paiements)->where('status', 'validé')
        );

        // Un crédit sur un autre poste reste visible dans le dossier mais ne
        // peut justifier une relance supérieure au solde de l’inscription.
        $annuel = $categoryId === 0 ? SoldeAnnuel::calculer($attendu, $netGlobal, $regle) : [];

        return [
            ...$annuel,
            'attendu' => round($attendu, 2),
            'regle' => round($regle, 2),
            'restant' => round($restant, 2),
            'echu' => min(round($echu, 2), $annuel['reste_annuel'] ?? round($restant, 2)),
            'encaisse' => round($encaisse, 2),
            'ajustements' => round($regle - $encaisse, 2),
        ];
    }

    /** @return array{float, float, float, float} */
    private function surTranches(
        array $state,
        ESBTPInscription $inscription,
        int $categoryId,
        array $payeParFrais,
    ): array {
        $lignes = $this->tranchesSouscrites($state, $categoryId);
        $valides = $inscription->paiements->filter(fn ($p) =>
            $p->status === 'validé' && $p->type_paiement !== 'reliquat' && ! $p->deleted_at
        );
        // Ne pas attribuer le versement global à chaque catégorie filtrée.
        $lignes = $this->ventilation->allocate($lignes, $valides, $payeParFrais);
        $attendu = $regle = $restant = $echu = 0.0;
        $jour = today();
        foreach ($lignes as $ligne) {
            $attendu += $ligne['amount'];
            $regle += $ligne['paid_amount'];
            $restant += $ligne['remaining_amount'];
            if (! empty($ligne['due_date']) && Carbon::parse($ligne['due_date'])
                ->addDays((int) ($ligne['grace_days'] ?? 0))->startOfDay()->lte($jour)) {
                $echu += $ligne['remaining_amount'];
            }
        }

        return [$attendu, $regle, $restant, $echu];
    }

    private function tranchesSouscrites(array $state, int $categoryId): array
    {
        $lignes = array_values(array_filter(
            $state['due_lines'] ?? [],
            fn (array $l) => $categoryId === 0 || (int) ($l['category_id'] ?? 0) === $categoryId
        ));
        usort($lignes, fn (array $a, array $b) =>
            (string) ($a['due_date'] ?? '') <=> (string) ($b['due_date'] ?? '')
        );

        // Les anciens états peuvent encore contenir un tarif sans souscription
        // ou des tranches fixes dépassant le prix individuel.
        $budgets = [];
        foreach ($state['items'] ?? [] as $poste) {
            $budgets[$poste['item_key']] = in_array($poste['source_type'], ['subscription', 'subscription_override'], true)
                ? max(0, (int) round($poste['amount'] * 100))
                : 0;
        }
        foreach ($lignes as &$ligne) {
            $cle = $ligne['item_key'] ?? null;
            if ($cle === null || ! isset($budgets[$cle])) {
                continue;
            }
            $centimes = min($budgets[$cle], max(0, (int) round($ligne['amount'] * 100)));
            $ligne['amount'] = $centimes / 100;
            $budgets[$cle] -= $centimes;
        }
        unset($ligne);

        return $lignes;
    }
}
