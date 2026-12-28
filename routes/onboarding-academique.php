<?php

use App\Http\Controllers\Onboarding\AcademiqueController;
use Illuminate\Support\Facades\Route;

Route::prefix('onboarding/academique')->name('onboarding.academique.')->group(function () {
    Route::post('brouillon', [AcademiqueController::class, 'brouillon'])->name('brouillon');
    Route::post('apercu', [AcademiqueController::class, 'apercu'])->name('apercu');
    Route::post('confirmer', [AcademiqueController::class, 'confirmer'])->name('confirmer');
});
