<?php

namespace App\Domain\Notes;

use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPNote;
use Illuminate\Support\Facades\DB;

/**
 * Deplacer une liste d'evaluations d'un semestre vers un autre, sur decision
 * humaine : rien dans la donnee ne permet de deviner la bonne periode (les
 * dates des deux semestres se chevauchent).
 *
 * Partage par la CLI (`POST /api/cli/evaluations/deplacer-periode`) et par
 * Nanan (`proposer_deplacement_periode`) : l'apercu sert la simulation comme
 * l'execution, pour que les deux disent la meme chose, et l'ecriture recalcule
 * les agregats des deux semestres (piege #7 de klassci-debugging-discipline).
 */
final class DeplacementDePeriode
{
    /**
     * Au-dela, on demande de decouper l'appel : la transaction reste courte
     * et la reponse reste lisible pour celui qui la relit.
     */
    public const LOT_MAX = 200;

    /**
     * Ce que le lot ferait : les evaluations a deplacer, celles deja sur la
     * cible, celles qu'on n'a pas trouvees.
     *
     * @param  array<int,int>  $ids
     * @return array{0:array<int,array<string,mixed>>, 1:array<int,array<string,mixed>>, 2:array<int,int>}
     */
    public function apercu(array $ids, string $cible): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $evaluations = ESBTPEvaluation::query()
            ->whereIn('id', $ids)
            ->with(['classe:id,name', 'matiere:id,name'])
            ->get()
            ->keyBy('id');

        $comptes = ESBTPNote::whereIn('evaluation_id', $ids)
            ->selectRaw('evaluation_id, COUNT(*) as total')->groupBy('evaluation_id')->pluck('total', 'evaluation_id');
        $introuvables = array_values(array_diff($ids, $evaluations->keys()->all()));

        $aDeplacer = [];
        $deja = [];

        foreach ($ids as $id) {
            $evaluation = $evaluations->get($id);
            if (! $evaluation) {
                continue;
            }

            $ligne = [
                'evaluation_id' => (int) $evaluation->id,
                'titre' => $evaluation->titre,
                'classe' => $evaluation->classe->name ?? null,
                // Les identifiants, et pas seulement les noms : le message de
                // repli renvoie vers `POST /api/cli/notes/recompute`, qui EXIGE
                // classe_id et annee_universitaire_id.
                'classe_id' => (int) $evaluation->classe_id,
                'annee_universitaire_id' => (int) $evaluation->annee_universitaire_id,
                'matiere_id' => $evaluation->matiere_id !== null ? (int) $evaluation->matiere_id : null,
                'matiere' => $evaluation->matiere->name ?? null,
                'date' => optional($evaluation->date_evaluation)->toDateString(),
                'periode_actuelle' => $evaluation->periode,
                'periode_cible' => $cible,
                'status' => $evaluation->status,
                'nb_notes' => (int) ($comptes[$evaluation->id] ?? 0),
            ];

            // Deja sur la bonne periode : on le dit, on ne le compte pas comme
            // un deplacement. Relancer le meme appel deux fois reste sans effet.
            if (ESBTPEvaluation::numeroDeSemestre((string) $evaluation->periode)
                === ESBTPEvaluation::numeroDeSemestre($cible)) {
                $deja[] = $ligne;

                continue;
            }

            $aDeplacer[] = $ligne;
        }

        return [$aDeplacer, $deja, $introuvables];
    }

    /**
     * Deplace, realigne les notes, puis recalcule les agregats. Le recalcul
     * reste HORS de la transaction : il tourne sur place et ne doit pas la
     * tenir ouverte, et le deplacement reste acquis s'il echoue.
     *
     * @param  array<int,array<string,mixed>>  $aDeplacer  lignes rendues par apercu()
     * @return array{traitees: array<int,array<string,mixed>>, recalcul: array<string,mixed>}
     */
    public function appliquer(array $aDeplacer, string $cible, ?int $declencheur): array
    {
        [$traitees, $deplacees] = $this->ecrireLot(array_map(fn ($l) => array_merge($l, ['periode_cible' => $cible]), $aDeplacer));
        $recalcul = RecalculApresDeplacement::pourUnLotDePeriodes($deplacees, $declencheur);

        return ['traitees' => $traitees, 'recalcul' => $recalcul];
    }

    /**
     * Écriture commune aux déplacements explicites et à la réparation.
     * Les dossiers de TOUT le lot précèdent les évaluations, puis les notes.
     * Le contrôle optionnel du diagnostic ne doit pas effectuer d'écriture.
     */
    public function ecrireLot(array $lignes, ?\Closure $verifierDiagnostic = null): array
    {
        if ($lignes === []) {
            return [[], []];
        }
        $ids = array_values(array_unique(array_map('intval', array_column($lignes, 'evaluation_id'))));
        sort($ids, SORT_NUMERIC);
        if (count($ids) !== count($lignes)) {
            throw new \DomainException('Le lot contient des évaluations en double.');
        }
        $dossiers = ESBTPNote::whereIn('evaluation_id', $ids)->distinct()->pluck('etudiant_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        return DB::transaction(function () use ($lignes, $ids, $dossiers, $verifierDiagnostic) {
            foreach (array_chunk($dossiers, 100) as $lot) {
                if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                    throw new \DomainException('Un dossier étudiant a changé. Relancez la simulation.');
                }
            }
            $evaluations = collect();
            foreach (array_chunk($ids, 100) as $lot) {
                foreach (ESBTPEvaluation::whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get() as $evaluation) {
                    $evaluations->put((int) $evaluation->id, $evaluation);
                }
            }
            $notes = ESBTPNote::whereIn('evaluation_id', $ids);
            if ((clone $notes)->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Les dossiers du lot ont changé. Relancez la simulation.');
            }
            $parEvaluation = (clone $notes)->whereIn('etudiant_id', $dossiers)
                ->orderBy('id')->lockForUpdate()->get(['id', 'evaluation_id'])->groupBy('evaluation_id');

            // Tout valider avant la première écriture.
            foreach ($lignes as $ligne) {
                $evaluation = $evaluations->get((int) $ligne['evaluation_id']);
                if (! $evaluation
                    || (string) $evaluation->periode !== (string) $ligne['periode_actuelle']
                    || (int) $evaluation->classe_id !== (int) $ligne['classe_id']
                    || (int) $evaluation->matiere_id !== (int) $ligne['matiere_id']
                    || (int) $evaluation->annee_universitaire_id !== (int) $ligne['annee_universitaire_id']
                    || (string) $evaluation->status !== (string) $ligne['status']
                    || ($parEvaluation->get($evaluation->id)?->count() ?? 0) !== (int) $ligne['nb_notes']) {
                    throw new \DomainException('Une évaluation ou ses notes ont changé. Relancez la simulation.');
                }
                if (ESBTPEvaluation::numeroDeSemestre($ligne['periode_cible']) === null) {
                    throw new \DomainException('Période cible invalide.');
                }
            }
            if ($verifierDiagnostic !== null) {
                $verifierDiagnostic($lignes);
            }

            $traitees = [];
            $deplacees = [];
            foreach ($lignes as $ligne) {
                $evaluation = $evaluations->get((int) $ligne['evaluation_id']);
                $avant = $evaluation->periode;
                $evaluation->periode = $ligne['periode_cible'];
                if (! $evaluation->save()) {
                    throw new \RuntimeException('Déplacement de période non enregistré.');
                }
                $notesRealignees = 0;
                $noteIds = $parEvaluation->get($evaluation->id)?->pluck('id')->all() ?? [];
                foreach (array_chunk($noteIds, 100) as $lot) {
                    $notesRealignees += ESBTPNote::where('evaluation_id', $evaluation->id)->whereIn('id', $lot)
                        ->update(['semestre' => (string) ESBTPNote::semestreDepuisLaPeriode($evaluation->periode)]);
                }
                $deplacees[] = ['evaluation' => $evaluation, 'periode_avant' => $avant];
                $traitees[] = $ligne + ['periode_avant' => $avant, 'notes_realignees' => $notesRealignees];
            }

            return [$traitees, $deplacees];
        });
    }
}
