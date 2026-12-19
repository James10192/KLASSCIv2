<?php

namespace App\Domain\Diplomes;

use App\Models\ESBTPInscription;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Les résultats sont indicatifs. Seule la décision saisie par la scolarité est imprimée. */
final class CandidatsJury
{
    public static function inscriptions(SessionJury $session): Builder
    {
        return ESBTPInscription::query()->occupeUnePlace($session->annee_universitaire_id)
            ->where('classe_id', $session->classe_id);
    }

    private function requete(SessionJury $session)
    {
        $query = DB::table('esbtp_etudiants as e')->whereNull('e.deleted_at')
            ->select(['e.id', 'e.nom', 'e.prenoms', 'e.matricule', 'd.id as dossier_id', 'd.decision', 'd.mention'])
            ->orderBy('e.nom')->orderBy('e.prenoms')->orderBy('e.id');
        $query->leftJoin('diplome_dossiers as d', function ($join) use ($session) {
            $join->on('d.etudiant_id', '=', 'e.id')->where('d.session_id', $session->id)
                ->where('d.instance', ModeleDiplome::instance());
        });

        return $session->classe_id
            ? $query->whereIn('e.id', self::inscriptions($session)->select('etudiant_id'))
            : $query->whereNotNull('d.id');
    }

    public function page(SessionJury $session)
    {
        $page = $this->requete($session)->simplePaginate(25)->withQueryString();
        $page->setCollection($this->lignes($session, $page->getCollection()));

        return $page;
    }

    public function impression(SessionJury $session): \Generator
    {
        foreach ($this->requete($session)->lazy(100)->chunk(100) as $lot) {
            yield from $this->lignes($session, $lot->collect());
        }
    }

    private function lignes(SessionJury $session, Collection $eleves): Collection
    {
        $resultats = collect();
        if ($eleves->isNotEmpty() && $session->classe_id) {
            $lmd = $session->classe->systeme_academique === 'LMD';
            $periode = $lmd ? 'semestre' : 'periode';
            $resultats = DB::table($lmd ? 'esbtp_lmd_bulletins' : 'esbtp_bulletins')
                ->where('classe_id', $session->classe_id)
                ->where('annee_universitaire_id', $session->annee_universitaire_id)
                ->whereIn('etudiant_id', $eleves->pluck('id'))
                ->whereNull($lmd ? 'deleted_at' : 'archived_at')
                ->whereNotNull('moyenne_generale')->orderBy($periode)
                ->get(['etudiant_id', $periode.' as periode', 'moyenne_generale'])->groupBy('etudiant_id');
        }

        return $eleves->map(function ($eleve) use ($resultats) {
            $scores = $resultats->get($eleve->id, collect())->map(function ($bulletin) {
                $periode = $bulletin->periode === 'annuel' ? 'Année' : 'S'.str_replace('semestre', '', (string) $bulletin->periode);

                return $periode.' '.number_format((float) $bulletin->moyenne_generale, 2, ',', '');
            });

            return [
                'nom' => $eleve->nom, 'prenoms' => $eleve->prenoms, 'matricule' => $eleve->matricule,
                'moyenne' => $scores->implode(' · ') ?: '—',
                'decision' => DossierDiplome::DECISIONS[$eleve->decision] ?? '',
                'mention' => $eleve->mention ?? '',
                'dossier_id' => $eleve->dossier_id,
            ];
        })->values();
    }
}
