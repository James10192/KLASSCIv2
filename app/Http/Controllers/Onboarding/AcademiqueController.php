<?php

namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Services\LMD\ConflitDeMaquette;
use App\Services\Onboarding\PremiereClasse;
use App\Services\SchoolOnboarding;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcademiqueController extends Controller
{
    private const SESSION = 'onboarding.academique';

    public function __construct(private SchoolOnboarding $setup, private PremiereClasse $service) {}

    public function brouillon(Request $request)
    {
        $mode = $this->mode($request);
        $saisie = $this->service->saisie($request->all(), $mode, true);
        $this->memoriser($request, $mode, $saisie);
        $request->session()->forget(self::SESSION);
        if ($request->boolean('quitter')) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/');
        }

        return redirect()->route('onboarding.index', ['step' => 'academique'])
            ->with('success', 'Brouillon enregistré. Vous pourrez reprendre à votre prochaine connexion.');
    }

    public function apercu(Request $request)
    {
        $mode = $this->mode($request);
        $saisie = $this->service->saisie($request->all(), $mode);
        $plan = $this->service->preparer($saisie, $request->user());
        $this->memoriser($request, $mode, $saisie);
        $ticket = Str::random(40);
        $request->session()->put(self::SESSION, compact('plan', 'ticket', 'saisie', 'mode') + [
            'auteur' => $request->user()->getKey(),
        ]);

        if ($request->ajax()) {
            return response()->view('onboarding.recapitulatif-academique', compact('plan', 'ticket'))
                ->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('onboarding.index', ['step' => 'academique'])
            ->with('apercu_academique', compact('plan', 'ticket'));
    }

    public function confirmer(Request $request)
    {
        $mode = $this->mode($request);
        $ticket = $request->validate(['ticket' => 'required|string|size:40'])['ticket'];
        $apercu = $request->session()->get(self::SESSION);
        $auteur = $request->user()->getKey();
        if (! $apercu || ! hash_equals($apercu['ticket'], $ticket)
            || $apercu['auteur'] !== $auteur || $apercu['mode'] !== $mode) {
            return $this->aRevoir();
        }

        try {
            $id = DB::transaction(function () use ($request, $apercu, $mode, $auteur) {
                // Sérialise les confirmations, y compris entre deux sessions.
                $state = DB::table('school_onboarding')->where('id', 1)->where('user_id', $auteur)
                    ->whereNull('completed_at')->where('mode', $mode)->lockForUpdate()->first();
                abort_unless($state, 403);
                if (json_decode($state->academic_draft ?? 'null', true) != $apercu['saisie']) {
                    return null;
                }
                $plan = $this->service->preparer($apercu['saisie'], $request->user());
                if ($plan !== $apercu['plan']) {
                    return null;
                }
                $id = $this->service->enregistrer($plan, $request->user());
                if (! $this->setup->readyClass($state, $id)) {
                    throw ValidationException::withMessages(['classe' => 'La classe ou son rattachement est inactif.']);
                }
                $this->setup->remember(['step' => 'inscription', 'classe_id' => $id, 'academic_draft' => null]);

                return $id;
            });
        } catch (ConflitDeMaquette|UniqueConstraintViolationException $e) {
            return $this->aRevoir();
        }
        $request->session()->forget(self::SESSION);
        if (! $id) {
            return $this->aRevoir();
        }

        return redirect()->route('onboarding.index', ['step' => 'inscription', 'classe' => $id])
            ->with('success', 'L’année et la classe sont prêtes.');
    }

    private function mode(Request $request): string
    {
        abort_unless($this->setup->pending($request->user()), 403);
        $mode = $this->setup->mode();
        abort_unless(in_array($mode, ['bts', 'lmd', 'mixte'], true), 403);

        return $mode;
    }

    private function memoriser(Request $request, string $mode, array $saisie): void
    {
        DB::table('school_onboarding')->where('id', 1)->where('user_id', $request->user()->getKey())
            ->where('mode', $mode)->whereNull('completed_at')
            ->update(['step' => 'academique', 'academic_draft' => json_encode($saisie, JSON_THROW_ON_ERROR)]);
    }

    private function aRevoir()
    {
        return redirect()->route('onboarding.index', ['step' => 'academique'])
            ->withErrors(['classe' => 'La configuration a changé ou cet aperçu a expiré. Vérifiez le récapitulatif avant de confirmer.']);
    }
}
