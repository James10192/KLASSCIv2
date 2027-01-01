<?php

namespace App\Services\Finances;

use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPReliquatDetail;

/**
 * Lecture, jamais écriture : une dette appartient à l'inscription qui l'a créée.
 *
 * Le report est une référence vers cette créance, PAS un nouveau frais annuel.
 * On compte la partie reportée une seule fois, même si elle traverse plusieurs
 * années. Les anomalies historiques sont signalées, jamais corrigées en GET.
 */
final class SituationFinanciereEtudiant
{
    public function pour(int $etudiantId, ?int $inscriptionCouranteId = null): array
    {
        $inscriptions = $this->inscriptionsDuDossier($etudiantId)
            ->with(['anneeUniversitaire', 'classe'])
            ->get()
            ->sortBy(fn ($ins) => $ins->anneeUniversitaire?->start_date?->timestamp ?? 0)
            ->values();

        $ids = $inscriptions->pluck('id')->all();
        if ($ids === []) {
            return $this->vide();
        }

        $actuelle = $inscriptionCouranteId
            ? $inscriptions->firstWhere('id', $inscriptionCouranteId)
            : $inscriptions->last();
        // La dernière inscription connue est le repère, mais on ne réattribue
        // jamais les règlements d'une autre année à cette inscription.
        if (! $actuelle) {
            $actuelle = $inscriptions->last();
        }

        $frais = ESBTPFraisSubscription::query()
            ->whereIn('inscription_id', $ids)
            ->charged()
            ->get()
            ->groupBy('inscription_id');

        $reliquats = ESBTPReliquatDetail::query()
            ->whereIn('inscription_source_id', $ids)
            ->with(['fraisSubscription.fraisCategory', 'inscriptionSource.anneeUniversitaire', 'inscriptionDestination.anneeUniversitaire'])
            ->orderBy('id')
            ->get();

        // Une créance d'origine ne doit figurer QU'UNE fois dans les totaux.
        // Les éventuels doublons historiques sont exposés au contrôle, pas effacés.
        $doublons = $reliquats->groupBy('frais_subscription_id')->filter(fn ($g) => $g->count() > 1);
        $uniques = $this->reportsUniques($reliquats);
        $reportParSource = $uniques->groupBy('inscription_source_id')
            ->map(fn ($g) => (float) $g->sum('montant_reliquat'));

        $payes = MontantsNetsParInscription::pour($ids);
        $prisesEnCharge = app(\App\Services\Frais\MontantsParFrais::class)->prisesEnChargePour($ids);
        $annees = $inscriptions->map(function ($ins) use ($frais, $reportParSource, $actuelle, $payes, $prisesEnCharge) {
            $du = (float) ($frais->get($ins->id, collect()))->sum(fn ($s) => $s->chargedAmount());
            $paye = $payes[$ins->id] ?? 0.0;
            $reporte = (float) ($reportParSource->get($ins->id) ?? 0);
            $nonReporte = $this->nonReporte($du, $paye, $reporte);
            $solde = round($du - $paye, 2);

            return [
                'inscription_id' => (int) $ins->id,
                'annee' => $ins->anneeUniversitaire?->name ?? 'Année inconnue',
                'classe' => $ins->classe?->name ?? '—',
                'courante' => (int) $ins->id === (int) $actuelle->id,
                'du' => $du,
                'paye' => $paye,
                'solde_annuel' => $solde,
                'credit' => max(0.0, -$solde),
                'prises_en_charge' => \App\Services\Frais\MontantsParFrais::totalParFinanceur($prisesEnCharge[$ins->id] ?? []),
                'reporte' => $reporte,
                'non_reporte' => $nonReporte,
            ];
        })->values();

        [$lignesReliquats, $prisesEnChargeReliquats] = $this->lignesDeReport($uniques);

        $courant = (float) $annees->where('courante', true)->sum('non_reporte');
        $arriérésDirects = (float) $annees->where('courante', false)->sum('non_reporte');
        $arriérésReportes = (float) $lignesReliquats->sum('restant');
        $arriérés = round($arriérésDirects + $arriérésReportes, 2);

        return [
            'annees' => $annees,
            'reliquats' => $lignesReliquats,
            'prises_en_charge_reliquats' => $prisesEnChargeReliquats,
            'courant' => round($courant, 2),
            'arrieres' => $arriérés,
            'arrieres_non_reportes' => round($arriérésDirects, 2),
            'arrieres_reportes' => round($arriérésReportes, 2),
            'total' => round($courant + $arriérés, 2),
            'anomalies' => $doublons->count(), // créances d'origine reportées plusieurs fois
            'inscription_courante_id' => (int) $actuelle->id,
        ];
    }

    /** Première lecture de la transaction pour sérialiser les sorties sur des reçus différents. */
    public function verrouillerDossier(int $etudiantId, int $inscriptionId): ESBTPInscription
    {
        return ESBTPInscription::query()->where('etudiant_id', $etudiantId)
            ->orderBy('id')->lockForUpdate()->get()
            ->findOrFail($inscriptionId);
    }

    /**
     * Le reçu finance sa propre année. On réserve les autres dettes du dossier
     * sans emprunter le crédit d'une autre inscription ni imputer un report deux fois.
     */
    public static function creditRemboursable(array $situation, int $inscriptionId): float
    {
        $annee = $situation['annees']->firstWhere('inscription_id', $inscriptionId);

        return max(0.0, round(($annee['credit'] ?? 0) - $situation['total'], 2));
    }

    private function lignesDeReport(\Illuminate\Support\Collection $uniques): array
    {
        $prisesEnChargeReliquats = app(\App\Services\Frais\MontantsParFrais::class)->prisesEnChargeReliquats($uniques->pluck('id')->all());
        $lignesReliquats = $uniques->filter(fn ($r) => $r->statut !== 'totalement_regle' && $r->solde_restant > 0)
            ->map(fn ($r) => [
                'reliquat_id' => (int) $r->id,
                'inscription_source_id' => (int) $r->inscription_source_id,
                'annee_origine' => $r->inscriptionSource?->anneeUniversitaire?->name ?? '—',
                'annee_report' => $r->inscriptionDestination?->anneeUniversitaire?->name ?? '—',
                'frais' => $r->fraisSubscription?->fraisCategory?->name ?? 'Frais non précisé',
                'initial' => (float) $r->montant_reliquat,
                'regle' => (float) $r->montant_regle,
                'prises_en_charge' => $prisesEnChargeReliquats[$r->id] ?? [],
                'restant' => max(0.0, (float) $r->solde_restant),
            ])->values();

        return [$lignesReliquats, $prisesEnChargeReliquats];
    }

    /**
     * Garde d'encaissement : seul le solde direct de l'inscription est requis,
     * pas les libellés ni les lignes des autres années de la fiche financière.
     * Conserver le périmètre de tout le dossier pour dédupliquer les reports
     * historiques, y compris ceux dont la source a été mal enregistrée.
     */
    public function nonReportePourInscription(int $etudiantId, int $inscriptionId): float
    {
        $ids = $this->inscriptionsDuDossier($etudiantId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! in_array($inscriptionId, $ids, true)) {
            return 0.0;
        }

        $du = (float) ESBTPFraisSubscription::query()
            ->where('inscription_id', $inscriptionId)->charged()->get()
            ->sum(fn ($s) => $s->chargedAmount());
        $reliquats = ESBTPReliquatDetail::query()->whereIn('inscription_source_id', $ids)
            ->orderBy('id')->get(['id', 'frais_subscription_id', 'inscription_source_id', 'montant_reliquat']);
        $reporte = (float) $this->reportsUniques($reliquats)
            ->where('inscription_source_id', $inscriptionId)->sum('montant_reliquat');
        $paye = MontantsNetsParInscription::pour([$inscriptionId])[$inscriptionId];

        return $this->nonReporte($du, $paye, $reporte);
    }

    private function inscriptionsDuDossier(int $etudiantId): \Illuminate\Database\Eloquent\Builder
    {
        return ESBTPInscription::query()->where('etudiant_id', $etudiantId)
            ->whereNotIn('status', ESBTPInscription::STATUTS_ANNULES);
    }

    /**
     * Somme restant due sur les reports réellement portés par chaque destination.
     * Chercher le dernier report avant de filtrer sur le statut et la destination :
     * sa dernière ligne peut être soldée ou appartenir à une année hors du lot.
     *
     * @param list<int> $ids
     * @return array<int, float>
     */
    public static function reportsRestantsParDestination(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $totaux = array_fill_keys($ids, 0.0);
        $reports = self::reportsActifsParDestination($ids)
            ->get(['inscription_destination_id', 'montant_reliquat', 'montant_regle']);
        foreach ($reports as $report) {
            $totaux[$report->inscription_destination_id] += max(0.0, $report->solde_restant);
        }

        return array_map(fn ($total) => round($total, 2), $totaux);
    }

    /** La dernière ligne d’une même créance prévaut, y compris si elle est soldée. */
    public static function reportsActifsParDestination(array $ids): \Illuminate\Database\Eloquent\Builder
    {
        $table = (new ESBTPReliquatDetail())->getTable();

        return ESBTPReliquatDetail::query()
            ->whereIn('inscription_destination_id', $ids)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($table.' as suivant')
                ->whereColumn('suivant.frais_subscription_id', $table.'.frais_subscription_id')
                ->whereColumn('suivant.id', '>', $table.'.id'))
            ->whereHas('inscriptionSource', fn ($q) => $q->whereNotIn('status', ESBTPInscription::STATUTS_ANNULES))
            ->actifs();
    }

    /** Les lignes sont lues par id croissant : le dernier report fait foi. */
    private function reportsUniques(\Illuminate\Support\Collection $reliquats): \Illuminate\Support\Collection
    {
        return $reliquats->groupBy('frais_subscription_id')->map(fn ($g) => $g->last())->values();
    }

    private function nonReporte(float $du, float $paye, float $reporte): float
    {
        return max(0.0, round($du - $paye - $reporte, 2));
    }

    private function vide(): array
    {
        return [
            'annees' => collect(), 'reliquats' => collect(), 'prises_en_charge_reliquats' => [], 'courant' => 0.0,
            'arrieres' => 0.0, 'arrieres_non_reportes' => 0.0,
            'arrieres_reportes' => 0.0, 'total' => 0.0,
            'anomalies' => 0, 'inscription_courante_id' => null,
        ];
    }
}
