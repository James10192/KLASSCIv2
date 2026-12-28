<?php

namespace App\Http\Controllers\Onboarding;

use App\Services\Onboarding\PremiereClasse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Aucune écriture métier. La simulation reste dans la session du responsable. */
final class DemonstrationController
{
    public static function visible(): bool
    {
        return config('app.tenant_code') === 'presentation' && auth()->user()?->hasRole('superAdmin');
    }

    public function __invoke(Request $request)
    {
        abort_unless(self::visible(), 403);
        $key = 'demo_nanan_'.$request->user()->id;
        $session = session();
        $data = $session->get($key, []);
        $mode = $data['mode'] ?? null;
        $action = $request->route('action');
        $home = route('demo.index');
        $demo = true;

        if ($request->isMethod('get')) {
            $step = $request->query('step', $data['step'] ?? 'mode');
            abort_unless(in_array($step, ['mode', 'academique', 'inscription', 'personnel', 'bilan'], true), 404);
            if (! $mode || (! $data['classes'] && ! in_array($step, ['mode', 'academique'], true))) {
                $step = $mode ? 'academique' : 'mode';
            }
            $data['dialogue'] = ReponseDemo::historique($data['dialogue'] ?? []);
            $branches = $data['classes'] ?? [];
            $year = isset($data['year']) ? (object) ['display_name' => $data['year']['annee']] : null;
            $state = (object) ['academic_draft' => json_encode($data['draft'] ?? [])];

            return response()->view('onboarding.demo', compact('data', 'mode', 'step', 'branches', 'year', 'state', 'demo'))
                ->header('Cache-Control', 'private, no-store');
        }

        if (in_array($action, ['reset', 'finish'], true)) {
            $session->forget($key);

            return redirect($action === 'finish' ? route('dashboard') : $home);
        }
        if ($action === 'mode') {
            $choice = $request->validate(['mode' => 'required|in:bts,lmd,mixte'])['mode'];
            if ($mode !== $choice) {
                $data = ['mode' => $choice, 'classes' => [], 'dialogue' => $data['dialogue'] ?? []];
            }
            $data['step'] = 'academique';
        } elseif (! $mode) {
            return redirect($home);
        } elseif (in_array($action, ['apercu', 'brouillon'], true)) {
            $input = ($data['year'] ?? []) + $request->all();
            $draft = app(PremiereClasse::class)->saisie($input, $mode, $action === 'brouillon');
            unset($data['ticket']);
            $data['draft'] = $draft;
            $data['step'] = 'academique';
            if ($action === 'apercu') {
                validator($draft, ['annee' => 'required', 'debut' => 'required', 'fin' => 'required|after:debut'])->validate();
                $ticket = $data['ticket'] = Str::random(40);
                $session->put($key, $data);
                $plan = $this->plan($draft, isset($data['year']));

                return response()->view('onboarding.recapitulatif-academique', compact('demo', 'plan', 'ticket'))
                    ->header('Cache-Control', 'private, no-store');
            }
            if ($request->boolean('quitter')) {
                $session->put($key, $data);

                return redirect()->route('esbtp.settings.index');
            }
        } elseif ($action === 'confirmer') {
            abort_unless(isset($data['ticket']) && $data['ticket'] === $request->input('ticket'), 419);
            $draft = $data['draft'];
            $data['year'] = array_intersect_key($draft, array_flip(['annee', 'debut', 'fin']));
            if (isset($data['student']) && $data['student'] === ($data['classes'][$draft['branche']] ?? null)) {
                unset($data['student']);
            }
            $data['classes'][$draft['branche']] = $draft['classe'];
            $data['formations'][$draft['branche']] = $draft;
            $data['classe'] = $draft['classe'];
            unset($data['ticket'], $data['draft']);
            $data['step'] = 'inscription';
        } else {
            abort_unless($data['classes'], 403);
            if ($action === 'inscription') {
                $data['student'] = $request->boolean('student') ? $data['classe'] : null;
                $data['step'] = 'personnel';
            } else {
                $data['staff'] = $request->boolean('skip') ? null : $request->validate(['staff' => 'nullable|in:Secrétaire,Enseignant,Comptable'])['staff'] ?? null;
                $data['step'] = 'bilan';
            }
        }
        $session->put($key, $data);

        return redirect($home);
    }

    private function plan(array $d, bool $courante): array
    {
        $structure = [];
        foreach (['filiere', 'domaine', 'mention', 'parcours', 'classe'] as $field) {
            if (isset($d[$field])) {
                $structure[$field] = ['id' => null, 'name' => $d[$field], 'code' => $d['code_'.$field]];
            }
        }
        $classe = $structure['classe'] + ['places_totales' => $d['places']];
        unset($structure['classe']);

        return [
            'annee' => ['id' => null, 'courante' => $courante, 'name' => $d['annee'], 'start_date' => $d['debut'], 'end_date' => $d['fin']],
            'structure' => $structure,
            'niveau' => ['id' => null, 'code' => $d['niveau'], 'name' => PremiereClasse::niveaux($d['branche'])[$d['niveau']][2]],
            'classe' => $classe,
        ];
    }
}
