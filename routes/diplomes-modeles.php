<?php

use App\Http\Controllers\Diplomes\ModelesController;
use Illuminate\Support\Facades\Route;

Route::middleware('permission:diplomes.templates')->prefix('modeles')->name('modeles.')->group(function () {
    Route::get('/', [ModelesController::class, 'index'])->name('index');
    Route::get('historique', [ModelesController::class, 'historique'])->name('historique');
    Route::post('/', [ModelesController::class, 'store'])->name('store');
    Route::post('{modele}/apercu', [ModelesController::class, 'apercu'])->middleware('throttle:30,1')->name('apercu');
    Route::post('{modele}/publier', [ModelesController::class, 'publier'])->name('publier');
});
