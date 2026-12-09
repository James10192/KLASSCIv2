<?php

namespace App\Console\Commands;

use App\Domain\AcademicPilotage\Services\AcademicReferenceVersions;
use Illuminate\Console\Command;

class AcademicReferenceCaptureCommand extends Command
{
    protected $signature = 'academique:conserver-referentiel
        {--classe= : Classe de l’année courante}
        {--annee= : Année universitaire courante}
        {--periode= : Semestre}
        {--motif= : Motif de la conservation}
        {--precedente= : ID exact de la dernière référence pour une révision}
        {--validation= : Référence du justificatif de validation externe}
        {--confirmer : Confirmer explicitement l’écriture}';

    protected $description = 'Conserver la composition actuelle et les paramètres observés, sans reconstruire le passé.';

    public function handle(AcademicReferenceVersions $versions): int
    {
        $classe = filter_var($this->option('classe'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $annee = filter_var($this->option('annee'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (! $this->option('confirmer') || $classe === false || $annee === false) {
            $this->error('Classe, année et --confirmer requis. Aucune écriture.');

            return self::INVALID;
        }
        $precedente = $this->option('precedente') === null ? null
            : filter_var($this->option('precedente'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($precedente === false) {
            $this->error('Identifiant de référence précédente invalide.');

            return self::INVALID;
        }
        try {
            $id = $versions->capturer($classe, $annee, (string) $this->option('periode'), (string) $this->option('motif'),
                $precedente, $this->option('validation'));
        } catch (\Illuminate\Database\QueryException $exception) {
            report($exception);
            $this->error('Écriture du référentiel impossible.');

            return self::FAILURE;
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Référence conservée : '.$id);

        return self::SUCCESS;
    }
}
