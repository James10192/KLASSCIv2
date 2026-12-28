<?php

namespace App\Http\Middleware;

use App\Services\SchoolOnboarding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class FirstSchoolVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        // Le contrôle concerne la navigation, sans modifier les routes d'API ni leur autorisation.
        if (!$request->isMethod('GET') || $request->expectsJson() || $request->ajax()
            || $request->is('onboarding', 'onboarding/*', 'chatbot/*', 'api/*', 'install/*')
            || $request->routeIs('password.*', 'securite.*', 'logout', 'login', 'contract.*')
            || $request->header('Sec-Fetch-Mode', 'navigate') !== 'navigate' || !$request->acceptsHtml()) {
            return $next($request);
        }

        $setup = app(SchoolOnboarding::class);
        if (!$request->user() || !$setup->pending($request->user())) {
            return $next($request);
        }

        if ($request->routeIs('esbtp.inscriptions.create')) {
            $state = $setup->state();
            if ($classe = $setup->readyClass($state, $state->classe_id)) {
                $request->attributes->set('school_setup', true);
                $request->attributes->set('setup_class', $classe);
                return $next($request);
            }
        }

        return redirect()->route('onboarding.index');
    }
}
