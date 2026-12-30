<?php

namespace App\Services\Frais;

use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Enums\ModePaiement;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class RembourserTropPercu
{
    public const DROIT = 'paiements.rembourser_trop_percu';

    public function __construct(
        private readonly MontantsParFrais $ventilation,
        private readonly SoldesParSouscription $soldes,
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
        $plafond = $this->plafond($inscription, $frais);
        if ($plafond <= 0) {
            return ['plafond' => 0, 'recus' => [], 'aujourdhui' => today()->toDateString()];
        }
        $sources = $this->candidats($inscription, $frais)
            ->orderByDesc('date_paiement')->orderByDesc('id')->get()
            ->map(function ($p) use ($plafond, $frais) {
                return [
                    'id' => $p->id, 'recu' => $p->numero_recu, 'date' => $p->date_paiement->toDateString(),
                    'maximum' => min($plafond, $this->disponible($p, $frais)),
                    'verrouille' => (bool) $p->reconciliation_locked_at,
                ];
            })->filter(fn ($r) => $r['maximum'] > 0)->values();

        return ['plafond' => $plafond, 'recus' => $sources, 'aujourdhui' => today()->toDateString()];
    }

    /** Appelé dans la transaction d'émission. Le reçu et l'inscription sont verrouillés avant toute lecture du solde. */
    public function preparer(ESBTPInscription $inscription, array $data, User $agent): array
    {
        $this->autoriser($agent, $inscription);
        $inscription = ESBTPInscription::query()->lockForUpdate()->findOrFail($inscription->id);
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
        if (! $inscription->etudiant_id || ! $parent->date_paiement || $date < $parent->date_paiement->toDateString()) {
            $this->refuser('La remise ne peut pas précéder le versement d’origine.');
        }
        $avant = $this->plafond($inscription, $frais);
        $montant = (int) $data['montant'];
        if ($montant <= 0 || $montant > min($avant, $this->disponible($parent, $frais))) {
            $this->refuser('Le montant dépasse le trop-perçu validé ou la part disponible sur ce reçu.');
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
            'avant' => $avant, 'apres' => $avant - $montant, 'saisi_le' => now()->toIso8601String(),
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

    private function plafond(ESBTPInscription $inscription, int $frais): float
    {
        $ligne = $this->soldes->pourInscription($inscription)['categories'][$frais] ?? null;
        if (! $ligne || ! empty($ligne['satisfied_in_kind'])) {
            return 0;
        }

        return max(0.0, round($ligne['validated_paid'] - $ligne['total'], 2));
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['montant' => $message]);
    }
}
