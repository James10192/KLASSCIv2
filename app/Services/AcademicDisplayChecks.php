<?php

namespace App\Services;

use App\Domain\AcademicPilotage\Enums\GradeSheetStatus;
use App\Domain\Diplomes\ModeleDiplome;
use App\Models\ESBTPCandidature;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPReinscriptionDemande;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Une lecture à l'aperçu et une nouvelle à la confirmation. Les sous-requêtes
 * s'arrêtent au premier dossier de chaque catégorie et ne ramènent aucune identité.
 */
final class AcademicDisplayChecks
{
    public function openOperations(string $system): array
    {
        $checks = [];
        $query = DB::query();
        $add = function (Builder $source, string $message, string $route) use ($query, &$checks, $system) {
            $key = 'check_'.count($checks);
            $query->selectSub($source->selectRaw('1')->limit(1), $key);
            $checks[$key] = ['message' => $system.' · '.$message, 'route' => $route];
        };

        $admissions = DB::table('esbtp_candidatures as a')
            ->join('esbtp_niveau_etudes as n', 'n.id', '=', 'a.niveau_id')
            ->whereNotIn('a.statut', ESBTPCandidature::statutsDossierClos());
        $this->byLevel($admissions, $system);
        $add($admissions, 'Terminez le traitement des candidatures ouvertes.', 'esbtp.demandes.index');

        $renewals = DB::table('esbtp_reinscription_demandes as r')
            ->join('esbtp_classes as c', 'c.id', '=', 'r.classe_souhaitee_id')
            ->where('r.statut', ESBTPReinscriptionDemande::STATUT_EN_ATTENTE);
        $add($this->byClass($renewals, $system), 'Traitez les demandes de réinscription en attente.', 'esbtp.demandes.index');

        // Une préinscription peut encore être sans classe. Le niveau fait alors foi.
        $registrations = DB::table('esbtp_inscriptions as i')
            ->leftJoin('esbtp_classes as c', 'c.id', '=', 'i.classe_id')
            ->leftJoin('esbtp_niveau_etudes as n', 'n.id', '=', 'i.niveau_id')
            ->whereNull('i.deleted_at')
            ->where(function ($q) use ($system) {
                $q->where(fn ($q) => $this->byClass($q->whereNotNull('c.id'), $system))
                    ->orWhere(fn ($q) => $this->byLevel($q->whereNull('c.id'), $system));
            });
        $add((clone $registrations)->where('i.status', 'en_attente'),
            'Validez ou annulez les inscriptions en attente.', 'esbtp.inscriptions.index');
        $add((clone $registrations)->join('esbtp_annee_universitaires as y', 'y.id', '=', 'i.annee_universitaire_id')
            ->whereIn('i.status', ['active', 'validée'])->whereNull('y.deleted_at')
            ->where(fn ($q) => $q->whereNull('y.end_date')->orWhere('y.end_date', '>=', today()->toDateString())),
            'Des inscriptions sont actives. Attendez la fin de l’année concernée ou la clôture des dossiers.', 'esbtp.inscriptions.index');
        $add((clone $registrations)->join('esbtp_paiements as p', 'p.inscription_id', '=', 'i.id')
            ->whereNull('p.deleted_at')->where('p.status', 'en_attente'),
            'Traitez les versements en attente de validation.', 'esbtp.paiements.index');

        $evaluations = DB::table('esbtp_evaluations as e')->join('esbtp_classes as c', 'c.id', '=', 'e.classe_id')
            ->whereNull('e.deleted_at')->where('e.status', '!=', ESBTPEvaluation::STATUS_CANCELLED)
            ->where(fn ($q) => $q->where('e.status', '!=', ESBTPEvaluation::STATUS_COMPLETED)
                ->orWhere('e.notes_published', false));
        $add($this->byClass($evaluations, $system),
            'Terminez les évaluations et publiez les notes encore en attente.', 'esbtp.evaluations.index');

        $terminal = array_filter(GradeSheetStatus::cases(), fn ($status) => $status->isTerminal());
        $add(DB::table('esbtp_grade_sheets')->whereNull('deleted_at')->where('academic_system', $system)
            ->whereNotIn('status', array_column($terminal, 'value')),
            'Terminez la saisie et le contrôle des fiches de notes.', 'esbtp.pilotage-academique.fiches');

        if ($system === 'LMD') {
            $add(DB::table('esbtp_lmd_jurys')->whereNull('deleted_at')->whereNotIn('status', ['clos', 'publie', 'archive']),
                'Clôturez les jurys encore ouverts.', 'esbtp.lmd.jurys.index');
            $add(DB::table('esbtp_lmd_sessions')->whereNull('deleted_at')->whereNotIn('status', ['completed', 'published', 'archived']),
                'Terminez les sessions encore ouvertes.', 'esbtp.lmd.rattrapage.index');
            $add(DB::table('esbtp_examens_planifies')->whereNull('deleted_at')->whereNotIn('status', ['completed', 'notes_locked', 'cancelled']),
                'Terminez les examens planifiés.', 'esbtp.examens.index');
            $instance = ModeleDiplome::instance();
            $add(DB::table('diplome_dossiers')->where('instance', $instance)->whereIn('statut', ['a_verifier', 'correction']),
                'Vérifiez les dossiers de diplôme en cours.', 'esbtp.diplomes.index');
            $add(DB::table('diplome_demandes as d')->where('d.instance', $instance)->whereNull('d.traite_par')
                ->whereNotExists(fn ($q) => $q->from('diplome_attestations as a')->where('a.instance', $instance)
                    ->whereColumn('a.dossier_id', 'd.dossier_id')->whereColumn('a.type', 'd.type')->where('a.statut', 'valide')),
                'Traitez les demandes d’attestation en attente.', 'esbtp.diplomes.index');
        }

        $result = (array) $query->first();

        return array_values(array_intersect_key($checks, array_filter($result)));
    }

    private function byClass(Builder $query, string $system): Builder
    {
        return $system === 'LMD' ? $query->where('c.systeme_academique', 'LMD')
            : $query->where(fn ($q) => $q->where('c.systeme_academique', '!=', 'LMD')->orWhereNull('c.systeme_academique'));
    }

    private function byLevel(Builder $query, string $system): Builder
    {
        return $system === 'LMD' ? $query->whereIn('n.type', ESBTPNiveauEtude::CYCLES_LMD)
            : $query->where(fn ($q) => $q->whereNotIn('n.type', ESBTPNiveauEtude::CYCLES_LMD)->orWhereNull('n.type'));
    }
}
