<?php

namespace App\Http\Controllers;

use App\Services\AcademicDisplay;
use App\Support\PorteDeRoute;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class AcademicDisplayController extends Controller
{
    private const PREVIEW = 'academic-display.preview';

    public function __construct(private readonly AcademicDisplay $display)
    {
    }

    public function index(Request $request)
    {
        return $this->render($request);
    }

    public function preview(Request $request)
    {
        Gate::authorize('system.manage');
        $target = $request->validate(['mode' => ['required', 'string', Rule::in(array_keys(AcademicDisplay::LABELS))]])['mode'];
        $request->session()->forget(self::PREVIEW);
        $state = $this->display->state();
        $issues = $this->display->preview($target);
        $token = null;
        if (! $issues && ($state['mode'] !== $target || $state['warning'])) {
            $token = Str::random(40);
            $request->session()->put(self::PREVIEW, [
                'token' => $token, 'mode' => $target, 'revision' => $state['revision'],
                'user' => $request->user()->getAuthIdentifier(), 'expires' => now()->addMinutes(15)->timestamp,
            ]);
        }

        return $this->render($request, $target, $token, $issues);
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::PREVIEW);

        return $this->render($request);
    }

    public function confirm(Request $request)
    {
        Gate::authorize('system.manage');
        $preview = $request->session()->pull(self::PREVIEW);
        if (! $preview || $preview['user'] !== $request->user()->getAuthIdentifier()
            || $preview['expires'] <= now()->timestamp || $preview['token'] !== $request->input('token')) {
            return $this->render($request, error: 'Cet aperçu a expiré ou a été remplacé. Prévisualisez votre choix à nouveau.');
        }

        try {
            $this->display->setMode($preview['mode'], $preview['revision']);
        } catch (ValidationException $e) {
            $issues = $this->display->preview($preview['mode']);

            return $this->render($request, $preview['mode'], issues: $issues,
                error: $issues ? null : $e->getMessage());
        }

        // La modification s'applique aussi aux deux menus de la page de destination.
        $request->session()->flash('academic-display.success', 'Affichage mis à jour pour tout l’établissement.');
        $url = route('esbtp.settings.academic-display.index');

        return $request->expectsJson() ? response()->json(['redirect' => $url]) : redirect()->to($url);
    }

    private function render(Request $request, ?string $target = null, ?string $token = null, array $issues = [], ?string $error = null)
    {
        $state = $this->display->state();
        foreach ($issues as &$issue) {
            $issue['url'] = $issue['route'] && PorteDeRoute::ouverte($issue['route'], $request->user())
                ? route($issue['route']) : null;
        }
        unset($issue);
        $data = compact('state', 'issues', 'target', 'token', 'error') + ['labels' => AcademicDisplay::LABELS];

        return $request->expectsJson()
            ? response()->json(['html' => view('esbtp.settings.academic-display-panel', $data)->render()])
            : view('esbtp.settings.academic-display', $data);
    }
}
