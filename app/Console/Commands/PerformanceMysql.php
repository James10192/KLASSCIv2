<?php

namespace App\Console\Commands;

use App\Domain\Exploitation\DiagnosticMysql;
use Illuminate\Console\Command;

/**
 * Inventaire de l'instance courante et plans estimés de requêtes existantes.
 * Ni EXPLAIN ANALYZE, ni ANALYZE TABLE, ni requête arbitraire.
 */
class PerformanceMysql extends Command
{
    protected $signature = 'performance:mysql {--jours=7 : fenêtre de paiement de 1 à 90 jours} {--annee= : ID année} {--classe= : ID classe} {--etudiant= : ID étudiant} {--semestre= : semestre1 ou semestre2} {--json}';

    protected $description = 'Inventorie les index réels et explique les lectures de paiements et BTS sans exécuter les SELECT métier';

    public function handle(DiagnosticMysql $diagnostic): int
    {
        $jours = filter_var($this->option('jours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 90]]);
        if ($jours === false) {
            $this->error('La fenêtre doit être un entier de 1 à 90 jours.');

            return self::INVALID;
        }

        try {
            $contexte = DiagnosticMysql::contexte([
                'annee' => $this->option('annee'), 'classe' => $this->option('classe'),
                'etudiant' => $this->option('etudiant'), 'semestre' => $this->option('semestre'),
            ]);
            $rapport = $diagnostic->rapport($jours, $contexte);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        } catch (\Throwable $e) {
            $this->error('Diagnostic incomplet : accès aux métadonnées ou EXPLAIN indisponible ('.class_basename($e).').');

            return self::FAILURE;
        }
        $filtres = $rapport['fenetre'];

        if ($this->option('json')) {
            $this->line(json_encode($rapport, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

            return self::SUCCESS;
        }

        $this->info('Instance : '.$rapport['instance'].' | '.$filtres['date_debut'].' au '.$filtres['date_fin']);
        foreach ($rapport['tables'] as $nom => $table) {
            $this->line($nom.($table['presente'] ? ' : '.count($table['index']).' index' : ' : absente'));
            foreach ($table['index'] as $index) {
                $this->line('  '.$index['name'].' ('.implode(', ', $index['columns']).')'.($index['unique'] ? ' UNIQUE' : ''));
            }
        }
        foreach ($rapport['plans'] as $nom => $plan) {
            $this->info($nom);
            $this->table(['Table', 'Accès', 'Index possibles', 'Index choisi', 'Lignes estimées', 'Extra'], array_map(
                static fn ($ligne) => [$ligne->table ?? '', $ligne->type ?? '', $ligne->possible_keys ?? '', $ligne->key ?? '', $ligne->rows ?? '', $ligne->Extra ?? ''],
                $plan
            ));
        }
        $this->warn('Plans estimés uniquement. Aucun ajout/suppression d’index recommandé automatiquement.');

        return self::SUCCESS;
    }
}
