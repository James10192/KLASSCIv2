<?php

use App\Http\Controllers\ESBTP\ReinscriptionIndexController;
use App\Http\Controllers\Support\DemandeSupportController;
use App\Http\Controllers\Support\PieceJointeDemandeController;
use App\Http\Controllers\Support\VerificationCourrielController;
use Illuminate\Support\Facades\Route;

/*
| KLASSCI Care — signaler un probleme et suivre ses demandes. Les demandes
| vivent au Master ; ces routes ne sont qu'un relais serveur (le navigateur
| ne voit jamais l'identifiant du Master).
*/
Route::middleware(['auth'])->prefix('support')->name('support.')->group(function () {
    Route::post('demandes', [DemandeSupportController::class, 'store'])
        ->middleware('throttle:10,1')->name('demandes.store');
    Route::get('demandes', [DemandeSupportController::class, 'index'])
        ->middleware('throttle:60,1')->name('demandes.index');
    Route::get('demandes/{reference}', [DemandeSupportController::class, 'show'])
        ->middleware('throttle:60,1')->name('demandes.show');
    Route::post('demandes/{reference}/messages', [DemandeSupportController::class, 'repondre'])
        ->middleware('throttle:20,1')->name('demandes.repondre');
    Route::post('demandes/{reference}/pieces', [PieceJointeDemandeController::class, 'store'])
        ->middleware('throttle:20,1')->name('demandes.pieces.store');
    Route::get('demandes/{reference}/pieces/{piece}', [PieceJointeDemandeController::class, 'show'])
        ->whereNumber('piece')->middleware('throttle:60,1')->name('demandes.pieces.show');

    // Confirmer son adresse pour etre averti par e-mail des reponses du support.
    Route::post('courriel/lien', [VerificationCourrielController::class, 'envoyer'])
        ->middleware('throttle:3,10')->name('courriel.lien');
    Route::get('courriel/confirmer/{id}/{hash}', [VerificationCourrielController::class, 'confirmer'])
        // Signature verifiee par le controleur : un lien expire affiche une page claire.
        ->whereNumber('id')->middleware(['throttle:10,1'])->name('courriel.confirmer');
});

/*
| Correctif de charge — tableau de bord des reinscriptions.
|
| web.php charge ce fichier apres la declaration historique de la route. Laravel
| remplace donc l'action de GET /esbtp/reinscription par ce read-model batch sans
| toucher aux autres endpoints du module (show, create, load-category, API bulk).
| La route finale doit conserver le nom historique, sinon le refresh des lookups
| de Laravel retire `esbtp.reinscription.index` de la collection des routes.
*/
Route::middleware([
    'auth',
    'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer|identity.communicate',
    'paywall',
])->group(function () {
    Route::get('/esbtp/reinscription', ReinscriptionIndexController::class)
        ->name('esbtp.reinscription.index');

    // Même porte que le tableau de bord, et permission du bouton de réinscription.
    Route::get('/esbtp/reinscription/bulk/eligibles', [\App\Http\Controllers\ESBTPStudentController::class, 'reinscriptionEligibles'])
        ->middleware('permission:inscriptions.create')
        ->name('esbtp.reinscription.bulk-eligibles');
});
