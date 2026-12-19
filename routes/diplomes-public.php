<?php

use App\Http\Controllers\Diplomes\VerificationAttestationController;
use Illuminate\Support\Facades\Route;

Route::get('/verification-attestation/{jeton}', VerificationAttestationController::class)
    ->where('jeton', '[a-f0-9]{64}')->middleware('throttle:30,1')->name('diplomes.verifier');

Route::get('/simulation-cev/{modele}/{fiche}', \App\Http\Controllers\Diplomes\SimulationCevController::class)
    ->whereNumber(['modele', 'fiche'])->middleware(['throttle:30,1', 'signed'])->name('diplomes.simulation');
