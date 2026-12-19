<?php

namespace App\Services;

use App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer;
use App\Domain\Students\StudentCountService;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEmploiTemps;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNote;
use App\Models\ESBTPSeanceCours;

class AcademicPilotageReportService
{
    public function __construct(
        private readonly UnpaidStudentCountService $unpaidStudents,
        private readonly StudentCountService $students,
    ) {}

    public function build(string $kind, ?int $anneeId = null, bool $avecSolde = true, ?string $periode = null): array
    {
        $annee = $anneeId === null
            ? ESBTPAnneeUniversitaire::where('is_current', true)->first()
            : ESBTPAnneeUniversitaire::findOrFail($anneeId);
        $base = ['kind' => $kind, 'annee' => $annee?->name, 'annee_id' => $annee?->id];
        $variantes = null;
        if ($kind === 'trimestre') {
            [$semestre, $variantes] = $this->semestre($annee?->id, $periode);
            $base += $semestre;
        }
        if (! $annee) {
            return $base + (in_array($kind, ['trimestre', 'annuel'], true) ? SemesterGradeSummary::emptyReport() : []) + ['detail' => []] + array_fill_keys([
                'inscrits_valides', 'actifs', 'non_finalises', 'etudiants_distincts', 'classes',
                'enseignants', 'edt_manquants', 'etudiants_non_soldes', 'notes_manquantes', 'evaluations',
            ], null);
        }

        $id = (int) $annee->id;
        $actifs = ESBTPInscription::actives()->where('annee_universitaire_id', $id)->selectRaw('COUNT(*)');
        $inscrits = $this->students->requeteInscrits($id);
        $totaux = (clone $inscrits)->toBase()
            ->selectSub($actifs, 'actifs')
            ->selectRaw('COUNT(*) AS dossiers, COUNT(DISTINCT etudiant_id) AS personnes, COUNT(DISTINCT classe_id) AS classes')
            ->first();
        $effectifs = $inscrits->toBase()->selectRaw('classe_id, COUNT(*) AS dossiers')
            ->groupBy('classe_id')->pluck('dossiers', 'classe_id');
        $plannings = ESBTPEmploiTemps::where('annee_universitaire_id', $id);
        $planifiees = (clone $plannings)->whereNotNull('classe_id')->distinct()->pluck('classe_id');
        $seances = ESBTPSeanceCours::whereIn('emploi_temps_id', (clone $plannings)->select('id'))
            ->where(fn ($q) => $q->whereNull('annee_universitaire_id')->orWhere('annee_universitaire_id', $id))
            ->whereNotNull('teacher_id');
        $parClasse = [];
        if ($kind === 'trimestre') {
            $enseignants = $seances->distinct()->count('teacher_id');
        } else {
            // Compter chaque intervenant une fois par classe et une fois dans le total annuel.
            $affectations = $seances->distinct()->toBase()->get(['classe_id', 'teacher_id']);
            $enseignants = $affectations->pluck('teacher_id')->unique()->count();
            $parClasse = $affectations->countBy('classe_id')->all();
        }

        $exams = ESBTPEvaluation::where('annee_universitaire_id', $id)
            ->when($variantes !== null, fn ($q) => $q->whereIn('periode', $variantes))
            ->where('date_evaluation', '<', today())
            ->whereNotIn('status', [ESBTPEvaluation::STATUS_DRAFT, ESBTPEvaluation::STATUS_CANCELLED]);
        if ($kind === 'trimestre' || $kind === 'annuel') {
            $base += (new SemesterGradeSummary())->build($exams, $effectifs, annuel: $kind === 'annuel');
        } else {
            // Une évaluation partiellement saisie ne compte pas comme vide.
            $avecNote = ESBTPNote::select('evaluation_id')->whereColumn('evaluation_id', 'esbtp_evaluations.id');
            $evaluations = $exams
                ->selectRaw('classe_id, COUNT(*) AS total')
                ->selectRaw('SUM(CASE WHEN EXISTS ('.$avecNote->toBase()->toSql().') THEN 0 ELSE 1 END) AS vides',
                    $avecNote->toBase()->getBindings())
                ->groupBy('classe_id')->toBase()->get()->keyBy('classe_id');

            $ids = $effectifs->keys()->filter();
            $noms = ESBTPClasse::whereIn('id', $ids)->pluck('name', 'id');
            $detail = [];
            foreach ($ids as $classeId) {
                $ligne = $evaluations->get($classeId);
                $detail[] = [
                    'classe_id' => $classeId,
                    'classe' => $noms->get($classeId) ?? 'Classe archivée #'.$classeId,
                    'inscriptions' => (int) $effectifs->get($classeId, 0),
                    'evaluations' => (int) ($ligne->total ?? 0),
                    'vides' => (int) ($ligne->vides ?? 0),
                ];
            }
            $detail = collect($detail)->sortBy('classe', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
            $base += [
                'notes_manquantes' => (int) $evaluations->sum('vides'),
                'evaluations' => (int) $evaluations->sum('total'),
                'detail' => $detail,
            ];
        }

        if ($kind !== 'trimestre') {
            $planning = $planifiees->flip();
            foreach ($base['detail'] as $index => $ligne) {
                $classeId = $ligne['classe_id'];
                $base['detail'][$index]['planning'] = $planning->has($classeId);
                $base['detail'][$index]['enseignants'] = (int) ($parClasse[$classeId] ?? 0);
            }
        }

        $payload = $base + [
            'inscrits_valides' => (int) $totaux->dossiers,
            'actifs' => (int) $totaux->actifs,
            'non_finalises' => (int) $totaux->actifs - (int) $totaux->dossiers,
            'etudiants_distincts' => (int) $totaux->personnes,
            'classes' => (int) $totaux->classes,
            'enseignants' => $enseignants,
            'edt_manquants' => $effectifs->keys()->filter()->diff($planifiees)->count(),
            'etudiants_non_soldes' => $avecSolde ? $this->unpaidStudents->count($id) : null,
        ];

        $this->assertNoAmounts($payload);

        return $payload;
    }

    // Les effectifs, plannings et soldes restent annuels. La période des évaluations
    // est celle déclarée à la saisie, y compris pour un semestre supérieur à S2 en LMD.
    private function semestre(?int $anneeId, ?string $periode): array
    {
        $normalizer = new AcademicPeriodNormalizer();
        $choix = $periode === null ? null : $normalizer->semesterNumber($periode);
        if ($periode !== null && $choix === null) {
            throw new \InvalidArgumentException('Le bilan de semestre exige un semestre.');
        }

        $numeros = [1, 2];
        $passes = [];
        $alias = [];
        if ($anneeId !== null) {
            $dates = ESBTPEvaluation::where('annee_universitaire_id', $anneeId)
                ->whereNotIn('status', [ESBTPEvaluation::STATUS_DRAFT, ESBTPEvaluation::STATUS_CANCELLED])
                ->whereNotNull('periode')
                ->selectRaw('periode, MIN(date_evaluation) AS premiere')
                ->groupBy('periode')->toBase()->get();
            $jour = today()->toDateString();
            foreach ($dates as $ligne) {
                try {
                    $numero = $normalizer->semesterNumber($ligne->periode);
                } catch (\InvalidArgumentException) {
                    continue; // Une ancienne période libre ne détermine pas un semestre.
                }
                if ($numero === null) {
                    continue;
                }
                $numeros[] = $numero;
                $alias[$numero][] = $ligne->periode;
                if ($ligne->premiere !== null && $ligne->premiere < $jour) {
                    $passes[] = $numero;
                }
            }
        }
        $choix ??= $passes ? min($passes) : 1;
        $numeros[] = $choix;
        sort($numeros, SORT_NUMERIC);
        $options = [];
        foreach ($numeros as $numero) {
            $options['semestre'.$numero] = 'Semestre '.$numero;
        }
        $cle = 'semestre'.$choix;

        return [
            ['periodes' => $options, 'periode' => $cle, 'periode_label' => $options[$cle]],
            array_unique([...$normalizer->databaseVariants($cle), ...($alias[$choix] ?? [])]),
        ];
    }

    private function assertNoAmounts(array $payload): void
    {
        foreach ($payload as $key => $value) {
            if (preg_match('/montant|fcfa|amount|totalencaisse/i', (string) $key)) {
                throw new \RuntimeException('Academic reports must not expose financial amounts.');
            }
            if (is_array($value)) {
                $this->assertNoAmounts($value);
            }
        }
    }
}
