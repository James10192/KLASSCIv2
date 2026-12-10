<?php

namespace App\Services\Annonces;

use App\Models\ESBTPAnnonce;
use App\Models\ESBTPEtudiant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AudienceAnnoncesEtudiant
{
    public function visibles(ESBTPEtudiant $etudiant): Builder
    {
        // Récupérer la classe de l'année universitaire en cours
        $classeId = $etudiant->inscriptions()
            ->anneeEnCours()
            ->latest()
            ->value('classe_id');

        // Closure qui applique les filtres d'audience (général / classe / étudiant)
        $audienceFilter = function ($query) use ($classeId, $etudiant) {
            $query->where(function($q) use ($classeId, $etudiant) {
                // Messages généraux
                $q->where('type', 'general');

                // Messages pour la classe de l'étudiant (si disponible)
                if ($classeId) {
                    $q->orWhere(function($sq) use ($classeId) {
                        $sq->where('type', 'classe')
                           ->whereHas('classes', function($cq) use ($classeId) {
                                $cq->where('esbtp_classes.id', $classeId);
                           });
                    });
                }

                // Messages spécifiques à l'étudiant
                $q->orWhere(function($sq) use ($etudiant) {
                    $sq->where('type', 'etudiant')
                       ->whereHas('etudiants', function($eq) use ($etudiant) {
                            $eq->where('esbtp_etudiants.id', $etudiant->id);
                       });
                });
            });
        };

        // Builder de base réutilisable pour pagination + comptes
        return ESBTPAnnonce::actives()
            ->tap($audienceFilter);
    }


    public function nonLues(Builder $visibles, ESBTPEtudiant $etudiant): Builder
    {
        return $visibles
            ->where(function($q) use ($etudiant) {
                // Non lu = soit pas dans esbtp_annonce_lectures (général/classe),
                //        soit pivot etudiant avec is_read=false (etudiant)
                $q->where(function($sq) use ($etudiant) {
                    $sq->whereIn('type', ['general', 'classe'])
                       ->whereDoesntHave('lectures', function($lq) use ($etudiant) {
                           $lq->where('etudiant_id', $etudiant->id);
                       });
                })->orWhere(function($sq) use ($etudiant) {
                    $sq->where('type', 'etudiant')
                       ->whereHas('etudiants', function($eq) use ($etudiant) {
                           $eq->where('esbtp_etudiants.id', $etudiant->id)
                              ->where('esbtp_annonce_etudiant.is_read', false);
                       });
                });
            });

    }

    public function enregistrer(
        ESBTPEtudiant $etudiant,
        ?Builder $visibles = null,
        ?ESBTPAnnonce $annonce = null
    ): void {
        $now = now();
        if (!$annonce || $annonce->type === 'etudiant') {
            // Le pivot personnel porte déjà l'audience; aucune sous-requête sur
            // ce même pivot dans UPDATE (MySQL/MariaDB).
            $personnelles = ESBTPAnnonce::actives()->where('type', 'etudiant')
                ->when($annonce !== null, fn ($q) => $q->whereKey($annonce->id))
                ->select('esbtp_annonces.id');

            DB::table('esbtp_annonce_etudiant')
                ->where('etudiant_id', $etudiant->id)
                ->where('is_read', false)
                ->whereIn('annonce_id', $personnelles->toBase())
                ->update(['is_read' => true, 'read_at' => $now, 'updated_at' => $now]);
        }

        if ($annonce && $annonce->type === 'etudiant') {
            return;
        }

        $collectives = ($visibles ?? $this->visibles($etudiant))
            ->whereIn('type', ['general', 'classe'])
            ->when($annonce !== null, fn ($q) => $q->whereKey($annonce->id))
            ->whereDoesntHave('lectures', fn ($q) => $q->where('etudiant_id', $etudiant->id))
            ->select('esbtp_annonces.id')
            ->selectRaw('?, ?, ?, ?', [$etudiant->id, $now, $now, $now]);

        // La contrainte unique annonce/étudiant absorbe une lecture concurrente
        // sans écraser son horodatage. Les identifiants viennent de la base.
        DB::table('esbtp_annonce_lectures')->insertOrIgnoreUsing(
            ['annonce_id', 'etudiant_id', 'read_at', 'created_at', 'updated_at'],
            $collectives->toBase()
        );
    }

}
