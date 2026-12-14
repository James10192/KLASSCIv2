<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class PreparerLectureResultats extends Command
{
    use ConfirmableTrait;

    protected $signature = 'resultats:preparer-lecture {--force : Confirmer en production}';

    protected $description = 'Préparer la lecture des périodes sans valider les migrations d’unicité en attente';

    public function handle(): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }

        $migration = require database_path('migrations/2026_12_10_013406_enforce_unique_normalized_active_esbtp_resultats.php');
        $migration->preparerLecture();
        $this->info('Projection disponible. Vérifier migrate:status et traiter les conflits avant le rattrapage.');

        return self::SUCCESS;
    }
}
