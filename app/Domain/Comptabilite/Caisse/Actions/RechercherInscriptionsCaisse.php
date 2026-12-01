<?php

namespace App\Domain\Comptabilite\Caisse\Actions;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use Illuminate\Support\Collection;

final class RechercherInscriptionsCaisse
{
    public function executer(string $q, ?int $filiereId, ?int $niveauId, bool $anciennes): Collection
    {
        $annee = ESBTPAnneeUniversitaire::where('is_current', true)->first(['id']);

        $query = ESBTPInscription::query()
            ->select(['id', 'etudiant_id', 'filiere_id', 'niveau_id', 'classe_id', 'annee_universitaire_id'])
            ->with([
                'etudiant:id,user_id,nom,prenoms,matricule',
                'etudiant.user:id,name',
                'filiere:id,name',
                'niveauEtude:id,name',
                'classe' => fn ($q) => $q->without(['filiere', 'niveau', 'annee'])->select('id', 'name'),
                'anneeUniversitaire:id,name',
            ])
            // Une année achevée peut porter des frais impayés : l'état
            // « terminée » ne doit pas effacer sa dette de la recherche.
            // En revanche, une inscription annulée ne doit pas être encaissée.
            ->when($anciennes,
                fn ($q) => $q->whereNotIn('status', ESBTPInscription::STATUTS_ANNULES),
                fn ($q) => $q->whereIn('status', ['active', 'en_attente'])
            )
            ->when($annee && ! $anciennes, fn ($q) => $q->where('annee_universitaire_id', $annee->id))
            ->when($annee && $anciennes, fn ($q) => $q->where('annee_universitaire_id', '!=', $annee->id))
            ->when($filiereId, fn ($q) => $q->where('filiere_id', $filiereId))
            ->when($niveauId, fn ($q) => $q->where('niveau_id', $niveauId));

        if ($q !== '') {
            $termes = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $query->whereHas('etudiant', function ($etudiant) use ($termes) {
                foreach ($termes as $terme) {
                    $etudiant->where(function ($champ) use ($terme) {
                        $champ->where('nom', 'like', "%{$terme}%")
                            ->orWhere('prenoms', 'like', "%{$terme}%")
                            ->orWhere('matricule', 'like', "%{$terme}%")
                            ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$terme}%")
                                ->orWhere('email', 'like', "%{$terme}%"));
                    });
                }
            });
        }

        // Ordre alphabétique : nom, puis prénoms.
        $results = $query
            ->orderBy(ESBTPEtudiant::select('nom')->whereColumn('esbtp_etudiants.id', 'esbtp_inscriptions.etudiant_id'))
            ->orderBy(ESBTPEtudiant::select('prenoms')->whereColumn('esbtp_etudiants.id', 'esbtp_inscriptions.etudiant_id'))
            ->limit(40)
            ->get()
            ->map(function (ESBTPInscription $inscription) {
                $etudiant = $inscription->etudiant;

                return [
                    'id' => $inscription->id,
                    'etudiant_id' => $inscription->etudiant_id,
                    'matricule' => $etudiant->matricule ?? '',
                    'nom' => trim(($etudiant->nom ?? '').' '.($etudiant->prenoms ?? '')) ?: ($etudiant->user->name ?? ''),
                    'filiere' => $inscription->filiere->name ?? '—',
                    'niveau' => $inscription->niveauEtude->name ?? '—',
                    'classe' => $inscription->classe->name ?? '—',
                    'annee' => $inscription->anneeUniversitaire?->name ?? '—',
                ];
            })
            ->values();

        return $results;
    }

}
