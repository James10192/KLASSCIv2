<?php

namespace App\Services\Frais;

use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Enums\ModePaiement;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\Finances\SituationFinanciereEtudiant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class RembourserTropPercu
{
    public const DROIT = 'paiements.rembourser_trop_percu';

    public function __construct(
        private readonly MontantsParFrais $ventilation,
        private readonly SoldesParSouscription $soldes,
        private readonly SituationFinanciereEtudiant $situations,
        private readonly DateOperationCaisse $dates,
    ) {}

    public function autoriser(User $agent, ESBTPInscription $inscription): void
    {
        abort_unless($agent->can(self::DROIT) && $agent->can('view', $inscription)
            && $agent->can('viewFinancials', $inscription), 403);
    }

    /** Une demande peut porter sur un versement ventilé entre plusieurs frais. */
    public function choix(ESBTPInscription $inscription, User $agent, int $frais): array
    {
        $this->autoriser($agent, $inscription);
        if (! $inscription->etudiant_id || in_array($inscription->status, ESBTPInscription::STATUTS_ANNULES, true)) {
            return ['plafond' => 0, 'recus' => [], 'aujourdhui' => today()->toDateString()];
        }

        $calcul = $this->calculerPlafond($inscription, $frais);
        $plafond = $calcul['plafond'];
        $calcul['aujourdhui'] = today()->toDateString();
        if ($plafond <= 0) {
            return $calcul + ['recus' => []];
        }
        $sources = $this->candidats($inscription, $frais)
            ->orderByDesc('date_paiement')->orderByDesc('id')->get()
            ->map(function ($p) use ($plafond, $frais) {
                return [
                    'id' => $p->id, 'recu' => $p->numero_recu, 'date' => $p->date_paiement->toDateString(),
                    'maximum' => floor(min($plafond, $this->disponible($p, $frais))),
                    'verrouille' => (bool) $p->reconciliation_locked_at,
                ];
            })->filter(fn ($r) => $r['maximum'] > 0)->values();

        // Les maximums des reçus partagent le même crédit. Leur somme
        // ne peut jamais augmenter le plafond calculé sur le dossier.
        $calcul['plafond'] = min($plafond, $sources->sum('maximum'));

        return $calcul + ['recus' => $sources];
    }

    /** Appelé dans la transaction d'émission. Le reçu et l'inscription sont verrouillés avant toute lecture du solde. */
    public function preparer(ESBTPInscription $inscription, array $data, User $agent): array
    {
        if (! $inscription->etudiant_id) {
            $this->refuser('Vérifiez l’étudiant rattaché à cette inscription.');
        }
        $inscription = $this->situations->verrouillerDossier((int) $inscription->etudiant_id, $inscription->id);
        $this->autoriser($agent, $inscription);
        $frais = (int) $data['frais_id'];
        $abonnements = ESBTPFraisSubscription::query()->where('inscription_id', $inscription->id)
            ->where('is_active', true)->where('frais_category_id', $frais)->lockForUpdate()->limit(2)->get(['id']);
        if ($abonnements->count() !== 1) {
            $this->refuser('Vérifiez la souscription active avant de rembourser ce frais.');
        }
        $parent = $this->candidats($inscription, $frais)->lockForUpdate()->findOrFail($data['paiement_id']);
        $date = $data['date_paiement'];
        if ($inscription->etudiant_id !== $parent->etudiant_id || $inscription->annee_universitaire_id !== $parent->annee_universitaire_id
            || in_array($inscription->status, ESBTPInscription::STATUTS_ANNULES, true)) {
            $this->refuser('Ce reçu ne correspond pas à une inscription admissible.');
        }
        if (! $parent->date_paiement || $date < $parent->date_paiement->toDateString()) {
            $this->refuser('La remise ne peut pas précéder le versement d’origine.');
        }
        $calcul = $this->calculerPlafond($inscription, $frais);
        $avant = $calcul['plafond'];
        $montant = (int) $data['montant'];
        if ($montant <= 0 || $montant > min($avant, $this->disponible($parent, $frais))) {
            $this->refuser('Le montant dépasse le solde remboursable après déduction des frais et reliquats, ou la part disponible sur ce reçu.');
        }
        $reference = trim($data['reference']);
        if (ESBTPPaiement::query()->where('inscription_id', $inscription->id)
            ->avoires()->whereIn('status', ['validé', 'en_attente'])
            ->where('metadata->decharge->reference', $reference)->exists()) {
            $this->refuser('Cette référence est déjà enregistrée. Réimprimez la décharge existante.');
        }
        $mode = ModePaiement::tryFrom($data['mode_paiement']);
        if (! $mode || ! $mode->estSaisissable() || $mode->estPriseEnCharge()) {
            $this->refuser('Indiquez le moyen réellement utilisé pour restituer cette somme.');
        }
        $trace = $this->dates->verifier($agent, $date, $mode->value, $data['motif_date'] ?? null,
            (bool) $parent->reconciliation_locked_at);

        return [$parent, [
            'frais_id' => $frais, 'date' => $date, 'mode' => $mode->label(), 'reference' => $reference,
            'beneficiaire' => trim($data['beneficiaire']), 'regularisation' => $trace,
            'calcul' => $calcul, 'avant' => $avant, 'apres' => $avant - $montant, 'saisi_le' => now()->toIso8601String(),
        ]];
    }

    private function candidats(ESBTPInscription $inscription, int $frais): Builder
    {
        $query = ESBTPPaiement::query()->where('inscription_id', $inscription->id)
            ->where('etudiant_id', $inscription->etudiant_id)->valides()->encaissements()->horsReliquat()
            ->whereNull('reliquat_detail_id')->whereNotNull('date_paiement')
            ->whereNull('organisme_financeur_id')->where('date_paiement', '<=', today()->toDateString())
            ->with(['allocations', 'childAvoirs.allocations']);

        return $this->ventilation->filtrer($query, $frais);
    }

    private function disponible(ESBTPPaiement $parent, int $frais): float
    {
        if (ModePaiement::fromLegacy($parent->mode_paiement)?->estPriseEnCharge()) {
            return 0;
        }
        $part = fn ($p) => $p->allocations->isEmpty()
            ? ((int) $p->frais_category_id === $frais ? (float) $p->montant : 0.0)
            : (float) $p->allocations->where('frais_category_id', $frais)->sum('montant');
        $utilises = $parent->childAvoirs->whereIn('status', ['validé', 'en_attente']);

        return max(0, round(min(
            $parent->montant - $utilises->sum('montant'),
            $part($parent) - $utilises->sum($part)
        ), 2));
    }

    /** Depuis la fiche paiement, une annulation porte sur le reçu entier. */
    public function plafondSurRecu(ESBTPPaiement $parent): float
    {
        if ($parent->isAvoir() || $parent->status !== 'validé') {
            return 0.0;
        }

        $disponible = $parent->avoir_disponible;
        if ($disponible <= 0 || ! self::versementAnnuel($parent)) {
            return $disponible;
        }

        if (in_array($parent->type_paiement, ['inscription', 'scolarite'], true)) {
            $inscription = $parent->inscription;
            if (! $inscription || $inscription->etudiant_id !== $parent->etudiant_id
                || in_array($inscription->status, ESBTPInscription::STATUTS_ANNULES, true)) {
                return 0.0;
            }

            // Un excédent sur un autre frais, même sans tarif, ne rend pas
            // remboursable le reçu d’un frais déjà soldé.
            $lignes = $this->soldes->pourInscription($inscription)['categories'];
            $categories = $parent->allocations->isEmpty()
                ? [$parent->frais_category_id]
                : $parent->allocations->pluck('frais_category_id')->unique()->all();
            $excedent = 0.0;
            foreach ($categories as $categorie) {
                $ligne = $lignes[$categorie] ?? null;
                if (! $ligne || $ligne['total'] <= 0) {
                    return 0.0;
                }
                $excedent += min($this->excedentValide($ligne), $this->disponible($parent, (int) $categorie));
            }
            $disponible = min($disponible, $excedent);
        }

        $situation = $this->situations->pour((int) $parent->etudiant_id, $parent->inscription_id);

        $credit = SituationFinanciereEtudiant::creditRemboursable($situation, $parent->inscription_id);

        return floor(min($disponible, $credit));
    }

    /** Annuler un règlement de reliquat réouvre la créance d’origine. */
    public static function versementAnnuel(ESBTPPaiement $parent): bool
    {
        return $parent->inscription_id && $parent->type_paiement !== 'reliquat' && ! $parent->reliquat_detail_id;
    }

    private function excedentValide(?array $ligne): float
    {
        if (! $ligne || $ligne['total'] <= 0 || ! empty($ligne['satisfied_in_kind'])) {
            return 0.0;
        }

        return max(0.0, round($ligne['validated_paid'] - $ligne['total'], 2));
    }

    private function calculerPlafond(ESBTPInscription $inscription, int $frais): array
    {
        $ligne = $this->soldes->pourInscription($inscription)['categories'][$frais] ?? null;
        $excedent = $this->excedentValide($ligne);
        $situation = $this->situations->pour((int) $inscription->etudiant_id, $inscription->id);
        $credit = SituationFinanciereEtudiant::creditRemboursable($situation, $inscription->id);

        return [
            'excedent_frais' => $excedent,
            'credit_annuel' => $situation['annees']->firstWhere('inscription_id', $inscription->id)['credit'] ?? 0.0,
            'autres_annees' => $situation['arrieres_non_reportes'],
            'reliquats' => $situation['arrieres_reportes'],
            'plafond' => floor(min($excedent, $credit)),
        ];
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['montant' => $message]);
    }
}
