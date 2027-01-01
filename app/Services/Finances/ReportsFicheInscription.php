<?php

namespace App\Services\Finances;

use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPReliquatDetail;

final class ReportsFicheInscription
{
    public function __construct(private readonly SituationFinanciereEtudiant $situation) {}

    /** Les fiches bureau et mobile partagent les mêmes reliquats ouverts et attentes. */
    public function pour(ESBTPInscription $inscription, bool $canViewFinancials): array
    {
        $situationFinanciereEtudiant = $canViewFinancials
            ? $this->situation->pour((int) $inscription->etudiant_id, (int) $inscription->id)
            : null;
        $creditRemboursable = $canViewFinancials
            ? SituationFinanciereEtudiant::creditRemboursable($situationFinanciereEtudiant, $inscription->id)
            : 0.0;
        $reportsOuverts = collect($situationFinanciereEtudiant['reliquats'] ?? [])->pluck('reliquat_id');
        $reliquatsEntrants = collect();
        $reliquatsSortants = collect();
        if ($canViewFinancials) {
            $reliquatsEntrants = ESBTPReliquatDetail::query()
                ->where('inscription_destination_id', $inscription->id)
                ->whereIn('id', $reportsOuverts)
                ->actifs()
                ->with(['inscriptionSource.anneeUniversitaire', 'fraisSubscription.fraisCategory'])
                ->get();
            // Conserver aussi les transferts soldés dans l’historique des sorties.
            $reliquatsSortants = ESBTPReliquatDetail::query()
                ->where('inscription_source_id', $inscription->id)
                ->with(['inscriptionDestination.anneeUniversitaire', 'fraisSubscription.fraisCategory'])
                ->get();
        }

        $attentesParReliquat = $reliquatsEntrants->isEmpty() ? [] : ESBTPPaiement::query()
            ->where('type_paiement', 'reliquat')
            ->whereIn('reliquat_detail_id', $reliquatsEntrants->modelKeys())
            ->where('status', 'en_attente')->encaissements()
            ->groupBy('reliquat_detail_id')
            ->selectRaw('reliquat_detail_id, SUM(montant) AS net')
            ->pluck('net', 'reliquat_detail_id')->all();

        $statistiquesReliquats = [
            'total_reliquats_entrants' => $reliquatsEntrants->sum('solde_restant'),
            'total_reliquats_sortants' => $reliquatsSortants->whereIn('id', $reportsOuverts)->sum('solde_restant'),
            'nombre_reliquats_actifs' => $reliquatsEntrants->where('statut', 'actif')->count(),
        ];

        return compact(
            'situationFinanciereEtudiant',
            'creditRemboursable',
            'reliquatsEntrants',
            'reliquatsSortants',
            'attentesParReliquat',
            'statistiquesReliquats',
        );
    }
}
