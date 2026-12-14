<?php

namespace App\Domain\Bulletins\Taches;

use App\Models\ESBTPClasse;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crée une tâche, ou rend celle qui tourne déjà pour la même demande.
 *
 * Un double clic, un second onglet ou une collègue qui lance la même chose ne
 * produisent pas deux fois soixante-dix bulletins en parallèle (deux
 * générations concurrentes écriraient les mêmes lignes) : le même travail sur
 * le même périmètre, quel qu'en soit le demandeur, retrouve la tâche en cours.
 * La seconde personne y est abonnée et sera prévenue elle aussi.
 */
class LancementTachesBulletins
{
    /** @param array<int, int> $etudiantIds */
    public function generation(
        User $demandeur,
        ESBTPClasse $classe,
        int $anneeId,
        string $periode,
        array $etudiantIds,
        bool $recalculer,
        ?string $raisonIncomplete,
        string $domaine = 'bts',
        ?array $reference = null,
    ): BulletinTache {
        abort_if($reference !== null && ($domaine !== BulletinTache::DOMAINE_LMD || $raisonIncomplete !== null), 422);
        if ($domaine === BulletinTache::DOMAINE_LMD) {
            // Deux lancements concurrents pour une même classe ne peuvent pas
            // créer deux tâches incompatibles, même avant la première tranche.
            return DB::transaction(function () use ($demandeur, $classe, $anneeId, $periode, $etudiantIds, $recalculer, $raisonIncomplete, $domaine, $reference) {
                ESBTPClasse::query()->whereKey($classe->id)->lockForUpdate()->firstOrFail();
                return $this->creerGeneration($demandeur, $classe, $anneeId, $periode, $etudiantIds, $recalculer, $raisonIncomplete, $domaine, $reference);
            });
        }
        return $this->creerGeneration($demandeur, $classe, $anneeId, $periode, $etudiantIds, $recalculer, $raisonIncomplete, $domaine, $reference);
    }

    private function creerGeneration(User $demandeur, ESBTPClasse $classe, int $anneeId, string $periode, array $etudiantIds,
        bool $recalculer, ?string $raisonIncomplete, string $domaine, ?array $reference): BulletinTache
    {
        $existante = $this->enCours(BulletinTache::TYPE_GENERATION, $classe->id, $anneeId, $periode);
        if ($existante !== null) {
            $ancienneReference = $existante->parametre('reference');
            abort_if(! $this->memeReference($ancienneReference, $reference)
                || ($reference !== null && $existante->elements !== array_values(array_map('intval', $etudiantIds))),
                409, 'Une génération avec une autre référence ou cohorte est déjà en cours.');
            $existante->abonner($demandeur->id);

            return $existante;
        }

        return BulletinTache::create([
            'type' => BulletinTache::TYPE_GENERATION,
            'user_id' => $demandeur->id,
            'classe_id' => $classe->id,
            'annee_universitaire_id' => $anneeId,
            'periode' => $periode,
            'statut' => BulletinTache::EN_ATTENTE,
            'parametres' => [
                'classe_nom' => $classe->name,
                'recalculer' => $recalculer,
                'incomplete_reason' => $raisonIncomplete,
                'domaine' => $domaine,
                'reference' => $reference,
            ],
            'elements' => array_values(array_map('intval', $etudiantIds)),
            'total' => count($etudiantIds),
        ]);
    }

    /** Comparaison stricte des valeurs, indépendante de l'ordre des clés JSON (MySQL/MariaDB). */
    private function memeReference(mixed $ancienne, ?array $nouvelle): bool
    {
        if ($ancienne === null || $nouvelle === null) {
            return $ancienne === $nouvelle;
        }
        if (! is_array($ancienne)) {
            return false;
        }
        ksort($ancienne);
        ksort($nouvelle);

        return $ancienne === $nouvelle;
    }

    /**
     * @param  array<int, int>  $bulletinIds
     * @param  array<string, mixed>  $contexte  entête, absents et filtres de la liste
     */
    public function export(User $demandeur, string $mode, array $bulletinIds, array $contexte, string $domaine = 'bts'): BulletinTache
    {
        if (! in_array($domaine, ['bts', BulletinTache::DOMAINE_LMD], true)) {
            throw new \InvalidArgumentException('Domaine de bulletin non pris en charge.');
        }
        $filtres = $contexte['filtres'] ?? [];
        $classeId = isset($filtres['classe_id']) ? (int) $filtres['classe_id'] : null;
        $anneeId = isset($filtres['annee_universitaire_id']) ? (int) $filtres['annee_universitaire_id'] : null;
        $periode = $domaine === BulletinTache::DOMAINE_LMD
            ? (isset($filtres['semestre']) ? (string) $filtres['semestre'] : null)
            : ($filtres['periode_id'] ?? null);

        // Deux exports de listes différentes ne se gênent pas (dossiers
        // séparés) : seul le même document est partagé.
        $existante = $this->enCours(BulletinTache::TYPE_EXPORT, $classeId, $anneeId, $periode);
        if ($existante !== null && $existante->parametre('domaine', 'bts') === $domaine
            && ($domaine !== BulletinTache::DOMAINE_LMD || (int) $existante->user_id === (int) $demandeur->id)
            && $existante->parametre('mode') === $mode
            && $existante->elements === array_values(array_map('intval', $bulletinIds))) {
            $existante->abonner($demandeur->id);

            return $existante;
        }

        return BulletinTache::create([
            'type' => BulletinTache::TYPE_EXPORT,
            'user_id' => $demandeur->id,
            'classe_id' => $classeId,
            'annee_universitaire_id' => $anneeId,
            'periode' => $periode,
            'statut' => BulletinTache::EN_ATTENTE,
            'parametres' => [
                'mode' => $mode,
                'domaine' => $domaine,
                'classe_nom' => $contexte['entete']['classe'] ?? null,
                'entete' => $contexte['entete'] ?? [],
                'ungenerated_ids' => $contexte['ungenerated_ids'] ?? [],
                'filtres' => $filtres,
            ],
            'elements' => array_values(array_map('intval', $bulletinIds)),
            'total' => count($bulletinIds),
        ]);
    }

    private function enCours(string $type, ?int $classeId, ?int $anneeId, ?string $periode): ?BulletinTache
    {
        return BulletinTache::actives()
            ->where('type', $type)
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeId)
            ->where('periode', $periode)
            ->latest('id')
            ->first();
    }
}
