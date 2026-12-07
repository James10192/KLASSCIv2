<?php

namespace App\Services\LMD;

use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDResultatUE;
use App\Models\ESBTPNote;
use App\Models\ESBTPUniteEnseignement;
use App\Services\AppreciationScaleService;
use App\Services\LMDBulletinService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class LmdBulletinProjectionService
{
    public function __construct(
        private readonly LMDBulletinService $bulletins,
        private readonly LmdAcademicRuleProfile $rules,
        private readonly AppreciationScaleService $appreciations,
    ) {}

    public function calculerProjectionLive(
        int $etudiantId,
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre
    ): array {
        $classe = ESBTPClasse::with(['parcours.mention.domaine', 'parcours.filiere', 'niveau', 'filiere'])
            ->findOrFail($classeId);
        $etudiant = ESBTPEtudiant::findOrFail($etudiantId);
        $ues = $this->bulletins->getUEsForSemestre($classe, $semestre);
        $periodeVariants = $this->bulletins->getPeriodeVariants($semestre);
        $bulletin = $this->bulletinsQuery($classeId, $anneeUniversitaireId, $semestre)
            ->where('etudiant_id', $etudiantId)
            ->first();
        $allNotes = ESBTPNote::where('etudiant_id', $etudiantId)
            ->where('classe_id', $classeId)
            ->whereHas('evaluation', function ($q) use ($periodeVariants, $anneeUniversitaireId) {
                $q->whereIn('periode', $periodeVariants)
                    ->where('annee_universitaire_id', $anneeUniversitaireId)
                    ->where('status', ESBTPEvaluation::STATUS_COMPLETED);
            })
            ->with('evaluation')
            ->get()
            ->groupBy('matiere_id');

        $enseignantMap = ESBTPEvaluation::where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->whereIn('periode', $periodeVariants)
            ->whereNotNull('enseignant_id')
            ->distinct()
            ->pluck('enseignant_id', 'matiere_id');

        return $this->buildProjection(
            $etudiant,
            $classe,
            $bulletin,
            $ues,
            $semestre,
            $anneeUniversitaireId,
            $allNotes,
            $enseignantMap
        );
    }

    public function calculerProjectionsClasse(
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre,
        bool $pourStatistiques = false
    ): Collection {
        $studentIds = $this->bulletins->studentIdsForGenerationCohort($classeId, $anneeUniversitaireId);

        return $this->projeterCohorte($classeId, $anneeUniversitaireId, $semestre, $studentIds, $pourStatistiques);
    }

    /**
     * Tableau de bord : les cohortes sont lues par lots de classes, mais les
     * notes et projections sont traitées une classe à la fois. Pas de matrice
     * école entière en mémoire, aucun cache de résultats entre requêtes.
     *
     * @param array<int, int> $semestresParClasse
     * @return \Generator<int, Collection>
     */
    public function projectionsStatistiquesParClasse(array $semestresParClasse, int $anneeUniversitaireId): \Generator
    {
        foreach (array_chunk($semestresParClasse, 25, true) as $lot) {
            $cohortes = $this->bulletins->studentIdsForGenerationCohorts(array_keys($lot), $anneeUniversitaireId);
            // Mémoire limitée au lot et aux maquettes réellement utilisées.
            // Aucun résultat étudiant, aucune note ou bulletin n'y est stocké.
            $maquettes = [];
            foreach ($lot as $classeId => $semestre) {
                yield $classeId => $this->projeterCohorte(
                    $classeId, $anneeUniversitaireId, $semestre, $cohortes->get($classeId, collect()), true, $maquettes
                );
            }
        }
    }

    private function projeterCohorte(
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre,
        Collection $studentIds,
        bool $pourStatistiques,
        ?array &$maquettes = null
    ): Collection {
        if ($studentIds->isEmpty()) {
            return collect();
        }

        $classe = ESBTPClasse::with(['parcours.mention.domaine', 'parcours.filiere', 'niveau', 'filiere'])
            ->findOrFail($classeId);
        $periodeVariants = $this->bulletins->getPeriodeVariants($semestre);
        // Inclure aussi filière et niveau : un parcours dont le pivot du
        // semestre est vide retombe sur ces deux champs dans le service canonique.
        $cleMaquette = implode(':', [
            $classe->parcours_id ?? 'null', $classe->filiere_id ?? 'null',
            $classe->niveau_etude_id ?? 'null', $semestre,
        ]);
        if ($maquettes !== null && isset($maquettes[$cleMaquette])) {
            [$ues, $ecuesParUe] = $maquettes[$cleMaquette];
        } else {
            $ues = $this->bulletins->getUEsForSemestre($classe, $semestre);
            $parcoursId = $classe->parcours_id ? (int) $classe->parcours_id : null;
            $ecuesParUe = $ues->mapWithKeys(fn ($ue) => [
                $ue->id => $ue->getEcuesEffectifs($parcoursId),
            ]);
            if ($maquettes !== null) {
                $maquettes[$cleMaquette] = [$ues, $ecuesParUe];
            }
        }
        $students = ESBTPEtudiant::whereIn('id', $studentIds)->get()->keyBy('id');
        $bulletins = $this->bulletinsQuery($classeId, $anneeUniversitaireId, $semestre, $pourStatistiques)
            ->whereIn('etudiant_id', $studentIds)
            ->get()
            ->keyBy('etudiant_id');
        $notesByStudent = ESBTPNote::whereIn('etudiant_id', $studentIds)
            ->where('classe_id', $classeId)
            ->whereHas('evaluation', function ($q) use ($periodeVariants, $anneeUniversitaireId) {
                $q->whereIn('periode', $periodeVariants)
                    ->where('annee_universitaire_id', $anneeUniversitaireId)
                    ->where('status', ESBTPEvaluation::STATUS_COMPLETED);
            })
            ->with('evaluation')
            ->get()
            ->groupBy('etudiant_id')
            ->map(fn (Collection $notes): Collection => $notes->groupBy('matiere_id'));
        // Le tableau de bord ne rend ni les enseignants ni les rangs.
        $enseignantMap = $pourStatistiques ? collect() : ESBTPEvaluation::where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->whereIn('periode', $periodeVariants)
            ->whereNotNull('enseignant_id')
            ->distinct()
            ->pluck('enseignant_id', 'matiere_id');

        $projections = $studentIds
            ->map(function (int $studentId) use (
                $students,
                $classe,
                $bulletins,
                $ues,
                $semestre,
                $anneeUniversitaireId,
                $notesByStudent,
                $enseignantMap,
                $ecuesParUe,
                $pourStatistiques
            ): ?array {
                $student = $students->get($studentId);
                if (! $student) {
                    return null;
                }

                $projection = $this->buildProjection(
                    $student,
                    $classe,
                    $bulletins->get($studentId),
                    $ues,
                    $semestre,
                    $anneeUniversitaireId,
                    $notesByStudent->get($studentId, collect()),
                    $enseignantMap,
                    $ecuesParUe
                );

                if (! $pourStatistiques) {
                    return $projection;
                }

                // Conserver exactement les champs consommés par les statistiques.
                return array_intersect_key($projection, array_flip([
                    'moyenne_generale', 'credits_totaux', 'credits_capitalises',
                    'status', 'has_bulletin',
                ]));
            })
            ->filter()
            ->values();

        if ($pourStatistiques) {
            return $projections;
        }

        return $this->withLiveRanks($projections
            ->sortByDesc(fn (array $projection): float => (float) ($projection['moyenne_generale'] ?? -1))
            ->values());
    }

    private function buildProjection(
        ESBTPEtudiant $etudiant,
        ESBTPClasse $classe,
        ?ESBTPLMDBulletin $bulletin,
        Collection $ues,
        int $semestre,
        int $anneeUniversitaireId,
        Collection $allNotes,
        Collection $enseignantMap,
        ?Collection $ecuesParUe = null
    ): array {
        $resultatsUEs = [];
        $creditsTotaux = 0;
        $missingEcues = 0;
        $totalEcues = 0;

        // Notes retenues apres seconde session, lues sur le bulletin persiste.
        // Sans elles, cet ecran recalculerait tout depuis les seules notes de
        // premiere session et afficherait, pour la meme unite, un verdict
        // contraire a celui du bulletin — acquise d'un cote, non acquise de
        // l'autre — sans que personne puisse savoir lequel fait foi.
        $notesFinales = $this->notesFinalesParMatiere($bulletin);

        foreach ($ues as $ue) {
            $resultatUE = $this->calculerProjectionUE(
                $ue,
                (int) $etudiant->id,
                (int) $classe->id,
                $semestre,
                $anneeUniversitaireId,
                $allNotes,
                $enseignantMap,
                $notesFinales,
                $classe->parcours_id ? (int) $classe->parcours_id : null,
                $ecuesParUe?->get($ue->id)
            );

            $resultatsUEs[] = $resultatUE;
            $creditsTotaux += $resultatUE['credit'];
            $missingEcues += $resultatUE['missing_ecues'];
            $totalEcues += $resultatUE['total_ecues'];
        }

        $moyenneGenerale = $this->calculerMoyenneGeneraleLive($resultatsUEs);
        $creditsCapitalises = $this->appliquerCompensationLive($resultatsUEs, $moyenneGenerale);
        $status = $this->determinerStatutProjection($ues, $totalEcues, $missingEcues);

        return [
            'etudiant' => $etudiant,
            'classe' => $classe,
            'bulletin' => $bulletin,
            'has_bulletin' => $bulletin !== null,
            'semestre' => $semestre,
            'annee_universitaire_id' => $anneeUniversitaireId,
            'resultats_ues' => collect($resultatsUEs),
            'moyenne_generale' => $moyenneGenerale,
            'mention_generale' => $moyenneGenerale !== null
                ? $this->appreciations->labelFor($moyenneGenerale, 'lmd', '')
                : null,
            'credits_capitalises' => $creditsCapitalises,
            'credits_totaux' => $creditsTotaux,
            'status' => $status,
            'is_complete' => $status === 'complete',
            'missing_ecues' => $missingEcues,
            'total_ecues' => $totalEcues,
        ];
    }

    private function bulletinsQuery(
        int $classeId,
        int $anneeUniversitaireId,
        int $semestre,
        bool $pourStatistiques = false
    ): Builder {
        return ESBTPLMDBulletin::query()
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->where('semestre', $semestre)
            // Les statistiques ne consomment que la présence du bulletin et
            // les notes finales. Garder les deux relations ordonnées et leurs
            // scopes de suppression, sans hydrater les fiches UE/matière.
            ->with($pourStatistiques
                ? ['resultatsUEs.resultatsECUEs']
                : ['resultatsUEs.uniteEnseignement', 'resultatsUEs.resultatsECUEs.matiere']);
    }

    private function calculerProjectionUE(
        ESBTPUniteEnseignement $ue,
        int $etudiantId,
        int $classeId,
        int $semestre,
        int $anneeUniversitaireId,
        Collection $allNotes,
        Collection $enseignantMap,
        Collection $notesFinales,
        ?int $parcoursId = null,
        ?Collection $ecuesPrecharges = null
    ): array {
        // Meme decoupage que le bulletin definitif : sans lui, cet ecran
        // projetterait une moyenne calculee sur une autre composition que celle
        // qui sera delivree, et l'etudiant verrait deux verdicts contraires.
        $ecues = $ecuesPrecharges ?? $ue->getEcuesEffectifs($parcoursId);
        $totalPoints = 0;
        $totalCoefficients = 0;
        $missingEcues = 0;
        $resultatsECUEs = [];

        foreach ($ecues as $ecue) {
            $moyenneECUE = $this->bulletins->calculerMoyenneECUE(
                $etudiantId,
                $ecue->id,
                $classeId,
                $semestre,
                $anneeUniversitaireId,
                $allNotes->get($ecue->id, collect())
            );

            // La seconde session prime : c'est la note que le bulletin a retenue.
            if ($notesFinales->has($ecue->id)) {
                $moyenneECUE = (float) $notesFinales->get($ecue->id);
            }

            $coefficient = $ecue->pivot?->coefficient_ecue ?? $ecue->coefficient_ecue ?? $ecue->coefficient ?? 1;

            if ($moyenneECUE !== null) {
                $totalPoints += $moyenneECUE * (float) $coefficient;
                $totalCoefficients += (float) $coefficient;
            } else {
                $missingEcues++;
            }

            $resultatsECUEs[] = [
                'matiere' => $ecue,
                'matiere_id' => $ecue->id,
                'moyenne' => $moyenneECUE,
                'credit' => (int) ($ecue->pivot?->credit_ecue ?? $ecue->credit_ecue ?? 0),
                'coefficient' => (float) $coefficient,
                'enseignant_id' => $enseignantMap->get($ecue->id),
            ];
        }

        $moyenneUE = $totalCoefficients > 0 ? round($totalPoints / $totalCoefficients, 2) : null;
        $threshold = $this->rules->validationThreshold();

        return [
            'unite_enseignement' => $ue,
            'unite_enseignement_id' => $ue->id,
            'moyenne' => $moyenneUE,
            'statut' => $moyenneUE !== null && $moyenneUE >= $threshold
                ? ESBTPLMDResultatUE::STATUT_AQ
                : ESBTPLMDResultatUE::STATUT_NAQ,
            'mention' => $this->bulletins->determinerMentionUE($moyenneUE),
            // Le crédit de la maquette lue, comme le bulletin généré.
            //
            // Les unités arrivent ici par `LMDBulletinService::getUEsForSemestre()`,
            // qui grave désormais le crédit du pivot sur chaque modèle. Lire
            // `$ue->credit` — la fiche — donnerait à l'étudiant des crédits par
            // unité qui ne totalisent pas le total imprimé sur son bulletin, là
            // où deux parcours partagent une unité à crédits divergents.
            'credit' => $ue->creditEffectif(),
            'credits_capitalises' => 0,
            'resultats_ecues' => collect($resultatsECUEs),
            'missing_ecues' => $missingEcues,
            'total_ecues' => $ecues->count(),
        ];
    }

    /**
     * Notes de seconde session portees par le bulletin persiste, indexees par
     * matiere. Un `note_finale` nul n'est pas une absence : seul l'absence de
     * la ligne, ou un `note_finale` a null, signifie « pas de seconde session ».
     *
     * @return Collection<int, float>
     */
    private function notesFinalesParMatiere(?ESBTPLMDBulletin $bulletin): Collection
    {
        if (! $bulletin) {
            return collect();
        }

        return $bulletin->resultatsUEs
            ->flatMap(fn ($resultatUE) => $resultatUE->resultatsECUEs)
            ->filter(fn ($ecue) => $ecue->note_finale !== null)
            ->mapWithKeys(fn ($ecue) => [(int) $ecue->matiere_id => (float) $ecue->note_finale]);
    }

    private function calculerMoyenneGeneraleLive(array $resultatsUEs): ?float
    {
        $totalPoints = 0;
        $totalCredits = 0;

        foreach ($resultatsUEs as $resultat) {
            if ($resultat['moyenne'] !== null && $resultat['credit'] > 0) {
                $totalPoints += (float) $resultat['moyenne'] * $resultat['credit'];
                $totalCredits += $resultat['credit'];
            }
        }

        return $totalCredits > 0 ? round($totalPoints / $totalCredits, 2) : null;
    }

    private function appliquerCompensationLive(array &$resultatsUEs, ?float $moyenneGenerale): int
    {
        $threshold = $this->rules->validationThreshold();
        $compensationMinimum = $this->rules->interUeCompensationMinimum();
        $creditsCapitalises = 0;

        foreach ($resultatsUEs as &$resultat) {
            if ($resultat['moyenne'] === null) {
                continue;
            }

            if ((float) $resultat['moyenne'] >= $threshold) {
                $resultat['statut'] = ESBTPLMDResultatUE::STATUT_AQ;
                $resultat['credits_capitalises'] = $resultat['credit'];
                $creditsCapitalises += $resultat['credit'];
            } elseif (
                $this->rules->interUeCompensationEnabled()
                && (float) $resultat['moyenne'] >= $compensationMinimum
                && $moyenneGenerale !== null
                && $moyenneGenerale >= $threshold
            ) {
                $resultat['statut'] = ESBTPLMDResultatUE::STATUT_APC;
                $resultat['credits_capitalises'] = $resultat['credit'];
                $creditsCapitalises += $resultat['credit'];
            }
        }

        return $creditsCapitalises;
    }

    private function withLiveRanks(Collection $projections): Collection
    {
        $rank = 0;
        $position = 0;
        $lastMoyenne = null;
        $effectifAvecMoyenne = $projections->filter(fn (array $p): bool => $p['moyenne_generale'] !== null)->count();

        return $projections->map(function (array $projection) use (&$rank, &$position, &$lastMoyenne, $effectifAvecMoyenne): array {
            if ($projection['moyenne_generale'] === null) {
                $projection['rang'] = null;
                $projection['effectif'] = $effectifAvecMoyenne;

                return $projection;
            }

            $position++;
            $moyenne = (float) $projection['moyenne_generale'];
            if ($lastMoyenne === null || $moyenne !== $lastMoyenne) {
                $rank = $position;
                $lastMoyenne = $moyenne;
            }

            $projection['rang'] = $rank;
            $projection['effectif'] = $effectifAvecMoyenne;

            return $projection;
        });
    }

    private function determinerStatutProjection(Collection $ues, int $totalEcues, int $missingEcues): string
    {
        if ($ues->isEmpty() || $totalEcues === 0) {
            return 'configuration_missing';
        }

        if ($missingEcues > 0) {
            return 'incomplete';
        }

        return 'complete';
    }
}
