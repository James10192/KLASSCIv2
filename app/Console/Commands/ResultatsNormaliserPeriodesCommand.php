<?php

namespace App\Console\Commands;

use App\Domain\Notes\PeriodeResultatSql;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPResultat;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ResultatsNormaliserPeriodesCommand extends Command
{
    protected $signature = 'resultats:normaliser-periodes
        {--etudiant= : ID du dossier étudiant}
        {--classe= : ID de la classe}
        {--annee= : ID de l’année}
        {--appliquer : Appliquer un plan simulé explicitement}
        {--empreinte= : Empreinte exacte de la simulation}
        {--acteur= : ID du superAdmin responsable déclaré}
        {--motif= : Motif documenté de la régularisation}';

    protected $description = 'Simule ou régularise les alias isolés de résultats actifs, sur un seul dossier.';

    public function handle(): int
    {
        $ids = [];
        foreach (['etudiant', 'classe', 'annee'] as $option) {
            $id = filter_var($this->option($option), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                $this->error('Indiquez un étudiant, une classe et une année existants.');

                return self::INVALID;
            }
            $ids[$option] = $id;
        }

        if (! ESBTPEtudiant::withTrashed()->whereKey($ids['etudiant'])->exists()
            || ! ESBTPClasse::withTrashed()->whereKey($ids['classe'])->exists()
            || ! ESBTPAnneeUniversitaire::whereKey($ids['annee'])->exists()) {
            $this->error('Périmètre introuvable.');

            return self::INVALID;
        }

        $appliquer = (bool) $this->option('appliquer');
        $acteur = null;
        $motif = trim((string) $this->option('motif'));
        $empreinte = (string) $this->option('empreinte');
        if ($appliquer) {
            $acteurId = filter_var($this->option('acteur'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $acteur = $acteurId !== false ? User::find($acteurId) : null;
            if (! $acteur || ! $acteur->hasRole('superAdmin') || mb_strlen($motif) < 10 || mb_strlen($motif) > 500
                || ! preg_match('/^[a-f0-9]{64}$/D', $empreinte)) {
                $this->error('Application refusée : empreinte simulée, superAdmin responsable et motif (10 à 500 caractères) obligatoires.');

                return self::INVALID;
            }
        }

        $traiter = function () use ($ids, $appliquer, $acteur, $empreinte): array {
            if ($appliquer) {
                ESBTPEtudiant::withTrashed()->whereKey($ids['etudiant'])->lockForUpdate()->firstOrFail(['id']);
            }

            $lignes = ESBTPResultat::query()
                ->where('etudiant_id', $ids['etudiant'])
                ->where('classe_id', $ids['classe'])
                ->where('annee_universitaire_id', $ids['annee'])
                ->select('esbtp_resultats.*')
                ->selectRaw(PeriodeResultatSql::expression().' AS periode_canonique')
                ->orderBy('id')->limit(501)
                ->when($appliquer, fn ($q) => $q->lockForUpdate())->get();

            // Le traitement est volontairement limité à un dossier. Refuser
            // un volume anormal plutôt que traiter un plan tronqué.
            if ($lignes->count() > 500) {
                return ['statut' => 'volume_excessif', 'modifiees' => 0];
            }

            $inconnues = $lignes->filter(fn ($r) => $r->periode_canonique === null)->count();
            $groupes = $lignes->filter(fn ($r) => $r->periode_canonique !== null)
                ->groupBy(fn ($r) => $r->matiere_id.'|'.$r->periode_canonique);
            $conflits = $groupes->filter(fn ($groupe) => $groupe->count() > 1)->count();
            $candidates = $lignes->filter(fn ($r) => $r->periode_canonique !== null && $r->periode !== $r->periode_canonique);

            // Empreinte de tout l'état actif, pas uniquement des alias.
            // Le rapport ne révèle aucune moyenne ni identifiant de ligne.
            $hash = hash('sha256', json_encode([$ids, $lignes->map(fn ($r) => $r->getAttributes())->all()], JSON_THROW_ON_ERROR));
            $rapport = ['statut' => 'simulation', 'actives' => $lignes->count(), 'alias' => $candidates->count(),
                'inconnues' => $inconnues, 'conflits' => $conflits, 'empreinte' => $hash, 'modifiees' => 0];
            if ($inconnues || $conflits) {
                return array_replace($rapport, ['statut' => 'conflit']);
            }
            if (! $appliquer) {
                return $rapport;
            }
            if (! hash_equals($hash, $empreinte)) {
                return array_replace($rapport, ['statut' => 'plan_perime']);
            }

            foreach ($candidates as $ligne) {
                $canonique = $ligne->periode_canonique;
                unset($ligne->periode_canonique);
                $ligne->periode = $canonique;
                $ligne->updated_by = $acteur->id;
                $ligne->saveOrFail();
            }

            return array_replace($rapport, ['statut' => 'applique', 'modifiees' => $candidates->count()]);
        };

        $rapport = $appliquer ? DB::transaction($traiter) : $traiter();
        if ($rapport['statut'] === 'applique') {
            // L'identité est déclarée par l'opérateur SSH, pas authentifiée
            // par une session web. Les événements Eloquent restent actifs.
            Log::notice('Régularisation des périodes de résultats', $ids + [
                'acteur_declare' => $acteur->id, 'motif' => $motif, 'empreinte' => $empreinte,
                'modifiees' => $rapport['modifiees'],
            ]);
        }
        $this->line(json_encode($rapport, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return in_array($rapport['statut'], ['simulation', 'applique'], true) ? self::SUCCESS : self::FAILURE;
    }
}
