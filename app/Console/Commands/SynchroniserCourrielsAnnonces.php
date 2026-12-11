<?php

namespace App\Console\Commands;

use App\Services\Annonces\SynchroniserCourrielsAnnonce;
use Illuminate\Console\Command;

final class SynchroniserCourrielsAnnonces extends Command
{
    protected $signature = 'annonces:synchroniser-courriels
        {--max=60 : Nombre de statuts MailPulse lus par passage}
        {--budget=45 : Budget reseau en secondes}
        {--diagnostic : Inventaire local des anciennes livraisons non terminales, sans réseau}
        {--annonce= : Identifiant requis en mode diagnostic}
        {--apres-id= : Curseur optionnel en mode diagnostic}';

    protected $description = 'Rapproche les remises réelles et retards des annonces MailPulse, sans réexpédition.';

    public function handle(SynchroniserCourrielsAnnonce $service): int
    {
        if ($this->option('diagnostic')) {
            $annonce = filter_var($this->option('annonce'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $curseur = filter_var($this->option('apres-id') ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($annonce === false || $curseur === false) {
                $this->error('Diagnostic : annonce positive et curseur non négatif requis.');
                return self::INVALID;
            }
            $page = $service->diagnostiquerAnciennes($annonce, $curseur, (int) $this->option('max'));
            $this->line('Livraisons anciennes non terminales — lignes de cette page : '.$page['total_page']);
            foreach ($page['statuts'] as $statut => $nombre) {
                $this->line($statut.' : '.$nombre);
            }
            $this->line($page['apres_id'] === null
                ? 'Fin de la sélection.'
                : 'Page suivante : --apres-id='.$page['apres_id']);
            return self::SUCCESS;
        }

        if ($this->option('annonce') !== null || $this->option('apres-id') !== null) {
            $this->error('Les options annonce et apres-id exigent --diagnostic.');
            return self::INVALID;
        }

        $bilan = $service->synchroniser(
            max(1, (int) $this->option('max')),
            max(1, (int) $this->option('budget'))
        );
        $this->line(sprintf(
            'Relues : %d ; délivrées : %d ; retardées : %d ; échecs : %d ; transit : %d ; erreurs : %d',
            $bilan['lues'], $bilan['delivrees'], $bilan['retardees'],
            $bilan['echecs'], $bilan['en_transit'], $bilan['erreurs']
        ));
        if (isset($bilan['v3_examines'])) {
            $this->line(sprintf(
                'v3 examinées : %d ; modifiées : %d ; sans preuve : %d ; erreurs : %d ; conflits : %d',
                $bilan['v3_examines'], $bilan['v3_modifies'], $bilan['v3_sans_preuve'],
                $bilan['v3_erreurs'], $bilan['v3_conflits']
            ));
        }
        if ($bilan['bloque'] !== null && $bilan['bloque'] !== 'budget_epuise') {
            $this->warn('MailPulse momentanément indisponible : '.$bilan['bloque']);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
