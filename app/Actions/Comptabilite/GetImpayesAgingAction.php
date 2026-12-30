<?php

namespace App\Actions\Comptabilite;

use App\Domain\Comptabilite\Relances\PopulationDesRelances;
use App\DTOs\Comptabilite\ComptabiliteFilters;
use App\Models\ESBTPInscription;
use App\Services\RelanceCalculationService;

/**
 * Calcule les impayés par ancienneté (aging buckets 0-30 / 31-60 / 61-90 / 90+).
 * Délègue les calculs financiers à RelanceCalculationService (canonical).
 */
class GetImpayesAgingAction
{
    private const ACTIVE_INSCRIPTION_STATUSES = \App\Models\ESBTPInscription::STATUTS_ACTIFS_COMPTABLES;
    private const STUDENT_PREVIEW_PER_BUCKET = 5;
    private const TOP_ECHUS = 5;
    private const SOLDES_VIDES = [
        'totalRemaining' => 0.0, 'totalCredit' => 0.0, 'totalApplied' => 0.0,
        'totalStudentPaid' => 0.0, 'totalUnallocated' => 0.0,
        'totalOverdueYear' => 0.0, 'totalArrears' => 0.0, 'countOverdueActive' => 0,
    ];

    public function __construct(
        private readonly RelanceCalculationService $relanceCalc,
    ) {}

    /**
     * Aging buckets pour les filtres donnés.
     *
     * @return array<string, array{count:int, amount:float, students:array}>
     */
    public function __invoke(ComptabiliteFilters $filters): array
    {
        return $this->analyse($filters)['buckets'];
    }

    /**
     * Ancienneté, plus gros impayés échus ET total dû, en un seul passage sur
     * les inscriptions, paiements chargés d'avance : le tableau de bord lit les
     * trois, et deux passages recalculaient l'état financier de chaque
     * inscription, l'un avec une requête de paiements par inscription.
     *
     * L’année suit les statuts comptables. Le réglage des relances ne
     * déplace que la population à contacter, jamais les totaux annuels.
     *
     * @return array{soldes: array<string, float>, regleParClasse: array<int,float>, buckets: array<string, array{count:int, amount:float, students:array}>, top: array<int, array>, totalDue: float, countDue: int, parClasse: array<int, float>, aRelancer: array{count: int, amount: float}}
     */
    public function analyse(ComptabiliteFilters $filters): array
    {
        $inscriptions = $this->inscriptionsDuPerimetre($filters);

        if ($inscriptions->isEmpty()) {
            return ['buckets' => $this->emptyBuckets(), 'top' => [], 'soldes' => self::SOLDES_VIDES, 'regleParClasse' => [], 'totalDue' => 0.0, 'countDue' => 0, 'parClasse' => [], 'aRelancer' => ['count' => 0, 'amount' => 0.0]];
        }

        $this->relanceCalc->preloadForInscriptions($inscriptions);

        // Le sous-ensemble que la liste des relances montre : le compteur
        // « a relancer » du tableau de bord doit dire ce que la liste affiche.
        $inclureInactives = PopulationDesRelances::inclutLesInactives();
        $aRelancer = ['count' => 0, 'amount' => 0.0];

        $buckets = $this->emptyBuckets();
        $echus = [];
        $totalDue = 0.0;
        $countDue = 0;
        $parClasse = [];
        $regleParClasse = [];
        $soldes = self::SOLDES_VIDES;

        foreach ($inscriptions as $inscription) {
            $actif = in_array($inscription->status, self::ACTIVE_INSCRIPTION_STATUSES, true);
            $admis = PopulationDesRelances::admet($inscription, $inclureInactives);
            $state = $this->relanceCalc->getFinancialState($inscription);
            $echu = (float) ($state['overdue_amount'] ?? 0);
            $reliquat = $this->relanceCalc->reliquatAnterieur($inscription);
            $soldeRestant = round($echu + $reliquat, 2);

            if ($admis && $soldeRestant > 0) {
                $aRelancer['count']++;
                $aRelancer['amount'] += $soldeRestant;
            }
            // La balance âgée garde toutes les inscriptions, y compris les
            // anciennes, quel que soit le réglage de la liste des relances.
            if ($actif) {
                $this->cumulerSoldes($soldes, $state, $echu, $reliquat, $soldeRestant);
                $montant = (float) ($state['total_due'] ?? $state['remaining_total']);
                $regle = (float) ($state['total_paid'] ?? 0);
                $cle = (int) $inscription->classe_id;
                if ($montant > 0) {
                    $totalDue += $montant;
                    $countDue++;
                    $parClasse[$cle] = ($parClasse[$cle] ?? 0.0) + $montant;
                    $regleParClasse[$cle] = ($regleParClasse[$cle] ?? 0.0) + $regle;
                }
            }

            if ($soldeRestant <= 0) {
                continue;
            }

            $ligne = $this->ligneEchue($inscription, $soldeRestant, (int) ($state['overdue_days'] ?? 0));
            $bucketKey = $this->bucketKeyFor($ligne['jours']);
            $buckets[$bucketKey]['count']++;
            $buckets[$bucketKey]['amount'] += $soldeRestant;
            if (count($buckets[$bucketKey]['students']) < self::STUDENT_PREVIEW_PER_BUCKET) {
                $buckets[$bucketKey]['students'][] = $ligne;
            }
            $echus[] = $ligne;
        }

        usort($echus, fn ($a, $b) => $b['solde'] <=> $a['solde']);

        return [
            'buckets' => $buckets,
            'soldes' => $soldes,
            'regleParClasse' => $regleParClasse,
            'top' => array_slice($echus, 0, self::TOP_ECHUS),
            'totalDue' => $totalDue,
            'countDue' => $countDue,
            'parClasse' => $parClasse,
            'aRelancer' => $aRelancer,
        ];
    }

    private function emptyBuckets(): array
    {
        return [
            '0-30' => ['count' => 0, 'amount' => 0, 'students' => []],
            '31-60' => ['count' => 0, 'amount' => 0, 'students' => []],
            '61-90' => ['count' => 0, 'amount' => 0, 'students' => []],
            '90+' => ['count' => 0, 'amount' => 0, 'students' => []],
        ];
    }

    private function bucketKeyFor(int $joursRetard): string
    {
        return match (true) {
            $joursRetard <= 30 => '0-30',
            $joursRetard <= 60 => '31-60',
            $joursRetard <= 90 => '61-90',
            default => '90+',
        };
    }

    private function cumulerSoldes(array &$soldes, array $state, float $echu, float $reliquat, float $soldeRestant): void
    {
        $soldes['totalRemaining'] += $state['remaining_total'];
        $soldes['totalCredit'] += $state['credit_amount'] ?? 0.0;
        $soldes['totalStudentPaid'] += $state['total_paid_validated'] ?? 0.0;
        $soldes['totalApplied'] += (float) ($state['total_paid'] ?? 0);
        $soldes['totalUnallocated'] += $state['unallocated_amount'] ?? 0.0;
        $soldes['totalOverdueYear'] += $echu;
        $soldes['totalArrears'] += $reliquat;
        $soldes['countOverdueActive'] += (int) ($soldeRestant > 0);
    }

    private function inscriptionsDuPerimetre(ComptabiliteFilters $filters): \Illuminate\Database\Eloquent\Collection
    {
        return ESBTPInscription::query()
            ->with([
                'etudiant',
                'classe:id,name,systeme_academique,parcours_id',
                'paiements' => fn ($q) => $q->whereIn('status', ['validé', 'en_attente'])->whereNull('deleted_at'),
            ])
            ->when($filters->anneeId, fn ($q) => $q->where('annee_universitaire_id', $filters->anneeId))
            ->when($filters->filiereId, fn ($q) => $q->whereHas('classe', fn ($q2) => $q2->where('filiere_id', $filters->filiereId)))
            ->when($filters->classeId, fn ($q) => $q->where('classe_id', $filters->classeId))
            ->get();
    }

    private function ligneEchue(ESBTPInscription $inscription, float $soldeRestant, int $joursRetard): array
    {
        return [
                        'id' => $inscription->etudiant->id ?? null,
                        'inscription_id' => $inscription->id,
                        'nom' => $inscription->etudiant->nom_complet ?? 'N/A',
                        'classe' => $inscription->classe->name ?? null,
                        'solde' => $soldeRestant,
                        'jours' => $joursRetard,
                    ];
    }
}
