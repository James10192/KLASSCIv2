<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Domain\AcademicPilotage\Services\AcademicActorScopeService;
use App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService;
use App\Domain\BtsTroncCommun\BtsAnnualClassMapResolver;
use App\Models\ESBTPInscription;
use App\Models\User;
use App\Services\ESBTP\BtsCurrentResultSnapshotService;
use Illuminate\Support\Facades\Log;

/** Lecture individuelle, indépendante du calcul de décision et sans écriture. */
final class DiagnosticMaquetteReinscription
{
    public function __construct(
        private readonly AcademicActorScopeService $scope,
        private readonly AcademicNoteCoverageService $coverage,
        private readonly BtsAnnualClassMapResolver $cartes,
        private readonly BtsCurrentResultSnapshotService $snapshots,
        private readonly MoyennesEcueReinscription $moyennesLmd,
    ) {}

    public function pour(ESBTPInscription $inscription, User $acteur, bool $avecMoyennes = true): ?array
    {
        if (! $acteur->can('academic_health.view')) {
            return null;
        }

        $annee = (int) $inscription->annee_universitaire_id;
        $classe = $inscription->classe;
        if (! $annee || ! $classe) {
            return [];
        }

        $scope = $this->scope->dashboardScope($acteur, $annee);
        $allowed = $scope->global ? null : $scope->classIds;

        if ($allowed !== null && ! $allowed->contains((int) $classe->id)) {
            return null;
        }

        $bts = $classe->isBTS();
        if (! $bts && ! $classe->isLMD()) {
            return [];
        }
        try {
            if ($bts) {
                $carte = $this->cartes->resolveForInscription($inscription, $annee);
                $periodes = [
                    1 => (int) ($carte['semestre1_classe_id'] ?? $classe->id),
                    2 => (int) ($carte['semestre2_classe_id'] ?? $classe->id),
                ];
            } else {
                $periodes = [];
                foreach ($classe->getSemestresLMD() as $numero) {
                    $periodes[(int) $numero] = (int) $classe->id;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Réinscription : parcours académique indisponible.', ['inscription_id' => $inscription->id, 'erreur' => $e->getMessage()]);

            return [];
        }

        $resultat = [];
        foreach ($periodes as $numero => $classeId) {
            if ($allowed !== null && ! $allowed->contains($classeId)) {
                $resultat[] = ['semestre' => $numero, 'etat' => 'hors_perimetre', 'matieres' => []];

                continue;
            }

            try {
                $periode = 'semestre'.$numero;
                $payload = $this->coverage->summarize($annee, $periode, null, $classeId, $allowed, $inscription);
                if (! ($payload['ok'] ?? false)) {
                    $resultat[] = ['semestre' => $numero, 'etat' => 'indisponible', 'matieres' => []];

                    continue;
                }

                $moyennes = collect();
                $moyennesDisponibles = false;
                try {
                    if ($avecMoyennes) {
                        $moyennes = $bts
                        ? collect($this->snapshots->getSemesterSnapshot((int) $inscription->etudiant_id, $classeId, $annee, $periode)['subjects'] ?? [])->keyBy('matiere_id')
                        : $this->moyennesLmd->pour((int) $inscription->etudiant_id, $classeId, $annee, $numero, $payload['subjects'], $payload['maquette']['regles_lmd_conservees'] ?? null);
                        $moyennesDisponibles = true;
                    }
                } catch (\Throwable $e) {
                    Log::warning('Réinscription : moyennes individuelles indisponibles.', ['inscription_id' => $inscription->id, 'semestre' => $numero, 'erreur' => $e->getMessage()]);
                }
                $aVerifier = 0;
                $matieres = [];
                foreach ($payload['subjects'] as $matiere) {
                    $moyenne = $moyennes->get($matiere['id']);
                    $notes = [];
                    foreach ($matiere['evaluations'] as $evaluation) {
                        foreach ($evaluation['students'] as $ligne) {
                            if ((int) $ligne['student']['id'] !== (int) $inscription->etudiant_id) {
                                continue;
                            }
                            $notes[] = [
                                'titre' => $evaluation['title'],
                                'statut' => $ligne['status'],
                                'note' => $ligne['note'],
                                'bareme' => $evaluation['bareme'] ?? null,
                            ];
                        }
                    }
                    $statut = $matiere['statut'];
                    if ($statut === 'partielle' && $matiere['treated_count'] === 0) {
                        $statut = 'manquante';
                    }
                    if ($statut === 'complete' && collect($notes)->contains(fn ($note) => $note['statut'] === 'numeric' && $note['note'] === null)) {
                        $statut = 'a_verifier';
                    }
                    if (! in_array($statut, ['complete', 'non_applicable', 'hors_maquette'], true)) {
                        $aVerifier++;
                    }
                    $matieres[] = [
                        'nom' => $matiere['name'],
                        'statut' => $statut,
                        'moyenne' => $moyenne['moyenne'] ?? null,
                        'source' => $moyenne['source'] ?? null,
                        'session_normale' => $moyenne['session_normale'] ?? null,
                        'rattrapage' => $moyenne['rattrapage'] ?? null,
                        'notes' => $notes,
                    ];
                    $moyennes->forget($matiere['id']);
                }
                foreach ($moyennes as $moyenne) {
                    $matieres[] = [
                        'nom' => $moyenne['matiere'],
                        'statut' => 'hors_maquette',
                        'moyenne' => $moyenne['moyenne'],
                        'source' => $moyenne['source'],
                        'session_normale' => $moyenne['session_normale'] ?? null,
                        'rattrapage' => $moyenne['rattrapage'] ?? null,
                        'notes' => [],
                    ];
                }

                $resultat[] = [
                    'semestre' => $numero,
                    'etat' => $payload['maquette']['etat'],
                    'reference_id' => $payload['maquette']['reference_id'] ?? null,
                    'reference_version' => $payload['maquette']['reference_version'] ?? null,
                    'reference_capturee_le' => $payload['maquette']['reference_capturee_le'] ?? null,
                    'classe' => $payload['classe']['name'],
                    'matieres' => $matieres,
                    'moyennes_disponibles' => $moyennesDisponibles,
                    'matieres_attendues' => (int) $payload['summary']['subjects_total'],
                    'matieres_a_verifier' => $aVerifier,
                    'notes_manquantes' => (int) $payload['summary']['missing_results'],
                ];
            } catch (\Throwable $e) {
                Log::warning('Réinscription : couverture individuelle indisponible.', ['inscription_id' => $inscription->id, 'semestre' => $numero, 'erreur' => $e->getMessage()]);
                $resultat[] = ['semestre' => $numero, 'etat' => 'indisponible', 'matieres' => []];
            }
        }

        return $resultat;
    }
}
