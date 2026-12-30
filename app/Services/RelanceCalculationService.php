<?php

namespace App\Services;

use App\Domain\Comptabilite\Relances\PopulationDesRelances;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisConfiguration;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPPaiement;
use App\Services\Finances\BilanAnnuelInscription;
use App\Services\Frais\MontantsParFrais;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class RelanceCalculationService
{
    private ?Collection $categories = null;
    private ?Collection $subscriptions = null;
    private ?Collection $configurations = null;
    private array $echeancierStates = [];
    private array $netsParFrais = [];
    private array $netsAnnuels = [];

    /** @var array<int, float>|null reliquat antérieur par inscription */
    private ?array $reliquats = null;

    private ?bool $tableReliquats = null;

    public function __construct(
        private readonly EcheancierComputationService $echeancierComputation,
        private readonly EcheancierSnapshotService $snapshotService,
    ) {}

    /**
     * Charge les données de référence une seule fois pour un batch d'inscriptions.
     * Appeler avant de boucler sur calculerTotalDu / getRiskLevel.
     */
    public function preloadForInscriptions(Collection $inscriptions): self
    {
        $ids = $inscriptions->pluck('id')->all();

        (new \Illuminate\Database\Eloquent\Collection($inscriptions->all()))
            ->loadMissing(['paiements' => fn ($q) => $q->whereIn('status', ['validé', 'en_attente'])->whereNull('deleted_at')]);
        $nets = $inscriptions->mapWithKeys(fn ($ins) => [(int) $ins->id => BilanAnnuelInscription::netAnnuel($ins->paiements)])->all();

        return $this->prechargerAvecMontants(
            $inscriptions,
            app(MontantsParFrais::class)->netParInscriptionEtFrais($ids),
            $nets,
        );
    }

    /** Les rapports disposent déjà des deux agrégats de leur lot. */
    public function prechargerAvecMontants(Collection $inscriptions, array $netsParFrais, array $netsAnnuels): self
    {
        $this->netsParFrais = $netsParFrais;
        $this->netsAnnuels = $netsAnnuels + array_fill_keys($inscriptions->pluck('id')->all(), 0.0);
        (new \Illuminate\Database\Eloquent\Collection($inscriptions->all()))
            ->loadMissing('classe');

        $inscriptionIds = $inscriptions->pluck('id')->toArray();

        $this->subscriptions = ESBTPFraisSubscription::with(['selectedOption.assignments'])
            ->where('is_active', true)
            ->whereIn('inscription_id', $inscriptionIds)
            ->orderBy('id')->get()
            ->groupBy('inscription_id');

        // Seules les catégories effectivement souscrites peuvent porter des
        // tranches. Garder les frais historiques même si le catalogue a changé.
        $this->categories = ESBTPFraisCategory::query()
            ->whereIn('id', $this->subscriptions->collapse()->pluck('frais_category_id')->unique())
            ->orderBy('id')->get();
        $this->configurations = ESBTPFraisConfiguration::where('is_active', true)
            ->whereIn('frais_category_id', $this->categories->pluck('id'))
            ->get()
            ->groupBy(fn($c) => $c->frais_category_id . '_' . $c->filiere_id . '_' . $c->niveau_id);

        $this->echeancierStates = [];
        $this->chargerReliquats($inscriptionIds);

        return $this;
    }

    /**
     * Les dettes reportées des années précédentes (ESBTPReliquatDetail), par
     * inscription de destination. Le comptable les compte dans ce que l'étudiant
     * doit ; la relance les ignorait, d'où des montants « faux » à ses yeux.
     *
     * @param  array<int, int>  $inscriptionIds
     */
    private function chargerReliquats(array $inscriptionIds): void
    {
        // Une instance (ou un test) sans le module des reliquats n'en a aucun.
        $this->tableReliquats ??= \Illuminate\Support\Facades\Schema::hasTable((new \App\Models\ESBTPReliquatDetail)->getTable());
        if (! $this->tableReliquats) {
            $this->reliquats = array_fill_keys($inscriptionIds, 0.0);

            return;
        }

        $this->reliquats = \App\Services\Finances\SituationFinanciereEtudiant::reportsRestantsParDestination($inscriptionIds);
    }

    /** Reliquat des années précédentes encore dû par une inscription. */
    public function reliquatAnterieur(ESBTPInscription $inscription): float
    {
        if ($this->reliquats === null || ! array_key_exists((int) $inscription->id, $this->reliquats)) {
            // Seulement l'inscription manquante : le reste est déjà connu.
            $connus = $this->reliquats ?? [];
            $this->chargerReliquats([(int) $inscription->id]);
            $this->reliquats += $connus;
        }

        return max(0.0, (float) ($this->reliquats[(int) $inscription->id] ?? 0));
    }

    /**
     * Charge les données pour une seule inscription (mode fiche étudiant).
     */
    public function preloadForSingle(ESBTPInscription $inscription): self
    {
        $inscription->loadMissing([
            'fraisSubscriptions.selectedOption.assignments',
            'paiements' => fn($q) => $q->whereIn('status', ['validé', 'en_attente'])->whereNull('deleted_at'),
        ]);

        $this->preloadForInscriptions(collect([$inscription]));

        $etat = $this->getFinancialState($inscription);
        try {
            $this->snapshotService->enregistrerEtat($inscription, $etat);
        } catch (\Throwable $e) {
            // Silent fallback: calcul runtime only
        }

        return $this;
    }

    /**
     * Calcule le total dû pour une inscription.
     * preload() doit avoir été appelé avant.
     */
    public function calculerTotalDu(ESBTPInscription $inscription): float
    {
        return (float) ($this->getEcheancierState($inscription)['total_due'] ?? 0.0);
    }

    /**
     * Calcule le détail des frais par catégorie pour une inscription.
     */
    public function calculerFraisDetail(ESBTPInscription $inscription): Collection
    {
        $state = $this->getEcheancierState($inscription);

        return collect($state['categories'] ?? [])->map(function ($category) {
            return [
                'name' => $category['category_name'] ?? 'N/A',
                'amount' => (float) ($category['total_due'] ?? 0),
                'paye' => (float) ($category['total_paid'] ?? 0),
            ];
        });
    }

    /**
     * Détermine le niveau de risque d'une inscription.
     *
     * @return array{risk: string, label: string, color: string}
     */
    public function getRiskLevel(float $totalDu, float $totalPaye): array
    {
        $soldeRestant = max(0, $totalDu - $totalPaye);

        if ($soldeRestant <= 0) {
            return ['risk' => 'low', 'label' => 'À jour', 'color' => '#10b981'];
        }
        if ($totalDu > 0 && ($soldeRestant / $totalDu) <= 0.25) {
            return ['risk' => 'medium', 'label' => 'Presque soldé', 'color' => '#5e91de'];
        }
        if ($totalPaye > 0) {
            return ['risk' => 'high', 'label' => 'En cours', 'color' => '#0453cb'];
        }

        return ['risk' => 'critical', 'label' => 'Impayé', 'color' => '#1e293b'];
    }

    /**
     * Construit un objet résumé financier pour une inscription.
     * Nécessite que paiements soient eager-loaded.
     */
    public function buildRow(ESBTPInscription $inscription): object
    {
        $state = $this->getEcheancierState($inscription);

        $totalDu            = (float) ($state['total_due'] ?? 0);
        $totalPaye          = (float) ($state['total_paid_validated'] ?? 0);
        $totalPayeEnAttente = \App\Models\ESBTPPaiement::pendingEncaissementsFrom($inscription->paiements);
        $remainingTotal     = (float) ($state['remaining_total'] ?? max(0, $totalDu - $totalPaye));
        $overdueAmount      = (float) ($state['overdue_amount'] ?? 0);
        $pourcentage        = $totalDu > 0 ? min(100, round($totalPaye / $totalDu * 100)) : 100;

        $expectedDueToDate = (float) ($state['expected_due_to_date'] ?? 0);
        $reliquat = $this->reliquatAnterieur($inscription);
        // Un reliquat impayé est un retard, même quand l'année en cours est à jour.
        $risqueAttendu = $expectedDueToDate + $reliquat;
        $riskInfo = $this->getRiskLevel($risqueAttendu, max(0, $expectedDueToDate - $overdueAmount));

        return (object) [
            'inscription'       => $inscription,
            // Le reliquat est échu par nature : il s'ajoute à ce qu'on réclame.
            'reliquatAnterieur' => $reliquat,
            'resteTotal'        => round($remainingTotal + $reliquat, 2),
            'totalDu'           => $totalDu,
            'creditAnnuel'      => $state['credit_amount'] ?? 0.0,
            'aVentiler'         => $state['unallocated_amount'] ?? 0.0,
            'totalPaye'         => $totalPaye,
            'totalPayeEnAttente'=> $totalPayeEnAttente,
            'soldeRestant'      => round($overdueAmount + $reliquat, 2),
            'remainingTotal'     => $remainingTotal,
            'pourcentage'       => $pourcentage,
            'expectedDueToDate' => $expectedDueToDate,
            'paidDueToDate'     => (float) ($state['paid_due_to_date'] ?? 0),
            'overdueAmount'     => $overdueAmount,
            'overdueDays'       => (int) ($state['overdue_days'] ?? 0),
            'risk'              => $riskInfo['risk'],
            'riskLabel'         => $riskInfo['label'],
            'riskColor'         => $riskInfo['color'],
        ];
    }

    /**
     * Construit les rows pour un batch d'inscriptions + KPIs globaux.
     *
     * @return array{rows: Collection, kpis: array}
     */
    public function buildBatch(Collection $inscriptions): array
    {
        $rows = $inscriptions->map(fn($ins) => $this->buildRow($ins));

        $allRowsWithDebt = $rows->filter(fn($r) => $r->soldeRestant > 0);

        $kpis = [
            'total_impaye'    => $allRowsWithDebt->sum(fn($r) => $r->soldeRestant),
            'total_en_attente'=> $rows->sum(fn($r) => $r->totalPayeEnAttente),
            'count_critical'  => $rows->where('risk', 'critical')->count(),
            'count_high'      => $rows->where('risk', 'high')->count(),
            'count_medium'    => $rows->where('risk', 'medium')->count(),
            'count_low'       => $rows->where('risk', 'low')->count(),
            'total_etudiants' => $allRowsWithDebt->count(),
        ];

        return ['rows' => $rows, 'kpis' => $kpis];
    }

    /**
     * Calcule la dette d'un étudiant via ses inscriptions relançables (PopulationDesRelances).
     * Alternative à l'ancien calculerDette() qui utilisait ESBTPFacture.
     */
    public function calculerDetteEtudiant(\App\Models\ESBTPEtudiant $etudiant): float
    {
        $anneeActive = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        if (!$anneeActive) return 0;

        $inscriptions = ESBTPInscription::with([
            'fraisSubscriptions',
            'paiements' => fn($q) => $q->where('status', 'validé')->whereNull('deleted_at'),
        ])
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_universitaire_id', $anneeActive->id)
            ->tap(fn ($q) => PopulationDesRelances::restreindre($q))
            ->get();

        if ($inscriptions->isEmpty()) return 0;

        $this->preloadForInscriptions($inscriptions);

        $totalDette = 0;
        foreach ($inscriptions as $inscription) {
            $totalDette += $this->getFinancialState($inscription)['remaining_total']
                + $this->reliquatAnterieur($inscription);
        }

        return $totalDette;
    }

    /**
     * Calcule uniquement le montant Ã©chu et impayÃ©, la vraie base des relances.
     */
    public function calculerMontantEnRetardEtudiant(\App\Models\ESBTPEtudiant $etudiant): float
    {
        $anneeActive = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        if (!$anneeActive) return 0;

        $inscriptions = ESBTPInscription::with([
            'fraisSubscriptions.selectedOption.assignments',
            'paiements' => fn($q) => $q->where('status', 'validé')->whereNull('deleted_at'),
        ])
            ->where('etudiant_id', $etudiant->id)
            ->where('annee_universitaire_id', $anneeActive->id)
            ->tap(fn ($q) => PopulationDesRelances::restreindre($q))
            ->get();

        if ($inscriptions->isEmpty()) return 0;

        $this->preloadForInscriptions($inscriptions);

        return (float) $inscriptions->sum(function (ESBTPInscription $inscription) {
            $state = $this->getFinancialState($inscription);
            // Même montant que la ligne de la liste : échu de l'année + reliquat.
            return (float) ($state['overdue_amount'] ?? 0) + $this->reliquatAnterieur($inscription);
        });
    }

    public function getCategories(): ?Collection
    {
        return $this->categories;
    }

    /**
     * Retourne l'état financier calculé selon l'échéancier (dette totale + retard réel).
     *
     * @return array<string, mixed>
     */
    public function getFinancialState(ESBTPInscription $inscription): array
    {
        return $this->getEcheancierState($inscription);
    }

    /**
     * Calcule la date d'échéance d'une inscription.
     * = inscription.created_at + min(payment_deadline_days) de toutes les catégories obligatoires.
     *
     * Priorité : config filière/niveau > catégorie > défaut 30j
     */
    public function getDateEcheance(ESBTPInscription $inscription): \Carbon\Carbon
    {
        $state = $this->getEcheancierState($inscription);
        $lines = collect($state['due_lines'] ?? []);

        if ($lines->isNotEmpty()) {
            $earliest = $lines->map(function ($line) {
                return Carbon::parse($line['due_date'])->addDays((int) ($line['grace_days'] ?? 0));
            })->sort()->first();

            if ($earliest) {
                return $earliest;
            }
        }

        return $inscription->created_at->copy()->addDays(30);
    }

    /**
     * Calcule le nombre de jours de retard d'une inscription.
     * Retourne 0 si pas encore en retard.
     */
    public function getJoursRetard(ESBTPInscription $inscription): int
    {
        $state = $this->getEcheancierState($inscription);
        return (int) ($state['overdue_days'] ?? 0);
    }

    /**
     * Vérifie si une inscription est en retard de paiement.
     */
    public function isOverdue(ESBTPInscription $inscription): bool
    {
        $state = $this->getEcheancierState($inscription);
        return (float) ($state['overdue_amount'] ?? 0) + $this->reliquatAnterieur($inscription) > 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function getEcheancierState(ESBTPInscription $inscription): array
    {
        $this->ensurePreloaded($inscription);

        $cacheKey = (int) $inscription->id;
        if (isset($this->echeancierStates[$cacheKey])) {
            return $this->echeancierStates[$cacheKey];
        }

        $inscriptionSubscriptions = $this->subscriptions?->get($inscription->id, collect()) ?? collect();

        $schedule = $this->echeancierComputation->buildScheduleForInscription(
            $inscription,
            $this->categories ?? collect(),
            $this->configurations ?? collect(),
            $inscriptionSubscriptions,
            simulationTarifaire: false,
        );

        $validatedPayments = ($inscription->relationLoaded('paiements')
            ? $inscription->paiements->where('status', 'validé')
            : ESBTPPaiement::query()
                ->where('inscription_id', $inscription->id)
                ->where('status', 'validé')
                ->whereNull('deleted_at')
                ->get());

        $state = $this->echeancierComputation->computeOverdueForSchedule(
            $schedule,
            $validatedPayments,
            Carbon::now(),
            $this->netsParFrais[$cacheKey] ?? [],
            $this->netsAnnuels[$cacheKey] ?? 0.0,
        );

        $this->echeancierStates[$cacheKey] = $state;

        return $state;
    }

    private function ensurePreloaded(ESBTPInscription $inscription): void
    {
        if (array_key_exists((int) $inscription->id, $this->netsAnnuels)) {
            return;
        }

        $this->preloadForSingle($inscription);
    }
}
