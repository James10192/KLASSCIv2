<?php

namespace App\Services\Notes;

use App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use Illuminate\Support\Facades\DB;
use App\Domain\Notes\Exceptions\SaisieInterrompue;
use App\Models\ESBTPNote;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Remet en cohérence les colonnes de portée dénormalisées des notes finalisées.
 * Les brouillons ne sont jamais modifiés.
 */
class NoteSubmissionSynchronizationService
{
    /**
     * Après une validation groupée : ne synchronise que si elle est complète
     * (aucun refus) et que l'utilisateur a un droit de saisie, sur les seules
     * évaluations qu'il est autorisé à gérer. Les brouillons, jamais.
     *
     * @param array<int, int> $evaluationIds
     * @return array{performed: bool, reason: string, evaluations_synchronized: int, notes_synchronized: int}
     */
    public function apresValidation(?User $user, bool $submitFinal, int $errors, array $evaluationIds, ?array $dossiersVerrouilles = null): array
    {
        $peutSaisir = $user && ($user->can('notes.create') || $user->can('notes.edit') || $user->can('notes.manage_own'));
        if (! $submitFinal || $errors > 0 || ! $peutSaisir) {
            return [
                'performed' => false,
                'reason' => $submitFinal ? ($errors === 0 ? 'permission_missing' : 'validation_errors') : 'draft',
                'evaluations_synchronized' => 0,
                'notes_synchronized' => 0,
            ];
        }

        $synchronization = $this->synchronize($evaluationIds, $dossiersVerrouilles);
        Log::info('Notes final submission synchronized', [
            'user_id' => $user->id,
            'evaluation_ids' => $evaluationIds,
            'evaluations_synchronized' => $synchronization['evaluations_synchronized'],
            'notes_synchronized' => $synchronization['notes_synchronized'],
        ]);

        return $synchronization;
    }

    /**
     * @param array<int, int|string> $evaluationIds
     * @return array{performed: bool, reason: string, evaluations_synchronized: int, notes_synchronized: int}
     */
    public function dossiersASynchroniser(array $evaluationIds): array
    {
        $ids = collect($evaluationIds)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        // Toutes les notes finalisées déjà connues, pas seulement les lignes
        // entrantes. Les brouillons entrants sont ajoutés par le writer.
        return ESBTPNote::query()->whereIn('evaluation_id', $ids)
            ->where(fn ($q) => $q->whereNull('submission_status')->orWhere('submission_status', ESBTPNote::SUBMISSION_SUBMITTED))
            ->distinct()->pluck('etudiant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    public function synchronize(array $evaluationIds, ?array $dossiersVerrouilles = null): array
    {
        if ($dossiersVerrouilles === null) {
            $dossiers = $this->dossiersASynchroniser($evaluationIds);
            return DB::transaction(function () use ($evaluationIds, $dossiers) {
                foreach (array_chunk($dossiers, 100) as $lot) {
                    if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                        throw new SaisieInterrompue('Un dossier à synchroniser a changé.');
                    }
                }

                return $this->synchronize($evaluationIds, $dossiers);
            });
        }
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('La synchronisation exige une transaction de notes.');
        }

        $ids = collect($evaluationIds)
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [
                'performed' => true,
                'reason' => 'no_authorized_evaluation',
                'evaluations_synchronized' => 0,
                'notes_synchronized' => 0,
            ];
        }

        $evaluations = ESBTPEvaluation::query()
            ->whereIn('id', $ids)
            ->get(['id', 'classe_id', 'matiere_id', 'periode']);

        $evaluationsSynchronized = 0;
        $notesSynchronized = 0;

        foreach ($evaluations as $evaluation) {
            // esbtp_notes.semestre est un VARCHAR : le modèle écrit historiquement
            // "1" ou "2". Normaliser les périodes legacy, puis lier une CHAÎNE
            // aux requêtes : un entier dans une comparaison SQL force MySQL à
            // convertir "semestre2" en DECIMAL et lève SQLSTATE[22007].
            $normalizer = app(AcademicPeriodNormalizer::class);
            $periodeNormalisee = $normalizer->normalize((string) $evaluation->periode);
            $numeroSemestre = $normalizer->semesterNumber($periodeNormalisee);
            if ($numeroSemestre === null) {
                throw new \UnexpectedValueException('Une note BTS doit appartenir à un semestre numéroté.');
            }
            $semestre = (string) $numeroSemestre;

            $anomalies = ESBTPNote::query()
                ->where('evaluation_id', $evaluation->id)
                // null est le statut « validé » des données créées avant
                // l'introduction explicite des brouillons.
                ->where(function ($query) {
                    $query->whereNull('submission_status')
                        ->orWhere('submission_status', ESBTPNote::SUBMISSION_SUBMITTED);
                })
                ->where(function ($query) use ($evaluation, $semestre) {
                    $query->where('classe_id', '!=', $evaluation->classe_id)
                        ->orWhere('matiere_id', '!=', $evaluation->matiere_id)
                        ->orWhere('semestre', '!=', $semestre)
                        ->orWhereNull('classe_id')
                        ->orWhereNull('matiere_id')
                        ->orWhereNull('semestre');
                });

            // Ne jamais élargir les verrous étudiants au milieu du lot.
            // Si le périmètre visible a changé, refuser au lieu de prétendre
            // que la synchronisation est complète.
            if ((clone $anomalies)->whereNotIn('etudiant_id', $dossiersVerrouilles)->exists()) {
                throw new SaisieInterrompue('Les dossiers à synchroniser ont changé. Actualisez les notes.');
            }

            $notesIds = (clone $anomalies)->whereIn('etudiant_id', $dossiersVerrouilles)
                ->orderBy('id')->lockForUpdate()->pluck('id')->all();
            foreach (array_chunk($notesIds, 100) as $lot) {
                $notesSynchronized += (clone $anomalies)->whereIn('id', $lot)
                    ->whereIn('etudiant_id', $dossiersVerrouilles)
                    ->update([
                        'classe_id' => $evaluation->classe_id,
                        'matiere_id' => $evaluation->matiere_id,
                        'semestre' => $semestre,
                    ]);
            }

            $evaluationsSynchronized++;
        }

        return [
            'performed' => true,
            'reason' => 'final_submission',
            'evaluations_synchronized' => $evaluationsSynchronized,
            'notes_synchronized' => $notesSynchronized,
        ];
    }
}
