<?php

namespace App\Services;

use Illuminate\Support\Collection;

class EcheancierPaymentAllocationService
{
    /**
     * @param array<int, array<string, mixed>> $dueLines
     * @return array<int, array<string, mixed>>
     */
    public function allocate(array $dueLines, Collection $validatedPayments, ?array $netsParFrais = null): array
    {
        if (empty($dueLines)) {
            return [];
        }

        // Indexer les cibles après le tri pour conserver le même ordre au
        // calcul, à l'affectation ciblée et à la restitution de l'échéancier.
        usort($dueLines, static function (array $a, array $b): int {
            $date = ($a['due_date'] ?? '9999-12-31') <=> ($b['due_date'] ?? '9999-12-31');

            return $date ?: (string) ($a['line_key'] ?? '') <=> (string) ($b['line_key'] ?? '');
        });

        [$preAllocated, $pools] = $this->reserverCibles($dueLines, $validatedPayments, $netsParFrais);

        $allocated = [];
        foreach ($dueLines as $idx => $line) {
            $categoryKey = isset($line['category_id']) && $line['category_id'] !== null
                ? (string) $line['category_id']
                : 'global';

            $amount = round(max(0, (float) ($line['amount'] ?? 0)), 2);
            $pre = round($preAllocated[$idx], 2);
            $remainingNeed = round(max(0, $amount - $pre), 2);

            $pool = round(max(0, (float) ($pools[$categoryKey] ?? 0)), 2);
            $fromPool = round(min($remainingNeed, $pool), 2);
            $pools[$categoryKey] = round(max(0, $pool - $fromPool), 2);

            $paid = round($pre + $fromPool, 2);
            $remaining = round(max(0, $amount - $paid), 2);

            $line['paid_amount'] = $paid;
            $line['remaining_amount'] = $remaining;
            $allocated[] = $line;
        }

        return $allocated;
    }

    private function reserverCibles(array $dueLines, Collection $validatedPayments, ?array $netsParFrais): array
    {
        // Un versement ciblé sur la tranche 3 passe avant la répartition chronologique.
        $linesByKey = [];
        $cibles = [];
        foreach ($dueLines as $i => $line) {
            $key = (string) ($line['line_key'] ?? '');
            $linesByKey[$key] = $i;
            // Les anciennes clés incluaient le rang dans le catalogue complet.
            $cibles[preg_replace('/:[0-9]+:line:/', ':line:', $key)][] = $i;
        }
        $preAllocated = array_fill(0, count($dueLines), 0.0);

        // En lot, les allocations multi-frais et les avoirs ont déjà été
        // déduits. Une cible consomme uniquement le budget net de sa catégorie.
        $pools = $netsParFrais ?? [];
        if ($netsParFrais === null) {
            foreach ($validatedPayments as $payment) {
                $cle = $payment->frais_category_id ?? 'global';
                $signe = ($payment->nature ?? null) === 'avoir' ? -1 : 1;
                $pools[$cle] = ($pools[$cle] ?? 0.0) + $signe * (float) $payment->montant;
            }
        }

        foreach ($validatedPayments as $payment) {
            $target = (string) ($payment->target_due_line_key ?? '');
            if ($target === '' || ($payment->nature ?? null) === 'avoir') {
                continue;
            }
            $matches = $cibles[preg_replace('/:[0-9]+:line:/', ':line:', $target)] ?? [];
            $idx = $linesByKey[$target] ?? (count($matches) === 1 ? $matches[0] : null);
            if ($idx === null) {
                continue;
            }
            $cle = $payment->frais_category_id ?? 'global';
            if ((string) ($dueLines[$idx]['category_id'] ?? 'global') !== (string) $cle) {
                continue;
            }
            $available = max(0, $dueLines[$idx]['amount'] - $preAllocated[$idx]);
            $alloc = max(0, min($available, (float) $payment->montant, $pools[$cle] ?? 0));
            $preAllocated[$idx] += $alloc;
            $pools[$cle] = round(($pools[$cle] ?? 0) - $alloc, 2);
        }

        return [$preAllocated, $pools];
    }
}
