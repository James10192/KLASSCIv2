<?php

namespace App\Http\Controllers;

use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPLMDDomaine as Domaine;
use App\Models\ESBTPLMDJury as Jury;
use App\Models\User;
use App\Services\LMD\Departements;
use App\Services\LMD\PerimetreJury;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DepartementsLmdController extends Controller
{
    public function __construct(private Departements $service)
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->is_active, 403);

            return $next($request)->header('Cache-Control', 'private, no-store');
        });
    }

    public function index(Request $r)
    {
        return view('esbtp.lmd.departements.index', ['etat' => $this->etat($r)]);
    }

    public function personnes(Request $r)
    {
        $q = $r->validate(['q' => 'required|string|min:2|max:80'], [], ['q' => 'recherche de responsable'])['q'];

        return User::where('is_active', true)->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
            ->orderBy('name')->limit(25)->get(['id', 'name as nom']);
    }

    private function origines(): array
    {
        $liste = [];
        foreach (['esbtp_departments' => 'Département ESBTP', 'departments' => 'Département', 'ufrs' => 'UFR'] as $table => $type) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach (DB::table($table)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']) as $row) {
                $liste[] = ['id' => $table.':'.$row->id, 'nom' => $row->name.' · '.$type];
            }
        }

        return $liste;
    }

    public function etat(Request $r): array
    {
        [$etat, $classes] = $this->organisation($r);
        if ($etat['droits']['manage']) {
            $etat['diagnostic'] = $this->diagnosticInscriptions($classes, $etat['annees']);
        }
        $etat['preparations'] = [];
        if ($etat['actif'] && PerimetreJury::peutPreparer($r->user())) {
            $autorises = $this->service->idsAutorises($r->user(), 'jurys');
            foreach ($etat['departements'] as $departement) {
                $id = $departement['id'];
                if (in_array($id, $autorises, true)) {
                    $etat['preparations'][$id] = route('esbtp.lmd.jurys.index', [
                        'annee_universitaire_id' => $etat['annee'], 'departement_id' => $id, 'nouveau' => 1,
                    ]);
                }
            }
        }

        return $etat;
    }

    /** Les effectifs portent sur les classes autorisées, sans charger les dossiers individuels. */
    private function diagnosticInscriptions(iterable $classes, array $annees): array
    {
        $libelles = array_column($annees, 'nom', 'id');
        $lignes = [];
        $total = 0;
        foreach ($classes as $classe) {
            $effectif = (int) $classe->effectif_interannuel;
            if ($effectif < 1) {
                continue;
            }
            $total += $effectif;
            $lignes[] = [
                'id' => $classe->id,
                'nom' => $classe->name,
                'parcours' => $classe->parcours?->name ?? 'Parcours non renseigné',
                'origine' => $libelles[$classe->annee_origine_id] ?? 'Année non disponible',
                'effectif' => $effectif,
            ];
        }

        return ['total' => $total, 'classes' => $lignes];
    }

    /** Les classes chargées pour l’arbre servent aussi au calcul de l’aperçu sous verrou. */
    private function organisation(Request $r): array
    {
        $user = $r->user();
        $droits = ['manage' => $user->can('lmd.departements.manage'), 'assign' => $user->can('lmd.departements.assign')];
        $edition = $droits['manage'] || $droits['assign'];
        $liste = Annee::orderByDesc('is_current')->orderByDesc('start_date')->orderBy('id')
            ->get(['id', 'name as nom', 'start_date']);
        $occurrences = $liste->countBy('nom');
        $annees = $liste->map(function ($a) use ($occurrences) {
            $nom = $a->nom;
            if ($occurrences[$nom] > 1) {
                $nom .= $a->start_date ? ' · début le '.$a->start_date->format('d/m/Y') : ' · début non renseigné';
                $nom .= ' (n° '.$a->id.')';
            }

            return ['id' => $a->id, 'nom' => $nom];
        })->all();
        $annee = $r->integer('annee') ?: ($annees[0]['id'] ?? null);
        abort_if($annee && ! in_array($annee, array_column($annees, 'id')), 404);
        $cfg = DB::table('lmd_departement_annees')->where('annee', $annee)->first();
        $version = (int) ($cfg->version ?? 0);
        $actif = (bool) ($cfg->actif ?? false);
        $departements = $this->service->definitions([$annee]);
        $classes = $this->service->classes([$annee]);
        $carte = $this->service->affectations($classes, $departements);
        if (! $edition) {
            $ids = [];
            foreach (Departements::USAGES as $usage) {
                $ids = array_merge($ids, $this->service->idsAutorises($user, $usage));
            }
            $departements = array_values(array_filter($departements, fn ($d) => in_array($d['id'], $ids, true)));
            $carte = array_filter($carte, fn ($d) => in_array($d['id'], $ids, true));
            $classes = $classes->whereIn('id', array_keys($carte));
        }
        $responsables = $edition ? DB::table('lmd_departement_responsables as r')->join('users as u', 'u.id', '=', 'r.user_id')
            ->whereIn('r.departement_id', array_column($departements, 'id'))->orderBy('r.user_id')
            ->get(['r.departement_id', 'r.user_id as id', 'u.name as nom', 'r.usages'])->groupBy('departement_id') : collect();
        foreach ($departements as &$d) {
            unset($d['annee']);
            if (! $edition) {
                $d['regles'] = [];
                $d['origine'] = null;
            }
            $d['responsables'] = $responsables->get($d['id'], collect())->map(fn ($u) => ['id' => $u->id, 'nom' => $u->nom, 'usages' => json_decode($u->usages, true)])->values()->all();
        }
        unset($d);
        $rattachements = [];
        foreach ($carte as $id => $d) {
            $rattachements[] = ['classe_id' => $id, 'departement_id' => $d['id']];
        }
        $origines = $edition ? $this->origines() : [];
        [$domaines, $sans_parcours] = $this->arbreFormations($classes, $edition);

        return [compact('annees', 'annee', 'version', 'actif', 'droits', 'domaines', 'departements', 'sans_parcours', 'rattachements', 'origines'), $classes];
    }

    /** Parcours visibles et classes orphelines issus du même périmètre autorisé. */
    private function arbreFormations(\Illuminate\Support\Collection $classes, bool $edition): array
    {
        $parParcours = $classes->groupBy('parcours_id');
        $domaines = [];
        $classe = fn ($c) => ['id' => $c->id, 'nom' => $c->name];
        $sans_parcours = $classes->filter(fn ($c) => ! $c->parcours)->map($classe)->values()->all();
        foreach (Domaine::with(['mentions:id,name,domaine_id', 'mentions.parcours:id,name,mention_id'])->orderBy('name')->get(['id', 'name']) as $domaine) {
            $mentions = [];
            foreach ($domaine->mentions as $m) {
                $parcours = [];
                foreach ($m->parcours as $p) {
                    $liste = $parParcours->get($p->id, collect())->map($classe)->values()->all();
                    if ($edition || $liste) {
                        $parcours[] = ['id' => $p->id, 'nom' => $p->name, 'classes' => $liste];
                    }
                }
                if ($edition || $parcours) {
                    $mentions[] = ['id' => $m->id, 'nom' => $m->name, 'parcours' => $parcours];
                }
            }
            if ($edition || $mentions) {
                $domaines[] = ['id' => $domaine->id, 'nom' => $domaine->name, 'mentions' => $mentions];
            }
        }

        // Même périmètre que les jurys : un parcours reste valide sans mention
        // et une mention sans domaine. Les dossiers sans identifiant sont visuels.
        $incomplets = [];
        foreach ($parParcours as $groupe) {
            $p = $groupe->first()->parcours;
            if (! $p || $p->mention?->domaine) {
                continue;
            }
            $m = $p->mention;
            $cle = $m?->id ?? 'absente';
            $incomplets[$cle] ??= ['id' => $m?->id, 'nom' => $m?->name ?? 'Mention non renseignée', 'parcours' => []];
            $incomplets[$cle]['parcours'][] = ['id' => $p->id, 'nom' => $p->name, 'classes' => $groupe->map($classe)->values()->all()];
        }
        if ($incomplets) {
            $domaines[] = ['id' => null, 'nom' => 'Domaine non renseigné', 'mentions' => array_values($incomplets)];
        }

        return [$domaines, $sans_parcours];
    }

    public function enregistrer(Request $r): array
    {
        $data = $r->validate([
            'annee' => 'required|integer|min:1', 'version' => 'required|integer|min:0', 'actif' => 'required|boolean', 'confirmer' => 'required|boolean',
            'departements' => 'present|array|max:500', 'departements.*.id' => 'nullable|integer|min:1',
            'departements.*.nom' => 'required|string|max:150|distinct:ignore_case', 'departements.*.code' => 'required|string|max:40|distinct:ignore_case',
            'departements.*.archive' => 'required|boolean', 'departements.*.origine' => 'nullable|string|max:80|distinct',
            'departements.*.regles' => 'present|array|max:3000', 'departements.*.regles.*.type' => 'required|in:domaine,mention,parcours',
            'departements.*.regles.*.id' => 'required|integer|min:1', 'departements.*.regles.*.exclure' => 'required|boolean',
            'departements.*.responsables' => 'present|array|max:200', 'departements.*.responsables.*.id' => 'required|integer|min:1',
            'departements.*.responsables.*.usages' => 'required|array|min:1|max:4',
            'departements.*.responsables.*.usages.*' => ['string', Rule::in(Departements::USAGES)],
        ], [
            'departements.*.nom.required' => 'Saisissez le nom du département n° :position.',
            'departements.*.code.required' => 'Saisissez le code du département n° :position.',
            'departements.*.nom.distinct' => 'Choisissez un nom unique pour le département n° :position.',
            'departements.*.code.distinct' => 'Choisissez un code unique pour le département n° :position.',
            'departements.*.nom.max' => 'Limitez le nom du département n° :position à :max caractères.',
            'departements.*.code.max' => 'Limitez le code du département n° :position à :max caractères.',
            'departements.*.responsables.*.usages.required' => 'Sélectionnez au moins un usage pour le responsable n° :second-position du département n° :position.',
        ], [
            'annee' => 'année universitaire',
            'version' => 'version de l’organisation',
            'actif' => 'regroupement des jurys',
            'confirmer' => 'confirmation de l’aperçu',
            'departements' => 'liste des départements',
            'departements.*.id' => 'département n° :position',
            'departements.*.nom' => 'nom du département n° :position',
            'departements.*.code' => 'code du département n° :position',
            'departements.*.archive' => 'archivage du département n° :position',
            'departements.*.origine' => 'référentiel du département n° :position',
            'departements.*.regles' => 'rattachements du département n° :position',
            'departements.*.regles.*.*' => 'rattachement n° :second-position du département n° :position',
            'departements.*.responsables' => 'responsables du département n° :position',
            'departements.*.responsables.*.id' => 'responsable n° :second-position du département n° :position',
            'departements.*.responsables.*.usages' => 'usages du responsable n° :second-position du département n° :position',
            'departements.*.responsables.*.usages.*' => 'usage du responsable n° :second-position du département n° :position',
        ]);

        return DB::transaction(function () use ($r, $data) {
            $annee = (int) $data['annee'];
            Annee::lockForUpdate()->findOrFail($annee);
            DB::table('lmd_departement_annees')->where('annee', $annee)->lockForUpdate()->first();
            [$etat, $classes] = $this->organisation($r);
            abort_if((int) $data['version'] !== $etat['version'], 409, 'Configuration modifiée. Rechargez les données.');
            $actif = $r->boolean('actif');
            abort_unless($etat['droits']['manage'] || $actif === $etat['actif'], 403);
            $deps = $this->normaliser($etat, $data['departements']);
            $avant = collect($etat['rattachements'])->pluck('departement_id', 'classe_id');
            $noms = array_column($etat['departements'], 'nom', 'id');
            $apres = $this->service->affectations($classes, $deps);
            $changements = [];
            foreach ($classes as $c) {
                $a = $noms[$avant->get($c->id)] ?? 'À rattacher';
                $b = $apres[$c->id]['nom'] ?? 'À rattacher';
                $action = match (true) {
                    $actif !== $etat['actif'] => $actif ? 'Activation' : 'Désactivation',
                    ! $avant->has($c->id) => isset($apres[$c->id]) ? 'Rattachement' : null,
                    ! isset($apres[$c->id]) => 'Retrait',
                    $avant->get($c->id) !== $apres[$c->id]['id'] => 'Transfert',
                    $a !== $b => 'Renommage',
                    default => null,
                };
                if ($action !== null) {
                    $changements[] = ['classe_id' => $c->id, 'classe' => $c->name, 'avant' => $a, 'apres' => $b, 'action' => $action];
                }
            }
            $modifications = $this->modifications($etat['departements'], $deps);
            $jurys = Jury::where('annee_universitaire_id', $annee)->whereNotNull('classe_id')->where('status', '!=', 'preparation')->get(['id', 'classe_id', 'annee_universitaire_id']);
            $carte = $this->service->carte($jurys);
            $figes = count(array_filter($carte, fn ($d) => $d['id']));
            $cle = 'departements.'.$r->user()->id.'.'.$annee;
            $hash = hash('sha256', json_encode([$deps, $actif, $etat['version'], $changements, $carte, $etat['domaines'], $etat['sans_parcours'], $modifications], JSON_THROW_ON_ERROR));
            if (! $r->boolean('confirmer')) {
                $r->session()->put($cle, $hash);

                return compact('changements', 'figes', 'modifications') + ['sans_rattachement' => $classes->count() - count($apres)];
            }
            abort_unless($r->session()->get($cle) === $hash, 409, 'Refaites l’aperçu avant de confirmer les changements.');
            $this->service->figerCarte($carte);
            // Une séance suspendue doit être relancée explicitement sous les nouveaux droits.
            if (Schema::hasTable('lmd_harmonisation_seances')) {
                DB::table('lmd_harmonisation_seances')
                    ->whereIn('jury_id', Jury::where('annee_universitaire_id', $annee)->select('id'))
                    ->where(fn ($q) => $q->whereNotNull('pilote')->orWhereNotNull('projection'))
                    ->update(['projection' => null, 'pilote' => null, 'version' => DB::raw('version+1')]);
            }
            $version = $etat['version'] + 1;
            DB::table('lmd_departement_annees')->updateOrInsert(compact('annee'), compact('version', 'actif'));
            foreach ($deps as &$d) {
                $row = Arr::except($d, ['id', 'responsables']);
                $row['regles'] = json_encode($row['regles'], JSON_THROW_ON_ERROR);
                if ($d['id']) {
                    DB::table('lmd_departements')->where('id', $d['id'])->update($row);
                } else {
                    $d['id'] = DB::table('lmd_departements')->insertGetId($row);
                }
            }
            unset($d);
            if ($etat['droits']['assign']) {
                DB::table('lmd_departement_responsables')->whereIn('departement_id', array_column($deps, 'id'))->delete();
                $rows = [];
                foreach ($deps as $d) {
                    foreach ($d['responsables'] as $u) {
                        $rows[] = ['departement_id' => $d['id'], 'user_id' => $u['id'], 'usages' => json_encode($u['usages'], JSON_THROW_ON_ERROR)];
                    }
                }
                foreach (array_chunk($rows, 250) as $lot) {
                    DB::table('lmd_departement_responsables')->insert($lot);
                }
            }
            DB::table('lmd_departement_journal')->insert(compact('annee', 'version') + ['acteur' => $r->user()->id, 'created_at' => now(),
                'configuration' => json_encode(compact('actif', 'deps', 'changements'), JSON_THROW_ON_ERROR)]);

            return $this->etat($r);
        });
    }

    /** Résume également les changements sans effet immédiat sur les classes. */
    private function modifications(array $avant, array $apres): array
    {
        $existants = array_column($avant, null, 'id');
        $resultat = [];
        foreach ($apres as $d) {
            $ancien = $existants[$d['id']] ?? null;
            $motifs = [];
            if (! $ancien) {
                $motifs[] = 'Création';
            } else {
                foreach (['nom' => 'Nom', 'code' => 'Code', 'origine' => 'Référentiel', 'regles' => 'Formations'] as $cle => $label) {
                    if ($ancien[$cle] != $d[$cle]) {
                        $motifs[] = $label;
                    }
                }
            }
            if (($ancien['archive'] ?? false) !== $d['archive']) {
                $motifs[] = $d['archive'] ? 'Archivage' : 'Réactivation';
            }
            $comptes = array_column($ancien['responsables'] ?? [], 'usages', 'id');
            $suivants = array_column($d['responsables'], 'usages', 'id');
            if ($comptes != $suivants) {
                $motifs[] = 'Responsables ou usages ('.count($comptes).' → '.count($suivants).')';
            }
            if ($motifs) {
                $resultat[] = ['nom' => $d['nom'], 'motifs' => $motifs];
            }
        }

        return $resultat;
    }

    private function normaliser(array $etat, array $saisie): array
    {
        $existants = array_column($etat['departements'], null, 'id');
        $origines = array_column($etat['origines'], 'id');
        $catalogue = [];
        foreach ($etat['domaines'] as $d) {
            if ($d['id'] !== null) {
                $catalogue['domaine'][$d['id']] = true;
            }
            foreach ($d['mentions'] as $m) {
                if ($m['id'] !== null) {
                    $catalogue['mention'][$m['id']] = true;
                }
                foreach ($m['parcours'] as $p) {
                    $catalogue['parcours'][$p['id']] = true;
                }
            }
        }
        $resultat = $personnes = [];
        foreach ($saisie as $i => $item) {
            $id = isset($item['id']) ? (int) $item['id'] : null;
            $ancien = $existants[$id] ?? null;
            if ($id && ! $ancien) {
                $this->invalide('Département inconnu ou répété.');
            }
            unset($existants[$id]);
            $origine = $item['origine'] ?? null;
            if ($origine && ! in_array($origine, $origines, true) && $origine !== ($ancien['origine'] ?? null)) {
                $this->invalide('Origine inconnue.');
            }
            $regles = [];
            foreach ($item['regles'] as $r) {
                if (! isset($catalogue[$r['type']][$r['id']]) && ! in_array($r, $ancien['regles'] ?? [])) {
                    $this->invalide('Une formation a été supprimée. Revoyez les rattachements.');
                }
                $regles[] = ['type' => $r['type'], 'id' => (int) $r['id'], 'exclure' => (bool) $r['exclure']];
            }
            $d = ['id' => $id, 'nom' => $item['nom'], 'code' => $item['code'], 'archive' => (bool) $item['archive'], 'origine' => $origine, 'regles' => $regles];
            abort_unless($etat['droits']['manage'] || ($ancien && $d['nom'] === $ancien['nom'] && $d['code'] === $ancien['code'] && $d == Arr::except($ancien, 'responsables')), 403);
            $responsables = [];
            foreach ($item['responsables'] as $u) {
                $uid = (int) $u['id'];
                if (isset($responsables[$uid])) {
                    $this->invalide('Responsable déjà affecté à ce département.');
                }
                $responsables[$uid] = ['id' => $uid, 'usages' => array_values(array_unique($u['usages']))];
                $personnes[$uid] = true;
            }
            ksort($responsables);
            $d['responsables'] = array_values($responsables);
            $avant = array_map(fn ($u) => Arr::except($u, 'nom'), $ancien['responsables'] ?? []);
            abort_unless($etat['droits']['assign'] || $d['responsables'] === $avant, 403);
            $resultat[] = $d + ['annee' => $etat['annee']];
        }
        if ($existants) {
            $this->invalide('Archivez les départements au lieu de les supprimer.');
        }
        if ($etat['droits']['assign'] && $personnes && User::whereIn('id', array_keys($personnes))->where('is_active', true)->count() !== count($personnes)) {
            $this->invalide('Un responsable est introuvable ou désactivé.');
        }

        return $resultat;
    }

    private function invalide(string $message): never
    {
        throw ValidationException::withMessages(['departements' => $message]);
    }
}
