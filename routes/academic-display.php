<?php

use App\Http\Controllers\AcademicDisplayController;
use Illuminate\Support\Facades\Route;

Route::prefix('esbtp/settings/systemes-academiques')->name('esbtp.settings.academic-display.')
    ->middleware('permission:system.manage')->group(function () {
        Route::get('/', [AcademicDisplayController::class, 'index'])->name('index');
        Route::post('/apercu', [AcademicDisplayController::class, 'preview'])->name('preview');
        Route::post('/confirmer', [AcademicDisplayController::class, 'confirm'])->name('confirm');
        Route::post('/annuler', [AcademicDisplayController::class, 'cancel'])->name('cancel');
    });
