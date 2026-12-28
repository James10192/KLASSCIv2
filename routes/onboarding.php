<?php

use App\Http\Controllers\SchoolOnboardingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'installed', 'force.password.change'])->group(function () {
    Route::get('/onboarding', [SchoolOnboardingController::class, 'index'])->name('onboarding.index');
    Route::post('/onboarding/mode', [SchoolOnboardingController::class, 'choose'])->name('onboarding.mode');
    Route::post('/onboarding/terminer', [SchoolOnboardingController::class, 'finish'])->name('onboarding.finish');
    require __DIR__.'/onboarding-academique.php';
    require __DIR__.'/academic-display.php';
});

require __DIR__.'/onboarding-personnel.php';

Route::prefix('onboarding/demo')->name('demo.')->middleware(['auth', 'installed', 'force.password.change', 'permission:system.manage'])
    ->group(function () {
        $controller = \App\Http\Controllers\Onboarding\DemonstrationController::class;
        Route::get('/', $controller)->name('index');
        Route::post("/dialogue", \App\Http\Controllers\Onboarding\DialogueDemoController::class)->middleware("throttle:12,1")->name("dialogue");
        Route::post('/{action}', $controller)->whereIn('action', [
            'mode', 'brouillon', 'apercu', 'confirmer', 'inscription', 'personnel', 'finish', 'reset',
        ])->name('action');
    });
