<?php

use App\Http\Controllers\Diplomes\EmissionController;
use Illuminate\Support\Facades\Route;

Route::get('attestations/{attestation}/telecharger', [EmissionController::class, 'telecharger'])
    ->middleware(['permission:diplomes.view|diplomes.request_own', 'throttle:60,1'])->name('download');

Route::middleware('permission:diplomes.view')->group(function () {
    Route::get('dossiers/{dossier}/apercu/{type}', [EmissionController::class, 'apercu'])
        ->whereIn('type', ['diplome', 'authenticite'])->middleware('throttle:30,1')->name('preview');

    Route::middleware(['permission:diplomes.issue', 'throttle:30,1'])->group(function () {
        Route::post('dossiers/{dossier}/emettre/{type}', [EmissionController::class, 'emettre'])
            ->whereIn('type', ['diplome', 'authenticite'])->name('emettre');
        Route::post('attestations/{attestation}/annuler', [EmissionController::class, 'annuler'])->name('annuler');
        Route::post('attestations/{attestation}/reemettre', [EmissionController::class, 'reemettre'])->name('reemettre');
    });
});
