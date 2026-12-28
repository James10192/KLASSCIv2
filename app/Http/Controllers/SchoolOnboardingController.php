<?php

namespace App\Http\Controllers;

use App\Models\ESBTPAnneeUniversitaire;
use App\Services\SchoolOnboarding;
use Illuminate\Http\Request;

class SchoolOnboardingController extends Controller
{
    public function index(Request $request, SchoolOnboarding $setup)
    {
        if (!$setup->pending($request->user())) {
            return redirect()->route('dashboard');
        }

        $state = $setup->state();
        $mode = $state->mode;
        $step = $request->query('step', $state->step);
        abort_unless(in_array($step, SchoolOnboarding::STEPS, true), 404);
        $selected = $request->integer('classe') ?: $state->classe_id;
        $classe = $setup->readyClass($state, $selected);
        if ($selected && !$classe) {
            $classe = $setup->readyClass($state);
        }
        if (!$mode) {
            $step = 'mode';
        } elseif (!$classe && in_array($step, ['inscription', 'bilan'], true)) {
            $step = 'academique';
        }
        $year = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        $setup->remember(['step' => $step, 'classe_id' => $classe?->id]);

        $staffCount = $step === 'bilan' && $request->user()->can('personnel.view')
            ? \Illuminate\Support\Facades\DB::table('invitations_personnel')->where('created_by', $request->user()->id)->count()
            : null;
        $branches = [];
        if ($step === 'bilan' || ($mode === 'mixte' && $step === 'academique' && $classe)) {
            foreach ($mode === 'mixte' ? ['bts', 'lmd'] : [$mode] as $branch) {
                $branches[$branch] = $classe->systeme_academique === strtoupper($branch)
                    ? $classe : $setup->readyClass((object) ['mode' => $branch]);
            }
        }

        return response()->view('onboarding.index', compact('step', 'mode', 'classe', 'year', 'state', 'branches', 'staffCount'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function choose(Request $request, SchoolOnboarding $setup)
    {
        abort_unless($setup->pending($request->user()), 403);
        $mode = $request->validate(['mode' => 'required|in:bts,lmd,mixte'])['mode'];
        $changes = ['step' => 'academique', 'mode' => $mode];
        if ($mode !== $setup->mode()) {
            $changes += ['classe_id' => null, 'academic_draft' => null];
        }
        $setup->remember($changes);

        return redirect()->route('onboarding.index');
    }

    public function finish(Request $request, SchoolOnboarding $setup)
    {
        $setup->finish($request->user());

        return redirect()->route('dashboard')->with('success', 'Votre établissement est prêt.');
    }
}
