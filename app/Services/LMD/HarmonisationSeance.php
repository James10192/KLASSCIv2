<?php

namespace App\Services\LMD;

use App\Helpers\SettingsHelper;
use App\Models\ESBTPLMDJury;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class HarmonisationSeance
{
    const CLE = 'lmd.harmonisation.options';

    const TABLE = 'lmd_harmonisation_seances';

    const LIGNES = 'lmd_harmonisations';

    const AFFECTATIONS = 'lmd_harmonisation_affectations';

    const DEFAUT = ['groupes' => [], 'max_etudiant' => null, 'max_matiere' => null, 'max_matieres' => null, 'mapping' => ['td' => [], 'cm' => [], 'tp' => []]];

    public static function options(): array
    {
        return (array) SettingsHelper::get(self::CLE, []) + ['active' => false, 'double' => true, 'pv' => true, 'affichage' => 'code'];
    }

    public static function autorise($user, ESBTPLMDJury $jury): bool
    {
        return $user->is_active && $jury->classe_id && ($user->can('lmd.harmonisation.all') || $jury->membres()->where('user_id', $user->id)->exists()
            || ($user->can('lmd.departements.view') && app(Departements::class)->autorise($user, $jury))
            || DB::table(self::AFFECTATIONS)->where('jury_id', $jury->id)->where('user_id', $user->id)->exists());
    }

    public static function filtrer($query, $user)
    {
        if (! $user->is_active) {
            return $query->whereRaw('1=0');
        }
        if ($user->can('lmd.harmonisation.all')) {
            return $query;
        }
        $ids = [];
        if ($user->can('lmd.departements.view')) {
            $service = app(Departements::class);
            $perimetre = $service->idsAutorises($user, 'jurys');
            if ($perimetre) {
                $carte = $service->carte((clone $query)->withoutEagerLoads()->get());
                foreach ($carte as $id => $dep) {
                    if ($dep['actif'] && $dep['id'] && in_array($dep['id'], $perimetre)) {
                        $ids[] = $id;
                    }
                }
            }
        }

        return $query->where(fn ($q) => $q->whereHas('membres', fn ($m) => $m->where('user_id', $user->id))
            ->orWhereIn('id', DB::table(self::AFFECTATIONS)->where('user_id', $user->id)->select('jury_id'))
            ->orWhereIn('id', $ids));
    }

    public static function raisons(array $d, array $groupes): array
    {
        if (($d['moyenne'] ?? null) === null) {
            return ['Dossier incomplet. Vérifiez les bulletins et les notes détaillées.'];
        }
        $raisons = [];
        foreach ($groupes as $i => $g) {
            $echecs = [];
            foreach ($g as $c) {
                $v = $d[$c['champ']] ?? null;
                $ok = $v !== null && match ($c['operateur']) {
                    '>=' => (float) $v >= $c['valeur'],'<=' => (float) $v <= $c['valeur'],'=' => (float) $v == $c['valeur'],default => false
                };
                if (! $ok) {
                    $echecs[] = str_replace('_', ' ', $c['champ']).' '.$c['operateur'].' '.$c['valeur'];
                }
            }
            if (! $echecs) {
                return [];
            }
            $raisons[] = 'Groupe '.($i + 1).' · '.implode(', ', $echecs);
        }

        return $raisons;
    }

    public static function code(int $jury, int $etudiant): string
    {
        return 'J-'.strtoupper(substr(hash_hmac('sha256', DB::connection()->getDatabaseName().":$jury:$etudiant", config('app.key')), 0, 12));
    }

    public static function publicDossier(array $d, string $mode): array
    {
        return ['code' => match ($mode) {
            'nom' => trim($d['nom'].' · '.$d['matricule']),'matricule' => $d['matricule'],default => $d['code']
        }] + Arr::only($d, ['moyenne', 'credits', 'attendus', 'semestres']);
    }

    public static function publicLigne(array $l): array
    {
        return Arr::only($l, ['composante', 'semestre']) + ['resultat' => Arr::only($l['resultat'], ['avant', 'apres', 'avant_ue', 'avant_matiere', 'points', 'matiere', 'ue', 'moyenne_ue', 'moyenne_matiere', 'moyenne_semestre', 'moyenne', 'credits', 'decision'])];
    }

    public function __construct(private HarmonisationCalcul $calcul) {}

    public array $dossiers = [];

    public array $lignes = [];

    public array $accordes = [];

    public function charger(ESBTPLMDJury $jury, array $regles): void
    {
        // Une nouvelle lecture remplace intégralement la séance précédente.
        $this->accordes = $this->lignes = $this->dossiers = [];
        $accords = DB::table(self::LIGNES)->where('classe_id', $jury->classe_id)->where('annee_universitaire_id', $jury->annee_universitaire_id)->where('statut', 'valide')->get(['etudiant_id', 'matiere_id', 'semestre', 'points']);
        foreach ($accords as $a) {
            if (! $jury->semestre || $a->semestre == $jury->semestre) {
                $this->accordes[$a->etudiant_id][] = (array) $a;
            }
        }
        foreach ($this->calcul->dossiers($jury, $regles) as $d) {
            $id = $d['etudiant_id'];
            $d['code'] = self::code($jury->id, $id);
            $d['raisons'] = self::raisons($d, $regles['groupes']);
            $d['eligible'] = ! $d['raisons'];
            $d['cumul'] = round(array_sum(array_column($this->accordes[$id] ?? [], 'points')), 2);
            $this->dossiers[$id] = $d;
        }
        foreach (DB::table(self::LIGNES)->where('jury_id', $jury->id)->where('statut', '!=', 'annule')->orderBy('id')->get() as $row) {
            $this->lignes[$row->id] = json_decode($row->ligne, true) + ['id' => $row->id, 'statut' => $row->statut, 'resultat' => json_decode($row->resultat, true), 'auteur_id' => $row->auteur_id, 'validateur_id' => $row->validateur_id, 'created_at' => $row->created_at];
        }
    }

    public static function plafonds(array $regles, array $lignes, array $ligne): void
    {
        $lignes[] = $ligne;
        $matiere = array_filter($lignes, fn ($l) => $l['matiere_id'] == $ligne['matiere_id'] && $l['semestre'] == $ligne['semestre']);
        foreach (['max_etudiant' => array_sum(array_column($lignes, 'points')), 'max_matiere' => array_sum(array_column($matiere, 'points')), 'max_matieres' => count(array_unique(array_column($lignes, 'matiere_id')))] as $k => $total) {
            if (isset($regles[$k]) && round($total, 2) > $regles[$k]) {
                throw ValidationException::withMessages(['points' => 'Plafond dépassé · '.str_replace('_', ' ', $k).' ('.$regles[$k].').']);
            }
        }
    }

    public function preparer($jury, array $l, array $regles, array $autres): array
    {
        $l = validator($l, [
            'etudiant_id' => 'required|integer', 'semestre' => 'required|integer', 'matiere_id' => 'required|integer', 'composante' => 'required|in:td,cm,tp,evaluation', 'evaluation_id' => 'nullable|required_if:composante,evaluation|integer', 'objectif' => 'required|in:matiere,ue,semestre,annee', 'points' => 'nullable|numeric|gt:0|max:20|decimal:0,2', 'motif' => 'nullable|string|max:1000', 'vote' => 'nullable|in:unanime,majorite,partage_voix_president', 'derogation' => 'sometimes|boolean',
        ])->validate() + ['points' => null, 'derogation' => false, 'motif' => null, 'vote' => null, 'evaluation_id' => null];
        foreach (['etudiant_id', 'matiere_id', 'semestre'] as $k) {
            $l[$k] = (int) $l[$k];
        }
        if ($l['evaluation_id']) {
            $l['evaluation_id'] = (int) $l['evaluation_id'];
        }
        if ($l['composante'] !== 'evaluation') {
            $l['evaluation_id'] = null;
        }
        if (isset($l['points'])) {
            $l['points'] = (float) $l['points'];
        }
        $d = $this->dossiers[$l['etudiant_id']] ?? null;
        abort_unless($d, 422, 'Dossier hors de ce jury.');
        abort_if($d['moyenne'] === null, 422, 'Complétez les bulletins et les notes détaillées avant toute proposition.');
        if (! $d['eligible'] && ! $l['derogation']) {
            abort(422, 'Dossier hors critères. Une dérogation motivée est requise.');
        }
        if ($l['derogation']) {
            abort_unless(auth()->user()->can('lmd.harmonisation.override'), 403);
            abort_unless(mb_strlen(trim((string) $l['motif'])) >= 5 && $l['vote'], 422, 'Précisez le motif et le vote de la dérogation.');
        }
        foreach ($autres as $a) {
            if ($a['semestre'] == $l['semestre'] && $a['matiere_id'] == $l['matiere_id'] && $a['composante'] == $l['composante'] && $a['evaluation_id'] == $l['evaluation_id']) {
                abort(422, 'Cette cible a déjà une proposition. Annulez-la avant de la remplacer.');
            }
        }
        $r = $this->calcul->simuler($jury, $d, $l, array_values($autres), $regles);
        $l['points'] = $r['points'];
        self::plafonds($regles, array_merge($this->accordes[$l['etudiant_id']] ?? [], $autres), $l);

        return $l + ['resultat' => $r];
    }

    public function appliquer($jury, $ids): void
    {
        $this->calcul->appliquer($jury, $ids);
    }
}
