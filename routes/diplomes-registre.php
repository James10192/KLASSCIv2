<?php

use App\Http\Controllers\Diplomes\RegistreDiplomeController;
use App\Http\Controllers\Diplomes\SessionJuryController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:diplomes.view')->group(function () {
    Route::get('/', [RegistreDiplomeController::class, 'index'])->name('index');
    Route::get('sessions', [SessionJuryController::class, 'index'])->name('sessions.index');

    Route::middleware('permission:diplomes.create')->group(function () {
        Route::post('recette/{type}', \App\Http\Controllers\Diplomes\RecetteDiplomeController::class)
            ->whereIn('type', ['authenticite', 'diplome'])
            ->middleware(['permission:system.manage', 'throttle:5,1,recette-lmd'])->name('recette');
        Route::get('dossiers/nouveau', [RegistreDiplomeController::class, 'create'])->name('create');
        Route::post('dossiers', [RegistreDiplomeController::class, 'store'])->name('store');
        Route::get('dossiers/{dossier}/modifier', [RegistreDiplomeController::class, 'edit'])->name('edit');
        Route::put('dossiers/{dossier}', [RegistreDiplomeController::class, 'update'])->name('update');
        Route::get('sessions/nouvelle', [SessionJuryController::class, 'create'])->name('sessions.create');
        Route::post('sessions', [SessionJuryController::class, 'store'])->name('sessions.store');
        Route::post('sessions/{session}/scan', [SessionJuryController::class, 'deposer'])->name('sessions.scan');
        Route::get('sessions/{session}/imprimer', [SessionJuryController::class, 'imprimer'])
            ->middleware('throttle:15,1')->name('sessions.imprimer');
    });

    Route::get('sessions/{session}', [SessionJuryController::class, 'show'])->whereNumber('session')->name('sessions.show');
    Route::get('dossiers/{dossier}', [RegistreDiplomeController::class, 'show'])->whereNumber('dossier')->name('show');
    Route::get('dossiers/{dossier}/historique', [RegistreDiplomeController::class, 'historique'])->name('historique');
    Route::post('dossiers/{dossier}/controle', [RegistreDiplomeController::class, 'controle'])
        ->middleware('permission:diplomes.approve')->name('controle');

    Route::middleware('permission:diplomes.create|diplomes.approve')->group(function () {
        Route::get('dossiers/{dossier}/justificatif', [RegistreDiplomeController::class, 'justificatif'])->name('justificatif');
        Route::get('sessions/{session}/preuve', [SessionJuryController::class, 'preuve'])->name('sessions.preuve');
    });
});
