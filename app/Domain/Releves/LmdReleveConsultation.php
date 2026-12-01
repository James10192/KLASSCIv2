<?php

namespace App\Domain\Releves;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDBulletin;
use App\Services\LMDBulletinService;
use App\Services\DocumentPrintGuard;
use App\Models\User;
use App\Models\ESBTPNote;
use App\Models\ESBTPEvaluation;
use Illuminate\Support\Collection;

/** Lecture seule des bulletins calculés : aucune émission officielle ni recalcul. */
final class LmdReleveConsultation
{
    public const PDF_MAX_PERIODES = 100;
    public const EXCEL_MAX_PERIODES = 500;
    public const PDF_MAX_LIGNES = 3000;
    public const EXCEL_MAX_LIGNES = 20000;

    public function __construct(private readonly LMDBulletinService $bulletins, private readonly DocumentPrintGuard $garde) {}

    public function cohorte(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee): Collection
    {
        abort_unless($classe->systeme_academique === 'LMD', 422, 'Cette classe ne relève pas du LMD.');

        return $this->bulletins->studentIdsForGenerationCohort($classe->id, $annee->id)->unique()->values();
    }

    public function periodes(ESBTPClasse $classe): array
    {
        return collect($classe->niveau ? $classe->getSemestresLMD() : [])->map(fn ($s) => (int) $s)->unique()->sort()->values()->all();
    }

    public function assembler(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, array $ids, array $semestres, string $format, User $actor, bool $detail = false): array
    {
        abort_unless($classe->systeme_academique === 'LMD', 422);
        $semestres = array_values(array_unique(array_map('intval', $semestres)));
        sort($semestres);
        abort_if($semestres === [] || array_diff($semestres, $this->periodes($classe)) !== [], 422, 'Semestres incompatibles avec cette classe.');
        $ids = array_values(array_unique(array_map('intval', $ids)));
        abort_if($ids === [], 422, 'Aucun étudiant inscrit dans cette sélection.');
        abort_if(array_diff($ids, $this->cohorte($classe, $annee)->all()) !== [], 422, 'La sélection contient un étudiant hors de la classe ou de l’année.');

        $max = $format === 'excel' ? self::EXCEL_MAX_PERIODES : self::PDF_MAX_PERIODES;
        abort_if(count($ids) * count($semestres) > $max, 422, 'Sélection trop volumineuse : choisissez moins d’étudiants ou de semestres.');

        $students = ESBTPEtudiant::query()->whereKey($ids)->orderBy('nom')->orderBy('prenoms')->orderBy('id')->get();
        abort_unless($students->count() === count($ids), 422, 'La cohorte a changé. Actualisez la sélection.');
        $query = ESBTPLMDBulletin::query()->where('classe_id', $classe->id)
            ->where('annee_universitaire_id', $annee->id)->whereIn('semestre', $semestres)
            ->whereIn('etudiant_id', $ids);
        // Borne avant chargement des relations. Un doublon ne doit jamais être choisi arbitrairement.
        $bulletins = $query->limit($max + 1)->get();
        abort_if($bulletins->count() > $max, 422, 'Trop de bulletins dans la sélection.');
        // Un export ne doit pas devenir une voie de contournement du contrôle
        // d'impression des bulletins, y compris en Excel et en aperçu.
        $autorises = $this->garde->filtrerExport($actor, 'bulletin', $bulletins, true);
        abort_if(count($autorises['allowed_ids']) !== $bulletins->count(), 422,
            sprintf('Export bloqué : %d bulletin(s) avec impayé, %d sans autorisation d’impression. Réduisez la sélection ou régularisez.',
                $autorises['bloques_solde'], $autorises['bloques_approbation']));
        $groups = $bulletins->groupBy(fn ($b) => $b->etudiant_id.':'.$b->semestre);
        abort_if($groups->contains(fn ($g) => $g->count() !== 1), 422, 'Plusieurs bulletins existent pour un étudiant et un semestre. Faites vérifier ces résultats.');
        $maxLignes = $format === 'excel' ? self::EXCEL_MAX_LIGNES : self::PDF_MAX_LIGNES;
        $ueCount = \App\Models\ESBTPLMDResultatUE::query()->whereIn('bulletin_id', $bulletins->pluck('id'))->count();
        $ecueCount = \App\Models\ESBTPLMDResultatECUE::query()->whereIn('bulletin_id', $bulletins->pluck('id'))->count();
        abort_if($ueCount + $ecueCount + count($ids) * count($semestres) > $maxLignes, 422, 'Trop de lignes de résultats : réduisez la sélection.');
        $bulletins->load(['resultatsUEs.uniteEnseignement', 'resultatsUEs.resultatsECUEs.matiere']);
        // Une modification concurrente ne peut pas rendre le plafond inopérant.
        abort_if($bulletins->sum(fn ($b) => $b->resultatsUEs->sum(fn ($ue) => 1 + $ue->resultatsECUEs->count())) + count($ids) * count($semestres) > $maxLignes, 422, 'Trop de lignes de résultats.');

        $budgetNotes = $maxLignes - $ueCount - $ecueCount - count($ids) * count($semestres);
        $notes = $detail ? $this->notesDetaillees($classe, $annee, $bulletins, $semestres, $budgetNotes) : [];
        $etudiants = $students->map(function ($student) use ($groups, $semestres, $notes) {
            $periodes = array_map(fn ($s) => $this->periode($s, $groups->get($student->id.':'.$s)?->first(), $notes[$student->id.':'.$s] ?? []), $semestres);
            return [
                'id' => $student->id, 'matricule' => (string) $student->matricule,
                'nom' => trim($student->nom.' '.$student->prenoms), 'periodes' => $periodes,
            ];
        })->all();

        return ['classe' => $classe->name, 'classe_id' => $classe->id,
            'annee' => $annee->display_name, 'annee_id' => $annee->id,
            'semestres' => $semestres, 'etudiants' => $etudiants, 'detail' => $detail];
    }

    /**
     * Les évaluations terminées, non archivées, de la classe et du semestre.
     * Seuls les ECUE des bulletins effectivement autorisés sont retenus.
     * Les notes courantes ne constituent pas un instantané du bulletin publié.
     */
    private function notesDetaillees(ESBTPClasse $classe, ESBTPAnneeUniversitaire $annee, Collection $bulletins, array $semestres, int $budget): array
    {
        $index = [];
        foreach ($semestres as $semestre) {
            $concernes = $bulletins->where('semestre', $semestre);
            if ($concernes->isEmpty()) {
                continue;
            }
            $matieresParEtudiant = $concernes->mapWithKeys(fn ($b) => [
                $b->etudiant_id => $b->resultatsUEs->flatMap(fn ($ue) => $ue->resultatsECUEs->pluck('matiere_id'))->unique()->all(),
            ]);
            $matieres = $matieresParEtudiant->flatten()->unique()->all();
            if ($matieres === []) {
                continue;
            }

            $notes = ESBTPNote::query()->where('classe_id', $classe->id)
                ->whereIn('etudiant_id', $matieresParEtudiant->keys())
                ->whereIn('matiere_id', $matieres)
                ->whereHas('evaluation', fn ($q) => $q->where('classe_id', $classe->id)
                    ->where('annee_universitaire_id', $annee->id)
                    ->whereIn('periode', $this->bulletins->getPeriodeVariants($semestre))
                    ->where('status', ESBTPEvaluation::STATUS_COMPLETED)
                    ->whereIn('matiere_id', $matieres))
                ->with('evaluation')->orderBy('evaluation_id')->orderBy('id')->limit(max(0, $budget) + 1)->get();
            abort_if($notes->count() > $budget, 422, 'Trop de notes détaillées : réduisez la sélection ou choisissez le relevé synthétique.');
            $budget -= $notes->count();
            foreach ($notes as $note) {
                $evaluation = $note->evaluation;
                if (! $evaluation || (int) $evaluation->matiere_id !== (int) $note->matiere_id
                    || ! in_array($note->matiere_id, $matieresParEtudiant->get($note->etudiant_id, []))) {
                    continue;
                }
                $absent = (bool) $note->is_absent;
                $bareme = (float) $evaluation->bareme;
                $index[$note->etudiant_id.':'.$semestre][$note->matiere_id][] = [
                    'titre' => $evaluation->titre,
                    'note' => $absent || $note->note === null || $bareme <= 0 ? null : round((float) $note->note * 20 / $bareme, 2),
                    'coefficient' => self::note($evaluation->coefficient),
                    'etat' => $absent ? 'Absent' : ($note->note === null ? 'Non renseignée' : ($bareme <= 0 ? 'Barème invalide' : 'Saisie')),
                ];
            }
        }
        return $index;
    }

    public function periode(int $semestre, ?ESBTPLMDBulletin $bulletin, array $notes = []): array
    {
        $base = ['semestre' => $semestre, 'etat' => 'Non généré', 'moyenne' => null,
            'credits_acquis' => null, 'credits_totaux' => null, 'decision' => null, 'ues' => []];
        if (! $bulletin) {
            return $base;
        }
        $ues = $bulletin->resultatsUEs->map(function ($ue) use ($notes) {
            return ['code' => $ue->uniteEnseignement?->code_affiche, 'nom' => $ue->uniteEnseignement?->name,
                'credits' => $ue->credit, 'moyenne' => self::note($ue->moyenne), 'statut' => $ue->statut,
                'ecues' => $ue->resultatsECUEs->map(fn ($e) => [
                    'code' => $e->matiere?->code_affiche, 'nom' => $e->matiere?->name, 'credits' => $e->credit,
                    'normale' => self::note($e->note_session_normale ?? $e->moyenne),
                    'rattrapage' => self::note($e->note_rattrapage),
                    'effective' => $this->bulletins->noteEffectiveECUE($e),
                    'evaluations' => $notes[$e->matiere_id] ?? [],
                ])->sortBy('code')->values()->all()];
        })->sortBy('code')->values()->all();

        return array_replace($base, [
            'etat' => $ues === [] ? 'Sans résultat UE' : ($bulletin->is_published ? 'Publié' : 'Non publié'),
            'moyenne' => self::note($bulletin->moyenne_generale),
            'credits_acquis' => $bulletin->credits_capitalises, 'credits_totaux' => $bulletin->credits_totaux,
            'decision' => $bulletin->decision_deliberation, 'ues' => $ues,
        ]);
    }

    private static function note($value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
