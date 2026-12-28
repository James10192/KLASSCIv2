<?php

use App\Http\Controllers\Onboarding\PersonnelController;
use Illuminate\Support\Facades\Route;

Route::prefix('onboarding/personnel')->name('onboarding.personnel.')->group(function () {
    Route::middleware(['auth', 'installed', 'force.password.change', 'permission:personnel.manage', 'paywall'])->group(function () {
        Route::post('/', [PersonnelController::class, 'creer'])->middleware('throttle:10,1')->name('creer');
        Route::get('/brouillon', [PersonnelController::class, 'brouillon'])->middleware('throttle:30,1')->name('brouillon');
        Route::get('/attente', [PersonnelController::class, 'attente'])->middleware('throttle:30,1')->name('attente');
        Route::post('/{invitation}/renvoyer', [PersonnelController::class, 'renvoyer'])
            ->whereNumber('invitation')->middleware('throttle:5,1')->name('renvoyer');
    });
    Route::get('/activation', [PersonnelController::class, 'formulaireActivation'])->name('activation');
    Route::post('/activation', [PersonnelController::class, 'activer'])->middleware('throttle:5,1')->name('activer');
});
