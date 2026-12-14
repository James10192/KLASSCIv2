<?php

namespace App\Domain\Notes;

use App\Domain\Academique\CoherenceSystemeAcademique;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPNote;
use Illuminate\Support\Facades\DB;

/**
 * Rebasculer une evaluation vers la matiere du bon systeme academique : la
 * reparation d'une fuite de selecteur (une ECUE LMD evaluee dans une classe
 * BTS, ou l'inverse). Le mouvement n'est autorise que s'il RETABLIT la
 * coherence, jamais s'il la rompt.
 *
 * Partage par la CLI (`POST /api/cli/evaluations/{id}/matiere`) et par Nanan
 * (`proposer_changement_matiere_evaluation`).
 */
final class RebasculeDeMatiere
{
    /**
     * Pourquoi le mouvement est refuse, ou null s'il retablit la coherence.
     */
    public function refus(ESBTPEvaluation $evaluation, ESBTPMatiere $cible): ?string
    {
        // Une evaluation deja sur une matiere de son systeme n'a rien a
        // reparer : la deplacer vers une autre matiere du meme systeme (Maths →
        // Physique, hors maquette eventuellement) n'est pas une reparation de
        // fuite, c'est une modification que seul l'ecran de l'evaluation porte.
        if (CoherenceSystemeAcademique::estCoherente($evaluation->classe?->systeme_academique, $evaluation->matiere?->unite_enseignement_id)) {
            return 'Refus : cette evaluation est deja sur une matiere de son systeme : passez par l\'ecran de l\'evaluation.';
        }

        if (CoherenceSystemeAcademique::estCoherente($evaluation->classe?->systeme_academique, $cible->unite_enseignement_id)) {
            return null;
        }

        $classeEstLmd = CoherenceSystemeAcademique::classeEstLmd($evaluation->classe?->systeme_academique);
        $cibleEstEcue = CoherenceSystemeAcademique::matiereEstEcue($cible->unite_enseignement_id);

        return 'Refus : la matiere cible ne correspond pas au systeme de la classe. '
            .'Classe '.($classeEstLmd ? 'LMD' : 'BTS').', matiere cible '
            .($cibleEstEcue ? 'ECUE LMD' : 'BTS').'.';
    }

    /**
     * Deplace l'evaluation et la copie denormalisee de ses notes, puis
     * recalcule les deux cotes (piege #7). Le recalcul est hors transaction :
     * le deplacement reste acquis meme si un recalcul echoue.
     *
     * @return array{avant: array{matiere_id: ?int, matiere: ?string}, notes: int, recalcul: array<string,mixed>}
     */
    public function appliquer(ESBTPEvaluation $evaluation, ESBTPMatiere $cible, ?int $declencheur, bool $reparationSeulement = false, ?int $notesAttendues = null): array
    {
        $dossiers = ESBTPNote::where('evaluation_id', $evaluation->id)
            ->distinct()->pluck('etudiant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        [$courante, $avant, $coordonneesAvant, $notes] = DB::transaction(function () use ($evaluation, $cible, $dossiers, $reparationSeulement, $notesAttendues) {
            foreach (array_chunk($dossiers, 100) as $lot) {
                if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                    throw new \DomainException('Un dossier étudiant a changé. Actualisez avant le déplacement.');
                }
            }
            $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
            if (! $courante) {
                throw new \DomainException('Cette évaluation n’est plus disponible.');
            }
            foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'status'] as $champ) {
                if ((string) $courante->{$champ} !== (string) $evaluation->{$champ}) {
                    throw new \DomainException('L’évaluation a changé. Actualisez avant le déplacement.');
                }
            }

            $destination = ESBTPMatiere::query()->sharedLock()->find($cible->getKey());
            if (! $destination) {
                throw new \DomainException('La matière cible n’est plus disponible.');
            }
            if ($reparationSeulement && ($refus = $this->refus($courante, $destination))) {
                throw new \DomainException($refus);
            }
            $lignes = ESBTPNote::where('evaluation_id', $courante->id);
            // Lecture courante ; ne jamais étendre tardivement le périmètre.
            if ((clone $lignes)->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Les dossiers de cette évaluation ont changé. Actualisez avant le déplacement.');
            }
            $ids = (clone $lignes)->whereIn('etudiant_id', $dossiers)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $notes = count($ids);
            if ($notesAttendues !== null && $notes !== $notesAttendues) {
                throw new \DomainException('Le nombre de notes a changé depuis la proposition.');
            }

            $avant = ['matiere_id' => $courante->matiere_id, 'matiere' => $courante->matiere?->name];
            $coordonneesAvant = [
                'classe_id' => $courante->classe_id,
                'matiere_id' => $courante->matiere_id,
                'periode' => $courante->periode,
                'annee_universitaire_id' => $courante->annee_universitaire_id,
            ];
            $courante->matiere_id = $destination->id;
            if (! $courante->save()) {
                throw new \RuntimeException('Déplacement non enregistré.');
            }
            // Propager uniquement les lignes effectivement relues sous verrou.
            foreach (array_chunk($ids, 100) as $lot) {
                (clone $lignes)->whereIn('id', $lot)->whereIn('etudiant_id', $dossiers)
                    ->update(['matiere_id' => $destination->id]);
            }

            return [$courante, $avant, $coordonneesAvant, $notes];
        });

        $evaluation->setRawAttributes($courante->getAttributes(), true);
        $evaluation->unsetRelation('matiere');
        $recalcul = RecalculApresDeplacement::pour($courante, $coordonneesAvant, $declencheur);

        return ['avant' => $avant, 'notes' => $notes, 'recalcul' => $recalcul];
    }
}
