<?php

use App\Http\Controllers\Diplomes\DemandesController;
use App\Http\Controllers\Diplomes\LotController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/diplomes-public.php';

Route::middleware(['auth', 'paywall'])->prefix('esbtp/diplomes')->name('esbtp.diplomes.')->group(function () {
    Route::middleware('permission:diplomes.request_own')->group(function () {
        Route::get('mes-attestations', [DemandesController::class, 'mes'])->name('mes');
        Route::post('mes-attestations', [DemandesController::class, 'store'])->middleware('throttle:10,1')->name('mes.store');
    });
    Route::get('demandes', [DemandesController::class, 'index'])->middleware('permission:diplomes.view')->name('demandes.index');
    Route::post('demandes/{demande}', [DemandesController::class, 'traiter'])->middleware('permission:diplomes.create')->name('demandes.traiter');
    Route::middleware(['permission:diplomes.issue', 'permission:diplomes.view'])->group(function () {
        Route::get('lot', [LotController::class, 'index'])->name('lot');
        Route::post('lot', [LotController::class, 'emettre'])->middleware('throttle:10,1')->name('lot.emettre');
    });
    require __DIR__.'/diplomes-modeles.php';
    require __DIR__.'/diplomes-emission.php';
    require __DIR__.'/diplomes-registre.php';
});
