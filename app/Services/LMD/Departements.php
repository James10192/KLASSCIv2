<?php

namespace App\Services\LMD;

use App\Models\ESBTPClasse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class Departements
{
    public const USAGES = ['jurys', 'resultats', 'statistiques', 'pedagogie'];

    public function idsAutorises($user, string $usage = 'jurys'): array
    {
        if (! $user?->is_active || ! in_array($usage, self::USAGES, true) || ! $user->can('module.lmd.access')
            || ! $user->can('lmd.departements.view') || ! Schema::hasTable('lmd_departements')) {
            return [];
        }
        $q = DB::table('lmd_departements as d')->join('lmd_departement_annees as a', 'a.annee', '=', 'd.annee')
            ->where('a.actif', true)->where('d.archive', false);
        if (! $user->can('lmd.departements.all')) {
            $q->join('lmd_departement_responsables as r', 'r.departement_id', '=', 'd.id')
                ->where('r.user_id', $user->id)->whereJsonContains('r.usages', $usage);
        }

        return $q->pluck('d.id')->map(fn ($id) => (int) $id)->all();
    }

    public function autorise($user, $jury, string $usage = 'jurys'): bool
    {
        $ids = $this->idsAutorises($user, $usage);

        return $ids && in_array($this->carte([$jury])[$jury->id]['id'] ?? null, $ids, true);
    }

    public function idsClasses($user, string $usage = 'jurys'): array
    {
        $ids = $this->idsAutorises($user, $usage);
        if (! $ids) {
            return [];
        }
        $annees = DB::table('lmd_departements')->whereIn('id', $ids)->distinct()->pluck('annee');
        $classes = $this->classes($annees);
        $carte = $this->affectations($classes, $this->definitions($annees));

        return array_keys(array_filter($carte, fn ($dep) => in_array($dep['id'], $ids, true)));
    }

    public function classes($annees, ?array $ids = null)
    {
        return ESBTPClasse::whereIn('annee_universitaire_id', $annees)->where('systeme_academique', 'LMD')
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with(['parcours:id,name,mention_id', 'parcours.mention:id,name,domaine_id', 'parcours.mention.domaine:id,name'])
            ->orderBy('name')->get(['id', 'name', 'annee_universitaire_id', 'parcours_id']);
    }

    public function definitions($annees): array
    {
        return DB::table('lmd_departements')->whereIn('annee', $annees)->orderBy('id')->get()
            ->map(fn ($d) => ['id' => (int) $d->id, 'nom' => $d->nom, 'code' => $d->code, 'archive' => (bool) $d->archive,
                'origine' => $d->origine, 'annee' => (int) $d->annee, 'regles' => json_decode($d->regles, true, 512, JSON_THROW_ON_ERROR)])->all();
    }

    /** L'exception retire seulement le département concerné. La règle positive la plus précise restante l'emporte. */
    public function affectations(iterable $classes, array $departements): array
    {
        $index = $proprietaires = $resultats = [];
        foreach ($departements as $i => $d) {
            if ($d['archive']) {
                continue;
            }
            foreach ($d['regles'] as $r) {
                $cle = $d['annee'].':'.$r['type'].':'.$r['id'];
                if (isset($index[$cle][$i]) || (! $r['exclure'] && isset($proprietaires[$cle]))) {
                    throw ValidationException::withMessages(['regles' => 'Rattachement en double pour '.$r['type'].' n° '.$r['id'].' dans '.$d['nom'].'.']);
                }
                $index[$cle][$i] = ! $r['exclure'];
                if (! $r['exclure']) {
                    $proprietaires[$cle] = $i;
                }
            }
        }
        foreach ($classes as $c) {
            $p = $c->parcours;
            $ignores = [];
            foreach (['parcours' => $p?->id, 'mention' => $p?->mention?->id, 'domaine' => $p?->mention?->domaine?->id] as $type => $id) {
                if (! $id) {
                    continue;
                }
                foreach ($index[$c->annee_universitaire_id.':'.$type.':'.$id] ?? [] as $i => $inclure) {
                    if (isset($ignores[$i])) {
                        continue;
                    }
                    if ($inclure) {
                        $resultats[$c->id] = $departements[$i];
                        break 2;
                    }
                    $ignores[$i] = true;
                }
            }
        }

        return $resultats;
    }

    public function carte(iterable $jurys): array
    {
        $jurys = collect($jurys);
        if ($jurys->isEmpty() || ! Schema::hasTable('lmd_departement_annees')) {
            return [];
        }
        $annees = DB::table('lmd_departement_annees')->whereIn('annee', $jurys->pluck('annee_universitaire_id')->unique())
            ->where('actif', true)->pluck('annee');
        if ($annees->isEmpty()) {
            return [];
        }
        $figes = DB::table('lmd_departement_jurys')->whereIn('jury_id', $jurys->pluck('id'))->get()->keyBy('jury_id');
        $aCalculer = $jurys->reject(fn ($j) => $figes->has($j->id))->pluck('classe_id')->unique()->all();
        $affectations = $aCalculer ? $this->affectations($this->classes($annees, $aCalculer), $this->definitions($annees)) : [];
        $carte = [];
        foreach ($jurys as $jury) {
            if (! $annees->contains($jury->annee_universitaire_id)) {
                continue;
            }
            $snapshot = $figes->get($jury->id);
            $d = $affectations[$jury->classe_id] ?? null;
            if ($d && $d['annee'] != $jury->annee_universitaire_id) {
                $d = null;
            }
            $carte[$jury->id] = ['id' => $snapshot ? $snapshot->departement_id : ($d['id'] ?? null),
                'nom' => $snapshot?->nom ?? $d['nom'] ?? 'À rattacher', 'actif' => true, 'fige' => (bool) $snapshot];
        }

        return $carte;
    }

    public function figer($jury): void
    {
        if (! Schema::hasTable('lmd_departement_annees')) {
            return;
        }
        $config = DB::table('lmd_departement_annees')->where('annee', $jury->annee_universitaire_id)->sharedLock()->first();
        if (! $config?->actif) {
            return;
        }
        $this->figerCarte($this->carte([$jury]));
    }

    public function figerCarte(array $carte): void
    {
        $rows = [];
        foreach ($carte as $id => $d) {
            if (! $d['fige'] && $d['id']) {
                $rows[] = ['jury_id' => $id, 'departement_id' => $d['id'], 'nom' => $d['nom'], 'created_at' => now()];
            }
        }
        foreach (array_chunk($rows, 200) as $lot) {
            DB::table('lmd_departement_jurys')->insertOrIgnore($lot);
        }
    }
}
