<?php

namespace App\Domain\Comptabilite\Paiements\Services;

use App\Enums\ModePaiement;
use App\Exceptions\CaisseCloturee;
use App\Models\ESBTPCashSession;
use App\Models\ESBTPPaiement;
use App\Models\User;
use App\Services\Caisse\CashSessionService;
use Illuminate\Validation\ValidationException;

/** Date métier et instant de saisie restent distincts, même après clôture. */
final class DateOperationCaisse
{
    public const ANTIDATER = 'paiements.antidater';

    public const CLOTURE = 'paiements.regulariser_caisse_cloturee';

    public function __construct(
        private readonly AccountingPeriodGuard $periodes,
        private readonly CashSessionService $sessions,
    ) {}

    public function verifier(User $agent, string $jour, string $mode, ?string $motif, bool $pieceCloturee = false, ?int $guichet = null): array
    {
        $aujourdhui = today()->toDateString();
        if (! ($date = \DateTimeImmutable::createFromFormat('!Y-m-d', $jour)) || $date->format('Y-m-d') !== $jour) {
            $this->refuser('Indiquez une date de paiement valide.');
        }
        if ($jour > $aujourdhui) {
            $this->refuser('La date réelle ne peut pas être dans le futur.');
        }
        if ($jour < $aujourdhui && ! $agent->can(self::ANTIDATER)) {
            $this->refuser('Vous ne pouvez pas saisir une opération à une date passée.');
        }

        // Un droit de caisse n’accorde aucune dérogation de période comptable.
        if ($this->periodes->lockedContext($jour, null)) {
            $this->refuser('Période comptable verrouillée. Adressez la correction à la comptabilité.');
        }

        $session = ESBTPCashSession::query()->where('cashier_user_id', $guichet ?? $agent->id)
            ->where('business_date', $jour)->lockForUpdate()->first();
        $especes = ModePaiement::fromLegacy($mode)?->isDrawer();
        $cloture = $pieceCloturee || $session?->isLocked() || ($especes && $jour < $aujourdhui && ! $session);
        if ($cloture && ! $agent->can(self::CLOTURE)) {
            $this->refuser('Caisse clôturée ou absente à cette date. Une habilitation de régularisation est requise.');
        }
        if ($especes && $jour === $aujourdhui && ! $session?->isLocked()) {
            try {
                $titulaire = $guichet && $guichet !== $agent->id ? User::findOrFail($guichet) : $agent;
                $this->sessions->assertEspecesAutorisees($titulaire, $mode, $jour);
            } catch (CaisseCloturee $e) {
                $this->refuser($e->getMessage());
            }
        }
        if (! $cloture && $jour === $aujourdhui) {
            return [];
        }
        if (mb_strlen(trim((string) $motif)) < 10) {
            throw ValidationException::withMessages(['motif_date' => 'Justifiez la date ou la régularisation en 10 caractères minimum.']);
        }

        return [
            'jour' => $jour, 'saisi_le' => now()->toIso8601String(), 'agent_id' => $agent->id,
            'session_id' => $session?->id, 'apres_cloture' => (bool) $cloture, 'motif' => trim($motif),
        ];
    }

    /** L’agent qui rectifie peut travailler à un autre guichet que celui du versement. */
    public function verifierCorrection(User $agent, ESBTPPaiement $paiement, string $jour, string $mode, ?string $motif): array
    {
        $origine = $paiement->date_paiement?->toDateString();
        if (! $origine || $this->periodes->lockedContext($origine, null)) {
            $this->refuser('La date d’origine est absente ou la période comptable est verrouillée.');
        }
        if ($origine !== $jour && $origine < today()->toDateString() && ! $agent->can(self::ANTIDATER)) {
            $this->refuser('La correction de cette date passée exige le droit d’antidater.');
        }
        $sessions = ESBTPCashSession::query()->where('cashier_user_id', $paiement->created_by)
            ->whereIn('business_date', [$origine, $jour])->orderBy('business_date')->lockForUpdate()->get();
        $fermee = $sessions->contains(fn ($session) => $session->isLocked());
        if ($fermee && ! $agent->can(self::CLOTURE)) {
            $this->refuser('La caisse du versement est clôturée. Une régularisation comptable est nécessaire.');
        }
        if ($fermee && mb_strlen(trim((string) $motif)) < 10) {
            throw ValidationException::withMessages(['motif_date' => 'Justifiez la correction après clôture.']);
        }
        if ($origine === $jour) {
            return $fermee ? [
                'jour' => $jour, 'saisi_le' => now()->toIso8601String(), 'agent_id' => $agent->id,
                'apres_cloture' => true, 'motif' => trim($motif),
            ] : [];
        }

        // La correction reste imputée au caissier d’origine. Ne pas ouvrir une caisse à l’auteur de la correction.
        return $this->verifier($agent, $jour, $mode, $motif, $fermee, $paiement->created_by);
    }

    private function refuser(string $message): never
    {
        throw ValidationException::withMessages(['date_paiement' => $message]);
    }
}
