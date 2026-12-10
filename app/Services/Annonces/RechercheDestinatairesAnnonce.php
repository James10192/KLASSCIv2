<?php

namespace App\Services\Annonces;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;

final class RechercheDestinatairesAnnonce
{
    public const TAILLE_PAGE = 30;
    public const MAX_SELECTION = 50;

    private function projection(): Builder
    {
        return ESBTPEtudiant::query()->select(['id', 'nom', 'prenoms', 'matricule']);
    }

    /** La sélection historique reste disponible même après changement d'année. */
    public function selection(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) =>
            (is_int($id) || is_string($id)) && filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)));
        $ids = array_slice($ids, 0, self::MAX_SELECTION);
        if ($ids === []) {
            return new Collection();
        }

        $annee = ESBTPAnneeUniversitaire::getCurrent()?->id;

        return $this->projection()->whereIn('id', $ids)
            ->withExists(['inscriptions as current_year' => fn ($q) => $annee
                ? $q->where('annee_universitaire_id', $annee) : $q->whereRaw('1 = 0')])
            ->orderBy('nom')->orderBy('prenoms')->orderBy('id')->get();
    }

    /** Même population que create/edit : une inscription pendant l'année en cours.
     * Pour le filtre classe, respecter la dernière inscription comme l'ancien picker.
     * Les caractères % et _ saisis sont littéraux, pas des jokers SQL.
     */
    public function rechercher(string $terme, ?int $classe, int $page): Paginator
    {
        $annee = ESBTPAnneeUniversitaire::getCurrent()?->id;
        $query = $this->projection();
        if (!$annee) {
            $query->whereRaw('1 = 0');
        } else {
            $query->whereHas('inscriptions', fn ($q) => $q->where('annee_universitaire_id', $annee));
            if ($classe !== null) {
                $derniereClasse = ESBTPInscription::query()->select('classe_id')
                    ->whereColumn('etudiant_id', 'esbtp_etudiants.id')
                    ->where('annee_universitaire_id', $annee)
                    ->orderByDesc('created_at')->orderByDesc('id')->limit(1);
                $query->where($derniereClasse, '=', $classe);
            }
        }

        foreach (preg_split('/\s+/u', trim($terme), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $mot).'%';
            $query->where(fn ($q) => $q->whereRaw("nom LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("prenoms LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("matricule LIKE ? ESCAPE '!'", [$like]));
        }

        return $query->orderBy('nom')->orderBy('prenoms')->orderBy('id')
            ->simplePaginate(self::TAILLE_PAGE, ['*'], 'page', $page);
    }
}
