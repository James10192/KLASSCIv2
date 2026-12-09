<?php

namespace App\Console\Commands;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPResultat;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ResultatsUniciteAuditCommand extends Command
{
    protected $signature = 'resultats:audit-unicite
        {--annee= : ID de l\'année universitaire (obligatoire)}
        {--classe= : ID de la classe (optionnel)}
        {--json : Compteurs JSON uniquement}';

    protected $description = 'Diagnostic lecture seule des clés de résultats actives en double, sans données nominatives.';

    public function handle(): int
    {
        $annee = filter_var($this->option('annee'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $classeOption = $this->option('classe');
        $classe = $classeOption === null ? null : filter_var($classeOption, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($annee === false || $classe === false
            || ! ESBTPAnneeUniversitaire::whereKey($annee)->exists()
            || ($classe !== null && ! ESBTPClasse::withTrashed()->whereKey($classe)->exists())) {
            $this->error('Indiquez une année universitaire existante et, si nécessaire, une classe existante.');

            return self::INVALID;
        }

        // Les scopes du modèle excluent les lignes supprimées et archivées.
        // La période est la valeur stockée, pas un alias normalisé.
        $doublons = ESBTPResultat::query()
            ->where('annee_universitaire_id', $annee)
            ->when($classe !== null, fn ($query) => $query->where('classe_id', $classe))
            ->selectRaw('COUNT(*) AS nombre, CASE WHEN MIN(moyenne) <> MAX(moyenne) OR MIN(coefficient) <> MAX(coefficient) OR (COUNT(moyenne) > 0 AND COUNT(moyenne) < COUNT(*)) OR (COUNT(coefficient) > 0 AND COUNT(coefficient) < COUNT(*)) THEN 1 ELSE 0 END AS contradictoire')
            ->groupBy('etudiant_id', 'classe_id', 'matiere_id', 'periode', 'annee_universitaire_id')
            ->havingRaw('COUNT(*) > 1')
            ->toBase();

        // Un seul résultat agrégé ; aucun identifiant individuel ne sort de SQL.
        $compteurs = DB::query()->fromSub($doublons, 'doublons')
            ->selectRaw('COUNT(*) AS groupes, COALESCE(SUM(nombre), 0) AS lignes, COALESCE(SUM(nombre - 1), 0) AS excedent, COALESCE(SUM(contradictoire), 0) AS groupes_contradictoires')
            ->first();

        $rapport = [
            'annee_universitaire_id' => $annee,
            'classe_id' => $classe,
            'groupes_doublons' => (int) $compteurs->groupes,
            'lignes_concernees' => (int) $compteurs->lignes,
            'lignes_excedentaires' => (int) $compteurs->excedent,
            'groupes_contradictoires' => (int) $compteurs->groupes_contradictoires,
        ];

        $this->line(json_encode($rapport, $this->option('json') ? JSON_UNESCAPED_UNICODE : JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        // Un résultat non nul bloque la préparation de la contrainte, sans
        // choisir la moyenne à conserver ni supprimer une seule ligne.
        return $rapport['groupes_doublons'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
