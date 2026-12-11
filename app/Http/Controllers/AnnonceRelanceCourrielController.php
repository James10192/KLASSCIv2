<?php

namespace App\Http\Controllers;

use App\Models\ESBTPAnnonce;
use App\Services\Annonces\ReferenceCourrielAnnonce;
use App\Services\Annonces\RelanceCourrielsAnnonce;
use App\Services\Annonces\SuppressionCourrielAnnonce;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

final class AnnonceRelanceCourrielController extends Controller
{
    public function diagnostic(ESBTPAnnonce $annonce, int $livraison, RelanceCourrielsAnnonce $service): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        $ligne = $this->livraison($annonce, $livraison);
        $tenant = (string) config('app.tenant_code', 'default');
        $ref = ReferenceCourrielAnnonce::nouvelle($tenant, $annonce->id, $livraison);
        $essai = DB::table('esbtp_annonce_email_attempts')->where('annonce_id', $annonce->id)
            ->where('delivery_id', $livraison)->where('attempt_number', 2)
            ->first(['id', 'status', 'queue_generation', 'requested_by', 'dispatch_started_at', 'updated_at']);
        $local = $annonce->isActive() && $annonce->email_notification_enabled
            && $ref !== null && RelanceCourrielsAnnonce::eligible($ligne, $ref);
        $email = strtolower(trim($ligne->email));
        $disponible = $this->actif() && $service->fileAutorisee()
            && filter_var(config('services.mailpulse.announcement_retry_reservation_enabled'), FILTER_VALIDATE_BOOLEAN);
        $bloque = false;
        if ($local && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                $bloque = SuppressionCourrielAnnonce::estBloquee($email);
            } catch (\RuntimeException $e) {
                $disponible = false;
            }
        } else {
            $local = false;
        }

        return response()->json([
            'livraison_id' => $livraison,
            'statut' => $ligne->status,
            'candidat_local' => $local && ! $bloque && $essai === null,
            'suppression_locale' => $bloque,
            'service_disponible' => $disponible,
            'preuve_fournisseur_verifiee' => false,
            'tentative' => $essai ? [
                'id' => $essai->id, 'statut' => $essai->status,
                'recovery_url' => route('esbtp.annonces.courriels.recuperer', [$annonce, $livraison, $essai->id]),
                'recuperation_candidate' => $local && ! $bloque && $essai->status === 'reserved'
                    && $essai->dispatch_started_at === null
                    && (int) $essai->requested_by === (int) auth()->id()
                    && in_array((int) $essai->queue_generation, [0, 1], true)
                    && $essai->updated_at !== null && $essai->updated_at <= now()->subHours(2)->format('Y-m-d H:i:s'),
            ] : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function historique(Request $request, ESBTPAnnonce $annonce, int $livraison): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        abort_unless($this->actif(), 404);
        $data = $request->validate(['apres' => ['sometimes', 'integer', 'min:1']]);
        $this->livraison($annonce, $livraison);
        // The unique delivery/attempt-number index also supplies the stable order.
        $query = DB::table('esbtp_annonce_email_attempts')->where('annonce_id', $annonce->id)
            ->where('delivery_id', $livraison)->where('live_annonce_id', $annonce->id)
            ->where('live_delivery_id', $livraison);
        if (isset($data['apres'])) {
            $query->where('attempt_number', '>', (int) $data['apres']);
        }
        $rows = $query->orderBy('attempt_number')->limit(26)->get([
            'id', 'attempt_number', 'status', 'error_code', 'created_at', 'dispatch_started_at',
            'submitted_at', 'failed_at', 'delivered_at', 'provider_delayed_at', 'proof_checked_at',
        ]);
        $page = $rows->take(25)->values();

        return response()->json(['tentatives' => $page,
            'apres' => $rows->count() > 25 ? $page->last()->attempt_number : null,
            'journal_partiel' => true,
        ])->header('Cache-Control', 'no-store');
    }

    public function evenements(Request $request, ESBTPAnnonce $annonce, int $livraison, int $tentative): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        abort_unless($this->actif(), 404);
        $data = $request->validate(['apres' => ['sometimes', 'integer', 'min:1']]);
        $this->livraison($annonce, $livraison);
        abort_unless(DB::table('esbtp_annonce_email_attempts')->where('id', $tentative)
            ->where('annonce_id', $annonce->id)->where('delivery_id', $livraison)
            ->where('live_annonce_id', $annonce->id)->where('live_delivery_id', $livraison)->exists(), 404);
        $query = DB::table('esbtp_annonce_email_attempt_events')->where('attempt_id', $tentative);
        if (isset($data['apres'])) {
            $query->where('id', '>', (int) $data['apres']);
        }
        $rows = $query->orderBy('id')->limit(26)->get(['id', 'event', 'detail_code', 'occurred_at', 'created_at']);
        $page = $rows->take(25)->values();

        return response()->json(['evenements' => $page,
            'apres' => $rows->count() > 25 ? $page->last()->id : null,
        ])->header('Cache-Control', 'no-store');
    }

    public function relancer(Request $request, ESBTPAnnonce $annonce, int $livraison, RelanceCourrielsAnnonce $service): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        if (! $this->actif()) {
            return $this->resultat('unavailable');
        }
        $data = $request->validate(['request_token' => ['required', 'uuid'], 'confirmation' => ['required', 'accepted']]);
        $this->livraison($annonce, $livraison);
        try {
            return $this->resultat($service->programmer($annonce->id, $livraison, (int) $request->user()->id, $data['request_token']));
        } catch (\RuntimeException $e) {
            Log::warning('Relance annonce indisponible', ['annonce_id' => $annonce->id, 'livraison_id' => $livraison, 'exception_type' => get_class($e)]);

            return $this->resultat('unavailable');
        }
    }

    /**
     * Explicit, bounded batch of independent reservations, never a bulk send.
     * No SQL lock spans a provider request and no implicit replay is performed.
     */
    public function relancerLot(Request $request, ESBTPAnnonce $annonce, RelanceCourrielsAnnonce $service): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        if (! $this->actif()
            || ! filter_var(config('services.mailpulse.announcement_retry_batch_enabled'), FILTER_VALIDATE_BOOLEAN)
            || ! $service->fileAutorisee()) {
            return $this->resultat('unavailable');
        }
        $data = $request->validate([
            'confirmation' => ['required', 'accepted'],
            'livraisons' => ['required', 'array', 'list', 'min:1', 'max:2'],
            'livraisons.*' => ['required', 'array:id,request_token'],
            'livraisons.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'livraisons.*.request_token' => ['required', 'uuid', 'distinct:ignore_case'],
        ]);
        $ids = array_map(fn (array $item): int => (int) $item['id'], $data['livraisons']);
        // Reject the entire request before any provider call when a row is outside the campaign.
        abort_unless(DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)
            ->whereIn('id', $ids)->count() === count($ids), 404);

        $debut = hrtime(true);
        $arrete = false;
        $resultats = [];
        foreach ($data['livraisons'] as $item) {
            $id = (int) $item['id'];
            // Admission threshold only; an in-flight provider request is not cancelled.
            if ($arrete || hrtime(true) - $debut >= 5_000_000_000) {
                $resultats[] = ['livraison_id' => $id, 'resultat' => 'not_processed'];
                continue;
            }
            try {
                $resultat = $service->programmer($annonce->id, $id, (int) $request->user()->id, $item['request_token']);
            } catch (\RuntimeException $e) {
                Log::warning('Lot de relances annonce indisponible', ['annonce_id' => $annonce->id,
                    'livraison_id' => $id, 'exception_type' => get_class($e)]);
                $resultat = 'unavailable';
            }
            $resultats[] = ['livraison_id' => $id, 'resultat' => $resultat];
            $arrete = in_array($resultat, ['quota', 'unavailable', 'changed'], true);
        }

        return response()->json(['resultats' => $resultats, 'emission_confirmee' => false])
            ->header('Cache-Control', 'no-store');
    }

    public function recuperer(Request $request, ESBTPAnnonce $annonce, int $livraison, int $tentative, RelanceCourrielsAnnonce $service): JsonResponse
    {
        Gate::authorize('annonces.email_retry');
        if (! $this->actif()) {
            return $this->resultat('unavailable');
        }
        $request->validate(['confirmation' => ['required', 'accepted']]);
        $this->livraison($annonce, $livraison);
        try {
            return $this->resultat($service->recuperer($annonce->id, $livraison, $tentative, (int) $request->user()->id));
        } catch (\RuntimeException $e) {
            Log::warning('Reprise annonce indisponible', ['annonce_id' => $annonce->id, 'livraison_id' => $livraison, 'exception_type' => get_class($e)]);

            return $this->resultat('unavailable');
        }
    }

    private function livraison(ESBTPAnnonce $annonce, int $id): object
    {
        $ligne = DB::table('esbtp_annonce_email_deliveries')->where('annonce_id', $annonce->id)
            ->where('id', $id)->first(['id', 'email', 'status', 'error_code', 'mailpulse_request_id',
                'mailpulse_message_id', 'provider_delivered_at', 'provider_delayed_at', 'submitted_at']);
        abort_unless($ligne, 404);

        return $ligne;
    }

    private function actif(): bool
    {
        return filter_var(config('services.mailpulse.announcement_retry_operator_enabled'), FILTER_VALIDATE_BOOLEAN);
    }

    private function resultat(string $resultat): JsonResponse
    {
        $http = match ($resultat) {
            'reserved', 'recovered' => 202,
            'duplicate' => 200,
            'quota' => 429,
            'changed' => 409,
            'ineligible' => 422,
            default => 503,
        };

        return response()->json(['resultat' => $resultat, 'emission_confirmee' => false], $http)
            ->header('Cache-Control', 'no-store');
    }
}
