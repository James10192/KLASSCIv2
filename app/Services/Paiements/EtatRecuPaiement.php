<?php

namespace App\Services\Paiements;

use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPPaiement;
use App\Services\Finances\BilanAnnuelInscription;
use App\Services\Finances\SituationFinanciereEtudiant;
use Illuminate\Support\Collection;

class EtatRecuPaiement
{
    /**
     * @return array{
     *     lignes: Collection,
     *     ventilation: Collection,
     *     reste: float,
     *     totalDu: float,
     *     totalVerse: float,
     *     attenteAnnee: float,
     *     resteAnnee: float,
     *     creditAnnee: float,
     *     autresAnnees: float,
     *     aVentiler: float,
     *     versementsAvant: Collection,
     *     versementsApres: Collection,
     *     affectationLabel: string
     * }
     */
    public function construire(ESBTPPaiement $paiement): array
    {
        $inscriptionId = (int) $paiement->inscription_id;

        $subscriptions = ESBTPFraisSubscription::where('inscription_id', $inscriptionId)
            ->where('is_active', true)
            ->with('fraisCategory')
            ->get();

        // La pièce imprimée peut concerner une saisie en attente. Son montant
        // est indiqué séparément, sans solder un frais avant validation.
        $payeParCategorie = ESBTPPaiement::netPaidByCategory($inscriptionId);
        $ventilation = $paiement->ventilation();
        $lignes = $this->lignesDeFrais($subscriptions, $payeParCategorie, $ventilation);

        $versements = ESBTPPaiement::query()->where('inscription_id', $inscriptionId)
            ->whereIn('status', ['validé', 'en_attente'])->horsReliquat()
            ->get(['id', 'type_paiement', 'status', 'nature', 'montant']);
        $bilan = BilanAnnuelInscription::calculer($subscriptions, $versements, $payeParCategorie);
        $inscription = $paiement->inscription;
        $dossier = $inscription?->etudiant_id
            ? app(SituationFinanciereEtudiant::class)->pour((int) $inscription->etudiant_id, $inscriptionId)
            : null;
        $rapproche = ($dossier['inscription_courante_id'] ?? null) === $inscriptionId;

        $autres = ESBTPPaiement::encaissements()->valides()->horsReliquat()
            ->where('inscription_id', $inscriptionId)
            ->where('id', '!=', $paiement->id)
            ->orderBy('date_paiement')
            ->orderBy('id')
            ->get(['id', 'date_paiement', 'montant', 'numero_recu', 'status']);

        $classes = $this->classerVersements($autres, $paiement);

        return [
            'lignes' => $lignes,
            'ventilation' => $ventilation,
            'reste' => $rapproche ? $dossier['total'] : $bilan['reste_annuel'],
            'totalDu' => $bilan['attendu'],
            'totalVerse' => $bilan['net_valide'],
            'creditAnnee' => $bilan['credit'],
            'resteAnnee' => $rapproche ? $dossier['courant'] : $bilan['reste_annuel'],
            'autresAnnees' => $rapproche ? $dossier['arrieres'] : 0.0,
            'attenteAnnee' => ESBTPPaiement::pendingEncaissementsFrom($versements),
            'aVentiler' => $bilan['a_ventiler'],
            'versementsAvant' => $classes['avant'],
            'versementsApres' => $classes['apres'],
            'affectationLabel' => $paiement->inscription?->affectationStatusLabel() ?? '—',
        ];
    }

    private function lignesDeFrais(Collection $subscriptions, Collection $payeParCategorie, Collection $ventilation): Collection
    {
        // La ventilation inclut déjà le repli pour les anciens versements.
        // Un frais désigné mais non servi ne doit pas être mis en avant.
        $categoriesDeCeVersement = $ventilation
            ->pluck('frais_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        return $subscriptions->map(function ($sub) use ($payeParCategorie, $categoriesDeCeVersement) {
            $due = $sub->chargedAmount();
            $paye = (float) ($payeParCategorie[$sub->frais_category_id] ?? 0);
            $inKind = (bool) $sub->satisfied_in_kind;

            return [
                'name' => $sub->fraisCategory->name ?? 'N/A',
                'restant' => max(0.0, $due - $paye),
                'in_kind' => $inKind,
                'non_configure' => $sub->montantNonDefini(),
                'checked' => $sub->estSolde($paye),
                'current' => $categoriesDeCeVersement->contains((int) $sub->frais_category_id),
            ];
        })->values();
    }

    public static function soldeGlobal(float $du, float $verse, float $reliquats = 0.0): float
    {
        return max(0.0, $du - $verse) + $reliquats;
    }

    /**
     * @param  Collection<int, ESBTPPaiement>  $autres
     * @return array{avant: Collection, apres: Collection}
     */
    public function classerVersements(Collection $autres, ESBTPPaiement $courant): array
    {
        $date = $courant->date_paiement;
        $id = (int) $courant->id;

        $estAvant = function (ESBTPPaiement $autre) use ($date, $id): bool {
            if ($date === null || $autre->date_paiement === null) {
                return $autre->id < $id;
            }

            if ($autre->date_paiement->lt($date)) {
                return true;
            }

            return $autre->date_paiement->equalTo($date) && $autre->id < $id;
        };

        return [
            'avant' => $autres->filter($estAvant)->values(),
            'apres' => $autres->reject($estAvant)->values(),
        ];
    }
}
