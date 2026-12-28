<?php

use App\Http\Controllers\DepartementsLmdController;

Route::prefix('esbtp/lmd/departements')->name('departements.')
    ->middleware(['auth', 'permission:module.lmd.access', 'paywall', 'permission:lmd.departements.view'])
    ->controller(DepartementsLmdController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('etat', 'etat')->name('etat');
        Route::get('personnes', 'personnes')->middleware(['permission:lmd.departements.assign', 'throttle:60,1,dep-recherche'])->name('personnes');
        Route::post('enregistrer', 'enregistrer')->middleware(['permission:lmd.departements.manage|lmd.departements.assign', 'throttle:40,1,dep-maj'])->name('enregistrer');
    });
