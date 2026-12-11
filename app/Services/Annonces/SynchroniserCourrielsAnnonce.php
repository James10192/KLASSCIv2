<?php

namespace App\Services\Annonces;

use App\Services\MailPulse\MailPulseStatutsMessages;
use App\Services\MailPulse\RefusMailPulse;
use Illuminate\Support\Facades\DB;

/**
 * MailPulse est la source de verite des confirmations de remise.
 * Cette lecture ne soumet JAMAIS de nouveaux messages.
 */
final class SynchroniserCourrielsAnnonce
{
    private const MAX_LECTURES = 60;
    private const MAX_BUDGET = 45;
    private const FENETRE_JOURS = 30;

    public function __construct(private readonly MailPulseStatutsMessages $statuts)
    {
    }

    /** @return array<string,int|string|null> */
    public function synchroniser(int $max = 60, int $budget = 45): array
    {
        $max = max(1, min(self::MAX_LECTURES, $max));
        $deadline = hrtime(true) + max(1, min(self::MAX_BUDGET, $budget)) * 1_000_000_000;
        $bilan = ['lues' => 0, 'delivrees' => 0, 'retardees' => 0,
            'echecs' => 0, 'en_transit' => 0, 'erreurs' => 0, 'bloque' => null];
        // A crashed worker can strand 'processing' forever. Its outcome is
        // UNKNOWN, including when the provider accepted the email just before
        // the crash. Quarantine old leases; NEVER turn these back into pending.
        // Compare-and-set and the worker's pre-HTTP transition prevent a late
        // worker from sending after losing ownership of this row.
        $minutes = max(15, (int) config('services.mailpulse.announcement_stale_minutes', 30));
        $cutoff = now()->subMinutes($minutes);
        // Never lock or rewrite an unbounded historic campaign in one cron.
        // Read a small, indexed candidate page, then CAS every selected row.
        $idsBloques = ReferenceCourrielAnnonce::livraisonsHistoriques()
            ->where('status', 'processing')
            ->whereNotNull('processing_at')
            ->where('processing_at', '<=', $cutoff)
            ->whereNull('submitted_at')
            ->whereNull('mailpulse_message_id')
            ->orderBy('processing_at')->orderBy('id')
            ->limit($max)
            ->pluck('id');
        $bilan['quarantaines'] = $idsBloques->isEmpty() ? 0
            : ReferenceCourrielAnnonce::livraisonsHistoriques()
                ->whereIn('id', $idsBloques)
                ->where('status', 'processing')
                ->where('processing_at', '<=', $cutoff)
                ->whereNull('submitted_at')
                ->whereNull('mailpulse_message_id')
                ->update([
                    'status' => 'awaiting_dispatch',
                    'error_code' => 'queue_outcome_unknown',
                    'processing_at' => null,
                    'updated_at' => now(),
                ]);

        // A single global age-ordered page: neither lookup mode gets
        // priority merely because a MailPulse ID was already recorded.
        // Quarantine is local and bounded; do it before selecting the page.
        $tenant = trim((string) config('app.tenant_code', ''));
        $tenantConfigure = $tenant !== '' && $tenant !== 'default';
        $cibles = ReferenceCourrielAnnonce::livraisonsHistoriques()
            ->where('created_at', '>=', now()->subDays(self::FENETRE_JOURS))
            ->where(function ($query) use ($tenantConfigure) {
                $query->where(function ($q) {
                    $q->whereNotNull('mailpulse_message_id')
                        ->whereIn('status', ['submitted', 'awaiting_dispatch', 'delayed']);
                });
                if ($tenantConfigure) {
                    $query->orWhere(function ($q) {
                        $q->whereNull('mailpulse_message_id')
                            ->where('status', 'awaiting_dispatch')
                            ->whereIn('error_code', ['submission_outcome_unknown', 'queue_outcome_unknown']);
                    });
                }
            })
            ->orderBy('updated_at')->orderBy('id')
            ->limit($max)->get();

        $v3 = new RapprocherTentativeAnnonceCourriel($this->statuts);
        if ($v3->actif()) {
            $bilan += ['v3_examines' => 0, 'v3_modifies' => 0, 'v3_sans_preuve' => 0,
                'v3_erreurs' => 0, 'v3_conflits' => 0];
            // Merge two bounded pages in memory, with a single shared cap
            // and deterministic oldest-first ordering. No COUNT or full scan
            // is requested; verify the actual query plan on the target DB.
            $cibles = $cibles->map(fn ($ligne) => [
                'v3' => false, 'date' => (string) $ligne->updated_at, 'ligne' => $ligne,
            ])->concat($v3->candidats($max)->map(fn ($ligne) => [
                'v3' => true, 'date' => (string) $ligne->reconcile_due_at, 'ligne' => $ligne,
            ]))->sort(fn ($a, $b) => [$a['date'], $a['v3'], (int) $a['ligne']->id]
                <=> [$b['date'], $b['v3'], (int) $b['ligne']->id])->take($max)->values();
        } else {
            $cibles = $cibles->map(fn ($ligne) => ['v3' => false, 'ligne' => $ligne]);
        }

        foreach ($cibles as $entree) {
            if (hrtime(true) >= $deadline) {
                $bilan['bloque'] = 'budget_epuise';
                break;
            }
            $cible = $entree['ligne'];
            if ($entree['v3']) {
                $bilan['v3_examines']++;
                $resultat = $v3->rapprocherPlanifie($cible);
                if (RefusMailPulse::bloquant($resultat)) {
                    $bilan['bloque'] = $resultat;
                    break;
                }
                match ($resultat) {
                    'changed' => $bilan['v3_modifies']++,
                    'introuvable' => $bilan['v3_sans_preuve']++,
                    'conflict' => $bilan['v3_conflits']++,
                    'unchanged' => null,
                    default => $bilan['v3_erreurs']++,
                };
                continue;
            }
            if ($cible->mailpulse_message_id === null) {
                $reference = ReferenceCourrielAnnonce::pourRapprochement($cible, $tenant);
                if ($reference === null) {
                    // A previously pinned reference from another school is
                    // never queried with a different tenant or re-submitted.
                    $this->ligneCourante($cible)->update(['updated_at' => now()]);
                    $bilan['erreurs']++;
                    continue;
                }
                $etat = $this->statuts->lireParReference($reference, $tenant);
                if (is_string($etat)) {
                    if ($etat === 'introuvable') {
                        // Une absence de résultat est incertaine : NE PAS relancer.
                        $bilan['sans_preuve'] = ($bilan['sans_preuve'] ?? 0) + 1;
                        $this->ligneCourante($cible)->update(['updated_at' => now()]);
                        continue;
                    }
                    if (RefusMailPulse::bloquant($etat)) {
                        $bilan['bloque'] = $etat;
                        break;
                    }
                    $this->ligneCourante($cible)->update(['updated_at' => now()]);
                    $bilan['erreurs']++;
                    continue;
                }
                if (! is_string($etat['id'] ?? null) || trim($etat['id']) === ''
                    || ($etat['recipient'] ?? null) !== strtolower(trim((string) $cible->email))) {
                    $this->ligneCourante($cible)->update(['updated_at' => now()]);
                    $bilan['erreurs']++;
                    continue;
                }

                // Same semantics as GET-by-ID: the upstream read succeeded,
                // even if a concurrent edit later invalidates the SQL write.
                $bilan['lues']++;
                $correction = ['mailpulse_message_id' => $etat['id'], 'updated_at' => now()];
                $statut = (string) ($etat['status'] ?? '');
                $dateRemise = $this->normaliserDate($etat['delivered_at'] ?? null);
                if (in_array($statut, ['delivered', 'read'], true) && $dateRemise !== null) {
                    $correction += ['status' => 'delivered', 'provider_delivered_at' => $dateRemise, 'error_code' => null];
                } elseif (in_array($statut, ['failed', 'cancelled', 'template_required'], true)) {
                    $correction += [
                        'status' => 'failed',
                        'error_code' => mb_substr((string) (($etat['error_code'] ?? null) ?: $statut), 0, 64),
                        'provider_failed_at' => now(),
                    ];
                } elseif (!empty($etat['delivery_delays'])) {
                    $correction += $this->correctionRetard($etat, $cible);
                } elseif (in_array($statut, ['sent', 'delivered', 'read'], true)) {
                    $correction += ['status' => 'submitted', 'submitted_at' => now(), 'error_code' => null];
                }
                // Les autres états demeurent en quarantaine même avec un ID.
                $ecrit = $this->ligneCourante($cible)
                    ->when(($correction['status'] ?? null) === 'delayed',
                        fn ($q) => $q->where('provider_delayed_at', $cible->provider_delayed_at))
                    ->update($correction);
                if ($ecrit === 1) {
                    if (($correction['status'] ?? null) === 'delivered') {
                        $bilan['delivrees']++;
                    } elseif (($correction['status'] ?? null) === 'failed') {
                        $bilan['echecs']++;
                    } elseif (($correction['status'] ?? null) === 'delayed') {
                        $bilan['retardees']++;
                    } else {
                        $bilan['en_transit']++;
                    }
                }
                continue;
            }

            $etat = $this->statuts->lire((string) $cible->mailpulse_message_id);
            if (is_string($etat)) {
                if (RefusMailPulse::bloquant($etat)) {
                    $bilan['bloque'] = $etat;
                    break;
                }
                // Rotate a missing message without changing its delivery state.
                $this->ligneCourante($cible)->update(['updated_at' => now()]);
                $bilan['erreurs']++;
                continue;
            }
            // "lues" counts successful upstream reads, even when a newer
            // webhook wins the CAS or the provider state needs no SQL change.
            // Confirmed outcome counters below remain write-confirmed only.
            $bilan['lues']++;
            $status = $etat['status'];
            $ligne = $this->ligneCourante($cible);
            $correction = ['updated_at' => now()];

            $dateRemise = $this->normaliserDate($etat['delivered_at'] ?? null);
            if (in_array($status, ['delivered', 'read'], true) && $dateRemise !== null) {
                $correction += ['status' => 'delivered', 'provider_delivered_at' => $dateRemise, 'error_code' => null];
            } elseif (in_array($status, ['failed', 'cancelled', 'template_required'], true)) {
                $correction += [
                    'status' => 'failed', 'error_code' => mb_substr($etat['error_code'] ?: $status, 0, 64),
                    'provider_failed_at' => now(),
                ];
            } elseif (!empty($etat['delivery_delays'])) {
                $correction += $this->correctionRetard($etat, $cible);
                // A concurrent delay callback must not lose its timestamp.
                $ligne->where('provider_delayed_at', $cible->provider_delayed_at);
            } else {
                if ($status === 'sent' && $cible->status === 'awaiting_dispatch') {
                    $ligne->where('status', 'awaiting_dispatch');
                    $correction += ['status' => 'submitted', 'submitted_at' => now(), 'error_code' => null];
                }
            }
            // Count only outcomes actually committed: a newer callback or an
            // administrative recipient/reference edit may win during the GET.
            // Never claim a delivery when the compare-and-set affected 0 rows.
            if ($ligne->update($correction) !== 1) {
                continue;
            }
            if (($correction['status'] ?? null) === 'delivered') {
                $bilan['delivrees']++;
            } elseif (($correction['status'] ?? null) === 'failed') {
                $bilan['echecs']++;
            } elseif (($correction['status'] ?? null) === 'delayed') {
                $bilan['retardees']++;
            } else {
                $bilan['en_transit']++;
            }
        }

        // Keep the existing configuration signal without letting an invalid
        // tenant starve the known-ID queue or issuing an unscoped GET.
        if (!$tenantConfigure && $bilan['bloque'] === null
            && ReferenceCourrielAnnonce::livraisonsHistoriques()
                ->whereNull('mailpulse_message_id')->where('status', 'awaiting_dispatch')
                ->whereIn('error_code', ['submission_outcome_unknown', 'queue_outcome_unknown'])
                ->where('created_at', '>=', now()->subDays(self::FENETRE_JOURS))->exists()) {
            $bilan['bloque'] = 'tenant_unconfigured';
        }

        return $bilan;
    }

    /**
     * Diagnostic local des lignes non terminales hors fenêtre automatique.
     * Uniquement à la demande, par annonce et curseur : aucun GET/POST
     * MailPulse, aucune écriture, aucun COUNT global ni adresse exportée.
     *
     * @return array{total_page:int,statuts:array<string,int>,apres_id:?int}
     */
    public function diagnostiquerAnciennes(int $annonceId, int $apresId = 0, int $max = 60): array
    {
        if ($annonceId < 1 || $apresId < 0) {
            throw new \InvalidArgumentException('Annonce ou curseur invalide.');
        }

        $max = max(1, min(self::MAX_LECTURES, $max));
        $lignes = DB::table('esbtp_annonce_email_deliveries')
            ->where('annonce_id', $annonceId)
            ->where('id', '>', $apresId)
            ->where('created_at', '<', now()->subDays(self::FENETRE_JOURS))
            ->whereIn('status', ['pending', 'retrying', 'processing', 'submitted', 'awaiting_dispatch', 'delayed'])
            ->orderBy('id')
            ->limit($max + 1)
            ->get(['id', 'status']);
        $page = $lignes->take($max);

        return [
            'total_page' => $page->count(),
            'statuts' => $page->countBy('status')->sortKeys()->all(),
            'apres_id' => $lignes->count() > $max ? (int) $page->last()->id : null,
        ];
    }

    /** Same identity guard for both read-only lookup paths. */
    private function ligneCourante(object $cible): \Illuminate\Database\Query\Builder
    {
        return ReferenceCourrielAnnonce::livraisonsHistoriques()
            ->where('id', $cible->id)
            ->where('annonce_id', $cible->annonce_id)
            ->where('email', $cible->email)
            ->where('mailpulse_request_id', $cible->mailpulse_request_id)
            ->where('mailpulse_message_id', $cible->mailpulse_message_id)
            ->when($cible->mailpulse_message_id === null,
                fn ($q) => $q->where('status', 'awaiting_dispatch')->where('error_code', $cible->error_code),
                fn ($q) => $q->whereIn('status', ['submitted', 'awaiting_dispatch', 'delayed']));
    }

    private function correctionRetard(array $etat, object $cible): array
    {
        $date = $this->normaliserDate($cible->provider_delayed_at);
        foreach (array_slice($etat['delivery_delays'], 0, 20) as $event) {
            $candidate = $this->normaliserDate(is_array($event) ? ($event['occurred_at'] ?? null) : null);
            if ($candidate !== null && ($date === null || $candidate > $date)) {
                $date = $candidate;
            }
        }

        return ['status' => 'delayed', 'provider_delayed_at' => $date ?? now(), 'error_code' => null];
    }

    private function normaliserDate(mixed $valeur): ?string
    {
        if (! is_string($valeur) || trim($valeur) === '') {
            return null;
        }
        try {
            // DATETIME MySQL/MariaDB n'accepte pas les ISO8601 avec T et +00:00.
            return \Illuminate\Support\Carbon::parse($valeur)
                ->setTimezone(config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            // Ne jamais affirmer une livraison sur une date fournisseur illisible.
            return null;
        }
    }

}
