<?php

namespace App\Console\Commands;

use App\Domain\AcademicPilotage\Services\AcademicReferenceVersions;
use Illuminate\Console\Command;

class AcademicBtsDecisionSimulationCommand extends Command
{
    protected $signature = 'academique:simuler-decision-bts
        {--classe= : ID de la classe S2}
        {--annee= : ID de l’année}
        {--reference= : ID exact de référence S2}
        {--s1= : Moyenne S1 vérifiée, omettre si inconnue}
        {--s2= : Moyenne S2 vérifiée, omettre si inconnue}
        {--oriente= : oui si classes S1/S2 différentes, sinon non}
        {--echecs= : Nombre de matières échouées sous le seuil conservé}';

    protected $description = 'Simuler en lecture seule une politique de conseil BTS conservée, sans décision officielle.';

    public function handle(AcademicReferenceVersions $versions): int
    {
        $ids = [];
        foreach (['classe', 'annee', 'reference'] as $cle) {
            $ids[$cle] = filter_var($this->option($cle), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($ids[$cle] === false) {
                $this->error('Classe, année et référence exacte requises.');

                return self::INVALID;
            }
        }
        $oriente = $this->option('oriente');
        if (! in_array($oriente, ['oui', 'non'], true)) {
            $this->error('Précisez --oriente=oui ou non.');

            return self::INVALID;
        }
        $notes = [];
        foreach (['s1', 's2'] as $cle) {
            $valeur = $this->option($cle);
            if ($valeur !== null && ! is_numeric($valeur)) {
                $this->error('Moyenne numérique requise ; omettre si inconnue.');

                return self::INVALID;
            }
            $notes[$cle] = $valeur === null ? null : (float) $valeur;
        }
        $echecs = $this->option('echecs') === null ? null : filter_var($this->option('echecs'), FILTER_VALIDATE_INT);
        if ($echecs === false) {
            $this->error('Nombre de matières échouées invalide.');

            return self::INVALID;
        }
        try {
            $politique = $versions->politiqueDecisionBts($ids['classe'], $ids['annee'], $ids['reference']);
            $rapport = $politique->simuler($notes['s1'], $notes['s2'], $oriente === 'oui', $echecs);
        } catch (\InvalidArgumentException|\RuntimeException|\JsonException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode($ids + $rapport, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
