<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDBulletin;
use App\Services\JuryDeliberationService;
use App\Services\LMD\HarmonisationSeance as S;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class HarmonisationTraitement
{
    public function regles(Request $r): array
    {
        $regles = $r->validate([
            'regles' => 'required|array:groupes,mapping,max_etudiant,max_matiere,max_matieres',
            'regles.groupes' => 'present|array|max:30', 'regles.groupes.*' => 'array|min:1|max:30',
            'regles.groupes.*.*' => 'array:champ,operateur,valeur',
            'regles.groupes.*.*.champ' => 'required|in:moyenne,credits,ue_manquantes,eliminatoire',
            'regles.groupes.*.*.operateur' => 'required|in:>=,<=,=',
            'regles.groupes.*.*.valeur' => 'required|numeric|min:0|decimal:0,2',
            'regles.max_etudiant' => 'nullable|numeric|min:0|decimal:0,2', 'regles.max_matiere' => 'nullable|numeric|min:0|decimal:0,2', 'regles.max_matieres' => 'nullable|integer|min:0',
            'regles.mapping' => 'required|array:td,cm,tp', 'regles.mapping.*' => 'array|max:30', 'regles.mapping.*.*' => 'required|string|max:60|distinct:ignore_case',
        ])['regles'];

        foreach ($regles['groupes'] as $groupe) {
            foreach ($groupe as $condition) {
                abort_if($condition['champ'] === 'eliminatoire' && ! in_array((float) $condition['valeur'], [0.0, 1.0], true), 422, 'Pour une note éliminatoire, indiquez 0 ou 1.');
            }
        }

        return $regles + S::DEFAUT;
    }

    public function traiter(Request $r, $jury, string $action, $e, S $s, HarmonisationDocuments $documents): array
    {
        $groupes = [];
        foreach ($s->lignes as $l) {
            if ($l['statut'] === 'brouillon') {
                $groupes[$l['etudiant_id']][] = $l;
            }
        }
        if (in_array($action, ['valider', 'annuler'])) {
            $ids = $r->validate(['ids' => 'required|array|min:1|max:5000', 'ids.*' => 'integer|distinct'])['ids'];
            $selection = Arr::only($s->lignes, $ids);
            abort_if(count($selection) !== count($ids) || array_diff(array_column($selection, 'statut'), ['brouillon']), 409, 'Sélection obsolète.');
            $query = DB::table(S::LIGNES)->where('jury_id', $jury->id)->whereIn('id', $ids)->where('statut', 'brouillon');
            if ($action === 'annuler') {
                foreach ($selection as $l) {
                    abort_unless($l['auteur_id'] == auth()->id() || auth()->user()->can('lmd.harmonisation.enter'), 403);
                }
                $query->update(['statut' => 'annule', 'updated_at' => now()]);

                return compact('ids');
            }
            $opts = S::options();
            abort_if($jury->semestre && $opts['pv'] && (! $e->piece || ! $e->reference), 422, 'Joignez le PV signé et sa référence.');
            abort_if(! $jury->semestre && ! app(JuryDeliberationService::class)->verifierQuorum($jury)['ok'], 422, 'Quorum du jury annuel non atteint.');
            $etudiants = array_values(array_unique(array_column($selection, 'etudiant_id')));
            $anciennes = $query->pluck('regles', 'id');
            $rejouees = [];
            foreach ($selection as $l) {
                $id = $l['etudiant_id'];
                abort_if($opts['double'] && auth()->id() == $l['auteur_id'], 403, 'Une autre personne doit valider cette saisie.');
                abort_if($l['derogation'] && count($etudiants) > 1, 422, 'Examinez la dérogation séparément.');
                abort_if(json_decode($anciennes[$l['id']], true) != $e->regles, 409, 'Critères modifiés. Annulez puis reformulez les propositions concernées.');
                $nouvelle = $s->preparer($jury, $l, $e->regles, $rejouees[$id] ?? []);
                abort_if($nouvelle['resultat'] != $l['resultat'], 409, 'Simulation modifiée. Réexaminez le dossier avant validation.');
                $rejouees[$id][] = $nouvelle;
            }
            foreach ($etudiants as $id) {
                abort_if(count($rejouees[$id]) !== count($groupes[$id]), 422, 'Cochez toutes les propositions liées au même étudiant.');
            }
            $query->update(['statut' => 'valide', 'validateur_id' => auth()->id(), 'updated_at' => now()]);
            $bulletins = ESBTPLMDBulletin::query()->forJury($jury)->whereIn('etudiant_id', $etudiants)
                ->with(['resultatsUEs', 'resultatsECUEs'])->orderBy('id')->lockForUpdate()->get();
            foreach ($bulletins as $b) {
                DB::table('lmd_harmonisation_journal')->insert(['jury_id' => $jury->id, 'acteur' => auth()->id(), 'action' => 'bulletin_avant', 'detail' => json_encode(['bulletin' => $b->getAttributes(), 'ue' => $b->resultatsUEs->map->getAttributes(), 'ecue' => $b->resultatsECUEs->map->getAttributes(), 'ids' => $ids, 'pv' => $e->reference, 'piece' => $e->piece], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            }
            $s->appliquer($jury, $etudiants);
            if (! $jury->semestre) {
                foreach (collect($selection)->groupBy('semestre') as $semestre => $lignes) {
                    ESBTPLMDBulletin::query()->forJury($jury)->where('semestre', $semestre)
                        ->whereIn('etudiant_id', $lignes->pluck('etudiant_id'))->update(['rectification_jury_at' => now()]);
                }
            }

            return compact('ids');
        }
        if ($action === 'importer') {
            $r->validate(['fichier' => 'required|file|mimes:xlsx|max:10240', 'confirmer' => 'required|boolean']);
            $rows = $documents->importer($jury, $r->file('fichier'), array_values($s->dossiers), auth()->user()->can('lmd.harmonisation.identity'), $e->regles);
            $cle = 'harmonisation.'.$jury->id.'.'.auth()->id();
            $empreinte = hash_file('sha256', $r->file('fichier')->path()).':'.$e->version;
            if ($r->boolean('confirmer')) {
                abort_unless($r->session()->get($cle) === $empreinte, 409, 'Prévisualisez ce fichier avant confirmation.');
            }
        } else {
            $rows = [$r->validate(['ligne' => 'required|array'])['ligne']];
        }
        $apercu = $inserts = [];
        foreach ($rows as $row) {
            $id = (int) ($row['etudiant_id'] ?? 0);
            $l = $s->preparer($jury, $row, $e->regles, $groupes[$id] ?? []);
            if ($action === 'simuler') {
                return ['apercu' => ['resultat' => $l['resultat']]];
            }
            abort_unless(mb_strlen(trim((string) $l['motif'])) >= 5, 422, 'Motif requis (5 caractères minimum).');
            $apercu[] = $l;
            $groupes[$id][] = $l;
            $inserts[] = Arr::only($l, ['etudiant_id', 'semestre', 'matiere_id', 'evaluation_id', 'composante', 'points']) + [
                'jury_id' => $jury->id, 'classe_id' => $jury->classe_id, 'annee_universitaire_id' => $jury->annee_universitaire_id,
                'auteur_id' => auth()->id(), 'statut' => 'brouillon', 'created_at' => now(), 'updated_at' => now(),
                'ligne' => json_encode(Arr::except($l, 'resultat'), JSON_THROW_ON_ERROR), 'resultat' => json_encode($l['resultat'], JSON_THROW_ON_ERROR), 'regles' => json_encode($e->regles, JSON_THROW_ON_ERROR)];
        }
        if ($action === 'importer' && ! $r->boolean('confirmer')) {
            $r->session()->put($cle, $empreinte);

            return ['apercu' => ['lignes' => $apercu]];
        }
        foreach (array_chunk($inserts, 100) as $lot) {
            DB::table(S::LIGNES)->insert($lot);
        }

        return ['ids' => array_column($inserts, 'etudiant_id')];
    }
}
