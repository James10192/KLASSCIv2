<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // API techniques historiques : périmètre distinct à auditer.
        // Les routes ESBTP de session web suivent la protection normale,
        // même si leur URI contient « api ». GET/HEAD restent inchangés.
        'api/*',
    ];
}
