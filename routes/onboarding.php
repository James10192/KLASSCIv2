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
