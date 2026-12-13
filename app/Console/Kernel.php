<?php

namespace App\Console;

use App\Console\Commands\MarkTeacherAbsences;
use App\Console\Commands\MarkUnattendedTeacherSessions;
use App\Console\Commands\QueueMonitorCommand;
use App\Console\Commands\RunQueueWorker;
use App\Console\Commands\SendInscriptionPaiementReminders;
use App\Jobs\ComputeAnalyticsPredictionsJob;
use App\Jobs\DetectAnalyticsAnomaliesJob;
use App\Jobs\EvaluateAnalyticsAccuracyJob;
use App\Jobs\PlanifierRelancesJob;
use App\Jobs\SauvegardeDataJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $this->planifier($schedule);

        // Une école qui vient d'être déployée n'a pas encore de tables : chaque
        // tâche y échouait chaque minute (« table doesn't exist ») et le journal
        // gonflait de plusieurs Mo avant même la fin de l'assistant. Les tâches
        // restent déclarées (schedule:list inchangé) ; elles sont seulement
        // sautées au lancement, la base n'étant interrogée qu'une fois par passage.
        // Le pouls ne touche pas la base : il bat toujours, sinon une école
        // déployée mais pas encore passée par l'assistant paraîtrait sans
        // planificateur (GET /api/cli/planificateur → actif: false).
        $baseVide = null;
        foreach ($schedule->events() as $tache) {
            if ($tache->description === \App\Domain\Exploitation\PoulsPlanificateur::NOM_TACHE) {
                continue;
            }

            $tache->skip(function () use (&$baseVide) {
                if ($baseVide === null) {
                    $baseVide = $this->baseVideAvantInstallation();
                    if ($baseVide) {
                        // Une ligne par passage, pas une par tâche : sans elle, une
                        // école dont DB_DATABASE vise une base vide perdrait toutes
                        // ses tâches sans un mot.
                        // warning, pas notice : l'image fixe LOG_LEVEL=warning.
                        \Illuminate\Support\Facades\Log::warning('Planificateur : base pas encore installée (ou initialisation en cours), tâches sautées.');
                    }
                }

                return $baseVide;
            });
        }
    }

    /**
     * Les tâches de l'école.
     */
    private function planifier(Schedule $schedule): void
    {
        // Pouls du planificateur : prouve de l'exterieur que cette tache cron
        // tourne (GET /api/cli/planificateur, tenant:planificateur d'adminKlassci).
        // En tete : une tache synchrone plus haut le retarderait au-dela du seuil.
        $schedule->call(fn () => \App\Domain\Exploitation\PoulsPlanificateur::battre())
            ->everyMinute()
            ->name(\App\Domain\Exploitation\PoulsPlanificateur::NOM_TACHE);

        // PR6 Réconciliation : check overdue sessions daily à 8h (heure du matin = pertinent)
        $schedule->command('reconciliation:check-overdue')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->onOneServer();

        // Tâches existantes
        $schedule->command('attendance:mark-unattended-teacher-sessions')->everyTenMinutes();

        // KLASSCI Care : signalements que le Master n'a pas pu recevoir.
        $schedule->command('support:vider-boite-envoi')->everyMinute()->withoutOverlapping(10);
        // KLASSCI Care : avertir quand le support a répondu ou clôturé une demande.
        $schedule->command('support:suivre-demandes')->everyFiveMinutes()->withoutOverlapping(10);

        // Restes des exports groupés abandonnés (dossiers de tranches, PDF
        // assemblés jamais récupérés). Sans ça, rien ne les reprenait.
        $schedule->command('bulletins:purger-exports')->hourly();

        // Nanan Connect sur cPanel : courtes passes bornées en SQL, ni
        // Redis ni worker permanent. Purgées : empreintes de codes de
        // liaison expirés et nonces HMAC déjà inutilisables.
        $schedule->command('nanan:mcp-prune-challenges --limit=1000')
            ->everyTenMinutes()
            ->withoutOverlapping()
            ->name('nanan-mcp-purger-challenges');

        // Traces des actions lentes : trente jours suffisent à un audit, au-delà
        // la table ne ferait que grossir.
        $schedule->command('traces:purger --jours=30')->dailyAt('03:20');

        // Générations et PDF groupés de bulletins lancés en arrière-plan : c'est
        // ce passage qui les finit quand l'utilisateur a quitté la page. En
        // arrière-plan pour ne pas retenir les autres tâches de la minute ; le
        // verrou expire en dix minutes si un passage est tué en route.
        $schedule->command('bulletins:traiter-taches --budget=50')
            ->everyMinute()
            ->withoutOverlapping(10)
            ->runInBackground()
            ->name('bulletins-traiter-taches')
            ->description('Fait avancer les générations et PDF groupés de bulletins lancés en arrière-plan');

        // Retention legale des proces-verbaux de deliberation. Le reglage
        // lmd_pv_retention_years annoncait une duree que rien ne mesurait : ce
        // recensement la mesure. Il ne PURGE PAS — pas de --purger ici : il liste,
        // et l'archivage reste une decision humaine.
        $schedule->command('lmd:pv-retention')
            ->weeklyOn(1, '05:00')
            ->name('recensement-retention-pv-deliberation')
            ->withoutOverlapping()
            ->runInBackground();

        // Marquage automatique des absences enseignants (toutes les 15 minutes)
        $schedule->command('teacher:mark-absences')
            ->everyFifteenMinutes()
            ->name('marquage-absences-enseignants')
            ->description('Marque automatiquement les enseignants absents après expiration de la fenêtre de 45min')
            ->onOneServer();

        // =====================================================================
        // NOUVELLES TÂCHES ASYNCHRONES - TASK #7
        // =====================================================================

        // Plus de calcul d'indicateurs stockés (CalculerKPIsJob, supprimé en
        // octobre 2026) : il échouait à chaque passage et rien ne lisait
        // esbtp_kpis. Les chiffres comptables se calculent en direct
        // (BuildDashboardDataAction).

        // Décalage facultatif par instance sur un hébergement mutualisé.
        // Le cron cPanel continue de tourner chaque minute ; seules les deux
        // sauvegardes changent de minute, pas leur fréquence ni leur contenu.
        $minuteSauvegarde = max(0, min(59, (int) config('performance.backup_minute', 0)));

        // Sauvegarde complète quotidienne (03h00 par défaut)
        $schedule->job(new SauvegardeDataJob('complet', [
            'inclure_fichiers' => true,
            'compression' => true,
            'retention_jours' => 30,
        ]))
            ->dailyAt(sprintf('03:%02d', $minuteSauvegarde))
            ->name('sauvegarde-quotidienne')
            ->description('Sauvegarde complète quotidienne avec compression')
            ->onOneServer();

        // Sauvegarde base de données uniquement (toutes les 6 heures)
        $schedule->job(new SauvegardeDataJob('database', [
            'inclure_fichiers' => false,
            'compression' => true,
            'retention_jours' => 7,
        ]))
            ->cron(sprintf('%d */6 * * *', $minuteSauvegarde))
            ->name('sauvegarde-database')
            ->description('Sauvegarde rapide de la base de données')
            ->onOneServer();

        // Planification automatique des relances (08h00 chaque jour)
        $schedule->job(new PlanifierRelancesJob([
            'segmentation' => 'auto',
            'niveau_max' => 3,
            'types_relance' => ['email'],
            'intervalle_jours' => 7,
        ]))
            ->dailyAt('08:00')
            ->name('planification-relances')
            ->description('Planification automatique des relances de paiement')
            ->onOneServer();

        // Planification des relances urgentes (14h00 chaque jour)
        $schedule->job(new PlanifierRelancesJob([
            'segmentation' => 'niveau_retard',
            'niveau_max' => 5,
            'types_relance' => ['email', 'sms'],
            'seuil_urgence' => 60,
        ]))
            ->dailyAt('14:00')
            ->name('planification-relances-urgentes')
            ->description('Planification des relances urgentes')
            ->onOneServer();

        // =====================================================================
        // RAPPELS AUTOMATIQUES INSCRIPTIONS/PAIEMENTS
        // =====================================================================

        $schedule->command('reminders:send-inscription-paiement')
            ->dailyAt('08:00')
            ->name('rappels-inscriptions-paiements')
            ->description('Envoi automatique des rappels pour inscriptions et paiements en attente')
            ->onOneServer();

        // Invitations étudiantes : outbox durable activée école par école.
        // Lecture no-op quand le réglage est désactivé.
        $schedule->command('inscriptions:envoyer-invitations --max=25')
            ->everyMinute()
            ->withoutOverlapping(5)
            ->onOneServer()
            ->name('admission-activation-durable-outbox');

        // Durable workflow intents survive an unavailable queue worker.
        // Short bounded passes are suitable for cPanel shared hosting.
        $schedule->command('mailpulse:drain-workflow-intents --limit=5 --budget=45')
            ->everyMinute()
            ->withoutOverlapping(10)
            ->name('mailpulse-drain-workflow-intents')
            ->description('Récupère les workflows MailPulse persistés avant enqueue');

        $schedule->command('mailpulse:reconcile-parent-notifications --limit=50')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('mailpulse-reconcile-parent-notifications')
            ->description('Rejoue les notifications parents MailPulse en attente de reconciliation');

        // Dès minuit, la règle métier retire déjà le jour courant du catalogue.
        // Ce passage matérialise aussi `ouvert = false` en base et rattrape un
        // éventuel arrêt du scheduler au premier tick suivant.
        $schedule->command('inscriptions:fermer-creneaux-rdv-du-jour')
            ->everyMinute()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('rdv-fermeture-jour-minuit')
            ->description('Ferme les créneaux du jour quand le réglage école est actif');

        // Convocations de rendez-vous en attente. Remplace l'envoi en lot dans
        // `terminating`, qui mourait avec le processus. N'envoie que l'etat
        // « en attente » : les reservations d'avant le suivi attendent un geste
        // de l'ecole.
        $schedule->command('inscriptions:envoyer-convocations-rdv --max=50 --budget=45')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('rdv-convocations-en-attente')
            ->description('Envoie les convocations de rendez-vous en attente');

        // Campagnes d'annonces : relit MailPulse (et ses retards Resend) sans
        // jamais re-expedier un courrier deja soumis.
        $schedule->command('annonces:synchroniser-courriels --max=60 --budget=45')
            ->everyFiveMinutes()
            ->withoutOverlapping(10)
            ->name('annonces-courriels-statut-mailpulse');

        $schedule->command('inscriptions:synchroniser-convocations-rdv --max=100')
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('rdv-convocations-synchro')
            ->description('Relit chez MailPulse la remise reelle des convocations de rendez-vous');

        $schedule->command('mailpulse:reconcile-parent-link-codes --limit=50')
            ->everyMinute()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('mailpulse-reconcile-parent-link-codes')
            ->description('Rejoue les codes de liaison parents MailPulse en attente de reconciliation');

        $schedule->command('mailpulse:process-parent-chatbot-onboarding --limit=25')
            ->everyMinute()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('mailpulse-process-parent-chatbot-onboarding')
            ->description('Traite les activations massives du chatbot parent MailPulse');

        $schedule->command('mailpulse:prune-parent-chatbot-inbound-responses --limit=1000')
            ->dailyAt('03:30')
            ->withoutOverlapping()
            ->onOneServer()
            ->name('mailpulse-prune-parent-chatbot-inbound-responses')
            ->description('Supprime les reponses chiffrees expirees du chatbot parent MailPulse');

        $this->planifierMaintenance($schedule);

        $schedule->command('academic-pilotage:refresh-snapshots --limit=100')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('academic-pilotage-refresh-snapshots')
            ->description('Rafraichit les snapshots academiques invalides');

        $schedule->command('academic-pilotage:refresh-alerts --chunk-size=100')
            ->everyFifteenMinutes()
            ->withoutOverlapping()
            ->onOneServer()
            ->name('academic-pilotage-refresh-alerts')
            ->description('Rafraichit les alertes academiques idempotentes');
    }

    /** Maintenance différable : même fréquence et mêmes jobs, minute locale configurable. */
    private function planifierMaintenance(Schedule $schedule): void
    {
        $minute = max(0, min(59, (int) config('performance.maintenance_minute', 0)));

        $schedule->command('queue:prune-batches --hours=168')
            ->weekly()
            ->sundays()
            ->at(sprintf('04:%02d', $minute))
            ->name('nettoyage-batches')
            ->description('Nettoyage des anciens batches de jobs');

        $schedule->command('queue:prune-failed --hours=168')
            ->weekly()
            ->sundays()
            ->at(sprintf('04:%02d', ($minute + 15) % 60))
            ->name('nettoyage-failed-jobs')
            ->description('Nettoyage des jobs échoués anciens');

        $schedule->call(function () {
            \Log::info('Système opérationnel - Vérification automatique', [
                'timestamp' => now(),
                'queue_size' => \DB::table('jobs')->count(),
                'failed_jobs' => \DB::table('failed_jobs')->count(),
                'memory_usage' => memory_get_usage(true),
                'disk_space' => disk_free_space(storage_path()),
            ]);
        })
            ->everyFifteenMinutes()
            ->name('surveillance-systeme')
            ->description('Surveillance de la santé du système');

        $schedule->command('queue:restart')
            ->everySixHours()
            ->name('restart-workers')
            ->description('Redémarrage préventif des workers de queue');

        // OPTIMIZE TABLE peut reconstruire des tables InnoDB : laisser
        // l'exploitant choisir explicitement une maintenance hors charge.
        if (config('performance.weekly_optimize_database', true)) {
            $schedule->call(function () {
                \DB::statement('OPTIMIZE TABLE jobs, failed_jobs, esbtp_paiements, esbtp_relances');
                \Log::info('Optimisation base de données terminée');
            })
                ->weekly()
                ->sundays()
                ->at(sprintf('05:%02d', $minute))
                ->name('optimisation-database')
                ->description('Optimisation hebdomadaire de la base de données');
        }

        $schedule->job(new ComputeAnalyticsPredictionsJob)
            ->dailyAt(sprintf('04:%02d', $minute))
            ->name('analytics-predictions-daily')
            ->description('Calcul quotidien cash flow + default risk + persistence + cache warm-up')
            ->onOneServer();

        $schedule->job(new DetectAnalyticsAnomaliesJob)
            ->cron(sprintf('%d */6 * * *', $minute))
            ->name('analytics-anomaly-detection')
            ->description('Détection anomalies revenue + paiements outliers + notification admin/comptables')
            ->onOneServer();

        $schedule->job(new EvaluateAnalyticsAccuracyJob)
            ->monthlyOn(1, sprintf('05:%02d', $minute))
            ->name('analytics-accuracy-evaluation')
            ->description('Comparaison predicted vs actual du mois écoulé + update accuracy_score')
            ->onOneServer();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }

    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        Commands\CleanupInstallation::class,
        Commands\ActivateAllTimetables::class,
        Commands\FixTimetablesCommand::class,
        Commands\SyncStudentEmailsCommand::class,
        Commands\CreateTestUsersCommand::class,
        MarkUnattendedTeacherSessions::class,
        RunQueueWorker::class,
        QueueMonitorCommand::class,
        SendInscriptionPaiementReminders::class,
        MarkTeacherAbsences::class,
    ];

    /**
     * Vrai quand une initialisation tourne, ou quand la base répond ET n'a pas
     * encore de table `users`.
     *
     * Base injoignable : on planifie comme avant (les tâches échoueront et le
     * diront), jamais de silence sur une école en service.
     */
    private function baseVideAvantInstallation(): bool
    {
        // Pendant l'initialisation, `users` existe déjà mais pas les tables
        // suivantes : on attend qu'elle soit finie.
        if (app(\App\Support\Installation\InitialisationInstance::class)->enCours()) {
            return true;
        }

        try {
            return ! \Illuminate\Support\Facades\Schema::hasTable('users');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
