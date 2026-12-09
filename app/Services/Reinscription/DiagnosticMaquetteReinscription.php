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
    ) {}

    public function pour(ESBTPInscription $inscription, User $acteur): ?array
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

                $moyennes = $bts
                    ? collect($this->snapshots->getSemesterSnapshot((int) $inscription->etudiant_id, $classeId, $annee, $periode)['subjects'] ?? [])->keyBy('matiere_id')
                    : collect();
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
                    $matieres[] = [
                        'nom' => $matiere['name'],
                        'statut' => $matiere['statut'],
                        'moyenne' => $moyenne['moyenne'] ?? null,
                        'source' => $moyenne['source'] ?? null,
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
                        'notes' => [],
                    ];
                }

                $resultat[] = [
                    'semestre' => $numero,
                    'etat' => $payload['maquette']['etat'],
                    'classe' => $payload['classe']['name'],
                    'matieres' => $matieres,
                    'moyennes_disponibles' => $bts,
                ];
            } catch (\Throwable $e) {
                Log::warning('Réinscription : couverture individuelle indisponible.', ['inscription_id' => $inscription->id, 'semestre' => $numero, 'erreur' => $e->getMessage()]);
                $resultat[] = ['semestre' => $numero, 'etat' => 'indisponible', 'matieres' => []];
            }
        }

        return $resultat;
    }
}
