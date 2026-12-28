<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury as Jury;
use App\Services\LMD\HarmonisationSeance as S;
use Illuminate\Support\Facades\DB;

final class SyntheseDepartements
{
    private const CRITERES = ['groupes', 'max_etudiant', 'max_matiere', 'max_matieres'];

    public function __construct(private Departements $departements) {}

    private function visibles($jurys, $user, bool $diffusion = false): array
    {
        $carte = $this->departements->carte($jurys);
        $tous = $user->can('lmd.departements.all');
        $ids = $this->departements->idsAutorises($user, 'statistiques');
        if ($diffusion) {
            $ids = array_intersect($ids, $this->departements->idsAutorises($user, 'jurys'));
        }

        return array_filter($carte, fn ($d) => $d['actif'] && ($d['id'] ? in_array($d['id'], $ids) : $tous));
    }

    public function lire($user, array $filtres): array
    {
        $jurys = S::filtrer(Jury::whereNotNull('classe_id'), $user)
            ->with(['anneeUniversitaire', 'classe.niveau', 'classe.parcours.mention.domaine'])
            ->orderByDesc('annee_universitaire_id')->orderBy('classe_id')->get();
        $carte = $this->visibles($jurys, $user);
        $choix = [];
        $selection = [];
        $lignes = [];
        foreach ($jurys as $j) {
            if (! isset($carte[$j->id])) {
                continue;
            }
            $dep = $carte[$j->id];
            $c = $j->classe;
            $p = $c?->parcours;
            $dimensions = [
                'annee' => [$j->annee_universitaire_id, $j->anneeUniversitaire?->display_name],
                'departement' => [$dep['id'] ?? 0, $dep['nom']],
                'domaine' => [$p?->mention?->domaine_id, $p?->mention?->domaine?->name],
                'mention' => [$p?->mention_id, $p?->mention?->name],
                'parcours' => [$p?->id, $p?->name],
                'niveau' => [$c?->niveau_etude_id, $c?->niveau?->name],
                'classe' => [$j->classe_id, $c?->name],
            ];
            foreach ($dimensions as $champ => [$id,$nom]) {
                $id ??= 0;
                $choix[$champ][$id] = $nom ?: 'Non renseigné';
                $selection[$champ] ??= $filtres[$champ] ?? ($champ === 'annee' ? $id : '');
                if ($selection[$champ] !== '' && (int) $selection[$champ] !== (int) $id) {
                    continue 2;
                }
            }
            $lignes[$j->id] = ['id' => $j->id, 'departement' => $dep['id'], 'classe' => $j->classe_id,
                'libelle' => ($c?->name ?? 'Classe').' · '.$j->libelle.' · '.($j->semestre ? 'S'.$j->semestre : 'Annuel'),
                'etat' => $j->libelleStatut(), 'termine' => $j->isLocked() || in_array($j->status, ['clos', 'publie', 'archive']),
                'ouvert' => ! $j->isLocked() && in_array($j->status, ['preparation', 'en_cours']),
                'nom' => $dep['nom']];
        }
        // Les identifiants étudiants restent côté serveur, y compris pour les comptes nominatifs.
        $inscrits = ESBTPLMDBulletin::query()->join('esbtp_lmd_jurys as j', function ($q) {
            $q->on('j.classe_id', '=', 'esbtp_lmd_bulletins.classe_id')
                ->on('j.annee_universitaire_id', '=', 'esbtp_lmd_bulletins.annee_universitaire_id')
                ->where(fn ($q) => $q->whereNull('j.semestre')->orWhere('j.semestre', 0)->orWhereColumn('j.semestre', 'esbtp_lmd_bulletins.semestre'))
                ->where(fn ($q) => $q->whereNull('j.parcours_id')->orWhereColumn('j.parcours_id', 'esbtp_lmd_bulletins.parcours_id'));
        })->whereIntegerInRaw('j.id', array_keys($lignes))->select('j.id', 'etudiant_id')->distinct()->toBase()->cursor();
        $groupes = [];
        $uniques = [];
        foreach ($inscrits as $b) {
            $uniques[$b->etudiant_id] = true;
            $groupes[$lignes[$b->id]['departement'] ?? 0][$b->etudiant_id] = true;
        }
        $rows = collect($lignes)->groupBy(fn ($l) => $l['departement'] ?? 0)->map(fn ($g, $id) => [
            'id' => $id, 'nom' => $g->first()['nom'], 'classes' => $g->pluck('classe')->unique()->count(),
            'etudiants' => count($groupes[$id] ?? []), 'clos' => $g->where('termine', true)->count(), 'jurys' => $g->values(),
        ])->values();
        $classes = collect($lignes)->pluck('classe')->unique()->count();
        $etudiants = count($uniques);

        return compact('choix', 'selection', 'rows', 'classes', 'etudiants');
    }

    public function diffuser($user, int $source, array $cibles, ?string $confirmation): array
    {
        return DB::transaction(function () use ($user, $source, $cibles, $confirmation) {
            abort_if(in_array($source, $cibles), 422, 'Le jury de référence ne peut pas être destinataire.');
            $ids = [$source, ...$cibles];
            $annees = Jury::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('annee_universitaire_id');
            DB::table('lmd_departement_annees')->whereIn('annee', $annees)->orderBy('annee')->lockForUpdate()->get();
            $jurys = S::filtrer(Jury::whereIn('id', $ids)->whereNotNull('classe_id'), $user)->orderBy('id')->lockForUpdate()->get();
            $carte = $this->visibles($jurys, $user, true);
            abort_unless($jurys->count() === count($ids) && count($carte) === count($ids), 403);
            abort_unless($carte[$source]['id'] && count(array_unique(array_column($carte, 'id'))) === 1 && $jurys->pluck('annee_universitaire_id')->unique()->count() === 1, 422, 'Sélectionnez un seul département et une seule année.');
            $etats = DB::table(S::TABLE)->whereIn('jury_id', $ids)->lockForUpdate()->get()->keyBy('jury_id');
            $origine = json_decode($etats[$source]->regles ?? 'null', true);
            abort_unless($origine, 422, 'Enregistrez les critères du jury de référence.');
            $proposition = array_intersect_key($origine + S::DEFAUT, array_flip(self::CRITERES));
            $apercu = [];
            $maj = [];
            foreach ($jurys as $jury) {
                $id = $jury->id;
                if ($id === $source) {
                    continue;
                }
                abort_if($jury->isLocked() || ! in_array($jury->status, ['preparation', 'en_cours']), 409, 'Un jury est clôturé.');
                $avant = json_decode($etats[$id]->regles ?? '[]', true) + S::DEFAUT;
                $apercu[] = ['id' => $id, 'jury' => $jury->libelle, 'avant' => array_intersect_key($avant, $proposition), 'version' => $etats[$id]->version ?? 0];
                $maj[$id] = ['regles' => json_encode($proposition + $avant, JSON_THROW_ON_ERROR), 'projection' => null, 'version' => ($etats[$id]->version ?? 0) + 1];
            }
            abort_if(DB::table(S::LIGNES)->whereIn('jury_id', $cibles)->where('statut', 'brouillon')->exists(), 409, 'Validez ou annulez les brouillons des destinataires avant de modifier leurs critères.');
            $signature = hash_hmac('sha256', json_encode([$user->id, $source, $carte, $etats[$source]->version, $apercu, $proposition], JSON_THROW_ON_ERROR), app('encrypter')->getKey());
            if (! $confirmation) {
                return compact('signature', 'proposition', 'apercu');
            }
            abort_unless(hash_equals($signature, $confirmation), 409, 'La séance a changé. Reprenez la comparaison.');
            $this->departements->figerCarte(array_intersect_key($carte, $maj));
            foreach ($jurys as $jury) {
                if ($jury->id === $source) {
                    continue;
                }
                DB::table(S::TABLE)->updateOrInsert(['jury_id' => $jury->id], $maj[$jury->id]);
                DB::table('lmd_harmonisation_journal')->insert(['jury_id' => $jury->id, 'acteur' => $user->id, 'action' => 'diffusion', 'detail' => json_encode(['source' => $source, 'criteres' => $proposition], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }

            return ['message' => count($maj).' jury(s) mis à jour. Les projections concernées sont en pause.'];
        });
    }
}
