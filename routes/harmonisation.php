<?php

use App\Http\Controllers\HarmonisationController as H;
use Illuminate\Support\Facades\Route;

Route::prefix('esbtp/lmd/harmonisation')->name('harmonisation.')
    ->middleware(['auth', 'permission:module.lmd.access', 'paywall', 'permission:lmd.harmonisation.view'])
    ->controller(H::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('options', 'options')->middleware('permission:lmd.harmonisation.configure')->name('options');
        Route::get('{jury}', 'index')->whereNumber('jury')->name('jury');
        foreach (['etat', 'salle', 'projection', 'piece'] as $action) {
            Route::get('{jury}/'.$action, $action)->middleware('throttle:180,1,harm-lecture')->name($action);
        }
        Route::get('{jury}/export/{format}', 'export')->middleware('throttle:10,1,harm-export')->name('export');
        foreach (['affecter', 'pv', 'regles', 'saisir', 'simuler', 'annuler', 'valider', 'importer', 'projeter', 'emettre'] as $action) {
            Route::post('{jury}/'.$action, 'modifier')->middleware('throttle:60,1,harm-ecriture')->name($action);
        }
    });
