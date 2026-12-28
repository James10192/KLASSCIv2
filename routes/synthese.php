<?php

use App\Http\Controllers\SyntheseDepartementsController;
use Illuminate\Support\Facades\Route;

Route::prefix('esbtp/lmd/synthese-departements')->name('synthese_departements.')
    ->middleware(['auth', 'permission:module.lmd.access', 'paywall', 'permission:lmd.harmonisation.view', 'permission:lmd.departements.view', 'permission:lmd.departements.statistiques'])
    ->controller(SyntheseDepartementsController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('throttle:90,1,dep-lecture');
        Route::get('/excel', 'excel')->name('excel')->middleware(['permission:lmd.harmonisation.export', 'permission:lmd.departements.export', 'throttle:10,1,dep-excel']);
        Route::post('/diffuser', 'diffuser')->name('diffuser')->middleware(['permission:lmd.harmonisation.rules', 'permission:lmd.departements.distribute', 'throttle:30,1,dep-diffusion']);
    });
