<?php

namespace App\Http\Controllers;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPLMDJury as Jury;
use App\Models\User;
use App\Services\LMD\Departements;
use App\Services\LMD\HarmonisationDocuments;
use App\Services\LMD\HarmonisationSeance as S;
use App\Services\LMD\HarmonisationTraitement;
use App\Services\LMD\PerimetreJury;
use App\Services\LMD\PreparationHarmonisation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

final class HarmonisationController extends Controller
{
    public function __construct(private S $seance, private HarmonisationDocuments $documents)
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->is_active, 403);

            return $next($request);
        });
    }

    private function droit(string $cle): bool
    {
        return auth()->user()->can('lmd.harmonisation.'.$cle);
    }

    private function verifier(Jury $jury): void
    {
        abort_unless(S::options()['active'] && S::autorise(auth()->user(), $jury), 403);
    }

    private function etatBase(Jury $jury): object
    {
        $this->verifier($jury);
        $etat = DB::table(S::TABLE)->where('jury_id', $jury->id)->first() ?? (object) ['version' => 0, 'piece' => null, 'reference' => null, 'pilote' => null, 'projection' => null, 'regles' => null];
        $etat->regles = json_decode($etat->regles ?? '[]', true) + S::DEFAUT;

        return $etat;
    }

    public function index(?Jury $jury = null)
    {
        $options = S::options();
        $base = route('harmonisation.index');
        $droits = [];
        foreach (explode(' ', 'configure rules propose enter validate override project export import identity audit issue') as $cle) {
            $droits[$cle] = $this->droit($cle);
        }
        if ($jury) {
            $this->verifier($jury);
        }
        abort_unless($options['active'] || $droits['configure'], 403);
        $jurys = [];
        $attente = null;
        if (! $jury && ($options['active'] || $droits['configure'])) {
            $query = Jury::whereNotNull('classe_id')->with(['classe.filiere', 'anneeUniversitaire'])->orderByDesc('date_jury');
            $liste = S::filtrer($query, auth()->user())->get();
            if ($options['active']) {
                $attente = $this->classesSansJury(auth()->user(), $liste);
            }
            $carte = app(Departements::class)->carte($liste);
            $totaux = DB::table(S::LIGNES)->whereIn('jury_id', $liste->modelKeys())->where('statut', '!=', 'annule')->selectRaw("jury_id,count(*) total,sum(case when statut='valide' then 1 else 0 end) valides")->groupBy('jury_id')->get()->keyBy('jury_id');
            foreach ($liste as $j) {
                $jurys[] = ['id' => $j->id, 'libelle' => $j->libelle, 'classe' => $j->classe?->name, 'annee' => $j->annee_universitaire_id, 'periode' => $j->anneeUniversitaire?->name, 'termine' => $j->isLocked() || in_array($j->status, ['clos', 'publie', 'archive'], true), 'departement' => ($carte[$j->id]['actif'] ?? false) ? $carte[$j->id]['nom'].' · '.($j->anneeUniversitaire?->name ?? $j->annee_universitaire_id) : ($j->classe?->filiere?->name ?? 'Sans filière'), 'status' => $j->status, 'semestre' => $j->semestre, 'total' => (int) ($totaux[$j->id]->total ?? 0), 'valides' => (int) ($totaux[$j->id]->valides ?? 0)];
            }
        }

        $departement = $jury ? $this->departement($jury) : null;

        return response()->view('esbtp.lmd.harmonisation.index', compact('attente', 'departement', 'jury', 'options', 'base', 'droits', 'jurys'))->header('Cache-Control', 'no-store');
    }

    /** Les membres d’un seul jury ne doivent pas découvrir les autres classes. */
    private function classesSansJury(User $user, ?Collection $visibles = null): ?array
    {
        $global = $user->can('lmd.harmonisation.all');
        if (! $global && ! $user->can('lmd.departements.view')) {
            return null;
        }
        $annee = ESBTPAnneeUniversitaire::current()->first(['id', 'name']);
        if (! $annee) {
            return null;
        }

        [$classes, $departements] = PerimetreJury::catalogue($user, [$annee->id]);
        $noms = $departements->pluck('nom', 'id');
        if ($classes->isEmpty() || (! $global && $noms->isEmpty())) {
            return null;
        }

        // Réutiliser la liste complète. En lecture restreinte, un jury masqué ne doit pas provoquer de doublon.
        $avecJury = $global && $visibles !== null
            ? $visibles->where('annee_universitaire_id', $annee->id)->pluck('classe_id')->flip()
            : Jury::where('annee_universitaire_id', $annee->id)->whereNotNull('classe_id')
                ->distinct()->pluck('classe_id')->flip();
        $groupes = $classes->filter(fn ($c) => ! $avecJury->has($c->id)
            && ($global || $noms->has($c->departement_id)))
            ->groupBy('departement_id');
        if ($groupes->isEmpty()) {
            return null;
        }

        $preparer = PerimetreJury::peutPreparer($user);

        return compact('annee', 'groupes', 'noms', 'preparer');
    }

    private function departement(Jury $jury): ?string
    {
        $dep = app(Departements::class)->carte([$jury])[$jury->id] ?? null;

        return ($dep['actif'] ?? false) ? $dep['nom'] : null;
    }

    public function options(Request $r)
    {
        $data = $r->validate(['active' => 'required|boolean', 'double' => 'required|boolean', 'pv' => 'required|boolean', 'affichage' => 'required|in:code,matricule,nom']);
        foreach (['active', 'double', 'pv'] as $k) {
            $data[$k] = $r->boolean($k);
        }
        abort_unless(SettingsHelper::setOrCreate(S::CLE, json_encode($data), 'lmd', 'json'), 422, 'Échec de la sauvegarde.');
        DB::table(S::TABLE)->update(['projection' => null, 'pilote' => null, 'version' => DB::raw('version+1')]);

        return ['message' => 'Paramètres enregistrés.'];
    }

    public function etat(Jury $jury)
    {
        $e = $this->etatBase($jury);
        $this->seance->charger($jury, $e->regles);
        $dossiers = array_values($this->seance->dossiers);
        $preparation = app(PreparationHarmonisation::class)->bilan($jury, $dossiers);
        $identite = $this->droit('identity');
        foreach (array_keys($dossiers) as $key) {
            unset($dossiers[$key]['semestres_publies']);
            if (! $identite) {
                unset($dossiers[$key]['nom'], $dossiers[$key]['matricule']);
            }
        }
        $lignes = array_values($this->seance->lignes);
        if (! $this->droit('audit') && ! $this->droit('validate') && ! $this->droit('enter')) {
            foreach ($lignes as &$l) {
                unset($l['motif'],$l['vote'],$l['auteur_id'],$l['validateur_id']);
            }
        }

        $droits = collect(['enter', 'propose', 'rules', 'identity', 'override', 'project'])
            ->mapWithKeys(fn ($key) => [$key => $this->droit($key)])->all();

        return response()->json(['jury_id' => $jury->id, 'droits' => $droits, 'preparation' => $preparation, 'dossiers' => $dossiers, 'regles' => $e->regles, 'lignes' => $lignes, 'reference' => $e->reference, 'piece' => (bool) $e->piece, 'pilote' => $e->pilote, 'version' => $e->version, 'affectations' => $this->droit('configure') ? DB::table(S::AFFECTATIONS)->where('jury_id', $jury->id)->pluck('user_id') : [], 'acteur' => auth()->id(), 'verrouille' => $jury->isLocked() || ! in_array($jury->status, ['preparation', 'en_cours'])])->header('Cache-Control', 'private, no-store');
    }

    public function piece(Jury $jury)
    {
        abort_unless($this->droit('audit'), 403);
        $piece = $this->etatBase($jury)->piece;
        abort_unless($piece, 404);

        return Storage::disk('local')->download($piece, 'pv-signe.pdf', ['Cache-Control' => 'private, no-store']);
    }

    public function export(Request $r, Jury $jury, string $format)
    {
        abort_unless(in_array($format, ['excel', 'pdf', 'annexe']), 404);
        $annexe = $format === 'annexe';
        abort_unless($this->droit($annexe ? 'audit' : 'export'), 403);
        $nom = $annexe || $r->boolean('nominatif');
        abort_if($nom && ! $this->droit('identity'), 403);
        $e = $this->etatBase($jury);
        $this->seance->charger($jury, $e->regles);
        $d = $this->seance->dossiers;
        if (! $annexe && $r->has('ids')) {
            $d = Arr::only($d, explode(',', $r->validate(['ids' => 'required|string|regex:/^\d+(,\d+)*$/'])['ids']));
        }
        $l = array_filter($this->seance->lignes, fn ($l) => isset($d[$l['etudiant_id']]) && (! $annexe || $l['statut'] === 'valide'));

        return $this->documents->exporter($jury, array_values($d), array_values($l), $e->regles, $format, $nom);
    }

    public function salle(Jury $jury)
    {
        $this->verifier($jury);
        abort_unless($this->droit('project'), 403);

        return response()->view('esbtp.lmd.harmonisation.salle', ['url' => route('harmonisation.projection', $jury)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function projection(Jury $jury)
    {
        $e = $this->etatBase($jury);
        abort_unless($this->droit('project'), 403);
        $pilote = $e->pilote && $e->projection && ! $jury->isLocked() && in_array($jury->status, ['preparation', 'en_cours'], true)
            ? ((int) $e->pilote === (int) auth()->id() ? auth()->user() : User::find($e->pilote))
            : null;
        $visible = $pilote && (S::options()['affichage'] === 'code' || ($this->droit('identity') && $pilote->can('lmd.harmonisation.identity'))) && $pilote->can('lmd.harmonisation.project') && $pilote->can('lmd.harmonisation.view') && $pilote->can('module.lmd.access') && ($pilote === auth()->user() || S::autorise($pilote, $jury));

        return response()->json(($visible ? json_decode($e->projection ?? 'null', true) : null) ?? ['mode' => 'pause', 'libelle' => $jury->libelle, 'dossiers' => [], 'ligne' => null])->header('Cache-Control', 'private, no-store');
    }

    private function piloter(Request $r, Jury $jury, $e): array
    {
        $mode = $r->validate(['mode' => 'required|in:prendre,ceder,pause,tableau,dossier,stop'])['mode'];
        $id = auth()->id();
        if ($mode === 'prendre') {
            User::lockForUpdate()->findOrFail($id);
            DB::table(S::TABLE)->where('pilote', $id)->where('jury_id', '!=', $jury->id)
                ->update(['projection' => null, 'pilote' => null, 'version' => DB::raw('version+1')]);
            abort_if($e->pilote && $e->pilote != $id && ! $this->droit('configure'), 409, 'La projection est déjà pilotée.');
        } else {
            abort_unless($e->pilote == $id, 403);
        }
        if ($mode === 'ceder') {
            $user = User::lockForUpdate()->findOrFail($r->validate(['user_id' => 'required|integer'])['user_id']);
            abort_unless($user->can('lmd.harmonisation.project') && $user->can('lmd.harmonisation.view') && $user->can('module.lmd.access') && S::autorise($user, $jury), 403);
            abort_if(DB::table(S::TABLE)->where('pilote', $user->id)->where('jury_id', '!=', $jury->id)
                ->lockForUpdate()->first(['jury_id']), 409, 'Cette personne pilote déjà une autre séance. Elle doit d’abord arrêter sa projection.');
            $id = $user->id;
        }
        $projection = null;
        if (in_array($mode, ['tableau', 'dossier'])) {
            $this->seance->charger($jury, $e->regles);
            $affichage = S::options()['affichage'];
            abort_if($affichage !== 'code' && ! $this->droit('identity'), 403);
            $ligne = null;
            if ($mode === 'dossier') {
                $l = $this->seance->lignes[$r->integer('id')] ?? null;
                abort_unless($l, 422, 'Proposition introuvable.');
                $ligne = S::publicLigne($l);
                $ids = [$l['etudiant_id']];
            } else {
                $ids = $r->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'])['ids'];
            }
            $dossiers = [];
            foreach ($ids as $k) {
                abort_unless(isset($this->seance->dossiers[$k]), 422);
                $dossiers[] = S::publicDossier($this->seance->dossiers[$k], $affichage);
            }
            $titre = implode(' · ', array_filter([$this->departement($jury), $jury->classe?->name, $jury->libelle]));
            $projection = json_encode(compact('mode', 'ligne', 'dossiers') + ['libelle' => $titre], JSON_THROW_ON_ERROR);
        }

        return ['pilote' => $mode === 'stop' ? null : $id, 'projection' => $projection];
    }

    public function modifier(Request $r, Jury $jury, HarmonisationTraitement $traitement)
    {
        $action = substr($r->route()->getName(), strlen('harmonisation.'));
        $permission = match ($action) {
            'affecter' => 'configure','regles' => 'rules','pv' => 'enter','valider' => 'validate','importer' => 'import','projeter' => 'project','emettre' => 'issue',default => 'propose'
        };
        abort_unless($this->droit($permission) || ($permission === 'propose' && $this->droit('enter')), 403);

        return DB::transaction(function () use ($r, $jury, $action, $traitement) {
            $jury = Jury::lockForUpdate()->findOrFail($jury->id);
            if (Schema::hasTable('lmd_departement_annees')) {
                DB::table('lmd_departement_annees')->where('annee', $jury->annee_universitaire_id)->sharedLock()->first();
            }
            $e = $this->etatBase($jury);
            abort_if($jury->isLocked() || ! in_array($jury->status, ['preparation', 'en_cours']), 409, 'Jury verrouillé.');
            abort_unless($r->has('version') && $r->integer('version') === (int) $e->version, 409, 'La séance a changé. Reprenez les dernières données.');
            if ($action !== 'simuler' && ($action !== 'importer' || $r->boolean('confirmer'))) {
                app(Departements::class)->figer($jury);
            }
            $maj = ['version' => $e->version + 1, 'projection' => null];
            if ($action === 'projeter') {
                $maj = $this->piloter($r, $jury, $e) + $maj;
            } elseif ($action === 'affecter') {
                $data = $r->validate(['user_id' => 'required|integer', 'retirer' => 'required|boolean']);
                $uid = (int) $data['user_id'];
                $affectation = ['jury_id' => $jury->id, 'user_id' => $uid];
                if ($r->boolean('retirer')) {
                    DB::table(S::AFFECTATIONS)->where($affectation)->delete();
                    if ($e->pilote == $uid) {
                        $maj['pilote'] = null;
                    }
                } else {
                    $user = User::findOrFail($uid);
                    abort_unless($user->is_active && $user->can('module.lmd.access') && $user->can('lmd.harmonisation.view'), 422, 'Le compte doit être actif et habilité à consulter les harmonisations LMD.');
                    DB::table(S::AFFECTATIONS)->insertOrIgnore($affectation);
                }
                $result['ids'] = [$uid];
            } elseif ($action === 'pv') {
                $maj['reference'] = $r->validate(['reference' => 'required|string|max:190', 'fichier' => 'nullable|file|mimes:pdf|max:10240'])['reference'];
                if ($r->hasFile('fichier')) {
                    $maj['piece'] = $this->documents->justificatif($jury, $r->file('fichier'));
                } elseif ($e->reference !== $maj['reference']) {
                    $maj['piece'] = null;
                }
            } elseif ($action === 'regles') {
                $maj['regles'] = json_encode($traitement->regles($r), JSON_THROW_ON_ERROR);
            } elseif ($action === 'emettre') {
                abort_if(DB::table(S::LIGNES)->where('jury_id', $jury->id)->where('statut', 'brouillon')->exists(), 422, 'Des propositions sont en attente.');

                return app(ESBTPLMDJuryController::class)->genererPv($jury);
            } else {
                $this->seance->charger($jury, $e->regles);
                $result = $traitement->traiter($r, $jury, $action, $e, $this->seance, $this->documents);
                if (isset($result['apercu'])) {
                    return $result['apercu'];
                }
            }
            DB::table(S::TABLE)->updateOrInsert(['jury_id' => $jury->id], $maj);
            DB::table('lmd_harmonisation_journal')->insert(['jury_id' => $jury->id, 'acteur' => auth()->id(), 'action' => $action, 'detail' => json_encode(Arr::except($maj, ['projection']) + ['ids' => $result['ids'] ?? [], 'mode' => $action === 'affecter' ? ($r->boolean('retirer') ? 'retrait' : 'affectation') : $r->input('mode')]), 'created_at' => now()]);

            return ['message' => 'Séance mise à jour.', 'version' => $maj['version']];
        });
    }
}
