<?php

namespace App\Services\ESBTP;

use App\Models\ESBTPInscription;
use App\Models\ESBTPNote;
use Illuminate\Support\Facades\DB;

/** Indicateur de saisie uniquement. Ne calcule ni bulletin ni classement. */
final class MoyennesEvaluationsParClasse
{
    public function lire(array $classes, int $annee): array
    {
        if (! $classes) {
            return [];
        }

        // Une ligne par étudiant et semestre avant de donner le même poids à chaque étudiant.
        $inscrits = ESBTPInscription::query()->occupeUnePlace($annee)
            ->selectRaw('1')->whereColumn('esbtp_inscriptions.classe_id', 'e.classe_id')
            ->whereColumn('esbtp_inscriptions.etudiant_id', 'n.etudiant_id');

        $parEtudiant = DB::table('esbtp_evaluations as e')
            ->join('esbtp_notes as n', 'n.evaluation_id', '=', 'e.id')
            ->whereIn('e.classe_id', $classes)
            ->where('e.annee_universitaire_id', $annee)
            ->whereNull('e.deleted_at')->whereNull('n.deleted_at')
            ->where('e.status', '!=', 'cancelled')
            ->whereIn('e.periode', ['1', '2', 'semestre1', 'semestre2'])
            ->whereExists($inscrits->toBase())
            ->where(fn ($q) => $q->whereNull('n.submission_status')
                ->orWhere('n.submission_status', ESBTPNote::SUBMISSION_SUBMITTED))
            ->whereNotNull('n.note')->where('n.is_absent', false)
            ->where('e.bareme', '>', 0)->where('e.coefficient', '>', 0)
            ->select('e.classe_id', 'n.etudiant_id')
            ->selectRaw("CASE WHEN e.periode IN ('1','semestre1') THEN 'semestre1' ELSE 'semestre2' END AS semestre")
            ->selectRaw('SUM(n.note * 20 * e.coefficient / NULLIF(e.bareme, 0)) / NULLIF(SUM(e.coefficient), 0) AS score')
            ->groupBy('e.classe_id', 'n.etudiant_id')
            ->groupByRaw("CASE WHEN e.periode IN ('1','semestre1') THEN 'semestre1' ELSE 'semestre2' END");

        $valeurs = [];
        foreach (DB::query()->fromSub($parEtudiant, 'notes_classe')
            ->selectRaw('classe_id, semestre, AVG(score) AS moyenne')
            ->groupBy('classe_id', 'semestre')->get() as $ligne) {
            $valeurs[$ligne->classe_id][$ligne->semestre] = (float) $ligne->moyenne;
        }

        return $valeurs;
    }
}
