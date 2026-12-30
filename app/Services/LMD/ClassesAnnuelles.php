<?php

namespace App\Services\LMD;

use App\Models\ESBTPClasse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Projection en lecture seule. L'année de la fiche classe ne change jamais. */
final class ClassesAnnuelles
{
    /** Contrôle une fiche source ou sa projection, y compris après le retrait du dernier inscrit. */
    public static function correspond(ESBTPClasse $classe, int $annee): bool
    {
        $origine = $classe->annee_origine_id ?? $classe->annee_universitaire_id;

        return (int) $origine === $annee || self::effectifs([$annee], [$classe->id])->has($classe->id);
    }

    public static function catalogue(iterable $annees, ?array $ids = null, bool $suivi = false): Collection
    {
        $annees = collect($annees)->map(fn ($id) => (int) $id)->unique()->all();
        if (! $annees || $ids === []) {
            return new Collection;
        }

        $effectifs = self::effectifs($annees, $ids);
        $classes = ESBTPClasse::lmd()->without(['filiere', 'niveau', 'annee'])
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->where(fn ($q) => $q->whereIn('annee_universitaire_id', $annees)->orWhereIn('id', $effectifs->keys()))
            ->with(['parcours:id,name,mention_id', 'parcours.mention:id,name,domaine_id', 'parcours.mention.domaine:id,name'])
            ->orderBy('name')->orderBy('id')
            ->get($suivi ? ['*'] : ['id', 'name', 'annee_universitaire_id', 'parcours_id']);

        $resultat = new Collection;
        foreach ($classes as $classe) {
            $origine = (int) $classe->annee_universitaire_id;
            $classe->makeHidden(['effectif_interannuel', 'annee_origine_id']);
            $classe->annee_origine_id = $origine;
            $classe->effectif_interannuel = 0;
            if (in_array($origine, $annees, true)) {
                $resultat->push($classe);
            }
            foreach ($effectifs->get($classe->id, []) as $ligne) {
                $projection = clone $classe;
                $projection->annee_universitaire_id = (int) $ligne->annee_universitaire_id;
                $projection->effectif_interannuel = (int) $ligne->effectif;
                $resultat->push($projection);
            }
        }

        return $resultat;
    }

    /** Une agrégation pour toutes les années, aucune donnée nominative. */
    private static function effectifs(array $annees, ?array $ids): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('esbtp_inscriptions')) {
            return collect();
        }

        $q = DB::table('esbtp_inscriptions as i')
            ->join('esbtp_classes as c', 'c.id', '=', 'i.classe_id')
            ->where('c.systeme_academique', 'LMD')->whereNull('c.deleted_at')
            ->whereColumn('c.annee_universitaire_id', '<>', 'i.annee_universitaire_id')
            ->whereIn('i.annee_universitaire_id', $annees)
            ->when($ids !== null, fn ($q) => $q->whereIn('i.classe_id', $ids))
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->join('esbtp_etudiants as e', 'e.id', '=', 'i.etudiant_id')->whereNull('e.deleted_at');

        return $q->selectRaw('i.classe_id, i.annee_universitaire_id, COUNT(DISTINCT i.etudiant_id) as effectif')
            ->groupBy('i.classe_id', 'i.annee_universitaire_id')->get()->groupBy('classe_id');
    }
}
