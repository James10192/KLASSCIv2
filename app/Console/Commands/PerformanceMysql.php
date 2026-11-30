<?php

namespace App\Console\Commands;

use App\Services\PaiementExportService;
use App\Services\PaymentFilterService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Inventaire de l'instance courante et plans estimés de requêtes existantes.
 * Ni EXPLAIN ANALYZE, ni ANALYZE TABLE, ni requête arbitraire.
 */
class PerformanceMysql extends Command
{
    protected $signature = 'performance:mysql {--jours=7 : fenêtre de paiement de 1 à 90 jours} {--json}';

    protected $description = 'Inventorie les index réels et explique les lectures de paiements sans exécuter les SELECT métier';

    private const TABLES = [
        'esbtp_paiements',
        'esbtp_paiement_allocations',
        'esbtp_inscriptions',
        'esbtp_etudiants',
        'esbtp_notes',
        'esbtp_evaluations',
        'esbtp_attendances',
        'esbtp_attendance_manual_hours',
        'esbtp_bulletins',
        'esbtp_lmd_bulletins',
    ];

    public function handle(PaymentFilterService $liste, PaiementExportService $export): int
    {
        $jours = filter_var($this->option('jours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 90]]);
        if ($jours === false) {
            $this->error('La fenêtre doit être un entier de 1 à 90 jours.');

            return self::INVALID;
        }

        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('Ce diagnostic nécessite MySQL ou MariaDB.');

            return self::INVALID;
        }

        $fin = today();
        $debut = $fin->copy()->subDays($jours - 1);
        $filtres = ['date_debut' => $debut->toDateString(), 'date_fin' => $fin->toDateString(), 'portee' => 'tous'];

        $rapport = [
            'instance' => config('app.tenant_code'),
            'fenetre' => $filtres,
            'tables' => [],
            'plans' => [],
        ];

        $schema = $db->getSchemaBuilder();
        try {
            foreach (self::TABLES as $table) {
                $presente = $schema->hasTable($table);
                $rapport['tables'][$table] = [
                    'presente' => $presente,
                    'index' => $presente ? $schema->getIndexes($table) : [],
                ];
            }

            // Le scénario est volontairement sans recherche ni utilisateur :
            // il ne représente pas les requêtes d'un caissier limité à ses
            // encaissements. Les builders sont ceux de l'application.
            $optimisee = $liste->baseFilteredQuery(Request::create('/esbtp/paiements', 'GET', $filtres))->toBase()->limit(15);
            $historique = $liste->baseFilteredQuery(Request::create('/esbtp/paiements', 'GET'))->toBase()
                ->whereDate('date_paiement', '>=', $filtres['date_debut'])
                ->whereDate('date_paiement', '<=', $filtres['date_fin'])->limit(15);
            $detail = $export->buildQuery($filtres)->toBase();

            foreach (['liste_historique' => $historique, 'liste_optimisee' => $optimisee, 'export_detaille' => $detail] as $nom => $query) {
                // EXPLAIN simple : les lignes métier ne sont pas lues par le
                // SELECT lui-même. Les estimations ne sont pas des durées.
                $rapport['plans'][$nom] = $db->select('EXPLAIN '.$query->toSql(), $query->getBindings());
            }
        } catch (\Throwable $e) {
            // Ne pas afficher une QueryException qui pourrait inclure les
            // identifiants de connexion ou des paramètres du serveur.
            $this->error('Diagnostic incomplet : accès aux métadonnées ou EXPLAIN indisponible ('.class_basename($e).').');

            return self::FAILURE;
        }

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
