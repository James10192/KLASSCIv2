<?php

namespace App\Console\Commands;

use App\Services\MailPulse\MailPulseWorkflowIntentOutbox;
use App\Services\MailPulse\MailPulseWorkflowIntentRunner;
use App\Services\MailPulse\MailPulseWorkflowPolicy;
use Illuminate\Console\Command;
use Throwable;

final class MailPulseDrainWorkflowIntentsCommand extends Command
{
    protected $signature = 'mailpulse:drain-workflow-intents {--limit=5 : Max intentions par passage}
        {--budget=45 : Secondes avant de cesser de lancer des intentions}';
    protected $description = 'Rejouer les intentions de notification persistées, même si la file Redis/DB est indisponible';

    public function handle(
        MailPulseWorkflowIntentOutbox $outbox,
        MailPulseWorkflowIntentRunner $runner,
        MailPulseWorkflowPolicy $policy
    ): int {
        if (! $outbox->enabled() || ! $policy->realWorkflowsEnabled()) {
            $this->line('Durable workflow outbox disabled.');
            return self::SUCCESS;
        }

        try {
            $ids = $outbox->dueIds((int) $this->option('limit'));
        } catch (Throwable $e) {
            $this->error('Impossible de lire l’outbox des workflows : '.$e::class);
            return self::FAILURE;
        }

        $processed = 0;
        $started = 0;
        // Monotonic clock: an NTP adjustment must not extend the drain.
        // This is an admission budget, not a timeout of an active intent.
        $deadline = hrtime(true) + max(1, min(300, (int) $this->option('budget'))) * 1_000_000_000;
        foreach ($ids as $id) {
            if (hrtime(true) >= $deadline) {
                $this->line('Budget de reprise atteint ; les intentions restantes restent disponibles.');
                break;
            }
            $started++;
            if ($outbox->process($id, $runner, $policy)) {
                $processed++;
            }
        }
        $this->info(sprintf('Intentions reprises : %d/%d (candidates : %d).', $processed, $started, count($ids)));

        return self::SUCCESS;
    }
}
