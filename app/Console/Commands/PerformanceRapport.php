<?php

namespace App\Console\Commands;

use App\Domain\Exploitation\TracesLentes\JournalDiagnostic;
use Illuminate\Console\Command;

class PerformanceRapport extends Command
{
    protected $signature = 'performance:rapport {--heures=24} {--limite=20} {--type=} {--nom=} {--json}';

    protected $description = 'Classe les traces locales de performance par temps SQL cumulé, sans lire la table des traces';

    public function handle(JournalDiagnostic $journal): int
    {
        $heures = (int) $this->option('heures');
        $limite = (int) $this->option('limite');
        $type = (string) $this->option('type');
        $nom = (string) $this->option('nom');
        if ($heures < 1 || $heures > 168 || $limite < 1 || $limite > 100 || ! in_array($type, ['', 'requete', 'travail', 'commande'], true) || strlen($nom) > 191) {
            $this->error('Heures 1–168, limite 1–100, type requete/travail/commande, nom 191 caractères maximum.');

            return self::INVALID;
        }
        $maintenant = time();
        $rapport = [
            'instance' => config('app.tenant_code'),
            'collecte_active' => (bool) config('app.traces_lentes', true) && (bool) config('performance.file_mode', false),
            'depuis_utc' => gmdate('c', $maintenant - $heures * 3600),
            'jusqua_utc' => gmdate('c', $maintenant),
        ] + $journal->rapport($maintenant - $heures * 3600, $maintenant, $type ?: null, $nom ?: null, $limite);

        if ($this->option('json')) {
            $this->line(json_encode($rapport, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

            return self::SUCCESS;
        }

        $this->info('Instance : '.$rapport['instance'].' | '.$rapport['lignes_lues'].' traces locales | SQL observé : '.$rapport['temps_sql_total_ms'].' ms');
        if (! $rapport['collecte_active'] || $rapport['tronque']) {
            $this->warn('Collecte inactive ou couverture partielle : voir --json.');
        }
        $this->table(['Type', 'Action', 'Traces', 'P95 ms', 'Pic processus Mio', 'SQL total ms', 'Requêtes SQL', 'Répétitions max', '429', 'Échecs'], array_map(
            static fn ($a) => [$a['type'], $a['nom'], $a['nombre'], $a['p95_ms'], $a['memoire_max_mo'] ?? '—', $a['temps_sql_total_ms'], $a['requetes_sql_total'], $a['repetition_max'], $a['http_429'], $a['echecs']],
            $rapport['actions']
        ));
        $this->line('Événements collectés uniquement ; les mesures imbriquées peuvent se recouvrir. Pic mémoire du processus, non cumulable.');
        if ($rapport['lignes_invalides'] > 0) {
            $this->warn('Lignes de journal invalides : '.$rapport['lignes_invalides']);
        }

        return self::SUCCESS;
    }
}
