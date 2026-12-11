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
        {--periodes : Audit des alias et des périodes non canoniques}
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

        if ($this->option('periodes')) {
            return $this->auditerPeriodes($annee, $classe);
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

        $this->afficher($rapport);

        // Un résultat non nul bloque la préparation de la contrainte, sans
        // choisir la moyenne à conserver ni supprimer une seule ligne.
        return $rapport['groupes_doublons'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function auditerPeriodes(int $annee, ?int $classe): int
    {
        // Le filtre année/classe reste sur les colonnes d'origine. La
        // normalisation n'intervient que dans la projection de l'audit.
        $lignes = ESBTPResultat::query()
            ->where('annee_universitaire_id', $annee)
            ->when($classe !== null, fn ($q) => $q->where('classe_id', $classe))
            ->select('etudiant_id', 'classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'moyenne', 'coefficient')
            ->selectRaw(\App\Domain\Notes\PeriodeResultatSql::expression().' AS periode_canonique')
            ->toBase();

        $groupes = DB::query()->fromSub($lignes, 'lignes')
            ->select('periode_canonique')
            ->selectRaw('COUNT(*) AS nombre, COUNT(DISTINCT CAST(periode AS BINARY)) AS variantes')
            ->selectRaw('SUM(CASE WHEN periode_canonique IS NOT NULL AND CAST(periode AS BINARY) <> CAST(periode_canonique AS BINARY) THEN 1 ELSE 0 END) AS non_canoniques')
            ->selectRaw('CASE WHEN MIN(moyenne) <> MAX(moyenne) OR MIN(coefficient) <> MAX(coefficient) OR (COUNT(moyenne) > 0 AND COUNT(moyenne) < COUNT(*)) OR (COUNT(coefficient) > 0 AND COUNT(coefficient) < COUNT(*)) THEN 1 ELSE 0 END AS contradictoire')
            ->groupBy('etudiant_id', 'classe_id', 'matiere_id', 'annee_universitaire_id', 'periode_canonique');

        $totaux = DB::query()->fromSub($groupes, 'groupes')
            ->selectRaw('COALESCE(SUM(nombre), 0) AS actives, COALESCE(SUM(non_canoniques), 0) AS non_canoniques')
            ->selectRaw('COALESCE(SUM(CASE WHEN periode_canonique IS NULL THEN nombre ELSE 0 END), 0) AS inconnues')
            ->selectRaw('COALESCE(SUM(CASE WHEN periode_canonique IS NOT NULL AND nombre > 1 THEN 1 ELSE 0 END), 0) AS doublons')
            ->selectRaw('COALESCE(SUM(CASE WHEN periode_canonique IS NOT NULL AND variantes > 1 THEN 1 ELSE 0 END), 0) AS alias')
            ->selectRaw('COALESCE(SUM(CASE WHEN periode_canonique IS NOT NULL AND nombre > 1 THEN contradictoire ELSE 0 END), 0) AS contradictions')
            ->first();

        $rapport = [
            'annee_universitaire_id' => $annee,
            'classe_id' => $classe,
            'lignes_actives' => (int) $totaux->actives,
            'lignes_non_canoniques' => (int) $totaux->non_canoniques,
            'lignes_periode_inconnue' => (int) $totaux->inconnues,
            'groupes_doublons_normalises' => (int) $totaux->doublons,
            'groupes_alias' => (int) $totaux->alias,
            'groupes_contradictoires' => (int) $totaux->contradictions,
        ];
        $this->afficher($rapport);

        return $rapport['lignes_non_canoniques'] || $rapport['lignes_periode_inconnue'] || $rapport['groupes_doublons_normalises']
            ? self::FAILURE : self::SUCCESS;
    }

    private function afficher(array $rapport): void
    {
        $this->line(json_encode($rapport, $this->option('json') ? JSON_UNESCAPED_UNICODE : JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}
