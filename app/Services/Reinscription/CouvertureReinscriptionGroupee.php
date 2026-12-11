<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Domain\AcademicPilotage\Services\AcademicActorScopeService;
use App\Domain\AcademicPilotage\Services\AcademicNoteCoverageService;
use App\Domain\BtsTroncCommun\BtsAnnualClassMapResolver;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

final class CouvertureReinscriptionGroupee
{
    public function __construct(
        private readonly AcademicActorScopeService $scope,
        private readonly AcademicNoteCoverageService $coverage,
        private readonly BtsAnnualClassMapResolver $cartes,
    ) {}

    /** Compteurs uniquement ; aucun résultat détaillé ni auteur n'est retourné. */
    public function pour(Collection $inscriptions, ?User $acteur): array
    {
        if (! $acteur?->can('academic_health.view')) {
            return [];
        }

        $resultats = [];
        foreach ($inscriptions->chunk(100) as $lot) {
            foreach ($lot->groupBy('annee_universitaire_id') as $annee => $dossiers) {
                $scope = $this->scope->dashboardScope($acteur, (int) $annee);
                $allowed = $scope->global ? null : $scope->classIds;
                $dossiers = \Illuminate\Database\Eloquent\Collection::make($dossiers->all())
                    ->loadMissing(['classe.niveau', 'classe.filiere', 'etudiant'])
                    ->filter(fn ($i) => $i->classe && $i->etudiant && ($allowed === null || $allowed->contains((int) $i->classe_id)));
                $groupes = [];
                $attendus = [];
                try {
                    $this->cartes->prechargerInscriptions($dossiers->filter(fn ($i) => $i->classe->isBTS()), (int) $annee);
                    foreach ($dossiers as $i) {
                        if ($i->classe->isBTS()) {
                            $carte = $this->cartes->resolveForInscription($i, (int) $annee);
                            $periodes = [1 => $carte['semestre1_classe_id'], 2 => $carte['semestre2_classe_id']];
                        } elseif ($i->classe->isLMD()) {
                            $periodes = [];
                            foreach ($i->classe->getSemestresLMD() as $numero) {
                                $periodes[(int) $numero] = $i->classe_id;
                            }
                        } else {
                            continue;
                        }
                        $attendus[$i->id] = count($periodes);
                        foreach ($periodes as $numero => $classe) {
                            if ($allowed === null || $allowed->contains((int) $classe)) {
                                $groupes[$classe.':'.$numero][] = $i;
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Réinscription : parcours groupés indisponibles', ['annee' => $annee, 'erreur' => $e->getMessage()]);
                    continue;
                }

                foreach ($groupes as $cle => $membres) {
                    [$classe, $numero] = array_map('intval', explode(':', $cle));
                    try {
                        $payload = $this->coverage->summarize((int) $annee, 'semestre'.$numero, null, $classe, $allowed, collect($membres));
                        if (! ($payload['ok'] ?? false)) {
                            continue;
                        }
                        $parEtudiant = self::compteurs($payload, collect($membres)->pluck('etudiant_id')->unique()->all());
                        foreach ($membres as $i) {
                            $resultats[$i->id]['semestres'][$numero] = $parEtudiant[$i->etudiant_id];
                        }
                    } catch (\Throwable $e) {
                        Log::warning('Réinscription : couverture groupée indisponible', ['classe_id' => $classe, 'annee' => $annee, 'semestre' => $numero, 'erreur' => $e->getMessage()]);
                    }
                }

                foreach ($attendus as $id => $nombre) {
                    $semestres = $resultats[$id]['semestres'] ?? [];
                    if ($nombre === 0 || count($semestres) !== $nombre) {
                        unset($resultats[$id]);
                        continue;
                    }
                    $resultats[$id]['a_verifier'] = collect($semestres)->contains(fn ($s) => $s['etat'] !== 'complet' || $s['matieres_attendues'] === 0 || $s['matieres_a_verifier'] > 0);
                    $resultats[$id]['reference_non_figee'] = collect($semestres)->contains(fn ($s) => empty($s['reference_id']));
                    $resultats[$id]['notes_manquantes'] = array_sum(array_column($semestres, 'notes_manquantes'));
                    $resultats[$id]['matieres_a_verifier'] = array_sum(array_column($semestres, 'matieres_a_verifier'));
                }
            }
        }

        return $resultats;
    }

    public static function compteurs(array $payload, array $ids): array
    {
        if ((int) $payload['summary']['students_expected'] !== count($ids)) {
            throw new \RuntimeException('Effectif de couverture incohérent.');
        }
        $compteurs = [];
        foreach ($ids as $id) {
            $compteurs[$id] = [
                'etat' => $payload['maquette']['etat'],
                'reference_id' => $payload['maquette']['reference_id'] ?? null,
                'matieres_attendues' => (int) $payload['summary']['subjects_total'],
                'matieres_a_verifier' => 0, 'notes_manquantes' => 0,
            ];
        }
        foreach ($payload['subjects'] as $matiere) {
            if ($matiere['is_orphan']) {
                continue;
            }
            $alertes = [];
            foreach ($matiere['evaluations'] as $evaluation) {
                foreach ($evaluation['students'] as $ligne) {
                    $id = $ligne['student']['id'];
                    if (! isset($compteurs[$id])) {
                        continue;
                    }
                    if ($ligne['status'] === 'missing') {
                        $compteurs[$id]['notes_manquantes']++;
                        $alertes[$id] = true;
                    } elseif ($ligne['status'] === 'numeric' && $ligne['note'] === null) {
                        $alertes[$id] = true;
                    }
                }
            }
            foreach ($compteurs as $id => &$s) {
                if ($matiere['evaluations'] === [] || isset($alertes[$id])) {
                    $s['matieres_a_verifier']++;
                }
            }
            unset($s);
        }

        return $compteurs;
    }
}
