<?php

use App\Http\Controllers\AdminProfileController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ESBTP\Admin\ESBTPTeacherAttendanceController;
use App\Http\Controllers\ESBTP\TeacherAttendanceController;
use App\Http\Controllers\ESBTP\TeacherAttendanceHistoryController;
use App\Http\Controllers\ESBTPAnneeUniversitaireController;
use App\Http\Controllers\ESBTPAnnonceController;
use App\Http\Controllers\ESBTPAttendanceCodeController;
use App\Http\Controllers\ESBTPAttendanceController;
use App\Http\Controllers\ESBTPBulletinConfigController;
use App\Http\Controllers\ESBTPBulletinController;
use App\Http\Controllers\ESBTPResultatController;
use App\Http\Controllers\ESBTPStudentBulletinController;
use App\Http\Controllers\ESBTPCategoriePaiementController;
use App\Http\Controllers\ESBTPClasseController;
use App\Http\Controllers\ESBTPComptabiliteAnalyticsController;
use App\Http\Controllers\ESBTPComptabiliteController;
use App\Http\Controllers\ESBTPComptabiliteFraisController;
use App\Http\Controllers\ESBTPComptabiliteReportController;
use App\Http\Controllers\ESBTPDossierPieceController;
use App\Http\Controllers\ESBTPPieceDossierController;
use App\Http\Controllers\ESBTPComptabiliteRelanceController;
use App\Http\Controllers\ESBTPEcheancierController;
use App\Http\Controllers\ESBTPContinuingEducationController;
use App\Http\Controllers\ESBTPCycleController;
use App\Http\Controllers\ESBTPEmploiTempsController;
use App\Http\Controllers\ESBTPEnseignantController;
use App\Http\Controllers\ESBTPEtudiantController;
use App\Http\Controllers\ESBTPEvaluationController;
use App\Http\Controllers\ESBTPFiliereController;
use App\Http\Controllers\ESBTPInscriptionApiController;
use App\Http\Controllers\ESBTPInscriptionController;
use App\Http\Controllers\ESBTPInscriptionPaiementController;
use App\Http\Controllers\RepriseVersementController;
use App\Http\Controllers\ESBTPLogsController;
use App\Http\Controllers\ESBTPMatiereController;
use App\Http\Controllers\ESBTPMatriculeConfigController;
use App\Http\Controllers\ESBTPNiveauEtudeController;
use App\Http\Controllers\ESBTPNoteController;
use App\Http\Controllers\ESBTPNotificationController;
use App\Http\Controllers\ESBTPPaywallConfigController;
use App\Http\Controllers\ESBTPPlanningGeneralController;
use App\Http\Controllers\ESBTPSeanceCoursController;
use App\Http\Controllers\ESBTPSecretaireController;
use App\Http\Controllers\ESBTPSpecialtyController;
use App\Http\Controllers\ESBTPStudentController;
use App\Http\Controllers\ESBTPStudentInscriptionRepairController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\NavbarController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TeacherController;
use App\Http\Controllers\TeacherDashboardController;
use App\Http\Controllers\TimetableController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\ESBTPAuditController;
// use App\Http\Controllers\ESBTP\ESBTPSecurityController; // COMMENTED - CONTROLLER NOT IMPLEMENTED

// Les routes notes/{note} du CRUD ne doivent pas capturer les URL fixes
// notes/export-excel : seuls des identifiants numériques désignent une note.
Route::pattern('note', '[0-9]+');

/*
|--------------------------------------------------------------------------
| Routes Web ESBTP-yAKRO
|--------------------------------------------------------------------------
|
| Ce fichier contient les routes essentielles pour le fonctionnement
| de l'application ESBTP-yAKRO, centrÃ© sur les fonctionnalitÃ©s spÃ©cifiÃ©es.
|
*/

// Debug routes â€” local environment only
if (app()->environment('local')) {
    Route::get('/debug-annees-simple', [ESBTPAnneeUniversitaireController::class, 'debug'])->name('debug-annees-simple');

    Route::get('/test-emploi-temps-show', function () {
        $controller = new ESBTPEmploiTempsController;
        $emploiTemps = \App\Models\ESBTPEmploiTemps::find(1);

        if (! $emploiTemps) {
            return response()->json(['error' => 'Emploi du temps not found'], 404);
        }

        return $controller->show($emploiTemps);
    });
}

// Route d'accueil â€” la landing publique vit dÃ©sormais sur klassci.com (Vercel /
// klassci-landing). Sur les sous-domaines tenant et sur l'apex Laravel, on
// redirige vers le login pour ne plus exposer de page marketing.
Route::get('/', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'accueil'])->name('welcome');

// Apercu partage sur les reseaux et messageries. Publique et sans
// authentification : un robot ne se connecte pas, et une image derriere
// un login ne s'afficherait jamais dans un apercu.
Route::get('/og-image.png', \App\Http\Controllers\OpenGraphImageController::class)
    ->name('og.image');

// PWA â€” manifest dynamique par tenant (hors auth : disponible avant login).
Route::get('/manifest.webmanifest', [\App\Http\Controllers\PwaController::class, 'manifest'])
    ->name('pwa.manifest');

// Les routes /inscriptions/{inscription} ne doivent pas capturer les routes
// statiques comme /inscriptions/create.
Route::pattern('inscription', '[0-9]+');

// Compatibilite anciens liens singuliers: la route canonique est
// esbtp.inscriptions.create (/esbtp/inscriptions/create).
Route::redirect('/inscription/create', '/esbtp/inscriptions/create')
    ->name('inscription.create');
Route::redirect('/esbtp/inscription/create', '/esbtp/inscriptions/create')
    ->name('esbtp.inscription.create');

// Pages publiques (docs, api-reference, changelog) â€” supprimÃ©es de Laravel.
// Elles sont dÃ©sormais servies en MDX par klassci-landing :
//   https://klassci.com/docs
//   https://klassci.com/docs/api-reference
//   https://klassci.com/docs/changelog

// Routes pour l'installation â€” verrouillÃ©es par install.lock dÃ¨s que l'app est installÃ©e
// (DB OK + superAdmin prÃ©sent + APP_INSTALLED=true). Sinon 404. Voir BlockInstallIfReady.
Route::prefix('install')->middleware('install.lock')->group(function () {
    Route::get('/', [InstallController::class, 'index'])->name('install.index');
    Route::get('/requirements', [InstallController::class, 'requirements'])->name('install.requirements');
    Route::get('/database', [InstallController::class, 'database'])->name('install.database');
    Route::post('/database', [InstallController::class, 'setupDatabase'])->name('install.setup-database');
    Route::get('/migration', [InstallController::class, 'migration'])->name('install.migration');
    Route::post('/migration', [InstallController::class, 'runMigration'])->name('install.run-migration');
    Route::get('/migration/etat', [InstallController::class, 'etatInitialisation'])->name('install.migration-etat');
    Route::get('/check-migrations', [InstallController::class, 'checkMigrations'])->name('install.check-migrations');
    Route::get('/admin', [InstallController::class, 'admin'])->name('install.admin');
    Route::post('/admin', [InstallController::class, 'setupAdmin'])->name('install.setup-admin');
    Route::get('/complete', [InstallController::class, 'complete'])->name('install.complete');
    Route::post('/complete', [InstallController::class, 'finalize'])->name('install.finalize');
    Route::get('/finalize', [InstallController::class, 'finalize'])->name('install.finalize.get');
});

// CSRF token refresh (keeps login/register forms alive when idle)
Route::get('/csrf-token-refresh', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'jetonCsrf'])->name('csrf.refresh');

// Routes auth + password reset + SSO â†’ extraites dans routes/auth.php (audit 2026-05-21,
// refactor god-code routes/web.php). require inline prÃ©serve le middleware group 'web'.
require __DIR__.'/auth.php';

// /contact-demo supprimÃ© : le formulaire de demande de dÃ©mo vit dÃ©sormais sur
// klassci.com (Vercel) et appelle directement contact@klassci.com via Web3Forms
// ou un endpoint Vercel API. ContactController::sendDemo peut Ãªtre supprimÃ©
// dans une PR de suivi si plus aucun usage interne ne le rÃ©clame.

// Routes pour la navbar (recherche, notifications, messages, actions rapides)
Route::middleware(['auth'])->group(function () {
    // Routes de recherche
    Route::get('/search', [SearchController::class, 'globalSearch'])->middleware('throttle:120,1')->name('search.global');
    Route::get('/search/results', [SearchController::class, 'searchResults'])->middleware('throttle:60,1')->name('search.results');

    // Fenêtre de rappel du gabarit, demandée par le navigateur quand l'heure est passée.
    Route::get('/gabarit/rappel-du-moment', \App\Http\Controllers\Gabarit\RappelDuMomentController::class)
        ->middleware('throttle:60,1')->name('gabarit.rappel-du-moment');

    // Routes pour les fonctionnalitÃ©s de la navbar
    Route::prefix('navbar')->name('navbar.')->group(function () {
        Route::get('/summary', [NavbarController::class, 'getSummary'])->name('summary');
        Route::get('/notifications', [NavbarController::class, 'getNotifications'])->name('notifications');
        Route::get('/messages', [NavbarController::class, 'getMessages'])->name('messages');
        Route::get('/quick-actions', [NavbarController::class, 'getQuickActions'])->name('quick-actions');
        Route::get('/stats', [NavbarController::class, 'getDashboardStats'])->name('stats');

        // Actions sur les notifications
        Route::post('/notifications/{id}/read', [NavbarController::class, 'markNotificationAsRead'])->name('notifications.read');
        Route::post('/notifications/mark-all-read', [NavbarController::class, 'markAllNotificationsAsRead'])->name('notifications.mark-all-read');
        Route::delete('/notifications/{id}/delete', [NavbarController::class, 'deleteNotification'])->name('notifications.delete');
        Route::delete('/notifications/delete-all', [NavbarController::class, 'deleteAllNotifications'])->name('notifications.delete-all');

        // Actions sur les messages
        Route::post('/messages/mark-all-read', [NavbarController::class, 'markAllMessagesAsRead'])->name('messages.mark-all-read');
        Route::delete('/messages/{id}/delete', [NavbarController::class, 'deleteMessage'])->name('messages.delete');
        Route::delete('/messages/delete-all', [NavbarController::class, 'deleteAllMessages'])->name('messages.delete-all');
    });

    // Route pour la page des notifications
    Route::get('/notifications', [ESBTPNotificationController::class, 'index'])->name('notifications.page');
    Route::post('/notifications/{id}/mark-as-read', [ESBTPNotificationController::class, 'markAsRead'])->name('notifications.mark-as-read');
    Route::post('/notifications/mark-all-as-read', [ESBTPNotificationController::class, 'markAllAsRead'])->name('notifications.mark-all-as-read');
    Route::get('/notifications/unread-count', [ESBTPNotificationController::class, 'getUnreadCount'])->name('notifications.unread-count');

    // L'ancienne page /settings était factice (formulaire qui n'enregistrait rien).
    // Les vrais réglages d'établissement vivent sur /esbtp/settings ; le nom de
    // route est conservé pour les liens existants.
    Route::redirect('/settings', '/esbtp/settings')->name('settings.index');
});

// Routes contrat expiration (AJAX â€” pas de middleware contract.expiry pour Ã©viter rÃ©cursion)
Route::middleware(['auth'])->prefix('contract-expiry')->name('contract-expiry.')->group(function () {
    Route::get('/status', [\App\Http\Controllers\ContractExpiryController::class, 'status'])->name('status');
    Route::post('/dismiss', [\App\Http\Controllers\ContractExpiryController::class, 'dismiss'])->name('dismiss');
});

require __DIR__.'/onboarding.php';

// Routes accessibles uniquement aprÃ¨s authentification
Route::middleware(['auth', 'installed', 'force.password.change'])->group(function () {
    // Dashboard - Route principale qui redirige vers le tableau de bord appropriÃ© selon le rÃ´le
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::middleware(['permission:identity.direct_studies'])->group(function () {
        Route::get('/dashboard/directeur-etudes', [\App\Http\Controllers\DirecteurEtudesDashboardController::class, 'index'])
            ->name('dashboard.directeur-etudes');
        Route::get('/dashboard/directeur-etudes/data', [\App\Http\Controllers\DirecteurEtudesDashboardController::class, 'data'])
            ->name('dashboard.directeur-etudes.data')
            ->middleware('throttle:120,1');
    });

    Route::middleware(['permission:identity.registrar'])->group(function () {
        Route::get('/dashboard/responsable-scolarite', [\App\Http\Controllers\ResponsableScolariteDashboardController::class, 'index'])
            ->name('dashboard.responsable-scolarite');
    });

    Route::middleware(['permission:identity.registrar_clerk'])->group(function () {
        Route::get('/dashboard/service-scolarite', [\App\Http\Controllers\ServiceScolariteDashboardController::class, 'index'])
            ->name('dashboard.service-scolarite');
    });

    Route::middleware(['permission:identity.enrollment_officer'])->group(function () {
        Route::get('/dashboard/agent-inscription', [\App\Http\Controllers\AgentInscriptionDashboardController::class, 'index'])
            ->name('dashboard.agent-inscription');
    });

    Route::middleware(['permission:identity.communicate'])->group(function () {
        Route::get('/dashboard/communication', [\App\Http\Controllers\CommunicationDashboardController::class, 'index'])
            ->name('dashboard.communication');
    });

    Route::middleware(['permission:mailpulse.view'])->prefix('esbtp/communication')->name('esbtp.communication.')->group(function () {
        Route::get('mailpulse', [\App\Http\Controllers\CommunicationMailPulseController::class, 'index'])
            ->name('mailpulse');
        Route::post('mailpulse/test', [\App\Http\Controllers\CommunicationMailPulseController::class, 'test'])
            ->middleware(['permission:mailpulse.send', 'throttle:10,1'])
            ->name('mailpulse.test');
    });

    Route::middleware(['permission:notes.window.manage'])->group(function () {
        Route::post('/esbtp/notes-windows', [\App\Http\Controllers\ESBTPNotesWindowController::class, 'store'])
            ->name('esbtp.notes-windows.store');
        Route::post('/esbtp/notes-windows/{notesWindow}/close', [\App\Http\Controllers\ESBTPNotesWindowController::class, 'close'])
            ->name('esbtp.notes-windows.close');
    });

    Route::post('/esbtp/documents/approvals', [\App\Http\Controllers\ESBTPDocumentApprovalController::class, 'store'])
        ->name('esbtp.documents.approvals.store');
    Route::post('/esbtp/documents/approvals/{approval}/approve', [\App\Http\Controllers\ESBTPDocumentApprovalController::class, 'approve'])
        ->name('esbtp.documents.approvals.approve');
    Route::post('/esbtp/documents/approvals/{approval}/reject', [\App\Http\Controllers\ESBTPDocumentApprovalController::class, 'reject'])
        ->name('esbtp.documents.approvals.reject');

    Route::middleware(['permission:reports.academic.rentree'])->get('/esbtp/rapports/rentree', [\App\Http\Controllers\AcademicPilotageReportController::class, 'rentree'])
        ->name('esbtp.rapports.rentree');
    Route::middleware(['permission:reports.academic.trimestre'])->get('/esbtp/rapports/semestre', [\App\Http\Controllers\AcademicPilotageReportController::class, 'trimestre'])
        ->name('esbtp.rapports.semestre');
    Route::middleware(['permission:reports.academic.trimestre'])->get('/esbtp/rapports/trimestre', [\App\Http\Controllers\AcademicPilotageReportController::class, 'ancienRapportSemestriel'])
        ->name('esbtp.rapports.trimestre');
    Route::middleware(['permission:reports.academic.annuel'])->get('/esbtp/rapports/annuel', [\App\Http\Controllers\AcademicPilotageReportController::class, 'annuel'])
        ->name('esbtp.rapports.annuel');
    Route::middleware(['permission:reports.academic.rentree'])->get('/esbtp/rapports/rentree/pdf', [\App\Http\Controllers\AcademicPilotageReportController::class, 'rentreePdf'])
        ->name('esbtp.rapports.rentree.pdf');
    Route::middleware(['permission:reports.academic.trimestre'])->get('/esbtp/rapports/semestre/pdf', [\App\Http\Controllers\AcademicPilotageReportController::class, 'trimestrePdf'])
        ->name('esbtp.rapports.semestre.pdf');
    Route::middleware(['permission:reports.academic.trimestre'])->get('/esbtp/rapports/trimestre/pdf', [\App\Http\Controllers\AcademicPilotageReportController::class, 'ancienRapportSemestriel'])
        ->name('esbtp.rapports.trimestre.pdf');
    Route::middleware(['permission:reports.academic.annuel'])->get('/esbtp/rapports/annuel/pdf', [\App\Http\Controllers\AcademicPilotageReportController::class, 'annuelPdf'])
        ->name('esbtp.rapports.annuel.pdf');
    // Aperçus inline : throttle généreux car ce sont des lectures.
    Route::middleware(['permission:reports.academic.rentree', 'throttle:60,1'])->get('/esbtp/rapports/rentree/pdf/preview', [\App\Http\Controllers\AcademicPilotageReportController::class, 'rentreePdfPreview'])
        ->name('esbtp.rapports.rentree.pdf-preview');
    Route::middleware(['permission:reports.academic.trimestre', 'throttle:60,1'])->get('/esbtp/rapports/semestre/pdf/preview', [\App\Http\Controllers\AcademicPilotageReportController::class, 'trimestrePdfPreview'])
        ->name('esbtp.rapports.semestre.pdf-preview');
    Route::middleware(['permission:reports.academic.trimestre'])->get('/esbtp/rapports/trimestre/pdf/preview', [\App\Http\Controllers\AcademicPilotageReportController::class, 'ancienRapportSemestriel'])
        ->name('esbtp.rapports.trimestre.pdf-preview');
    Route::middleware(['permission:reports.academic.annuel', 'throttle:60,1'])->get('/esbtp/rapports/annuel/pdf/preview', [\App\Http\Controllers\AcademicPilotageReportController::class, 'annuelPdfPreview'])
        ->name('esbtp.rapports.annuel.pdf-preview');

    // Effectifs par classe : droits de consultation distincts du droit d'export.
    Route::middleware(['permission:reports.view'])->get('/esbtp/rapports/effectifs', [\App\Http\Controllers\ClasseEffectifsReportController::class, 'index'])
        ->name('esbtp.rapports.effectifs.index');
    Route::middleware(['permission:reports.view', 'throttle:60,1'])->get('/esbtp/rapports/effectifs/data', [\App\Http\Controllers\ClasseEffectifsReportController::class, 'data'])
        ->name('esbtp.rapports.effectifs.data');
    Route::middleware(['permission:reports.view', 'permission:reports.generate', 'throttle:30,1'])->get('/esbtp/rapports/effectifs/pdf/preview', [\App\Http\Controllers\ClasseEffectifsReportController::class, 'preview'])
        ->name('esbtp.rapports.effectifs.pdf-preview');
    Route::middleware(['permission:reports.view', 'permission:reports.generate', 'throttle:10,1'])->get('/esbtp/rapports/effectifs/pdf', [\App\Http\Controllers\ClasseEffectifsReportController::class, 'download'])
        ->name('esbtp.rapports.effectifs.pdf');

    // Situation financière des classes — chaque endpoint est protégé par les permissions effectives.
    Route::prefix('esbtp/comptabilite/suivi-classes')->name('esbtp.comptabilite.suivi-classes.')->group(function () {
        $c = \App\Http\Controllers\ESBTPSuiviClassesController::class;
        Route::get('/', [$c, 'index'])->name('index');
        Route::get('/data', [$c, 'data'])->middleware('throttle:60,1')->name('data');
        Route::get('/pdf/preview', [$c, 'preview'])->middleware('throttle:30,1')->name('pdf-preview');
        Route::get('/pdf', [$c, 'downloadPdf'])->middleware('throttle:10,1')->name('pdf');
        Route::get('/excel', [$c, 'downloadExcel'])->middleware('throttle:10,1')->name('excel');
        Route::get('/{classe}/details', [$c, 'details'])
            ->middleware(['can:comptabilite.suivi_classes.view_details', 'throttle:60,1'])
            ->whereNumber('classe')
            ->name('details');
    });

    // Lot 9 â€” Dashboard widget-based (universel, gated par permissions)
    // Premier consommateur : rÃ´les custom (Lot 8). Accessible Ã  tous via /dashboard/widgets.
    Route::prefix('dashboard/widgets')->name('dashboard.widgets.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DashboardWidgetController::class, 'index'])->name('index');
        Route::get('/configure', [\App\Http\Controllers\DashboardWidgetController::class, 'configure'])->name('configure');
        Route::post('/update', [\App\Http\Controllers\DashboardWidgetController::class, 'update'])->name('update');
        Route::post('/reset', [\App\Http\Controllers\DashboardWidgetController::class, 'reset'])->name('reset');
    });

    // Route de test debug mode â€” local environment only (audit 2026-05-21).
    // Avant: gated by config('app.debug') qui peut Ãªtre true en prod par erreur de config.
    if (app()->environment('local')) {
        Route::get('/test-debug-mode', function () {
            return view('test-debug-mode');
        })->name('test.debug.mode');
    }

    // Routes spÃ©cifiques pour chaque type de tableau de bord
    Route::middleware(['role:superAdmin'])->group(function () {
        Route::get('/dashboard/superadmin', [DashboardController::class, 'superadmin'])->name('dashboard.superadmin');
    });

    Route::middleware(['role:secretaire'])->group(function () {
        Route::get('/dashboard/secretaire', [DashboardController::class, 'secretaire'])->name('dashboard.secretaire');
    });

    Route::middleware(['role:etudiant'])->group(function () {
        Route::get('/dashboard/etudiant', [DashboardController::class, 'etudiant'])->name('dashboard.etudiant');
    });

    Route::middleware(['role:enseignant|teacher'])->group(function () {
        Route::get('/dashboard/teacher', [TeacherDashboardController::class, 'index'])->name('teacher.dashboard');
        Route::get('/dashboard/teacher/timetable', [TeacherDashboardController::class, 'showTimetable'])->name('teacher.timetable');
        Route::get('/dashboard/teacher/grades', [TeacherDashboardController::class, 'showGrades'])->name('teacher.grades');
        Route::get('/dashboard/teacher/grades/{evaluation}/note-modal', [TeacherDashboardController::class, 'getNoteModal'])->name('teacher.grades.note-modal');
        Route::post('/dashboard/teacher/grades/{evaluation}/notes', [TeacherDashboardController::class, 'storeNote'])->name('teacher.grades.note-store');
        Route::get('/dashboard/teacher/grades/{evaluation}/card', [TeacherDashboardController::class, 'refreshEvaluationCard'])->name('teacher.grades.card');
        Route::get('/dashboard/teacher/attendance', [TeacherDashboardController::class, 'showAttendance'])->name('teacher.attendance');
        Route::get('/dashboard/teacher/availability', [TeacherDashboardController::class, 'showAvailability'])->name('teacher.availability');
        Route::post('/dashboard/teacher/availability', [TeacherDashboardController::class, 'updateAvailability'])->name('teacher.availability.update');
        Route::get('/dashboard/teacher/roll-call/{seance}', [TeacherDashboardController::class, 'showRollCall'])->name('teacher.roll-call');
        Route::post('/dashboard/teacher/roll-call/{seance}', [TeacherDashboardController::class, 'storeRollCall'])->name('teacher.roll-call.store');
        Route::post('/dashboard/teacher/close-course/{seance}', [TeacherDashboardController::class, 'closeCourse'])->name('teacher.close-course');
        Route::get('/teacher/profile', [TeacherController::class, 'profile'])->name('teacher.profile');
        Route::put('/teacher/profile', [TeacherController::class, 'updateProfile'])->name('teacher.profile.update');
        Route::put('/teacher/profile/password', [TeacherController::class, 'updatePassword'])->name('teacher.profile.password.update');
        Route::get('/teacher/select-call-type/{seance}', [App\Http\Controllers\ESBTP\TeacherAttendanceController::class, 'selectCallType'])->name('teacher.select-call-type');
        Route::post('/teacher/seances/{seance}/prolongation', [App\Http\Controllers\ESBTP\ProlongationSeanceController::class, 'demander'])->whereNumber('seance')->middleware('throttle:10,1')->name('teacher.prolongation.demander');

        // Routes pour les rapports de sÃ©ance
        Route::get('/teacher/session-report/create/{seance}', [App\Http\Controllers\ESBTP\SessionReportController::class, 'create'])->name('teacher.session-report.create');
        Route::post('/teacher/session-report/store/{seance}', [App\Http\Controllers\ESBTP\SessionReportController::class, 'store'])->name('teacher.session-report.store');
        Route::get('/teacher/session-reports', [App\Http\Controllers\ESBTP\SessionReportController::class, 'index'])->name('teacher.session-report.index');
        Route::get('/teacher/session-report/{report}', [App\Http\Controllers\ESBTP\SessionReportController::class, 'show'])->name('teacher.session-report.show');
        Route::get('/teacher/session-report/{report}/edit', [App\Http\Controllers\ESBTP\SessionReportController::class, 'edit'])->name('teacher.session-report.edit');
        Route::put('/teacher/session-report/{report}', [App\Http\Controllers\ESBTP\SessionReportController::class, 'update'])->name('teacher.session-report.update');
    });

    // Routes pour la gestion du profil admin, enseignants et coordinateurs
    Route::middleware(['permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer|identity.communicate'])->group(function () {
        Route::get('/admin/profile', [AdminProfileController::class, 'index'])->name('admin.profile');
        Route::put('/admin/profile/update', [AdminProfileController::class, 'update'])->name('admin.profile.update');
        Route::put('/admin/profile/update-professional', [AdminProfileController::class, 'updateProfessionalInfo'])->name('admin.profile.update.professional');
        Route::put('/admin/profile/update-password', [AdminProfileController::class, 'updatePassword'])->name('admin.password.update');
    });

    // Routes pour la gestion du profil coordinateur
    Route::middleware(['role:coordinateur'])->group(function () {
        Route::get('/coordinateur/profile', [AdminProfileController::class, 'index'])->name('coordinateur.profile');
        Route::put('/coordinateur/profile/update', [AdminProfileController::class, 'update'])->name('coordinateur.profile.update');
        Route::put('/coordinateur/profile/update-professional', [AdminProfileController::class, 'updateProfessionalInfo'])->name('coordinateur.profile.update.professional');
        Route::put('/coordinateur/profile/update-password', [AdminProfileController::class, 'updatePassword'])->name('coordinateur.password.update');

        // Dashboard coordinateur â€” AJAX data refresh
        Route::get('/coordinateur/dashboard-data', [App\Http\Controllers\DashboardController::class, 'coordinateurDashboardData'])->name('coordinateur.dashboard-data');

    });

    // Tableau de bord des prÃ©sences â€” accessible coordinateur, secrÃ©taire, superAdmin
    Route::middleware(['auth', 'role:coordinateur|secretaire|superAdmin|directeurEtudes', 'permission:module.presences.access'])->group(function () {
        Route::get('/coordinateur/attendance-dashboard', [App\Http\Controllers\CoordinateurDashboardController::class, 'attendanceDashboard'])->name('coordinateur.attendance-dashboard');
        Route::get('/coordinateur/attendance-dashboard/data', [App\Http\Controllers\CoordinateurDashboardController::class, 'attendanceDashboardData'])->name('coordinateur.attendance-dashboard.data')->middleware('throttle:120,1');
        Route::get('/coordinateur/recent-activities', [App\Http\Controllers\CoordinateurDashboardController::class, 'getRecentActivities'])->name('coordinateur.recent-activities');
        Route::post('/coordinateur/daily-report', [App\Http\Controllers\CoordinateurDashboardController::class, 'generateDailyReport'])->name('coordinateur.daily-report');
    });

    // Routes pour les fonctionnalitÃ©s ESBTP
    Route::prefix('esbtp')->name('esbtp.')->group(function () {
        // Corbeille des demandes de reinscription deposees en ligne.
        // La conversion passe par le flux canonique : aucune re-saisie.
        Route::prefix('reinscriptions')->middleware(['auth', 'paywall'])->name('reinscription-demandes.')->group(function () {
            // L'ancienne corbeille : la file des demandes la remplace.
            Route::get('/demandes', [\App\Http\Controllers\ESBTP\ESBTPDemandesInscriptionController::class, 'depuisLAncienneCorbeille'])
                ->defaults('type', \App\Domain\Admissions\FileDesDemandes::TYPE_REINSCRIPTION)->name('index');
            Route::post('/demandes/{demande}/convertir', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionDemandeController::class, 'convertir'])
                ->middleware('throttle:30,1')->name('convertir');
            Route::post('/demandes/{demande}/rejeter', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionDemandeController::class, 'rejeter'])
                ->middleware('throttle:30,1')->name('rejeter');
            Route::get('/demandes/{demande}/proposition', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionDemandeController::class, 'proposition'])
                ->middleware('throttle:60,1')->name('proposition');
        });

        // Candidatures des NOUVEAUX eleves, deposees depuis klassci.com.
        // Corbeille jumelle de celle des reinscriptions, mais sans conversion
        // automatique : admettre un nouveau est une decision, pas la
        // reconduction d'un dossier qui existe deja.
        Route::prefix('inscriptions')->middleware(['auth', 'paywall'])->name('candidatures.')->group(function () {
            // L'ancienne corbeille : la file des demandes la remplace.
            Route::get('/candidatures', [\App\Http\Controllers\ESBTP\ESBTPDemandesInscriptionController::class, 'depuisLAncienneCorbeille'])
                ->defaults('type', \App\Domain\Admissions\FileDesDemandes::TYPE_NOUVELLE)->name('index');
            Route::post('/candidatures/{candidature}/accepter', [\App\Http\Controllers\ESBTP\ESBTPCandidatureController::class, 'accepter'])
                ->middleware('throttle:30,1')->name('accepter');
            Route::post('/candidatures/{candidature}/rejeter', [\App\Http\Controllers\ESBTP\ESBTPCandidatureController::class, 'rejeter'])
                ->middleware('throttle:30,1')->name('rejeter');
        });

        // Demandes d'inscription : candidatures et demandes de reinscription dans
        // une seule file. Lecture et preparation ici ; les decisions restent sur
        // les routes des deux corbeilles, qui repondent aussi en JSON.
        Route::prefix('inscriptions/demandes')->middleware(['auth', 'paywall'])->name('demandes.')->group(function () {
            $c = \App\Http\Controllers\ESBTP\ESBTPDemandesInscriptionController::class;
            $lire = 'permission:inscriptions.candidatures.view|reinscriptions.demandes.view';
            Route::get('/', [$c, 'index'])->middleware($lire)->name('index');
            Route::get('/creneaux', [$c, 'creneaux'])->middleware(['permission:inscriptions.rdv.manage', 'throttle:60,1'])->name('creneaux');
            Route::get('/classes', [$c, 'classesParAnnee'])
                ->middleware(['permission:reinscriptions.demandes.process', 'throttle:120,1'])
                ->name('classes-par-annee');
            Route::get('/parents', [$c, 'parents'])
                ->middleware(['permission:inscriptions.candidatures.process', 'can:inscriptions.ouvrir-formulaire', 'throttle:120,1'])
                ->name('parents');
            Route::get('/nouvelle/{candidature}/classes', [$c, 'classesPourAnnee'])
                ->middleware(['permission:inscriptions.candidatures.process', 'can:inscriptions.ouvrir-formulaire', 'throttle:120,1'])
                ->name('classes-annee');
            Route::get('/nouvelle/{candidature}/inscription', [$c, 'preparerInscription'])
                ->middleware(['permission:inscriptions.candidatures.process', 'can:inscriptions.ouvrir-formulaire', 'throttle:60,1'])
                ->name('preparer-inscription');
            Route::get('/{type}/{id}', [$c, 'dossier'])->middleware([$lire, 'throttle:120,1'])
                ->whereIn('type', ['nouvelle', 'reinscription'])->whereNumber('id')->name('dossier');
            Route::post('/{type}/{id}/rendez-vous', [$c, 'fixerRendezVous'])->middleware(['permission:inscriptions.rdv.manage', 'throttle:30,1'])
                ->whereIn('type', ['nouvelle', 'reinscription'])->whereNumber('id')->name('rendez-vous');
        });

        Route::prefix('inscriptions')->middleware(['auth', 'paywall'])->name('rendez-vous.')->group(function () {
            Route::get('/rendez-vous', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'index'])
                ->middleware('permission:inscriptions.rdv.view')
                ->name('index');
            Route::post('/rendez-vous/reglages', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'enregistrerReglages'])
                ->middleware(['permission:inscriptions.rdv.configure', 'throttle:20,1'])
                ->name('reglages');
            Route::post('/rendez-vous/generer', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'generer'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:10,1'])
                ->name('generer');
            Route::post('/rendez-vous/placer', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'placer'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:5,1'])
                ->name('placer');
            // Retrouver le rendez-vous d'une famille sans connaitre le jour.
            Route::get('/rendez-vous/recherche', [\App\Http\Controllers\ESBTP\ESBTPRendezVousRechercheController::class, 'index'])
                ->middleware(['permission:inscriptions.rdv.view|inscriptions.rdv.accueil', 'throttle:120,1'])
                ->name('recherche');
            // Accueil du jour au guichet : liste a cocher, absences deduites, reprogrammation, appels notes.
            Route::prefix('/rendez-vous/accueil')->middleware('permission:inscriptions.rdv.accueil')->name('accueil.')->group(function () {
                $c = \App\Http\Controllers\ESBTP\ESBTPRendezVousAccueilController::class;
                Route::get('/', [$c, 'index'])->name('index');
                Route::get('/creneaux', [$c, 'creneaux'])->middleware('throttle:60,1')->name('creneaux');
                Route::post('/non-venues/reprogrammer', [$c, 'reprogrammerNonVenues'])->middleware('throttle:10,1')->name('non-venues');
                Route::post('/{reservation}/recu', [$c, 'recu'])->middleware('throttle:120,1')->name('recu');
                Route::post('/{reservation}/annuler', [$c, 'annuler'])->middleware('throttle:120,1')->name('annuler');
                Route::post('/{reservation}/reprogrammer', [$c, 'reprogrammer'])->middleware('throttle:30,1')->name('reprogrammer');
                Route::post('/{reservation}/prevenue', [$c, 'prevenue'])->middleware('throttle:120,1')->name('prevenue');
                Route::post('/{reservation}/prevenue/annuler', [$c, 'annulerPrevenue'])->middleware('throttle:60,1')->name('prevenue.annuler');
            });
            // Liste d'appel des familles qu'aucun courriel n'a prevenues.
            Route::prefix('/rendez-vous/familles-a-prevenir')->middleware('permission:inscriptions.rdv.view')->name('familles.')->group(function () {
                $c = \App\Http\Controllers\ESBTP\ESBTPRendezVousExportController::class;
                Route::get('/apercu', [$c, 'apercu'])->middleware('throttle:60,1')->name('apercu');
                Route::get('/pdf', [$c, 'pdf'])->middleware('throttle:10,1')->name('pdf');
                Route::get('/excel', [$c, 'excel'])->middleware('throttle:10,1')->name('excel');
            });
            // Feuille de suivi a imprimer : la semaine affichee, ou une journee.
            Route::prefix('/rendez-vous/feuille')->middleware('permission:inscriptions.rdv.view|inscriptions.rdv.accueil')->name('feuille.')->group(function () {
                $c = \App\Http\Controllers\ESBTP\ESBTPRendezVousFeuilleController::class;
                Route::get('/apercu', [$c, 'apercu'])->middleware('throttle:60,1')->name('apercu');
                Route::get('/pdf', [$c, 'pdf'])->middleware('throttle:10,1')->name('pdf');
                Route::get('/excel', [$c, 'excel'])->middleware('throttle:10,1')->name('excel');
            });
            // Appele en boucle par l'ecran, un paquet borne a la fois : le debit
            // tient compte de cette boucle (15 par paquet, 60 paquets/min).
            Route::post('/rendez-vous/convocations/envoyer', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'envoyerConvocations'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:60,1'])
                ->name('convocations.envoyer');
            Route::post('/rendez-vous/convocations/remettre', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'remettreConvocations'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:10,1'])
                ->name('convocations.remettre');
            Route::post('/rendez-vous/{creneau}/ouvrir', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'ouvrir'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:60,1'])
                ->name('ouvrir');
            Route::post('/rendez-vous/{creneau}/fermer', [\App\Http\Controllers\ESBTP\ESBTPRendezVousController::class, 'fermer'])
                ->middleware(['permission:inscriptions.rdv.manage', 'throttle:60,1'])
                ->name('fermer');
        });

        // Routes protÃ©gÃ©es pour les super-administrateurs, secrÃ©taires, coordinateurs et enseignants
        Route::middleware(['auth', 'permission:admin.access', 'paywall'])->group(function () {
            // Nouveau systÃ¨me de catÃ©gories de frais ESBTP
            Route::get('frais', [\App\Http\Controllers\ESBTPFraisController::class, 'index'])->name('frais.index');
            Route::get('frais/configure', [\App\Http\Controllers\ESBTPFraisController::class, 'configure'])->name('frais.configure');
            Route::get('frais/optional-config', [\App\Http\Controllers\ESBTPFraisController::class, 'optionalConfig'])->name('frais.optional-config');
            Route::post('frais/save-assignment', [\App\Http\Controllers\ESBTPFraisController::class, 'saveAssignment'])->name('frais.save-assignment');
            Route::get('frais/get-categories', [\App\Http\Controllers\ESBTPFraisController::class, 'getCategories'])->name('frais.get-categories');
            Route::post('frais/update-configuration', [\App\Http\Controllers\ESBTPFraisController::class, 'updateConfiguration'])->name('frais.update-configuration');
            Route::get('frais/preview-level-targets', [\App\Http\Controllers\ESBTPFraisController::class, 'previewLevelTargets'])->name('frais.preview-level-targets');
            Route::post('frais/apply-level-configuration', [\App\Http\Controllers\ESBTPFraisController::class, 'applyLevelConfiguration'])->name('frais.apply-level-configuration');
            Route::post('frais/{category}/toggle', [\App\Http\Controllers\ESBTPFraisController::class, 'toggleCategory'])->name('frais.toggle');
            Route::post('frais/{fraisCategory}/toggle-active', [\App\Http\Controllers\ESBTPFraisController::class, 'toggleActive'])->name('frais.toggle-active');
            Route::post('frais/reset-defaults', [\App\Http\Controllers\ESBTPFraisController::class, 'resetDefaults'])->name('frais.reset-defaults');
            Route::resource('frais', \App\Http\Controllers\ESBTPFraisController::class)
                ->except(['index'])
                ->whereNumber('frai'); // Ã©vite que frais/all-variants etc. soient capturÃ©s par show
                // /!\ Laravel auto-singularise 'frais' en 'frai' pour le param ; le controller utilise $frai.

            // Routes API pour les variants
            Route::get('frais/class-details/{filiere}/{niveau}', [\App\Http\Controllers\ESBTPFraisController::class, 'getClassDetails'])->name('frais.class-details');
            Route::get('frais/category-variants/{category}', [\App\Http\Controllers\ESBTPFraisController::class, 'getCategoryVariants'])->name('frais.category-variants');
            Route::get('frais/all-variants', [\App\Http\Controllers\ESBTPFraisController::class, 'getAllVariants'])->name('frais.all-variants');
            Route::post('frais/variants', [\App\Http\Controllers\ESBTPFraisController::class, 'storeVariant'])->name('frais.variants.store');
            Route::put('frais/variants/{variant}', [\App\Http\Controllers\ESBTPFraisController::class, 'updateVariant'])->name('frais.variants.update');
            Route::delete('frais/variants/{variant}', [\App\Http\Controllers\ESBTPFraisController::class, 'destroyVariant'])->name('frais.variants.destroy');

            // Routes pour l'Ã©dition inline des configurations
            Route::put('frais/configurations/{configuration}', [\App\Http\Controllers\ESBTPFraisController::class, 'updateConfigurationInline'])->name('frais.configurations.update');
            Route::post('frais/configurations/{configuration}/toggle', [\App\Http\Controllers\ESBTPFraisController::class, 'toggleConfigurationStatus'])->name('frais.configurations.toggle');
            Route::get('frais/configurations/{configuration}/options', [\App\Http\Controllers\ESBTPFraisController::class, 'getConfigurationOptions'])->name('frais.configurations.options');

            // Routes pour l'Ã©dition inline des options
            Route::put('frais/options/{option}', [\App\Http\Controllers\ESBTPFraisController::class, 'updateOption'])->name('frais.options.update');
            Route::post('frais/options/{option}/toggle', [\App\Http\Controllers\ESBTPFraisController::class, 'toggleOptionStatus'])->name('frais.options.toggle');
            Route::delete('frais/options/{option}', [\App\Http\Controllers\ESBTPFraisController::class, 'destroyOption'])->name('frais.options.destroy');

            // Routes pour les assignations d'options
            Route::get('frais/options/{option}/assignments', [\App\Http\Controllers\ESBTPFraisController::class, 'getOptionAssignments'])->name('frais.options.assignments');
            Route::post('frais/options/assignments', [\App\Http\Controllers\ESBTPFraisController::class, 'saveOptionAssignments'])->name('frais.options.assignments.save');
            Route::delete('frais/assignments/{assignment}', [\App\Http\Controllers\ESBTPFraisController::class, 'removeAssignment'])->name('frais.assignments.remove');
            Route::delete('frais/options/{option}/assignments', [\App\Http\Controllers\ESBTPFraisController::class, 'clearOptionAssignments'])->name('frais.options.assignments.clear');

            // Routes API pour les relances automatiques
            // Liste des debiteurs et relances : ce groupe ne demande qu'admin.access.
            Route::get('frais/{category}/overdue-students', [\App\Http\Controllers\ESBTPFraisController::class, 'getStudentsWithOverduePayments'])
                ->middleware('can:finances.etudiants.voir')
                ->name('frais.overdue-students');
            Route::post('frais/{category}/schedule-reminders', [\App\Http\Controllers\ESBTPFraisController::class, 'scheduleAutomaticReminders'])
                ->middleware('permission:comptabilite.relances.send')
                ->name('frais.schedule-reminders');

            // Routes pour les souscriptions aux frais optionnels â€” gates inscriptions.edit (touche billing)
            Route::middleware('permission:inscriptions.edit')->group(function () {
                Route::post('inscriptions/{inscription}/subscribe-optional-fee', [\App\Http\Controllers\ESBTPInscriptionPaiementController::class, 'subscribeToOptionalFee'])->name('inscriptions.subscribe-optional-fee');
                Route::post('inscriptions/{inscription}/unsubscribe-optional-fee', [\App\Http\Controllers\ESBTPInscriptionPaiementController::class, 'unsubscribeFromOptionalFee'])->name('inscriptions.unsubscribe-optional-fee');
            });


            // Routes pour les rÃ´les et permissions
            Route::resource('roles', \App\Http\Controllers\ESBTP\RoleController::class)->middleware(['role:superAdmin']);
        });

        // Accès individuel aux documents, sans identité métier imposée.
        Route::middleware(['auth', 'paywall'])->group(function () {
            Route::get('/etudiants/{etudiant}/certificat-preview', [ESBTPEtudiantController::class, 'previewCertificat'])
                ->name('etudiants.certificat.preview')
                ->middleware(['permission:documents.view|documents.print|documents.approve|certificates.view|certificates.print']);
            Route::get('/etudiants/{etudiant}/certificat', [ESBTPEtudiantController::class, 'genererCertificat'])
                ->name('etudiants.certificat')
                ->middleware(['permission:documents.print|certificates.print', 'throttle:60,1']);
            Route::get('/etudiants/{etudiant}/certificat/preview-pdf', [ESBTPEtudiantController::class, 'previewCertificatPdf'])
                ->name('etudiants.certificat.preview-pdf')
                ->middleware(['permission:documents.print|certificates.print', 'throttle:60,1']);
            Route::patch('/etudiants/{etudiant}/certificat/moyenne-historique/{inscription}', [ESBTPEtudiantController::class, 'enregistrerMoyenneAnnuelleHistorique'])->name('etudiants.certificat.moyenne-historique')->middleware(['permission:documents.view|documents.print|documents.approve|certificates.view|certificates.print', 'permission:students.view', 'permission:bulletins.edit']);
            // Routes pour les attestations de frÃ©quentation
            Route::post('/etudiants/{etudiant}/attestation-frequentation/{inscription}/regulariser', \App\Http\Controllers\RegulariserAttestationController::class)
                ->whereNumber(['etudiant', 'inscription'])
                ->name('etudiants.attestation.regulariser')
                ->middleware(['permission:inscriptions.edit_completed', 'permission:inscriptions.edit', 'permission:documents.approve', 'throttle:10,1']);
            Route::get('/etudiants/{etudiant}/attestation-frequentation-preview', [ESBTPEtudiantController::class, 'previewAttestationFrequentation'])
                ->name('etudiants.attestation-frequentation.preview')
                ->middleware(['permission:documents.view|documents.print|documents.approve|attestations.view|attestations.print']);
            Route::get('/etudiants/{etudiant}/attestation-frequentation', [ESBTPEtudiantController::class, 'genererAttestationFrequentation'])
                ->name('etudiants.attestation-frequentation')
                ->middleware(['permission:documents.print|attestations.print', 'throttle:60,1']);
            Route::get('/etudiants/{etudiant}/attestation-frequentation/preview-pdf', [ESBTPEtudiantController::class, 'previewAttestationFrequentationPdf'])
                ->name('etudiants.attestation-frequentation.preview-pdf')
                ->middleware(['permission:documents.print|attestations.print', 'throttle:60,1']);

        });

        Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer', 'paywall'])->group(function () {

            // Routes pour les filiÃ¨res â€” gates per-mÃ©thode (avant: middleware OR'd cassÃ© qui laissait passer view â†’ write)
            // /!\ Les routes statiques (create) DOIVENT Ãªtre dÃ©clarÃ©es AVANT les routes paramÃ©trÃ©es ({filiere})
            // sinon Laravel matche '/filieres/create' comme '/filieres/{filiere=create}' â†’ 404.
            Route::middleware('permission:filieres.create')->group(function () {
                Route::get('filieres/create', [ESBTPFiliereController::class, 'create'])->name('filieres.create');
                Route::post('filieres', [ESBTPFiliereController::class, 'store'])->name('filieres.store');
            });
            Route::middleware('permission:filieres.view')->group(function () {
                Route::get('filieres', [ESBTPFiliereController::class, 'index'])->name('filieres.index');
                Route::get('filieres/{filiere}', [ESBTPFiliereController::class, 'show'])->name('filieres.show');
            });
            Route::middleware('permission:filieres.edit')->group(function () {
                Route::get('filieres/{filiere}/edit', [ESBTPFiliereController::class, 'edit'])->name('filieres.edit');
                Route::match(['put', 'patch'], 'filieres/{filiere}', [ESBTPFiliereController::class, 'update'])->name('filieres.update');
            });
            Route::delete('filieres/{filiere}', [ESBTPFiliereController::class, 'destroy'])
                ->name('filieres.destroy')
                ->middleware('permission:filieres.delete');

            // AJAX â€” Sorties BTS Tronc Commun depuis la page show d'une filiÃ¨re TC
            // Permission contrÃ´lÃ©e dans le controller (bts_tronc_commun.manage_targets)
            Route::post('filieres/{filiere}/sorties-tc', [ESBTPFiliereController::class, 'addSortieTC'])
                ->middleware('throttle:30,1')
                ->name('filieres.sorties-tc.add');
            Route::patch('filieres/{filiere}/sorties-tc/{target}/toggle', [ESBTPFiliereController::class, 'toggleSortieTC'])
                ->middleware('throttle:60,1')
                ->name('filieres.sorties-tc.toggle');
            Route::delete('filieres/{filiere}/sorties-tc/{target}', [ESBTPFiliereController::class, 'removeSortieTC'])
                ->middleware('throttle:30,1')
                ->name('filieres.sorties-tc.remove');

            // Routes pour les niveaux d'Ã©tudes â€” gates per-mÃ©thode
            // /!\ Les routes statiques (create) DOIVENT Ãªtre dÃ©clarÃ©es AVANT les routes paramÃ©trÃ©es.
            Route::middleware('permission:niveaux.create')->group(function () {
                Route::get('niveaux-etudes/create', [ESBTPNiveauEtudeController::class, 'create'])->name('niveaux-etudes.create');
                Route::post('niveaux-etudes', [ESBTPNiveauEtudeController::class, 'store'])->name('niveaux-etudes.store');
            });
            Route::middleware('permission:niveaux.view')->group(function () {
                Route::get('niveaux-etudes', [ESBTPNiveauEtudeController::class, 'index'])->name('niveaux-etudes.index');
                Route::get('niveaux-etudes/{niveaux_etude}', [ESBTPNiveauEtudeController::class, 'show'])->name('niveaux-etudes.show');
            });
            Route::middleware('permission:niveaux.edit')->group(function () {
                Route::get('niveaux-etudes/{niveaux_etude}/edit', [ESBTPNiveauEtudeController::class, 'edit'])->name('niveaux-etudes.edit');
                Route::match(['put', 'patch'], 'niveaux-etudes/{niveaux_etude}', [ESBTPNiveauEtudeController::class, 'update'])->name('niveaux-etudes.update');
            });
            Route::delete('niveaux-etudes/{niveaux_etude}', [ESBTPNiveauEtudeController::class, 'destroy'])
                ->name('niveaux-etudes.destroy')
                ->middleware('permission:niveaux.delete');

            // Routes pour les annÃ©es universitaires â€” set-current dÃ©diÃ© + per-mÃ©thode (avant: AUCUN gate)
            Route::post('annees-universitaires/{anneesUniversitaire}/set-current', [ESBTPAnneeUniversitaireController::class, 'setCurrent'])
                ->name('annees-universitaires.set-current')
                ->middleware('permission:annees.set_current');
            // /!\ Les routes statiques (create) DOIVENT Ãªtre dÃ©clarÃ©es AVANT les routes paramÃ©trÃ©es.
            Route::middleware('permission:annees.create')->group(function () {
                Route::get('annees-universitaires/create', [ESBTPAnneeUniversitaireController::class, 'create'])->name('annees-universitaires.create');
                Route::post('annees-universitaires', [ESBTPAnneeUniversitaireController::class, 'store'])->name('annees-universitaires.store');
            });
            Route::middleware('permission:annees.view')->group(function () {
                Route::get('annees-universitaires', [ESBTPAnneeUniversitaireController::class, 'index'])->name('annees-universitaires.index');
                Route::get('annees-universitaires/{anneesUniversitaire}', [ESBTPAnneeUniversitaireController::class, 'show'])->name('annees-universitaires.show');
            });
            Route::middleware('permission:annees.edit')->group(function () {
                Route::get('annees-universitaires/{anneesUniversitaire}/edit', [ESBTPAnneeUniversitaireController::class, 'edit'])->name('annees-universitaires.edit');
                Route::match(['put', 'patch'], 'annees-universitaires/{anneesUniversitaire}', [ESBTPAnneeUniversitaireController::class, 'update'])->name('annees-universitaires.update');
            });
            Route::delete('annees-universitaires/{anneesUniversitaire}', [ESBTPAnneeUniversitaireController::class, 'destroy'])
                ->name('annees-universitaires.destroy')
                ->middleware('permission:annees.delete');

            // Debug route â€” local environment only (audit 2026-05-21)
            if (app()->environment('local')) {
                Route::get('debug-annees', [ESBTPAnneeUniversitaireController::class, 'debug'])
                    ->name('debug-annees');
            }

        });

        Route::middleware(['auth', 'permission:admin.access', 'paywall'])->group(function () {
            // Routes pour les cycles de formation
            Route::resource('cycles', ESBTPCycleController::class);
            Route::post('cycles/{id}/restore', [ESBTPCycleController::class, 'restore'])->name('cycles.restore');
            Route::delete('cycles/{id}/force-delete', [ESBTPCycleController::class, 'forceDelete'])->name('cycles.force-delete');

            // Routes pour les secrÃ©taires
            Route::resource('secretaires', ESBTPSecretaireController::class);
            Route::post('secretaires/{secretaire}/reset-password', [ESBTPSecretaireController::class, 'resetPassword'])
                ->middleware('throttle:5,1')
                ->name('secretaires.reset-password');


            // Routes de modification des classes â€” gates per-mÃ©thode (avant: middleware OR'd)
            // Les routes d'ecriture des classes (create/store/edit/update/destroy) ont ete
            // deplacees dans le groupe qui porte deja les routes de lecture des classes.
            // Elles restaient ici derriere le portail grossier `admin.access`, que les roles
            // de scolarite (serviceScolarite, responsableScolarite) n'ont pas : le bouton
            // "Nouvelle classe" s'affichait via `classes.create` mais le formulaire AJAX
            // repondait 403. L'autorisation reelle reste `classes.create|edit|delete`.

            // AJAX â€” Sorties spÃ©cialitÃ©s CRUD depuis la page show d'une classe TC
            // Permission contrÃ´lÃ©e dans le controller (bts_tronc_commun.manage_targets)
            Route::post('classes/{classe}/orientation-targets', [ESBTPClasseController::class, 'addOrientationTarget'])
                ->middleware('throttle:30,1')
                ->whereNumber('classe')
                ->name('classes.orientation-targets.add');
            Route::patch('classes/{classe}/orientation-targets/{target}/toggle', [ESBTPClasseController::class, 'toggleOrientationTarget'])
                ->middleware('throttle:60,1')
                ->whereNumber('classe')
                ->whereNumber('target')
                ->name('classes.orientation-targets.toggle');
            Route::delete('classes/{classe}/orientation-targets/{target}', [ESBTPClasseController::class, 'removeOrientationTarget'])
                ->middleware('throttle:30,1')
                ->whereNumber('classe')
                ->whereNumber('target')
                ->name('classes.orientation-targets.remove');

            // Routes pour les partenariats
            Route::resource('partnerships', \App\Http\Controllers\ESBTP\PartnershipController::class);
        });

        Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer', 'paywall'])->group(function () {
            // Routes du module comptabilitÃ© - PROVISOIREMENT SUPPRIMÃ‰ POUR REDÃ‰FINITION

            // Routes pour le systÃ¨me de rÃ©inscription
            Route::prefix('reinscription')->name('reinscription.')->group(function () {
                Route::get('/', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'index'])->name('index');

                // Routes statiques AVANT les routes avec paramÃ¨tres
                Route::middleware('permission:admin.access|identity.school_manager|identity.registrar')->group(function () {
                    Route::get('export/results', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'exportResults'])->name('export');

                    // Routes pour la gestion des rÃ¨gles acadÃ©miques
                    Route::prefix('regles')->name('regles.')->group(function () {
                        Route::get('/', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'regles'])->name('index');
                        Route::post('/', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'storeRegle'])->name('store');
                        Route::put('{id}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'updateRegle'])->name('update');
                        Route::delete('{id}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'destroyRegle'])->name('destroy');
                    });

                    // Routes pour la gestion des abandons
                    Route::post('{etudiant}/abandon', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'marquerAbandon'])->name('marquer-abandon');
                    Route::post('{etudiant}/restaurer', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'restaurerAbandon'])->name('restaurer-abandon');
                });

                // Route AJAX pour lazy loading des catÃ©gories
                Route::get('load-category/{category}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'loadCategory'])->name('load-category');

                // Routes API pour les selects en cascade (FiliÃ¨re â†’ Niveau â†’ Classe)
                Route::get('api/niveaux-by-filiere/{filiere}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'getNiveauxByFiliere'])->name('api.niveaux-by-filiere');
                Route::get('api/classes-by-filiere-niveau', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'getClassesByFiliereNiveau'])->name('api.classes-by-filiere-niveau');

                // Diagnostic en masse â€” retourne par Ã©tudiant {moyenne, decision, frais_soldes, solde_restant}
                // utilisÃ© par le modal de rÃ©inscription groupÃ©e depuis etudiants.index + reinscription.index
                Route::post('api/bulk-summary', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'bulkSummary'])
                    ->middleware('throttle:30,1')
                    ->name('api.bulk-summary');

                // Bulk reinscription v2 (composant <x-reinscription-bulk-modal>) â€” preview + execute
                Route::post('api/bulk-preview', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'bulkPreview'])
                    ->middleware('throttle:30,1')
                    ->name('api.bulk-preview');
                Route::post('api/bulk-execute', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'bulkExecute'])
                    ->middleware(['permission:inscriptions.create', 'throttle:10,1'])
                    ->name('api.bulk-execute');
                Route::get('api/classes-list', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'classesList'])
                    ->name('api.classes-list');

                // Route pour la page de finalisation de rÃ©inscription
                Route::get('{etudiant}/finaliser', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'create'])->name('create');

                // Mise Ã  jour rapide de la fiche Ã©tudiant + parents avant validation de la rÃ©inscription
                Route::middleware('permission:students.edit')->group(function () {
                    Route::patch('{etudiant}/quick-update-fiche', [
                        \App\Http\Controllers\ESBTP\ESBTPReinscriptionFicheController::class, 'update'
                    ])->whereNumber('etudiant')->name('quick-update-fiche');
                });

                // Route AJAX pour rÃ©cupÃ©rer les classes selon la dÃ©cision
                Route::get('{etudiant}/classes-by-decision', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'getClassesByDecision'])->name('classes-by-decision');

                // Routes avec paramÃ¨tres Ã  la FIN
                Route::get('{etudiant}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'show'])->name('show');
                Route::put('{etudiant}', [\App\Http\Controllers\ESBTP\ESBTPReinscriptionController::class, 'update'])->name('update');
            });

            // Routes pour les sÃ©ances de cours (accessible aux coordinateurs)
            Route::resource('seances-cours', ESBTPSeanceCoursController::class)
                ->parameters(['seances-cours' => 'seancesCour']);

            // Rapports de cours soumis par les enseignants â€” vue admin agrÃ©gÃ©e
            Route::middleware('permission:session_reports.view')->group(function () {
                Route::get('rapports-cours', [\App\Http\Controllers\ESBTP\AdminSessionReportController::class, 'index'])
                    ->name('rapports-cours.index');
                Route::get('rapports-cours/{report}', [\App\Http\Controllers\ESBTP\AdminSessionReportController::class, 'show'])
                    ->name('rapports-cours.show');
            });
        });

        // Routes accessibles aux superAdmin, secrÃ©taires, coordinateurs et enseignants
        Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer|identity.communicate', 'paywall'])->group(function () {
            // Routes pour les matiÃ¨res
            Route::name('matieres.')->prefix('matieres')->group(function () {
                // Maquette du bulletin par (filière, niveau) — BTS : composition,
                // semestre, rang au bulletin, et marquage tronc commun / spécialité.
                // Le segment d'URL reste `classification` : il est cité dans le
                // journal des versions et dans `lmd-ecue-leak-bts-picker.md`.
                // Déclarées AVANT les routes {matiere} pour éviter toute collision literal/param.
                Route::get('/classification', [\App\Http\Controllers\ESBTPMatiereClassificationController::class, 'index'])
                    ->name('classification')
                    ->middleware(['permission:matieres.edit']);
                Route::get('/classification/combo', [\App\Http\Controllers\ESBTPMatiereClassificationController::class, 'combo'])
                    ->name('classification.combo')
                    ->middleware(['permission:matieres.edit']);
                Route::post('/classification/save', [\App\Http\Controllers\ESBTPMatiereClassificationController::class, 'save'])
                    ->name('classification.save')
                    ->middleware(['permission:matieres.edit']);
                // Retirer une matière de la maquette. L'enregistrement de cet
                // écran ne fait que des `update` : sans cette route, retirer
                // une matière obligeait à passer par le modal des liaisons,
                // qui effaçait les réglages de ses autres combos.
                Route::post('/classification/retirer', [\App\Http\Controllers\ESBTPMatiereClassificationController::class, 'retirer'])
                    ->name('classification.retirer')
                    ->middleware(['permission:matieres.edit', 'throttle:30,1']);
                // Maquette : import depuis le planning général, ordre général, retour à l'ordre général.
                // Également déclarées avant les routes {matiere}.
                Route::post('/classification/import-planning', [\App\Http\Controllers\ESBTPMatiereMaquetteController::class, 'importPlanning'])
                    ->name('classification.import-planning')
                    ->middleware(['permission:matieres.edit', 'throttle:30,1']);
                Route::post('/classification/ordre-general', [\App\Http\Controllers\ESBTPMatiereMaquetteController::class, 'ordreGeneral'])
                    ->name('classification.ordre-general')
                    ->middleware(['permission:matieres.edit', 'throttle:30,1']);
                Route::post('/classification/reset-ordre', [\App\Http\Controllers\ESBTPMatiereMaquetteController::class, 'resetOrdre'])
                    ->name('classification.reset-ordre')
                    ->middleware(['permission:matieres.edit', 'throttle:30,1']);
                Route::get('/json', [ESBTPMatiereController::class, 'getMatieresJson'])
                    ->name('json')
                    ->middleware(['permission:matieres.view']);
                Route::get('/refresh', [ESBTPMatiereController::class, 'refresh'])
                    ->name('refresh')
                    ->middleware(['permission:matieres.view']);
                Route::delete('/bulk-delete', [ESBTPMatiereController::class, 'bulkDelete'])
                    ->name('bulk-delete')
                    ->middleware(['permission:matieres.delete']);
                // Routes AJAX pour la configuration des liaisons
                Route::get('{matiere}/liaisons', [ESBTPMatiereController::class, 'getLiaisons'])
                    ->name('liaisons')
                    ->middleware(['permission:matieres.view']);
                Route::post('{matiere}/update-liaisons', [ESBTPMatiereController::class, 'updateLiaisons'])
                    ->name('update-liaisons')
                    ->middleware(['permission:matieres.edit']);
                Route::get('{matiere}/statistiques-liaisons', [ESBTPMatiereController::class, 'getStatistiquesLiaisons'])
                    ->name('statistiques-liaisons')
                    ->middleware(['permission:matieres.view']);
                Route::get('{matiere}/refresh-ligne', [ESBTPMatiereController::class, 'refreshLigne'])
                    ->name('refresh-ligne')
                    ->middleware(['permission:matieres.view']);

                // Routes pour l'ajout de matiÃ¨res aux combinaisons vides
                Route::get('available-for-combination', [ESBTPMatiereController::class, 'getAvailableForCombination'])
                    ->name('available-for-combination')
                    ->middleware(['permission:matieres.view']);
                Route::post('add-to-combination', [ESBTPMatiereController::class, 'addToCombination'])
                    ->name('add-to-combination')
                    ->middleware(['permission:matieres.edit']);
            });

            // Routes CRUD pour les matiÃ¨res
            Route::resource('matieres', ESBTPMatiereController::class)
                ->names([
                    'index' => 'matieres.index',
                    'create' => 'matieres.create',
                    'store' => 'matieres.store',
                    'show' => 'matieres.show',
                    'edit' => 'matieres.edit',
                    'update' => 'matieres.update',
                    'destroy' => 'matieres.destroy',
                ])
                ->middleware(['permission:matieres.view|matieres.create|matieres.edit|matieres.delete']);

            // Routes pour l'association/dissociation d'enseignants
            Route::post('matieres/{matiere}/associate-enseignant', [ESBTPMatiereController::class, 'associateEnseignant'])
                ->name('matieres.associate-enseignant');
            Route::post('matieres/{matiere}/dissociate-enseignant', [ESBTPMatiereController::class, 'dissociateEnseignant'])
                ->name('matieres.dissociate-enseignant');

            // Routes pour les emplois du temps ESBTP

            // Route AJAX pour refresh des emplois du temps avec filtres - DOIT ÃŠTRE AVANT Route::resource
            Route::get('emploi-temps/refresh', [ESBTPEmploiTempsController::class, 'refresh'])
                ->name('emploi-temps.refresh')
                ->middleware(['permission:timetables.view']);

            Route::post('emploi-temps/quick-generate', [ESBTPEmploiTempsController::class, 'quickGenerate'])
                ->name('emploi-temps.quick-generate')
                ->middleware(['permission:timetables.create']);

            Route::post('emploi-temps/quick-generate/preview', [ESBTPEmploiTempsController::class, 'quickGeneratePreview'])
                ->name('emploi-temps.quick-generate.preview')
                ->middleware(['permission:timetables.create']);

            Route::post('emploi-temps/duplicate-week', [ESBTPEmploiTempsController::class, 'duplicateWeek'])
                ->name('emploi-temps.duplicate-week')
                ->middleware(['permission:timetables.create']);

            Route::get('emploi-temps/bulk-edit', [ESBTPEmploiTempsController::class, 'bulkEdit'])
                ->name('emploi-temps.bulk-edit')
                ->middleware(['permission:timetables.edit']);

            Route::get('emploi-temps/{emploi_temp}/sections', [ESBTPEmploiTempsController::class, 'sections'])
                ->name('emploi-temps.sections')
                ->middleware(['permission:timetables.view']);

            // Routes pour les emplois du temps ESBTP (permissions par action)
            Route::get('emploi-temps', [ESBTPEmploiTempsController::class, 'index'])->name('emploi-temps.index')->middleware('permission:timetables.view');
            Route::get('emploi-temps/create', [ESBTPEmploiTempsController::class, 'create'])->name('emploi-temps.create')->middleware('permission:timetables.create');
            Route::post('emploi-temps', [ESBTPEmploiTempsController::class, 'store'])->name('emploi-temps.store')->middleware('permission:timetables.create');
            Route::get('emploi-temps/{emploi_temp}', [ESBTPEmploiTempsController::class, 'show'])->name('emploi-temps.show')->middleware('permission:timetables.view');
            // Endpoint AJAX: retourne uniquement le partial Suivi heures (toggle Semestre/AnnÃ©e sans full reload)
            Route::get('emploi-temps/{emploi_temp}/suivi-heures-partial', [ESBTPEmploiTempsController::class, 'suiviHeuresPartial'])
                ->name('emploi-temps.suivi-heures-partial')
                ->middleware(['permission:timetables.view', 'throttle:60,1']);
            Route::get('emploi-temps/{emploi_temp}/edit', [ESBTPEmploiTempsController::class, 'edit'])->name('emploi-temps.edit')->middleware('permission:timetables.edit');
            Route::put('emploi-temps/{emploi_temp}', [ESBTPEmploiTempsController::class, 'update'])->name('emploi-temps.update')->middleware('permission:timetables.edit');
            Route::delete('emploi-temps/{emploi_temp}', [ESBTPEmploiTempsController::class, 'destroy'])->name('emploi-temps.destroy')->middleware('permission:timetables.delete');

            Route::get('emploi-temps/{emploi_temp}/export-pdf', [ESBTPEmploiTempsController::class, 'generatePdf'])
                ->name('emploi-temps.export-pdf')
                ->middleware(['permission:timetables.view']);

            // AperÃ§u PDF inline (Phase 9.5 â€” preview universel)
            Route::get('emploi-temps/{emploi_temp}/preview-pdf', [ESBTPEmploiTempsController::class, 'previewPdf'])
                ->name('emploi-temps.preview-pdf')
                ->middleware(['permission:timetables.view', 'throttle:60,1']);

            // Route pour prÃ©visualiser l'emploi du temps avant gÃ©nÃ©ration PDF
            Route::get('emploi-temps/{emploi_temp}/preview', [ESBTPEmploiTempsController::class, 'previewEmploiTemps'])
                ->name('emploi-temps.preview')
                ->middleware(['permission:timetables.view']);

            // Routes pour la gestion des sÃ©ances d'emploi du temps
            Route::get('emploi-temps/{emploi_temp}/add-session', [ESBTPEmploiTempsController::class, 'addSession'])
                ->name('emploi-temps.add-session')
                ->middleware(['permission:timetables.edit']);
            Route::post('emploi-temps/{emploi_temp}/store-session', [ESBTPEmploiTempsController::class, 'storeSession'])
                ->name('emploi-temps.store-session')
                ->middleware(['permission:timetables.edit']);

            // Routes pour les emplois du temps standards (TimetableController)
            Route::resource('timetables', TimetableController::class)
                ->whereNumber('timetable') // Ã©vite que timetables/today soit capturÃ© par show
                ->middleware(['permission:timetables.view|timetables.create|timetables.edit|timetables.delete']);

            // Routes supplÃ©mentaires pour les emplois du temps
            Route::get('timetables/class/{classId}', [TimetableController::class, 'showByClass'])
                ->name('timetables.class')
                ->middleware(['permission:timetables.view']);
            Route::get('timetables/teacher/{teacherId}', [TimetableController::class, 'showByTeacher'])
                ->name('timetables.teacher')
                ->middleware(['permission:timetables.view']);
            Route::get('timetables/student/{studentId}', [TimetableController::class, 'showByStudent'])
                ->name('timetables.student')
                ->middleware(['permission:timetables.view_own|timetables.view']);

            // Routes pour les rÃ©sultats
            Route::get('resultats', [ESBTPResultatController::class, 'resultats'])
                ->name('resultats.index')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);

            // â•â•â• Sous-lot C+ : Corbeille multi-entitÃ© (Ã©tudiants + inscriptions + paiements) â•â•â•
            Route::middleware('permission:trash.view')->prefix('trash')->name('trash.')->group(function () {
                Route::view('/', 'esbtp.trash.index')->name('index');
                Route::get('/etudiants', [\App\Http\Controllers\ESBTPEtudiantTrashController::class, 'index'])->name('etudiants');
                Route::get('/inscriptions', [\App\Http\Controllers\ESBTPInscriptionTrashController::class, 'index'])->name('inscriptions');
                Route::get('/paiements', [\App\Http\Controllers\ESBTPPaiementTrashController::class, 'index'])
                    ->middleware('can:finances.etudiants.voir')
                    ->name('paiements');
                Route::post('/etudiants/{id}/restore', [\App\Http\Controllers\ESBTPEtudiantTrashController::class, 'restore'])->name('etudiants.restore');
                Route::delete('/etudiants/{id}/force', [\App\Http\Controllers\ESBTPEtudiantTrashController::class, 'forceDelete'])->name('etudiants.force');
                Route::post('/etudiants/{id}/force-delete-cascade', [\App\Http\Controllers\ESBTPEtudiantTrashController::class, 'forceDeleteCascade'])
                    ->middleware('throttle:6,1')
                    ->name('etudiants.force-cascade');
                Route::get('/etudiants/{id}/dependencies', [\App\Http\Controllers\ESBTPEtudiantTrashController::class, 'dependencies'])->name('etudiants.dependencies');
                Route::post('/inscriptions/{id}/restore', [\App\Http\Controllers\ESBTPInscriptionTrashController::class, 'restore'])->name('inscriptions.restore');
                Route::delete('/inscriptions/{id}/force', [\App\Http\Controllers\ESBTPInscriptionTrashController::class, 'forceDelete'])->name('inscriptions.force');
                Route::get('/inscriptions/{id}/dependencies', [\App\Http\Controllers\ESBTPInscriptionTrashController::class, 'dependencies'])->name('inscriptions.dependencies');
                Route::post('/paiements/{id}/restore', [\App\Http\Controllers\ESBTPPaiementTrashController::class, 'restore'])->name('paiements.restore');
                Route::delete('/paiements/{id}/force', [\App\Http\Controllers\ESBTPPaiementTrashController::class, 'forceDelete'])->name('paiements.force');
                Route::get('/paiements/{id}/dependencies', [\App\Http\Controllers\ESBTPPaiementTrashController::class, 'dependencies'])
                    ->middleware('can:finances.etudiants.voir')
                    ->name('paiements.dependencies');
            });
            Route::get('resultats/classes', [ESBTPResultatController::class, 'resultatsClasses'])
                ->name('resultats.classes')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);
            Route::get('resultats/classe/{classe}', [ESBTPResultatController::class, 'resultatClasse'])
                ->name('resultats.classe')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);
            Route::get('resultats/etudiant/{etudiant}', [ESBTPResultatController::class, 'resultatEtudiant'])
                ->name('resultats.etudiant')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);

            Route::get('resultats/etudiant/{etudiant}/preview', [ESBTPResultatController::class, 'previewBulletinEtudiantNew'])
                ->name('resultats.etudiant.preview')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);

            // Route AJAX pour le lazy loading des Ã©tudiants sur la page rÃ©sultats
            Route::get('resultats/load-etudiants', [ESBTPResultatController::class, 'loadEtudiants'])
                ->name('resultats.load-etudiants')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);

            // Route principale d'Ã©dition groupÃ©e par classe
            Route::get('resultats/classe/{classe}/edit', [ESBTPResultatController::class, 'editResultatsClasse'])
                ->name('resultats.classe.edit')
                ->middleware(['permission:bulletins.edit']);

            // Routes AJAX pour Ã©dition groupÃ©e
            Route::get('resultats/get-moyennes', [ESBTPResultatController::class, 'getMoyennes'])
                ->name('resultats.get-moyennes')
                ->middleware(['permission:bulletins.view|bulletins.view_own']);

            Route::get('resultats/get-absences', [ESBTPResultatController::class, 'getAbsences'])
                ->name('resultats.get-absences')
                ->middleware(['permission:bulletins.view|bulletins.view_own']);
            
            // Force route cache refresh - 2025-01-30

            Route::post('resultats/bulk-update-moyennes', [ESBTPResultatController::class, 'bulkUpdateMoyennes'])
                ->name('resultats.bulk-update-moyennes')
                ->middleware(['permission:bulletins.edit']);

            Route::post('resultats/bulk-update-professeurs', [ESBTPResultatController::class, 'bulkUpdateProfesseurs'])
                ->name('resultats.bulk-update-professeurs')
                ->middleware(['permission:bulletins.edit']);

            Route::post('resultats/bulk-update-absences', [ESBTPResultatController::class, 'bulkUpdateAbsences'])
                ->name('resultats.bulk-update-absences')
                ->middleware(['permission:bulletins.edit']);

            Route::post('resultats/bulk-update-coefficients', [ESBTPResultatController::class, 'bulkUpdateCoefficients'])
                ->name('resultats.bulk-update-coefficients')
                ->middleware(['permission:bulletins.edit']);

            Route::get('resultats/get-matiere-coefficient', [ESBTPResultatController::class, 'getMatiereCoefficient'])
                ->name('resultats.get-matiere-coefficient')
                ->middleware(['permission:bulletins.edit']);

            Route::post('resultats/bulk-update-matieres-config', [ESBTPResultatController::class, 'bulkUpdateMatieresConfig'])
                ->name('resultats.bulk-update-matieres-config')
                ->middleware(['permission:bulletins.edit']);

            Route::get('bulletins/configuration', [ESBTPBulletinController::class, 'configuration'])
                ->name('bulletins.configuration')
                ->middleware(['permission:bulletins.edit']);

            Route::post('bulletins/configuration', [ESBTPBulletinController::class, 'saveConfiguration'])
                ->name('bulletins.save-configuration')
                ->middleware(['permission:bulletins.edit']);
            Route::get('resultats/historique/classes', [ESBTPResultatController::class, 'resultats'])
                ->name('resultats.historique.classes')
                ->middleware(['permission:bulletins.view_own|bulletins.view']);

            // Routes pour les annonces
            // Lire une annonce ne donne pas le droit d'en publier : `annonces.view`
            // (caissier, comptable) ouvrait aussi création, modification et
            // suppression. « create » est déclarée avant « show », sinon
            // `annonces/create` serait lu comme `annonces/{annonce}`. Les anciens
            // noms (create_annonces…) restent acceptés pour les rôles d'avant.
            Route::resource('annonces', ESBTPAnnonceController::class)->only(['create', 'store'])
                ->middleware(['permission:annonces.create|create_annonces']);
            Route::resource('annonces', ESBTPAnnonceController::class)->only(['edit', 'update', 'destroy'])
                ->middleware(['permission:annonces.edit|edit_annonces']);
            Route::resource('annonces', ESBTPAnnonceController::class)->only(['index', 'show'])
                ->middleware(['permission:annonces.view|annonces.create|annonces.edit']);

            // Routes pour les prÃ©sences/absences (esbtp namespace)
            Route::name('attendances.')->group(function () {
                Route::get('/attendances', [ESBTPAttendanceController::class, 'index'])
                    ->name('index')
                    ->middleware('permission:attendances.view');

                Route::get('/attendances/create', [ESBTPAttendanceController::class, 'create'])
                    ->name('create')
                    ->middleware('permission:attendances.create');

                Route::post('/attendances', [ESBTPAttendanceController::class, 'store'])
                    ->name('store')
                    ->middleware('permission:attendances.create');

                // Static segment routes first
                Route::get('/attendances/rapport-form', [ESBTPAttendanceController::class, 'rapportForm'])
                    ->name('rapport-form')
                    ->middleware('permission:attendances.view');

                Route::post('/attendances/rapport', [ESBTPAttendanceController::class, 'rapport'])
                    ->name('rapport')
                    ->middleware('permission:attendances.view');

                Route::post('/attendances/rapport-pdf', [ESBTPAttendanceController::class, 'rapportPdf'])
                    ->name('rapport-pdf')
                    ->middleware('permission:attendances.view');

                // AperÃ§u PDF inline du rapport de prÃ©sence (Phase 9.5)
                Route::post('/attendances/rapport-pdf/preview', [ESBTPAttendanceController::class, 'rapportPdfPreview'])
                    ->name('rapport-pdf-preview')
                    ->middleware(['permission:attendances.view', 'throttle:60,1']);

                // AJAX routes for partial refresh
                Route::get('/attendances/load-seances', [ESBTPAttendanceController::class, 'loadSeances'])
                    ->name('load-seances')
                    ->middleware('permission:attendances.create');

                Route::get('/attendances/load-students', [ESBTPAttendanceController::class, 'loadStudents'])
                    ->name('load-students')
                    ->middleware('permission:attendances.create');

                // Saisie manuelle des heures par matiÃ¨re
                Route::get('/attendances/manual/load', [ESBTPAttendanceController::class, 'loadManualTab'])
                    ->name('manual.load')
                    ->middleware('permission:attendances.create');

                Route::post('/attendances/manual', [ESBTPAttendanceController::class, 'storeManualHours'])
                    ->name('manual.store')
                    ->middleware('permission:attendances.create');

                Route::delete('/attendances/manual/{id}', [ESBTPAttendanceController::class, 'deleteManualHours'])
                    ->whereNumber('id')
                    ->name('manual.destroy')
                    ->middleware('permission:attendances.create');

                // Then parameter routes (numeric only, so static paths like
                // /attendances/justifications are not captured as {attendance})
                Route::get('/attendances/{attendance}', [ESBTPAttendanceController::class, 'show'])
                    ->whereNumber('attendance')
                    ->name('show')
                    ->middleware('permission:attendances.view');

                Route::get('/attendances/{attendance}/edit', [ESBTPAttendanceController::class, 'edit'])
                    ->whereNumber('attendance')
                    ->name('edit')
                    ->middleware('permission:attendances.edit');

                Route::put('/attendances/{attendance}', [ESBTPAttendanceController::class, 'update'])
                    ->whereNumber('attendance')
                    ->name('update')
                    ->middleware('permission:attendances.edit');

                Route::delete('/attendances/{attendance}', [ESBTPAttendanceController::class, 'destroy'])
                    ->whereNumber('attendance')
                    ->name('destroy')
                    ->middleware('permission:attendances.delete');

                Route::post('/attendances/{absenceId}/process-justification', [ESBTPAttendanceController::class, 'processJustification'])
                    ->name('process-justification')
                    ->middleware(['permission:attendances.justify_process', 'throttle:30,1']);

                // Admin: list of pending justifications to process
                // Path: /esbtp/attendances/justifications (under the esbtp prefix group)
                Route::get('/attendances/justifications', [ESBTPAttendanceController::class, 'adminProcessing'])
                    ->name('justifications.admin')
                    ->middleware('permission:attendances.justify_process');
            });

            // Routes pour le planning gÃ©nÃ©ral
            Route::prefix('planning-general')->name('planning-general.')->group(function () {
                // `index` etait declaree ici AUSSI, sans permission propre. Meme
                // methode et meme URI que celle plus bas dans ce fichier : la
                // collection n'en garde qu'une, la derniere enregistree, donc
                // celle-ci ne repondait jamais. Elle a ete retiree plutot que
                // documentee : tant qu'elle existait, supprimer un jour l'autre
                // bloc l'aurait fait revivre en silence, avec d'autres gardes.
                Route::post('/planification', [ESBTPPlanningGeneralController::class, 'storePlanification'])->name('store-planification')
                    ->middleware('permission:planning.manage');
                Route::delete('/planification/{id}', [ESBTPPlanningGeneralController::class, 'destroyPlanification'])->name('destroy-planification')
                    ->middleware('permission:planning.manage');
                Route::post('/planification/{id}/valider', [ESBTPPlanningGeneralController::class, 'validerPlanification'])->name('valider-planification')
                    ->middleware('permission:planning.manage');
                Route::post('/configure-rapide', [\App\Http\Controllers\ESBTPPlanningConfigController::class, 'configureRapide'])->name('configure-rapide')
                    ->middleware('permission:planning.manage');
                Route::get('/annuel', [ESBTPPlanningGeneralController::class, 'annuel'])->name('annuel');
                Route::get('/repartition-matieres', [ESBTPPlanningGeneralController::class, 'repartitionMatieres'])->name('repartition-matieres');
                Route::get('/coordinateur', [ESBTPPlanningGeneralController::class, 'coordinateur'])->name('coordinateur')
                    ->middleware('permission:planning.manage|timetables.view_all');
            });

            // Routes pour les Ã©vÃ©nements acadÃ©miques
            Route::prefix('evenements-academiques')->name('evenements-academiques.')->group(function () {
                Route::get('/', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'index'])->name('index');
                Route::get('/create', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'create'])->name('create');
                Route::get('/create-quick/{type}/{annee_id}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'createQuick'])->name('create-quick');
                Route::post('/', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'store'])->name('store');
                Route::post('/bulk-action', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'bulkAction'])->name('bulk-action');
                Route::get('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'show'])->name('show');
                Route::get('/{evenementAcademique}/edit', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'edit'])->name('edit');
                Route::put('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'update'])->name('update');
                Route::delete('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'destroy'])->name('destroy');
                Route::post('/{evenementAcademique}/duplicate', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'duplicate'])->name('duplicate');
                Route::post('/{evenementAcademique}/status', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'changeStatus'])->name('change-status');
                Route::get('/api/events', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'getEvents'])->name('api.events');
            });

            // Paiements â€” gates par permission (caissier voit son propre via view_own dans le controller filter)
            Route::middleware('permission:paiements.view|paiements.view_own')->group(function () {
                Route::get('/paiements', [App\Http\Controllers\ESBTPPaiementController::class, 'index'])->name('paiements.index');
                Route::get('/paiements/refresh', [App\Http\Controllers\ESBTPPaiementController::class, 'refresh'])->name('paiements.refresh');
                Route::get('/paiements/check-updates', [App\Http\Controllers\ESBTPPaiementController::class, 'checkForUpdates'])->name('paiements.check-updates');
            });

            // Lot 15 â€” Export dÃ©taillÃ© des paiements (Ã©tats financiers avec filtres + garde-fou PDF)
            // Throttling : preview AJAX (count) 60/min, preview/generate PDF/Excel 10/min (rule exports-pdf-excel)
            Route::middleware(['permission:paiements.export'])
                ->prefix('paiements/export-detaille')
                ->name('paiements.export-detaille.')
                ->group(function () {
                    Route::get('/', [App\Http\Controllers\ESBTPPaiementExportController::class, 'index'])->name('index');
                    Route::post('/preview', [App\Http\Controllers\ESBTPPaiementExportController::class, 'preview'])
                        ->middleware('throttle:60,1')
                        ->name('preview');
                    Route::post('/preview-pdf', [App\Http\Controllers\ESBTPPaiementExportController::class, 'previewPdf'])
                        ->middleware('throttle:30,1')
                        ->name('preview-pdf');
                    Route::post('/generate', [App\Http\Controllers\ESBTPPaiementExportController::class, 'generate'])
                        ->middleware('throttle:10,1')
                        ->name('generate');
                });

            // â”€â”€ VIEW (lecture dÃ©tail/suivi)
            Route::middleware('permission:paiements.view|paiements.view_own')->group(function () {
                // Route de test des filtres â€” local environment only (audit 2026-05-21)
                if (app()->environment('local')) {
                    Route::get('/paiements/test-filters', [App\Http\Controllers\ESBTPPaiementController::class, 'testFilters'])->name('paiements.test-filters');
                }
                Route::get('/paiements/{paiement}/refresh-ligne', [App\Http\Controllers\ESBTPPaiementController::class, 'refreshLigne'])
                    ->whereNumber('paiement')
                    ->name('paiements.refresh-ligne');
                Route::get('/paiements/suivi-categories', [App\Http\Controllers\ESBTPPaiementSuiviController::class, 'suiviCategories'])->name('paiements.suivi-categories');
                Route::get('/paiements/suivi-categories/refresh', [App\Http\Controllers\ESBTPPaiementSuiviController::class, 'suiviCategoriesRefresh'])->name('paiements.suivi-categories.refresh');
                Route::get('/paiements/suivi-categories/load/{statut}', [App\Http\Controllers\ESBTPPaiementController::class, 'loadStudentsByStatut'])->name('paiements.suivi-categories.load');
                Route::get('/paiements/{paiement}', [App\Http\Controllers\ESBTPPaiementController::class, 'show'])
                    ->whereNumber('paiement')
                    ->name('paiements.show');
                Route::get('/paiements/{paiement}/preview-pdf', [App\Http\Controllers\ESBTPPaiementController::class, 'previewRecu'])
                    ->whereNumber('paiement')
                    ->name('paiements.preview-pdf');
                Route::get('/paiements/{paiement}/preview', [App\Http\Controllers\ESBTPPaiementController::class, 'previewRecu'])
                    ->whereNumber('paiement')
                    ->name('paiements.preview');
                Route::get('/paiements/{paiement}/recu', [App\Http\Controllers\ESBTPPaiementController::class, 'genererRecu'])
                    ->whereNumber('paiement')
                    ->name('paiements.recu');
                Route::get('/paiements/etudiant/{etudiant}', [App\Http\Controllers\ESBTPPaiementController::class, 'paiementsEtudiant'])
                    ->whereNumber('etudiant')
                    ->name('paiements.etudiant');
            });

            // â”€â”€ EXPORT (Excel/CSV/PDF) â€” throttle:10,1 sur downloads, 60,1 sur preview (rule exports-pdf-excel)
            Route::middleware(['permission:paiements.export'])->group(function () {
                Route::get('/paiements/export/excel', [App\Http\Controllers\ESBTPPaiementController::class, 'exportExcel'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.export.excel');
                Route::get('/paiements/export/saari', [App\Http\Controllers\ESBTPPaiementController::class, 'exportSaari'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.export.saari');
                Route::get('/paiements/export/csv', [App\Http\Controllers\ESBTPPaiementController::class, 'exportCsv'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.export.csv');
                Route::get('/paiements/export/pdf', [App\Http\Controllers\ESBTPPaiementController::class, 'exportPdf'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.export.pdf');
                Route::get('/paiements/export/pdf-preview', [App\Http\Controllers\ESBTPPaiementController::class, 'exportPdfPreview'])
                    ->middleware('throttle:60,1')
                    ->name('paiements.export.pdf-preview');
                // Etat financier : qui a solde quel frais. `?inline=1` pour
                // l'apercu, d'ou le throttle large de la lecture.
                Route::get('/paiements/export/etat-financier', App\Http\Controllers\Comptabilite\EtatFinancierController::class)
                    ->middleware('throttle:60,1')
                    ->name('paiements.export.etat-financier');
                Route::get('/paiements/suivi-categories/export/{statut}/excel', [App\Http\Controllers\ESBTPPaiementController::class, 'exportStudentsExcel'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.suivi-categories.export.excel');
                Route::get('/paiements/suivi-categories/export/{statut}/pdf', [App\Http\Controllers\ESBTPPaiementController::class, 'exportStudentsPdf'])
                    ->middleware('throttle:10,1')
                    ->name('paiements.suivi-categories.export.pdf');
            });

            Route::middleware('permission:cash_session.manage|module.caisse.access')->group(function () {
                Route::get('/caisse', [\App\Http\Controllers\ESBTPCashSessionController::class, 'show'])->name('caisse.ma-caisse');
                Route::post('/caisse/cloturer', [\App\Http\Controllers\ESBTPCashSessionController::class, 'close'])->name('caisse.cloturer');
                Route::get('/caisse/bordereau', [\App\Http\Controllers\ESBTPCashSessionController::class, 'bordereau'])->name('caisse.bordereau');
            });

            // â”€â”€ CREATE (encaissement)
            Route::middleware('permission:paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge')->group(function () {
                Route::get('/paiements/create', [App\Http\Controllers\ESBTPPaiementController::class, 'create'])->name('paiements.create');
                Route::post('/paiements', [App\Http\Controllers\ESBTPPaiementController::class, 'store'])->name('paiements.store');
                Route::get('/paiements/financeurs/options', App\Http\Controllers\Comptabilite\OptionsFinanceursController::class)
                    ->middleware('throttle:60,1')->name('paiements.financeurs.options');
                // L'ecran de caisse interroge la regle de repartition au lieu de
                // la reimplementer : il montre ou l'argent ira avant d'encaisser.
                // Lecture seule, mais frappee a chaque frappe du montant — d'ou
                // un throttle genereux.
                Route::post('/paiements/repartition/apercu', [App\Http\Controllers\ESBTPPaiementController::class, 'apercuRepartition'])
                    ->middleware('throttle:120,1')
                    ->name('paiements.repartition.apercu');
                Route::get('/paiements/reliquats/inscription/{inscription}', [App\Http\Controllers\ESBTP\ReliquatEncaissementController::class, 'etat'])
                    ->whereNumber('inscription')->middleware('throttle:60,1')->name('paiements.reliquats.etat');
                Route::post('/reliquats/pay', [App\Http\Controllers\ESBTP\ReliquatEncaissementController::class, 'store'])
                    ->middleware('throttle:20,1')->name('reliquats.pay');
            });

            // â”€â”€ EDIT (modification d'un paiement existant)
            Route::middleware('permission:paiements.edit')->group(function () {
                Route::get('/paiements/{paiement}/edit', [App\Http\Controllers\ESBTPPaiementController::class, 'edit'])
                    ->whereNumber('paiement')
                    ->name('paiements.edit');
                Route::put('/paiements/{paiement}', [App\Http\Controllers\ESBTPPaiementController::class, 'update'])
                    ->whereNumber('paiement')
                    ->name('paiements.update');
                Route::patch('/paiements/{paiement}/date-reelle', App\Http\Controllers\Comptabilite\RectifierDatePaiement::class)
                    ->middleware(['can:paiements.antidater', 'throttle:30,1'])
                    ->whereNumber('paiement')->name('paiements.date-reelle');
            });

            // Correction de l'imputation d'un versement deja encaisse.
            //
            // Permission DISTINCTE de `paiements.edit` : celle-ci modifie les
            // caracteristiques du versement, celle-la reecrit ou l'argent est
            // alle sans y toucher. Une ecole peut vouloir confier la seconde a
            // un comptable sans lui donner la premiere — c'est a elle de le
            // decider (cf. `.claude/rules/customizable-roles.md`), donc la
            // permission n'est pre-attribuee a aucun role.
            Route::get('/paiements/{paiement}/ventilation', [App\Http\Controllers\Comptabilite\VentilationPaiementController::class, 'edit'])
                ->whereNumber('paiement')
                ->name('paiements.ventilation.edit');
            Route::put('/paiements/{paiement}/ventilation', [App\Http\Controllers\Comptabilite\VentilationPaiementController::class, 'update'])
                ->whereNumber('paiement')
                ->middleware('throttle:20,1')
                ->name('paiements.ventilation.update');

            // â”€â”€ DELETE
            Route::delete('/paiements/{paiement}', [App\Http\Controllers\ESBTPPaiementController::class, 'destroy'])
                ->whereNumber('paiement')
                ->name('paiements.destroy')
                ->middleware('permission:paiements.delete');

            // â”€â”€ CANCEL OWN RECENT (S1.5 â€” fenÃªtre 5min anti-erreur caissier)
            Route::post('/paiements/{paiement}/cancel-own', [App\Http\Controllers\ESBTPPaiementController::class, 'cancelOwn'])
                    ->whereNumber('paiement')
                    ->name('paiements.cancel-own')
                    ->middleware('throttle:30,1');
                // Corriger le mode de reglement d'un versement valide. Les autres
                // champs restent hors de portee : eux changent ce que l'etudiant
                // a paye, et relevent de la reconciliation.
                Route::patch('/paiements/{paiement}/mode-reglement', \App\Http\Controllers\Comptabilite\ModeReglementController::class)
                    ->whereNumber('paiement')
                    ->name('paiements.mode-reglement.update')
                    ->middleware(['permission:paiements.correct_mode', 'throttle:20,1']);
                Route::get('/paiements/{paiement}/plafond-remboursement', [App\Http\Controllers\ESBTP\AvoirPaiementController::class, 'plafond'])
                    ->whereNumber('paiement')
                    ->name('paiements.avoir.plafond')
                    ->middleware(['permission:paiements.avoir', 'throttle:60,1']);
                Route::post('/paiements/{paiement}/avoir', [App\Http\Controllers\ESBTP\AvoirPaiementController::class, 'store'])
                    ->whereNumber('paiement')
                    ->name('paiements.avoir.store')
                    ->middleware(['permission:paiements.avoir', 'throttle:30,1']);
                Route::get('/paiements/{paiement}/avoir-pdf', [App\Http\Controllers\ESBTP\AvoirPaiementController::class, 'pdf'])
                    ->whereNumber('paiement')
                    ->name('paiements.avoir.pdf')
                    ->middleware(['permission:paiements.view|paiements.view_own|paiements.avoir|paiements.rembourser_trop_percu', 'throttle:30,1']);

            // â”€â”€ JOURNAL DE CAISSE OHADA (S1.3)
            Route::prefix('comptabilite/journal-caisse')->name('comptabilite.journal-caisse.')->group(function () {
                Route::get('/', [App\Http\Controllers\ESBTPJournalCaisseController::class, 'index'])->name('index');
                Route::get('/excel', [App\Http\Controllers\ESBTPJournalCaisseController::class, 'excel'])
                    ->middleware(['permission:paiements.export', 'throttle:10,1'])->name('excel');
                Route::get('/export-pdf', [App\Http\Controllers\ESBTPJournalCaisseController::class, 'exportPdf'])
                    ->middleware('throttle:10,1')
                    ->name('export-pdf');
                Route::get('/export-pdf/preview', [App\Http\Controllers\ESBTPJournalCaisseController::class, 'exportPdfPreview'])
                    ->middleware('throttle:30,1')
                    ->name('export-pdf-preview');
                Route::get('/preview-pdf', [App\Http\Controllers\ESBTPJournalCaisseController::class, 'previewPdf'])
                    ->middleware('throttle:30,1')
                    ->name('preview-pdf');
            });

            // PR2 rÃ©conciliation paiements â†” caisse physique
            // Routes orchestrÃ©es par ESBTPReconciliationController (orchestration uniquement).
            // Toute la logique mÃ©tier vit dans Domain/Comptabilite/Reconciliation/.
            Route::prefix('comptabilite/reconciliation')->name('comptabilite.reconciliation.')
                ->middleware('throttle:60,1')->group(function () {
                Route::get('/', [App\Http\Controllers\ESBTPReconciliationController::class, 'index'])->name('index');
                Route::get('/create', [App\Http\Controllers\ESBTPReconciliationController::class, 'create'])->name('create');
                Route::get('/sessions/{session}', [App\Http\Controllers\ESBTPReconciliationController::class, 'show'])
                    ->name('show')->whereNumber('session');
                Route::get('/sessions/{session}/pv-pdf', [App\Http\Controllers\ESBTPReconciliationController::class, 'exportPv'])
                    ->name('export-pv')->whereNumber('session')->middleware('throttle:10,1');
                Route::post('/sessions', [App\Http\Controllers\ESBTPReconciliationController::class, 'open'])->name('open');
                Route::post('/sessions/{session}/cash-counts', [App\Http\Controllers\ESBTPReconciliationController::class, 'recordCount'])
                    ->name('record-count')->whereNumber('session');
                Route::post('/sessions/{session}/detect-discrepancies', [App\Http\Controllers\ESBTPReconciliationController::class, 'detectDiscrepancies'])
                    ->name('detect-discrepancies')->whereNumber('session');
                Route::get('/sessions/{session}/payments-by-mode/{mode}', [App\Http\Controllers\ESBTPReconciliationController::class, 'paymentsByMode'])
                    ->name('payments-by-mode')->whereNumber('session')->where('mode', '[a-z_]+');
                Route::post('/discrepancies/{discrepancy}/resolve', [App\Http\Controllers\ESBTPReconciliationController::class, 'resolve'])
                    ->name('resolve')->whereNumber('discrepancy');
                Route::post('/sessions/{session}/review', [App\Http\Controllers\ESBTPReconciliationController::class, 'review'])
                    ->name('review')->whereNumber('session');
                Route::post('/sessions/{session}/approve', [App\Http\Controllers\ESBTPReconciliationController::class, 'approve'])
                    ->name('approve')->whereNumber('session');
                Route::post('/sessions/{session}/close', [App\Http\Controllers\ESBTPReconciliationController::class, 'close'])
                    ->name('close')->whereNumber('session');
                Route::post('/sessions/{session}/reopen', [App\Http\Controllers\ESBTPReconciliationController::class, 'reopen'])
                    ->name('reopen')->whereNumber('session');
            });

            // â”€â”€ VALIDATE/REJECT (workflow comptable â€” throttled)
            Route::middleware(['permission:paiements.validate', 'throttle:60,1'])->group(function () {
                Route::post('/paiements/{paiement}/valider', [App\Http\Controllers\ESBTPPaiementController::class, 'valider'])
                    ->whereNumber('paiement')
                    ->name('paiements.valider');
                Route::post('/paiements/{paiement}/rejeter', [App\Http\Controllers\ESBTPPaiementController::class, 'rejeter'])
                    ->whereNumber('paiement')
                    ->name('paiements.rejeter');
                Route::post('/paiements/{paiement}/valider-rapide', [App\Http\Controllers\ESBTPPaiementController::class, 'validerRapide'])
                    ->whereNumber('paiement')
                    ->name('paiements.valider-rapide');
            });

            // â”€â”€ BULK VALIDATE/REJECT (plus strict â€” opÃ¨re sur N lignes)
            Route::middleware(['permission:paiements.validate', 'throttle:10,1'])->group(function () {
                Route::post('/paiements/bulk-valider', [App\Http\Controllers\ESBTPPaiementController::class, 'bulkValider'])->name('paiements.bulk-valider');
                Route::post('/paiements/bulk-rejeter', [App\Http\Controllers\ESBTPPaiementController::class, 'bulkRejeter'])->name('paiements.bulk-rejeter');
            });

            // Routes ESBTP Bulletins
            Route::prefix('bulletins')->name('bulletins.')->group(function () {
                Route::get('/', [ESBTPBulletinController::class, 'index'])->name('index');
                Route::get('/create', [ESBTPBulletinController::class, 'create'])->name('create');
                Route::post('/', [ESBTPBulletinController::class, 'store'])->name('store');
                // /!\ Routes statiques avant les paramÃ©trÃ©es + whereNumber pour Ã©viter shadowing
                Route::get('/select', [ESBTPBulletinController::class, 'select'])->name('select');
                Route::get('/generate', [ESBTPBulletinController::class, 'generateBulletin'])->name('generate');

                Route::get('/{bulletin}', [ESBTPBulletinController::class, 'show'])->whereNumber('bulletin')->name('show');
                Route::get('/{bulletin}/edit', [ESBTPBulletinController::class, 'edit'])->whereNumber('bulletin')->name('edit');
                Route::put('/{bulletin}', [ESBTPBulletinController::class, 'update'])->whereNumber('bulletin')->name('update');
                Route::delete('/{bulletin}', [ESBTPBulletinController::class, 'destroy'])->whereNumber('bulletin')->name('destroy');

                // Route pour la signature des bulletins
                Route::post('{bulletin}/signer/{role}', [ESBTPBulletinController::class, 'signer'])
                    ->whereNumber('bulletin')
                    ->name('signer')
                    ->middleware(['permission:bulletins.edit']);
                // Route pour basculer la publication d'un bulletin
                Route::put('{bulletin}/toggle-publication', [ESBTPBulletinController::class, 'togglePublication'])
                    ->whereNumber('bulletin')
                    ->name('toggle-publication')
                    ->middleware(['permission:bulletins.edit']);

                // Route pour les bulletins en attente
                Route::get('pending', [ESBTPBulletinController::class, 'pending'])
                    ->name('pending')
                    ->middleware(['permission:bulletins.view']);
            });

            // Route for today's timetable - moved outside bulletins group
            Route::get('timetables/today', [ESBTPEmploiTempsController::class, 'today'])->name('timetables.today');

            // Routes pour la gestion des prÃ©sences des enseignants
            Route::prefix('admin/attendance')->name('admin.attendance.')->group(function () {
                Route::get('/', [ESBTPTeacherAttendanceController::class, 'index'])->name('index');
                Route::post('/generate-code', [ESBTPTeacherAttendanceController::class, 'generateCode'])->name('generate-code');
                Route::post('/cancel-code/{code}', [ESBTPTeacherAttendanceController::class, 'cancelCode'])->name('cancel-code');
                Route::get('/report', [ESBTPTeacherAttendanceController::class, 'report'])->name('report');
                Route::post('/', [ESBTPTeacherAttendanceController::class, 'store'])->name('store');
                Route::put('/{attendance}', [ESBTPTeacherAttendanceController::class, 'update'])->whereNumber('attendance')->name('update');
            });
        });

        // Routes prÃ©-inscription caissier â€” gates par permission
        Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer', 'paywall'])->group(function () {
            Route::middleware('permission:inscriptions.create')->group(function () {
                Route::get('/inscriptions/pre-inscription', [ESBTPInscriptionController::class, 'createPreInscription'])->name('inscriptions.pre-inscription');
                Route::post('/inscriptions/pre-inscription', [ESBTPInscriptionController::class, 'storePreInscription'])->name('inscriptions.store-pre-inscription');
            });
            Route::middleware('permission:inscriptions.view')->group(function () {
                Route::get('/inscriptions/search-etudiants', [ESBTPInscriptionController::class, 'searchEtudiants'])->name('inscriptions.search-etudiants');
                Route::get('/inscriptions/analyse-etudiant/{etudiantId}', [ESBTPInscriptionController::class, 'analyseEtudiant'])->name('inscriptions.analyse-etudiant');
            });
        });

        // Routes accessibles pour les secrÃ©taires, super-admins, coordinateurs et caissier (consultation)
        Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer', 'paywall'])->group(function () {
            // Nouvelle route pour la vue fusionnÃ©e des Ã©tudiants et inscriptions
            Route::get('/etudiants-inscriptions', [ESBTPEtudiantController::class, 'indexFusionne'])
                ->name('etudiants-inscriptions.index')
                ->middleware(['permission:students.view|inscriptions.view']);

            // Routes pour la gestion des comptes utilisateurs Ã©tudiants
            Route::post('/etudiants/{etudiant}/create-account', [ESBTPEtudiantController::class, 'createUserAccount'])
                ->name('etudiants.create-account')
                ->middleware(['permission:students.edit']);

            Route::post('/etudiants/{etudiant}/reset-password', [ESBTPEtudiantController::class, 'resetPassword'])
                ->name('etudiants.reset-password')
                ->middleware(['permission:students.edit', 'throttle:5,1']);

            Route::get('/etudiants/{etudiant}/inscriptions/repair-diagnostic', [ESBTPStudentInscriptionRepairController::class, 'diagnose'])
                ->name('etudiants.inscriptions.repair-diagnostic')
                ->middleware(['permission:students.view|inscriptions.view']);

            Route::post('/etudiants/{etudiant}/inscriptions/repair', [ESBTPStudentInscriptionRepairController::class, 'repair'])
                ->name('etudiants.inscriptions.repair')
                ->middleware(['permission:inscriptions.manage|inscriptions.edit|inscriptions.delete']);

            // Route pour rechercher des parents existants
            Route::get('/parents/search', [ESBTPEtudiantController::class, 'searchParents'])
                ->name('parents.search')
                ->middleware(['permission:students.edit']);

            // Route pour gÃ©nÃ©rer un certificat de scolaritÃ©

            // Routes pour les inscriptions ESBTP â€” gates par permission
            // â”€â”€ VIEW (lecture)
            Route::middleware('permission:inscriptions.view')->group(function () {
                Route::get('/inscriptions', [ESBTPInscriptionController::class, 'index'])->name('inscriptions.index');
                Route::get('/inscriptions/getClasses', [ESBTPInscriptionApiController::class, 'getClasses'])->name('inscriptions.getClasses');
                Route::get('/inscriptions/check-transfert/{classe}', [ESBTPInscriptionApiController::class, 'checkTransfert'])->name('inscriptions.check-transfert');
                Route::get('/inscriptions/duplicates', [ESBTPInscriptionApiController::class, 'duplicates'])->name('inscriptions.duplicates');
                Route::post('/inscriptions/check-duplicates', [ESBTPInscriptionApiController::class, 'checkDuplicates'])->name('inscriptions.check-duplicates');
                Route::get('/inscriptions/sous-reserve', [ESBTPInscriptionController::class, 'sousReserveIndex'])->name('inscriptions.sous-reserve');
                Route::prefix('inscriptions/{inscription}/remboursements')->where(['inscription' => '[0-9]+'])
                    ->middleware(['can:paiements.rembourser_trop_percu', 'throttle:20,1'])
                    ->name('inscriptions.remboursements.')->group(function () {
                        Route::get('/{frais}', [App\Http\Controllers\Comptabilite\RemboursementController::class, 'choix'])
                            ->whereNumber('frais')->name('choix');
                        Route::post('/', [App\Http\Controllers\Comptabilite\RemboursementController::class, 'store'])->name('store');
                    });
                Route::get('/inscriptions/{inscription}', [ESBTPInscriptionController::class, 'show'])->name('inscriptions.show');
                Route::get('/inscriptions/{inscription}/situation-financiere/preview', [ESBTPInscriptionPaiementController::class, 'previewSituationFinanciere'])->name('inscriptions.situation-financiere.preview');
                Route::get('/inscriptions/{inscription}/situation-financiere/pdf', [ESBTPInscriptionPaiementController::class, 'exportSituationFinanciere'])->name('inscriptions.situation-financiere.pdf');
                Route::get('/inscriptions/{inscription}/situation-financiere/pdf/preview', [ESBTPInscriptionPaiementController::class, 'previewSituationFinancierePdf'])
                    ->name('inscriptions.situation-financiere.pdf-preview')
                    ->middleware('throttle:60,1');
                Route::get('/inscriptions/{inscription}/fiche/preview-pdf', [\App\Http\Controllers\ESBTPInscriptionFicheController::class, 'preview'])
                    ->name('inscriptions.fiche.preview-pdf')
                    ->middleware(['permission:inscriptions.fiche.print', 'throttle:60,1']);

                // La fiche VIERGE, a distribuer en salle d'attente. Aucun
                // parametre : elle ne parle d'aucun eleve, et c'est tout son
                // interet — on en imprime une pile le matin de la rentree. Le
                // chemin est distinct de `/inscriptions/{inscription}` pour
                // qu'aucune route a parametre ne puisse le capter.
                Route::get('/inscriptions-fiche-vierge', [\App\Http\Controllers\ESBTPInscriptionFicheController::class, 'vierge'])
                    ->name('inscriptions.fiche.vierge')
                    ->middleware(['permission:inscriptions.fiche.print', 'throttle:60,1']);
                Route::get('/inscriptions/{inscription}/data', [ESBTPInscriptionApiController::class, 'getInscriptionData'])->name('inscriptions.data');
                Route::get('/inscriptions/{inscription}/paiement-en-attente', [ESBTPInscriptionApiController::class, 'getPaiementEnAttente'])->name('inscriptions.paiement-en-attente');
                Route::get('/inscriptions/{inscription}/classes-alternatives', [ESBTPInscriptionApiController::class, 'getClassesAlternatives'])->name('inscriptions.classes-alternatives');
                Route::get('/inscriptions/{inscription}/frais-restants', [ESBTPInscriptionPaiementController::class, 'getFraisRestants'])->name('inscriptions.frais-restants');
                Route::get('/inscriptions/{inscription}/frais/{category}/montant-restant', [ESBTPInscriptionPaiementController::class, 'getMontantRestant'])->name('inscriptions.frais.montant-restant');
                Route::get('/inscriptions/{inscription}/refresh-ligne', [ESBTPInscriptionController::class, 'refreshLigne'])->name('inscriptions.refresh-ligne');
                Route::get('/inscriptions-administration', [ESBTPInscriptionController::class, 'administration'])->name('inscriptions.administration');
                Route::post('/inscriptions/bulk-export', [ESBTPInscriptionController::class, 'bulkExport'])->name('inscriptions.bulk-export');
            });

            // Statut redoublant : confirmer ou corriger (fiche, liste).
            Route::middleware(['permission:inscriptions.redoublant.confirm', 'throttle:60,1'])->group(function () {
                Route::post('/inscriptions/{inscription}/redoublant', [\App\Http\Controllers\ESBTPInscriptionRedoublantController::class, 'etablir'])
                    ->name('inscriptions.redoublant.etablir');
                Route::post('/inscriptions-redoublant/confirmer', [\App\Http\Controllers\ESBTPInscriptionRedoublantController::class, 'confirmerEnMasse'])
                    ->name('inscriptions.redoublant.confirmer-en-masse');
            });

            // â”€â”€ CREATE (nouvelles inscriptions)
            Route::middleware('permission:inscriptions.create')->group(function () {
                Route::get('/inscriptions/create', [ESBTPInscriptionController::class, 'create'])->name('inscriptions.create');
                Route::post('/inscriptions', [ESBTPInscriptionController::class, 'store'])->name('inscriptions.store');
            });

            // â”€â”€ EDIT (modification)
            Route::middleware('permission:inscriptions.edit')->group(function () {
                Route::get('/inscriptions/{inscription}/edit', [ESBTPInscriptionController::class, 'edit'])->name('inscriptions.edit');
                Route::put('/inscriptions/{inscription}', [ESBTPInscriptionController::class, 'update'])->name('inscriptions.update');
                Route::post('/inscriptions/{inscription}/changer-classe-rapide', [ESBTPInscriptionController::class, 'changerClasseRapide'])->name('inscriptions.changer-classe-rapide');
                Route::post('/inscriptions/{inscription}/lever-reserve', [ESBTPInscriptionController::class, 'leverReserve'])->name('inscriptions.lever-reserve');
                Route::post('/inscriptions/{inscription}/marquer-sous-reserve', [ESBTPInscriptionController::class, 'marquerSousReserve'])->name('inscriptions.marquer-sous-reserve');
                Route::post('/inscriptions/lever-reserves-bulk', [ESBTPInscriptionController::class, 'leverReservesBulk'])->name('inscriptions.lever-reserves-bulk');
            });

            Route::post('/inscriptions/{inscription}/in-kind-deposits/{category}', \App\Http\Controllers\ESBTP\MarkInKindDepositedController::class)
                ->middleware('can:markInKind,inscription')
                ->name('inscriptions.in-kind-deposits.store');

            // Le retour en arriere. Meme autorisation qu'a l'aller : qui peut
            // marquer peut defaire, tant qu'aucun paiement n'est encaisse.
            Route::delete('/inscriptions/{inscription}/in-kind-deposits/{category}', \App\Http\Controllers\ESBTP\UnmarkInKindDepositedController::class)
                ->middleware('can:markInKind,inscription')
                ->name('inscriptions.in-kind-deposits.destroy');

            Route::middleware(['permission:inscriptions.edit', 'throttle:20,1'])->group(function () {
                Route::post('/inscriptions/frais-manquants/preview', [\App\Http\Controllers\ESBTP\CompleterFraisManquantsController::class, 'preview'])
                    ->name('inscriptions.frais-manquants.preview');
                Route::post('/inscriptions/frais-manquants', [\App\Http\Controllers\ESBTP\CompleterFraisManquantsController::class, 'apply'])
                    ->name('inscriptions.frais-manquants.apply');
            });

            // â”€â”€ VALIDATE (workflow validation â€” la plus sensible)
            Route::middleware('permission:inscriptions.validate')->group(function () {
                Route::get('/inscriptions/{inscription}/validation-preview', [ESBTPInscriptionController::class, 'validationPreview'])->name('inscriptions.validation-preview');
                Route::post('/inscriptions/bulk-validation-preview', [ESBTPInscriptionController::class, 'bulkValidationPreview'])->name('inscriptions.bulk-validation-preview')->middleware('throttle:30,1');
                Route::put('/inscriptions/{inscription}/valider', [ESBTPInscriptionController::class, 'valider'])->name('inscriptions.valider');
                Route::post('/inscriptions/bulk-valider', [ESBTPInscriptionController::class, 'bulkValider'])->name('inscriptions.bulk-valider');
                Route::post('/inscriptions/{inscription}/valider-definitivement', [ESBTPInscriptionPaiementController::class, 'validerDefinitivement'])->name('inscriptions.valider-definitivement');
            });

            Route::get('/inscriptions/{inscription}/versements', [RepriseVersementController::class, 'etatVersement'])
                ->name('inscriptions.versements.etat')
                ->middleware('permission:paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge');

            Route::post('/inscriptions/{inscription}/versements', [RepriseVersementController::class, 'reserverVersement'])
                ->name('inscriptions.versements.reserver')
                ->middleware('permission:paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge');

            Route::get('/inscriptions/{inscription}/versements/{uuid}', [RepriseVersementController::class, 'verifierVersement'])
                ->whereUuid('uuid')
                ->name('inscriptions.versements.verifier')
                ->middleware('permission:paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge');

            // valider-avec-paiement : crÃ©e d'abord un paiement â†’ permission paiements.create suffit.
            // Le contrÃ´leur exige paiements.validate.self_override pour valider le paiement
            // (S1.1 anti-fraude : crÃ©ateur = validateur), et inscriptions.validate pour
            // auto_validate_inscription. Voir ESBTPInscriptionPaiementController::validerAvecPaiement.
            Route::post('/inscriptions/{inscription}/valider-avec-paiement', [ESBTPInscriptionPaiementController::class, 'validerAvecPaiement'])
                ->name('inscriptions.valider-avec-paiement')
                ->middleware('permission:paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge');

            // â”€â”€ CANCEL (annulation)
            Route::middleware('permission:inscriptions.cancel')->group(function () {
                Route::put('/inscriptions/{inscription}/annuler', [ESBTPInscriptionController::class, 'annuler'])->name('inscriptions.annuler');
                Route::post('/inscriptions/bulk-annuler', [ESBTPInscriptionController::class, 'bulkAnnuler'])->name('inscriptions.bulk-annuler');
            });

            // â”€â”€ DELETE
            Route::delete('/inscriptions/{inscription}', [ESBTPInscriptionController::class, 'destroy'])
                ->name('inscriptions.destroy')
                ->middleware('permission:inscriptions.delete');

            // â”€â”€ PAYMENT-LINKED (paiement initiÃ© depuis fiche inscription)
            Route::post('/inscriptions/{inscription}/transfer-overpayment', [ESBTPInscriptionPaiementController::class, 'transferOverpayment'])
                ->name('inscriptions.transfer-overpayment')
                ->middleware('permission:paiements.edit');
            Route::put('/inscriptions/{inscription}/subscriptions/{subscription}', [ESBTPInscriptionPaiementController::class, 'updateSubscription'])
                ->name('inscriptions.update-subscription')
                ->middleware('permission:frais.souscriptions.ajuster');

            // API pour les parents dans les inscriptions
            Route::get('/api/parents/search', [ESBTPInscriptionApiController::class, 'searchParents'])->name('api.parents.search');

            // Route pour rÃ©cupÃ©rer les frais par classe
            Route::get('/inscriptions/frais-by-classe/{classeId}', [ESBTPInscriptionApiController::class, 'getFraisByClasse'])->name('inscriptions.frais-by-classe');

            // Routes pour la spÃ©cialisation (tronc commun â†’ spÃ©cialisation)
            Route::get('/inscriptions/{inscription}/specialisation', [\App\Http\Controllers\ESBTP\ESBTPSpecialisationController::class, 'show'])->name('inscriptions.specialisation');
            Route::get('/inscriptions/{inscription}/specialisation/classes', [\App\Http\Controllers\ESBTP\ESBTPSpecialisationController::class, 'getClasses'])->name('inscriptions.specialisation.classes');
            Route::post('/inscriptions/{inscription}/specialisation', [\App\Http\Controllers\ESBTP\ESBTPSpecialisationController::class, 'store'])->name('inscriptions.specialisation.store');
            Route::patch('/inscriptions/{inscription}/specialisation', [\App\Http\Controllers\ESBTP\ESBTPSpecialisationController::class, 'update'])->name('inscriptions.specialisation.update');

            // Admin BTS Tronc Commun â€” Configuration des sorties (target classes)
            Route::prefix('admin/orientation-targets')->name('admin.orientation-targets.')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\BtsOrientationTargetController::class, 'index'])->name('index');
                Route::post('/', [\App\Http\Controllers\Admin\BtsOrientationTargetController::class, 'store'])->name('store');
                Route::post('/bulk-copy', [\App\Http\Controllers\Admin\BtsOrientationTargetController::class, 'bulkCopy'])->name('bulk-copy');
                Route::patch('/{target}', [\App\Http\Controllers\Admin\BtsOrientationTargetController::class, 'update'])->name('update');
                Route::delete('/{target}', [\App\Http\Controllers\Admin\BtsOrientationTargetController::class, 'destroy'])->name('destroy');
            });

            // Resync BTS phases (maintenance donnÃ©es â€” dÃ©synchronisation historique)
            Route::post('/inscriptions/bts-sync-all', [\App\Http\Controllers\ESBTPInscriptionController::class, 'bulkSyncBtsPhases'])
                ->middleware('throttle:5,1')
                ->name('inscriptions.bts-sync-all');
            Route::post('/inscriptions/{inscription}/bts-sync', [\App\Http\Controllers\ESBTPInscriptionController::class, 'syncBtsPhase'])
                ->middleware('throttle:30,1')
                ->name('inscriptions.bts-sync');

            // Routes API utilisÃ©es par les formulaires

            // Routes pour les notes â€” throttle anti-abus (saisie unitaire 30/min, bulk 10/min).
            Route::post('notes/save-ajax', [ESBTPNoteController::class, 'saveNoteAjax'])
                ->middleware('throttle:30,1')
                ->name('notes.save-ajax');
            Route::post('notes/save-ajax-bulk', [ESBTPNoteController::class, 'saveNotesAjaxBulk'])
                // Une validation finale est déjà sérialisée dans l'écran. 30/min
                // absorbe les reprises réseau sans rouvrir la porte aux rafales.
                ->middleware('throttle:30,1')
                ->name('notes.save-ajax-bulk');

            // PR #7 â€” import bidirectionnel + preview impact bulletin.
            // L'export est déclaré hors de ce groupe de rôle, avec son droit dédié.
            Route::post('notes/import/dry-run', [ESBTPNoteController::class, 'importDryRun'])
                ->middleware('throttle:5,1')
                ->name('notes.import.dry-run');
            Route::post('notes/import/apply', [ESBTPNoteController::class, 'importApply'])
                ->middleware('throttle:3,1')
                ->name('notes.import.apply');
            Route::post('notes/preview-impact', [ESBTPNoteController::class, 'previewImpact'])
                ->middleware('throttle:60,1')
                ->name('notes.preview-impact');
            Route::resource('notes', \App\Http\Controllers\ESBTPNoteController::class)
                ->except(['index']) // lecture ciblée définie hors de la garde d'identité administrative
                ->names([
                    'index' => 'esbtp.notes.index',
                    'create' => 'esbtp.notes.create',
                    'store' => 'esbtp.notes.store',
                    'show' => 'esbtp.notes.show',
                    'edit' => 'esbtp.notes.edit',
                    'update' => 'esbtp.notes.update',
                    'destroy' => 'esbtp.notes.destroy',
                ])
                ->middleware(['permission:notes.view|notes.create|notes.edit|notes.delete']);
            Route::get('evaluations/{evaluation}/saisie-rapide', [ESBTPNoteController::class, 'saisieRapide'])
                ->middleware('throttle:60,1')
                ->name('notes.saisie-rapide');
            // Fiches de notes PDF : déclarées séparément avec le droit d'export.
            Route::post('notes/store-batch', [ESBTPNoteController::class, 'enregistrerSaisieRapide'])
                ->middleware('throttle:10,1')
                ->name('notes.store-batch');
        });

        // Chaque action vérifie le profil lié, le propriétaire et la publication.
        Route::middleware(['auth', 'permission:bulletins.view_own|bulletins.view'])->group(function () {
            Route::get('/mon-bulletin', [ESBTPStudentBulletinController::class, 'studentBulletins'])
                ->name('mon-bulletin.index');
            Route::get('/mon-bulletin/{bulletinId}', [ESBTPStudentBulletinController::class, 'showStudentBulletin'])
                ->name('mon-bulletin.show');
            Route::get('/mon-bulletin-lmd/{bulletin}', [ESBTPStudentBulletinController::class, 'showStudentLmdBulletin'])
                ->name('mon-bulletin-lmd.show');
        });

        // Espace Ã©tudiant - routes accessibles pour les Ã©tudiants
        Route::middleware(['auth', 'role:etudiant'])->group(function () {
            Route::get('/mon-profil', [ESBTPEtudiantController::class, 'profile'])
                ->name('mon-profil.index')
                ->middleware(['permission:profile.view_own|students.view']);
            Route::put('/mon-profil/update', [ESBTPEtudiantController::class, 'updateProfile'])
                ->name('mon-profil.update');
            Route::put('/mon-profil/password', [ESBTPEtudiantController::class, 'updatePassword'])
                ->name('mon-profil.password.update');

            Route::get('/mes-notes', [ESBTPNoteController::class, 'studentGrades'])
                ->name('mes-notes.index')
                ->middleware(['permission:notes.view_own|notes.view']);

            // Réclamations de notes : l'élève conteste, avec la photo de sa copie.
            Route::get('/mes-reclamations', [\App\Http\Controllers\Notes\MesReclamationsController::class, 'index'])
                ->name('mes-reclamations.index')
                ->middleware(['permission:notes.reclamations.create_own']);
            Route::post('/mes-reclamations', [\App\Http\Controllers\Notes\MesReclamationsController::class, 'store'])
                ->name('mes-reclamations.store')
                ->middleware(['permission:notes.reclamations.create_own', 'throttle:6,1']);
            Route::get('/mes-reclamations/{id}/photo', [\App\Http\Controllers\Notes\MesReclamationsController::class, 'photo'])
                ->whereNumber('id')
                ->name('mes-reclamations.photo')
                ->middleware(['permission:notes.reclamations.create_own']);

            Route::get('/mon-emploi-temps', [ESBTPEmploiTempsController::class, 'studentTimetable'])
                ->name('mon-emploi-temps.index')
                ->middleware(['permission:timetables.view_own|timetables.view']);

            // Routes pour l'affichage des classes (lecture seule) pour les Ã©tudiants
            Route::get('/student-classes', [ESBTPClasseController::class, 'index'])
                ->name('student.classes.index')
                ->middleware(['permission:classes.view']);
            Route::get('/student-classes/{classe}', [ESBTPClasseController::class, 'show'])
                ->name('student.classes.show')
                ->middleware(['permission:classes.view']);

            // Route pour accÃ©der Ã  la page des absences
            // NB: le path est relatif au groupe Route::prefix('esbtp') => URL finale /esbtp/mes-absences.
            // (Avant: '/esbtp/mes-absences' produisait le double prÃ©fixe /esbtp/esbtp/mes-absences.)
            Route::get('/mes-absences', [ESBTPAttendanceController::class, 'studentAttendance'])
                ->name('mes-absences.index')
                ->middleware(['permission:attendances.view_own|attendances.view']);

            // Route pour justifier une absence (throttle 6/min anti spam upload)
            Route::post('/mes-absences/{absenceId}/justify', [ESBTPAttendanceController::class, 'justifyAbsence'])
                ->name('mes-absences.justify')
                ->middleware(['permission:attendances.justify_own|attendances.justify_process', 'throttle:6,1']);

            // Download signed URL â€” Policy::viewDocument authorize, private disk
            Route::get('/justifications/{absence}/document', [ESBTPAttendanceController::class, 'downloadJustificationDocument'])
                ->name('justifications.document')
                ->middleware(['signed', 'throttle:30,1']);

            // Route de debug pour les absences â€” local environment only (audit 2026-05-21).
            // Avant: visible en prod (la "documentation" ne suffisait pas comme gating).
            if (app()->environment('local')) {
                Route::get('/mes-absences/debug', [ESBTPAttendanceController::class, 'studentAttendance'])
                    ->name('mes-absences.debug')
                    ->middleware(['role:etudiant'])
                    ->defaults('debug', true);
            }

            Route::get('/mes-evaluations', [ESBTPEvaluationController::class, 'studentEvaluations'])
                ->name('mes-evaluations.index')
                ->middleware(['permission:exams.view_own|exams.view']);

            // Route pour accÃ©der Ã  la page des paiements de l'Ã©tudiant
            Route::get('/mes-paiements', [\App\Http\Controllers\ESBTP\MesPaiementsController::class, 'index'])
                ->name('mes-paiements.index')
                ->middleware(['permission:profile.view_own|notes.view_own']);

            // Routes pour les notifications des Ã©tudiants
            Route::get('/mes-notifications', [ESBTPNotificationController::class, 'index'])->name('mes-notifications.index');
            Route::post('/mes-notifications/{id}/read', [ESBTPNotificationController::class, 'markAsRead'])
                ->name('mes-notifications.read');
            Route::post('/mes-notifications/mark-all-read', [ESBTPNotificationController::class, 'markAllAsRead'])
                ->name('mes-notifications.markAllAsRead');
            Route::get('/notifications/unread-count', [ESBTPNotificationController::class, 'getUnreadCount'])
                ->name('notifications.unreadCount');

            // Routes annonces Ã©tudiantes (consultation des ESBTPAnnonce reÃ§ues).
            // SÃ©mantique : un Ã©tudiant ne reÃ§oit pas de "messages" personnels mais des
            // ANNONCES (broadcast admin â†’ Ã©tudiant). D'oÃ¹ le naming `mes-annonces`.
            // Gate `annonces.view` cohÃ©rent avec le reste des routes Ã©tudiant.
            Route::get('/mes-annonces', [ESBTPAnnonceController::class, 'studentAnnonces'])
                ->name('mes-annonces.index')
                ->middleware('permission:annonces.view');
            Route::post('/mes-annonces/{id}/read', [ESBTPAnnonceController::class, 'markAsRead'])
                ->name('mes-annonces.read')
                ->middleware('permission:annonces.view');
            Route::post('/mes-annonces/mark-all-read', [ESBTPAnnonceController::class, 'markAllAsRead'])
                ->name('mes-annonces.mark-all-read')
                ->middleware('permission:annonces.view');

            // Alias rÃ©trocompat : redirige les anciens bookmarks /mes-messages â†’ /mes-annonces.
            Route::redirect('/mes-messages', '/esbtp/mes-annonces', 301)->name('mes-messages.index');
        });

        // Routes pour la suppression de ressources (protÃ©gÃ©es par permissions spÃ©cifiques)
        Route::middleware(['auth'])->group(function () {
            // Suppression d'Ã©tudiants
            Route::delete('/etudiants/{etudiant}', [ESBTPEtudiantController::class, 'destroy'])->name('etudiants.destroy')
                ->middleware(['permission:students.delete']);

            // Suppression de bulletins
            Route::delete('bulletins/{bulletin}', [ESBTPBulletinController::class, 'destroy'])->name('bulletins.destroy')
                ->middleware(['permission:bulletins.edit']);

            // Route de suppression des emplois du temps - Handled by resource route
        });

        // Specialties / Continuing education / Student restore
        Route::middleware(['permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk'])->group(function () {
            Route::resource('specialties', ESBTPSpecialtyController::class);
            Route::put('specialties/{id}/restore', [ESBTPSpecialtyController::class, 'restore'])->name('specialties.restore');
            Route::resource('continuing-education', ESBTPContinuingEducationController::class);
            Route::put('continuing-education/{id}/restore', [ESBTPContinuingEducationController::class, 'restore'])->name('continuing-education.restore');
            Route::put('students/{id}/restore', [ESBTPStudentController::class, 'restore'])->name('students.restore');
        });
    });

    // Routes pour les paramÃ¨tres et les rÃ´les
    Route::middleware(['auth', 'permission:system.manage'])->group(function () {
        Route::get('/roles', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'roles'])->name('roles.index');
    });

    // Notifications routes
    Route::prefix('notifications')->group(function () {
        Route::get('/', [ESBTPNotificationController::class, 'index'])->name('notifications.index');
        Route::post('/{id}/read', [ESBTPNotificationController::class, 'markAsRead'])->name('notifications.markAsRead');
        Route::post('/mark-all-read', [ESBTPNotificationController::class, 'markAllAsRead'])->name('notifications.markAllAsRead');
        Route::delete('/{id}/delete', [ESBTPNotificationController::class, 'delete'])->name('notifications.delete');
        Route::get('/unread-count', [ESBTPNotificationController::class, 'getUnreadCount'])->name('notifications.unreadCount');
    });

    // Parametres d'etablissement et reglages avances
    Route::prefix('esbtp')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'paywall'])->group(function () {

        // ESBTP Settings Routes (require manage_system)
        Route::middleware(['permission:system.manage'])->group(function () {
            Route::get('/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'index'])->name('esbtp.settings.index');
            Route::put('/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'update'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.update');
            Route::post('/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'store'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.store');
            Route::delete('/settings/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'destroy'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.destroy');

            // ESBTP Settings Backup Routes
            Route::get('/settings/backups', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'backups'])->name('esbtp.settings.backups');
            Route::post('/settings/backup', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'createBackup'])->name('esbtp.settings.backup');
            Route::post('/settings/restore/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'restoreBackup'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.restore');
            Route::get('/settings/backup/{id}/compare', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'compareBackup'])->name('esbtp.settings.backup.compare');
            Route::post('/settings/backup/{id}/archive', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'archiveBackup'])->name('esbtp.settings.backup.archive');
            Route::delete('/settings/backup/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'destroy'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.backup.delete');
            Route::post('/settings/backups/cleanup', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'cleanupBackups'])->name('esbtp.settings.backups.cleanup');

            // ESBTP Settings Additional Routes
            Route::post('/settings/{id}/reset', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'resetToDefault'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.reset');
            Route::get('/settings/export', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'export'])->name('esbtp.settings.export');
            Route::post('/settings/import', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'import'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.import');
            Route::get('/settings/status', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'checkStatus'])->name('esbtp.settings.status');
            Route::post('/settings/validate', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'checkStatus'])->name('esbtp.settings.validate');
            Route::match(['POST', 'PUT'], '/settings/mailpulse/save', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'saveMailPulseSettings'])
                ->middleware('throttle:30,1')
                ->name('esbtp.settings.mailpulse.save');
            Route::post('/settings/mailpulse/test-notification', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'testMailPulseNotification'])
                ->middleware('throttle:10,1')
                ->name('esbtp.settings.mailpulse.test-notification');
            // Assistant IA : clés des fournisseurs (chiffrées), modèle par défaut, essai réel.
            Route::prefix('/settings/assistant')->name('esbtp.settings.assistant.')->group(function () {
                Route::get('/', [App\Http\Controllers\ESBTP\AssistantReglagesController::class, 'etat'])->name('etat');
                Route::put('/cle', [App\Http\Controllers\ESBTP\AssistantReglagesController::class, 'poserCle'])->middleware('throttle:20,1')->name('cle');
                Route::delete('/cle/{fournisseur}', [App\Http\Controllers\ESBTP\AssistantReglagesController::class, 'retirerCle'])->middleware('throttle:20,1')->name('cle.retirer');
                Route::put('/modele', [App\Http\Controllers\ESBTP\AssistantReglagesController::class, 'choisirModele'])->middleware('throttle:20,1')->name('modele');
                Route::post('/tester', [App\Http\Controllers\ESBTP\AssistantReglagesController::class, 'tester'])->middleware('throttle:6,1')->name('tester');
            });
        });

        // Phase 9 â€” AperÃ§u PDF avec settings non persistÃ©s (nouvelle tab)
        // Accepte POST + PUT : le form principal /esbtp/settings utilise le
        // spoofing _method=PUT (form Laravel @method('PUT')); le bouton aperÃ§u
        // submit via formaction qui prÃ©serve ce _method, donc Laravel route en PUT.
        Route::match(['POST', 'PUT'], '/settings/pdf-preview', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'pdfPreview'])
            ->middleware(['permission:settings.pdf.manage', 'throttle:30,1'])
            ->name('esbtp.settings.pdf-preview');
        Route::post('/settings/receipt-preview', [App\Http\Controllers\ESBTP\ReceiptPrintController::class, 'preview'])
            ->middleware(['permission:settings.pdf.manage', 'throttle:15,1'])->name('esbtp.settings.receipt-preview');
        Route::post('/settings/receipt-print', [App\Http\Controllers\ESBTP\ReceiptPrintController::class, 'save'])
            ->middleware(['permission:settings.pdf.manage', 'throttle:15,1'])->name('esbtp.settings.receipt-print');

        // ESBTP Parents Search (pour modal de sÃ©lection dans edit Ã©tudiant)
        Route::get('/parents/search', [ESBTPEtudiantController::class, 'searchParents'])->name('esbtp.parents.search');
    });

    Route::prefix('esbtp')
        ->middleware(['auth', 'paywall', 'permission:parent_chatbot.manage'])
        ->group(function () {
            Route::prefix('/parent-chatbot-onboarding')->name('esbtp.parent-chatbot-onboarding.')->group(function () {
                Route::get('/', [App\Http\Controllers\ESBTP\ParentChatbotOnboardingController::class, 'index'])
                    ->middleware('throttle:60,1')
                    ->name('index');
                Route::post('/', [App\Http\Controllers\ESBTP\ParentChatbotOnboardingController::class, 'start'])
                    ->middleware('throttle:2,1')
                    ->name('start');
                Route::post('/{batch}/cancel', [App\Http\Controllers\ESBTP\ParentChatbotOnboardingController::class, 'cancel'])
                    ->middleware('throttle:5,1')
                    ->name('cancel');
            });
            Route::post('/parents/{parent}/parent-chatbot-link-code', [App\Http\Controllers\ESBTP\ParentChatbotLinkCodeController::class, 'store'])
                ->middleware('throttle:5,1')
                ->name('esbtp.parents.parent-chatbot-link-code');
        });

    // Catalogue autonome : un profil sur mesure n'a pas besoin de system.manage.
    Route::prefix('esbtp/organismes-financeurs')->name('esbtp.organismes-financeurs.')
        ->middleware(['auth', 'paywall', 'permission:organismes_financeurs.view', 'throttle:60,1'])
        ->group(function () {
            Route::get('/', [\App\Http\Controllers\ESBTPOrganismeFinanceurController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\ESBTPOrganismeFinanceurController::class, 'store'])
                ->middleware('permission:organismes_financeurs.create')->name('store');
            Route::put('/{organisme}', [\App\Http\Controllers\ESBTPOrganismeFinanceurController::class, 'update'])
                ->whereNumber('organisme')->middleware('permission:organismes_financeurs.edit')->name('update');
            Route::patch('/{organisme}/statut', [\App\Http\Controllers\ESBTPOrganismeFinanceurController::class, 'statut'])
                ->whereNumber('organisme')->middleware('permission:organismes_financeurs.archive')->name('statut');
        });

    // Catalogue des pieces a fournir a l'inscription.
    //
    // Groupe autonome, et non greffe sur celui des parametres d'etablissement :
    // ce dernier exige d'abord `admin.access|identity.*`, si bien qu'un role sur
    // mesure ne portant que `pieces_dossier.view` y prendrait un 403 muet. La
    // permission suffit seule a ouvrir cet ecran, ce qui est exactement la
    // promesse faite a une ecole qui compose ses propres roles.
    //
    // Consultation et configuration sont deux permissions distinctes : un agent
    // de guichet doit pouvoir lire la liste sans pouvoir la changer pour toute
    // l'ecole.
    Route::prefix('esbtp')->name('esbtp.pieces-dossier.')
        ->middleware(['auth', 'paywall'])
        ->group(function () {
            Route::get('/pieces-dossier', [ESBTPPieceDossierController::class, 'index'])
                ->middleware(['permission:pieces_dossier.view', 'throttle:60,1'])
                ->name('index');

            // Le pilotage : qui n'a pas rendu ses pieces. Ecran de LECTURE, ouvert
            // a qui peut consulter le catalogue — savoir qui rappeler ne demande
            // pas le droit de modifier quoi que ce soit.
            Route::get('/pieces-dossier/suivi', [\App\Http\Controllers\ESBTPSuiviPiecesController::class, 'index'])
                ->middleware(['permission:pieces_dossier.view', 'throttle:60,1'])
                ->name('suivi');

            Route::middleware(['permission:pieces_dossier.configure', 'throttle:60,1'])->group(function () {
                Route::post('/pieces-dossier', [ESBTPPieceDossierController::class, 'store'])->name('store');
                Route::put('/pieces-dossier/{piece}', [ESBTPPieceDossierController::class, 'update'])->name('update');
                Route::delete('/pieces-dossier/{piece}', [ESBTPPieceDossierController::class, 'destroy'])->name('destroy');
                Route::post('/pieces-dossier/{piece}/bascule', [ESBTPPieceDossierController::class, 'toggle'])->name('bascule');
                Route::post('/pieces-dossier/reorder', [ESBTPPieceDossierController::class, 'reorder'])->name('reorder');
                Route::post('/pieces-dossier/jeu-propose', [ESBTPPieceDossierController::class, 'installerJeuPropose'])->name('jeu-propose');
            });
        });

    // Le suivi piece par piece d'un dossier : le geste de guichet, distinct de la
    // configuration du catalogue. Une secretaire coche ce qu'un etudiant remet
    // sans avoir le droit de changer ce que l'ecole reclame.
    //
    // Tout repond en JSON : cocher huit pieces ne doit pas recharger la page huit
    // fois. Le debit est genereux pour la meme raison.
    Route::prefix('esbtp')->name('esbtp.dossier-pieces.')
        ->middleware(['auth', 'paywall', 'permission:pieces_dossier.suivre', 'throttle:120,1'])
        ->group(function () {
            Route::get('/inscriptions/{inscription}/pieces', [ESBTPDossierPieceController::class, 'index'])->name('index');
            Route::post('/inscriptions/{inscription}/pieces/{piece}', [ESBTPDossierPieceController::class, 'cocher'])->name('cocher');
            Route::delete('/inscriptions/{inscription}/pieces/{piece}', [ESBTPDossierPieceController::class, 'decocher'])->name('decocher');
            Route::post('/inscriptions/{inscription}/pieces/{piece}/ecarter', [ESBTPDossierPieceController::class, 'ecarter'])->name('ecarter');
            Route::delete('/inscriptions/{inscription}/pieces/{piece}/ecarter', [ESBTPDossierPieceController::class, 'reintegrer'])->name('reintegrer');
            Route::post('/pieces-deposees/{depot}/decision', [ESBTPDossierPieceController::class, 'decider'])->name('decider');
        });

    // Configuration des matricules - accÃ¨s direct sans sidebar
    Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'role:serviceTechnique'])->group(function () {
        Route::get('/matricule-config', [ESBTPMatriculeConfigController::class, 'index'])->name('matricule-config.index');
        Route::post('/matricule-config', [ESBTPMatriculeConfigController::class, 'store'])->name('matricule-config.store');
        Route::delete('/matricule-config/{id}', [ESBTPMatriculeConfigController::class, 'destroy'])->name('matricule-config.destroy');
        Route::post('/matricule-config/preview', [ESBTPMatriculeConfigController::class, 'previewMatricule'])->name('matricule-config.preview');
        Route::post('/matricule-config/change-mode', [ESBTPMatriculeConfigController::class, 'changeMode'])->name('matricule-config.change-mode');
        Route::post('/matricule-config/change-etablissement', [ESBTPMatriculeConfigController::class, 'changeEtablissement'])->name('matricule-config.change-etablissement');
        Route::post('/matricule-config/get-configurations', [ESBTPMatriculeConfigController::class, 'getConfigurations'])->name('matricule-config.get-configurations');

        Route::get('/roles-permissions', [\App\Http\Controllers\ESBTPRolePermissionConfigController::class, 'index'])->name('roles-permissions.index');
        Route::post('/roles-permissions', [\App\Http\Controllers\ESBTPRolePermissionConfigController::class, 'update'])->name('roles-permissions.update');
        Route::post('/roles-permissions/restore-defaults', [\App\Http\Controllers\ESBTPRolePermissionConfigController::class, 'restoreDefaults'])->name('roles-permissions.restore-defaults');
        Route::get('/roles-permissions/audit', [\App\Http\Controllers\ESBTPRolePermissionConfigController::class, 'audit'])->name('roles-permissions.audit');

        Route::get('/bulletin-style', [\App\Http\Controllers\ESBTP\ServiceTechniqueBulletinStyleController::class, 'index'])
            ->name('bulletin-style.index');
        Route::post('/bulletin-style', [\App\Http\Controllers\ESBTP\ServiceTechniqueBulletinStyleController::class, 'update'])
            ->name('bulletin-style.update');

    });

    // Endpoints matricule utilisÃ©s par les inscriptions
    Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer', 'paywall'])->group(function () {
        Route::get('/matricule-config/mode-info', [ESBTPMatriculeConfigController::class, 'getModeInfo'])->name('matricule-config.mode-info');
        Route::post('/matricule-config/generate', [ESBTPMatriculeConfigController::class, 'genererMatricule'])->name('matricule-config.generate');
        Route::post('/matricule-config/check', [ESBTPMatriculeConfigController::class, 'checkMatricule'])->name('matricule-config.check');
    });

    // Routes pour la configuration du paywall - Service Technique ADC seulement
    //
    // TROIS gardes protègent ces pages, et il faut les connaître toutes les
    // trois avant d'en toucher une :
    //
    //   1. `paywall` → `PaywallMiddleware::hasServiceTechniquePermissions()`,
    //      qui est un `hasRole('serviceTechnique')` EN DUR. C'est le plus
    //      strict, il s'exécute en premier, et `Gate::before` ne le contourne
    //      pas — un superAdmin n'entre pas ici. C'est la garde OPÉRANTE :
    //      le jour où une école voudra déléguer ce droit, c'est cette
    //      ligne-là qu'il faudra changer, pas la permission ci-dessous.
    //   2. `permission:paywall.manage` → la présente garde de route.
    //   3. `ESBTPPaywallConfigController::checkServiceTechniqueAccess()`, qui
    //      exige `paywall.manage` action par action.
    //
    // Deux exceptions à la garde #1 : `blocked` et `upgrade` sont dans
    // `PaywallMiddleware::$excludedRoutes`, testé AVANT la détection des routes
    // d'abonnement, et vivent dans un groupe à part (voir plus bas).
    //
    // La route exigeait `system.manage` — celle qui ouvre AUSSI `/esbtp/settings`,
    // donc une troisième permission, plus large que les deux autres. Aucune
    // faille n'en résultait (le contrôle de rôle passe avant), mais les trois
    // gardes ne disaient pas la même chose, et c'est ainsi qu'on finit par
    // croire l'une en ayant lu l'autre.
    //
    // Le lien de la barre latérale est réservé au rôle, lui aussi.
    //
    // `blocked` et `upgrade` sont vues par les ecoles BLOQUEES, quel que soit
    // leur role : le middleware y redirige une secretaire dont l'abonnement a
    // expire. Sous `permission:paywall.manage`, elle recevait un 403 au lieu de
    // la page qui lui dit pourquoi et qui contacter. Elles vivent donc dans
    // leur propre groupe, `auth` seul ; elles ne font que lire.
    Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'paywall'])->group(function () {
        Route::get('/paywall-config/blocked', [ESBTPPaywallConfigController::class, 'blocked'])->name('paywall-config.blocked');
        Route::get('/paywall-config/upgrade', [ESBTPPaywallConfigController::class, 'upgrade'])->name('paywall-config.upgrade');
    });

    Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'paywall', 'permission:paywall.manage'])->group(function () {
        Route::get('/paywall-config', [ESBTPPaywallConfigController::class, 'index'])->name('paywall-config.index');
        Route::post('/paywall-config/refresh', [ESBTPPaywallConfigController::class, 'refresh'])->middleware('throttle:20,1')->name('paywall-config.refresh');
        Route::post('/paywall-config', [ESBTPPaywallConfigController::class, 'store'])->name('paywall-config.store');
        Route::post('/paywall-config/extend', [ESBTPPaywallConfigController::class, 'extendSubscription'])->name('paywall-config.extend');
        Route::post('/paywall-config/generate-emergency', [ESBTPPaywallConfigController::class, 'generateEmergencyCode'])->name('paywall-config.generate-emergency');
        Route::get('/paywall-config/status', [ESBTPPaywallConfigController::class, 'checkStatus'])->name('paywall-config.status');
    });

    // Routes pour l'Ã©margement - Administration
    Route::prefix('esbtp/admin/attendance')->name('esbtp.admin.attendance.')->middleware(['auth', 'permission:attendances.generate_codes'])->group(function () {
        Route::get('/', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'index'])->name('index');
        Route::post('/generate-code', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'generateCode'])->name('generate-code');
        Route::get('/settings', [App\Http\Controllers\ESBTP\Admin\ESBTPAttendanceSettingsController::class, 'index'])->name('settings');
        Route::put('/settings', [App\Http\Controllers\ESBTP\Admin\ESBTPAttendanceSettingsController::class, 'update'])->name('settings.update');
        Route::get('/report', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'report'])->name('report');
        Route::get('/export', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'export'])->name('export');
        Route::get('/{attendance}/details', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'details'])->name('details');
        Route::post('/cancel-code/{code}', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'cancelCode'])->name('cancel-code');
        Route::post('/validate/{attendance}', [App\Http\Controllers\ESBTP\Admin\AttendanceController::class, 'validateAttendance'])->name('validate');
    });

    // Routes pour l'Ã©margement - Interface Enseignant
    // Prolongation d'un cours : décision de la coordination, avec contrôle des conflits
    Route::prefix('esbtp/prolongations')->name('esbtp.prolongations.')->middleware(['auth', 'permission:emargement.prolongation.decide'])->group(function () {
        Route::get('/', [App\Http\Controllers\ESBTP\ProlongationSeanceController::class, 'index'])->name('index');
        Route::post('/{prolongation}/accorder', [App\Http\Controllers\ESBTP\ProlongationSeanceController::class, 'accorder'])->whereNumber('prolongation')->middleware('throttle:30,1')->name('accorder');
        Route::post('/{prolongation}/refuser', [App\Http\Controllers\ESBTP\ProlongationSeanceController::class, 'refuser'])->whereNumber('prolongation')->middleware('throttle:30,1')->name('refuser');
    });

    Route::prefix('esbtp/teacher/attendance')->name('esbtp.teacher.attendance.')->middleware(['auth', 'role:enseignant'])->group(function () {
        Route::get('/', [App\Http\Controllers\ESBTP\TeacherAttendanceController::class, 'index'])->name('index')->middleware('permission:attendances.view_own');
        Route::get('/history', [App\Http\Controllers\ESBTP\TeacherAttendanceController::class, 'history'])->name('history')->middleware('permission:attendances.view_own');
        Route::post('/sign', [App\Http\Controllers\ESBTP\TeacherAttendanceController::class, 'sign'])->name('sign')->middleware('permission:attendances.sign');
    });

    // Routes d'Ã©margement pour les enseignants
    Route::middleware(['role:enseignant'])->group(function () {
        Route::get('/attendance/mark', [ESBTPTeacherAttendanceController::class, 'index'])->name('attendance.mark');
        Route::post('/attendance/mark', [ESBTPTeacherAttendanceController::class, 'mark'])->name('attendance.mark.submit');
    });
});

// Routes pour les enseignants
Route::middleware(['auth', 'role:enseignant'])->group(function () {
    // Routes pour l'Ã©margement - Enseignants
    Route::prefix('attendance')->name('teacher.attendance.')->group(function () {
        Route::get('/', 'ESBTP\TeacherAttendanceController@index')->name('index');
        Route::post('/sign', 'ESBTP\TeacherAttendanceController@sign')->name('sign');
    });
});

// Routes pour le tableau de bord Ã©tudiant et enseignant
// Ce bloc de routes est commentÃ© car il est redondant avec les routes dÃ©finies dans le prÃ©fixe 'esbtp'
// Route::middleware(['auth', 'verified'])->group(function () {
//     // Routes pour les Ã©tudiants
//     Route::middleware(['role:etudiant'])->group(function () {
//         // Mes notes
//         Route::get('/mes-notes', [App\Http\Controllers\ESBTPNoteController::class, 'studentGrades'])
//             ->name('mes-notes.index');
//
//         // Mon bulletin
//         Route::get('/mon-bulletin', [App\Http\Controllers\ESBTPStudentBulletinController::class, 'studentBulletins'])
//             ->name('mon-bulletin.index');
//
//         // Mes absences
//         Route::get('/mes-absences', [App\Http\Controllers\ESBTPAttendanceController::class, 'studentAttendance'])
//             ->name('mes-absences.index');
//
//         // Mon emploi du temps
//         Route::get('/mon-emploi-temps', [App\Http\Controllers\ESBTPEmploiTempsController::class, 'studentTimetable'])
//             ->name('mon-emploi-temps.index');
//
//         // Mon profil
//         Route::get('/mon-profil', [App\Http\Controllers\ESBTPEtudiantController::class, 'profile'])
//             ->name('mon-profil.index');
//     });
// });

// API routes for ESBTP
Route::prefix('api/esbtp')->name('api.esbtp.')->middleware(['auth'])->group(function () {
    Route::get('matieres/list', [ESBTPMatiereController::class, 'apiList'])->name('matieres.list');
});

Route::prefix('esbtp/api')->name('esbtp.api.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer|paiements.create|paiements.create.non_cash|paiements.create.mobile_money|paiements.create.prise_en_charge'])->group(function () {
    Route::get('etudiants/search', [ESBTPEtudiantController::class, 'searchForApi'])->name('etudiants.search');
    Route::get('etudiants/inscriptions', [ESBTPEtudiantController::class, 'getInscriptionsForApi'])->name('etudiants.inscriptions');
    Route::get('caisse/inscriptions', [App\Http\Controllers\ESBTPPaiementController::class, 'searchInscriptionsForCaisse'])->name('caisse.inscriptions');
});

Route::prefix('esbtp/api')->name('esbtp.api.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer'])->group(function () {
    Route::get('classes/{id}', [ESBTPClasseController::class, 'getClasseById'])->name('classes.get');
    Route::get('classes/{id}/niveau-config', [ESBTPClasseController::class, 'getNiveauConfig'])->name('classes.niveau-config');
    Route::get('get-classes', [ESBTPInscriptionApiController::class, 'getClasses'])->name('get-classes');
    Route::get('search-parents', [ESBTPEtudiantController::class, 'searchParents'])->name('search-parents');
});

Route::prefix('esbtp/api')->name('esbtp.api.')->middleware(['auth', 'permission:admin.access|paiements.view|comptabilite.access|module.caisse.access'])->group(function () {
    // Soldes par etudiant : la porte financiere, pas admin.access (que porte aussi l'enseignant).
    Route::get('etudiants/soldes', [ESBTPEtudiantController::class, 'getSoldesForApi'])
        ->middleware('can:finances.etudiants.voir')
        ->name('etudiants.soldes');
    Route::get('frais/categories', [\App\Http\Controllers\ESBTPFraisController::class, 'getCategoriesForApi'])->name('frais.categories');
});

// Route for activating all timetables
Route::post('esbtp/activate-all-timetables', [App\Http\Controllers\ESBTPEmploiTempsController::class, 'activateAll'])
    ->name('esbtp.emploi-temps.activate-all')
    ->middleware(['auth', 'permission:timetables.edit']);

// Route for setting a timetable as current
Route::post('esbtp/emploi-temps/{id}/set-current', [App\Http\Controllers\ESBTPEmploiTempsController::class, 'setCurrent'])
    ->name('esbtp.emploi-temps.set-current')
    ->middleware(['auth', 'permission:timetables.edit']);

// Gestion contextuelle des notes dans les fiches (lecture séparée des
// modifications, chaque endpoint conserve le contrôle d'accès serveur).
Route::middleware(['auth', 'permission:notes.view', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk'])
    ->prefix('esbtp/fiche-notes')->name('esbtp.fiche-notes.')->group(function () {
        Route::get('/etudiants/{etudiant}', [\App\Http\Controllers\ESBTP\FicheNotesController::class, 'etudiant'])
            ->whereNumber('etudiant')->name('etudiant')->middleware('permission:students.view');
        Route::get('/inscriptions/{inscription}', [\App\Http\Controllers\ESBTP\FicheNotesController::class, 'inscription'])
            ->whereNumber('inscription')->name('inscription')->middleware('permission:inscriptions.view|students.view');
        Route::delete('/inscriptions/{inscription}/notes/{note}', [\App\Http\Controllers\ESBTP\FicheNotesController::class, 'supprimerNote'])
            ->whereNumber('inscription')->whereNumber('note')->name('supprimer')
            ->middleware(['permission:notes.delete', 'throttle:30,1']);
    });

// Lecture des notes BTS : l'index et ses données AJAX constituent un droit
// métier explicite. Une permission individuelle notes.view + toggle du module
// suffit, sans ouvrir les routes administratives de saisie.
Route::prefix('esbtp/notes')->name('esbtp.notes.')
    ->middleware(['auth', 'paywall', 'permission:module.notes_evaluations.access'])->group(function () {
        Route::get('/', [ESBTPNoteController::class, 'index'])
            ->middleware('permission:notes.view')->name('index');
        Route::get('api/evaluations/by-class-matiere/{classId}/{matiereId}', [ESBTPEvaluationController::class, 'byClassMatiere'])
            ->middleware(['permission:notes.view', 'throttle:60,1'])->name('evaluations.by-class-matiere');
        Route::get('api/classes/{classe}/students', [ESBTPClasseController::class, 'students'])
            ->middleware(['permission:notes.view', 'throttle:60,1'])->name('classes.students');
    });

// Exports et fiches de notes BTS, distincts des droits de saisie/lecture.
// Cette déclaration autonome permet un accès individuel ciblé sans accorder
// l'identité administrative ouvrant l'ensemble du module scolaire.
Route::middleware(['auth', 'paywall'])->group(function () {
    Route::get('/esbtp/notes/export-excel', [ESBTPNoteController::class, 'exportExcel'])
        ->middleware(['permission:notes.export_excel', 'throttle:10,1'])
        ->name('esbtp.notes.export-excel');
    Route::middleware('permission:notes.feuille_vierge.export')->group(function () {
        Route::get('/esbtp/evaluations/{evaluation}/saisie-rapide/pdf', [ESBTPNoteController::class, 'saisieRapidePDF'])
            ->whereNumber('evaluation')->middleware('throttle:10,1')->name('esbtp.notes.saisie-rapide.pdf');
        Route::get('/esbtp/evaluations/{evaluation}/saisie-rapide/pdf/preview', [ESBTPNoteController::class, 'saisieRapidePDFPreview'])
            ->whereNumber('evaluation')->middleware('throttle:30,1')->name('esbtp.notes.saisie-rapide.pdf-preview');
        Route::get('/esbtp/classes/{classe}/notes/saisie-rapide/pdf', [ESBTPNoteController::class, 'saisieRapideBlankPDF'])
            ->whereNumber('classe')->middleware('throttle:10,1')->name('esbtp.notes.saisie-rapide-blank.pdf');
        Route::get('/esbtp/classes/{classe}/notes/saisie-rapide/pdf/preview', [ESBTPNoteController::class, 'saisieRapideBlankPDFPreview'])
            ->whereNumber('classe')->middleware('throttle:30,1')->name('esbtp.notes.saisie-rapide-blank.pdf-preview');
    });
});

// Routes pour les Ã©valuations
// La seconde clause ferme le groupe à qui ne porte AUCUN droit sur les
// évaluations : `admin.access` seul (caissier, comptable) suffisait à créer,
// modifier ou supprimer une évaluation et ses coefficients. Les anciens noms
// (view_evaluations…) restent acceptés pour les rôles créés avant le registre.
Route::prefix('esbtp/evaluations')->name('esbtp.evaluations.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:evaluations.view|evaluations.create|evaluations.edit|view_evaluations|create_evaluations|edit_evaluations'])->group(function () {
    Route::get('/', [ESBTPEvaluationController::class, 'index'])->middleware('permission:evaluations.view')->name('index');
    Route::get('/create', [ESBTPEvaluationController::class, 'create'])->middleware('permission:evaluations.create')->name('create');
    Route::post('/', [ESBTPEvaluationController::class, 'store'])->name('store')->middleware('permission:evaluations.create');

    // AJAX: Charger matiÃ¨res disponibles pour une classe (via combinaisons globales)
    // IMPORTANT: Cette route doit Ãªtre AVANT les routes /{evaluation} pour Ã©viter les conflits
    Route::get('/load-matieres', [ESBTPEvaluationController::class, 'loadMatieres'])->name('load-matieres');
    Route::get('/coefficients/modal', [ESBTPEvaluationController::class, 'coefficientsModal'])->name('coefficients.modal');
    Route::post('/coefficients/update', [ESBTPEvaluationController::class, 'updateCoefficients'])->middleware('permission:bulletins.configure')->name('coefficients.update');
    Route::get('/coefficients/check', [ESBTPEvaluationController::class, 'checkCoefficient'])->name('coefficients.check');
    // Sous-lot Î´
    Route::post('/coefficients/copy', [ESBTPEvaluationController::class, 'copyCoefficients'])->middleware('permission:bulletins.configure')->name('coefficients.copy');
    Route::get('/coefficients/completion', [ESBTPEvaluationController::class, 'coefficientsCompletion'])->name('coefficients.completion');
    Route::get('/coefficients/read', [ESBTPEvaluationController::class, 'readCoefficients'])->name('coefficients.read');

    Route::get('/{evaluation}/refresh-row', [ESBTPEvaluationController::class, 'refreshRow'])->name('refresh-row');
    // Quick edit (titre + barÃ¨me + coefficient) â€” utilisÃ© depuis le modal notes (PR #4)
    Route::patch('/{evaluation}/quick-update', [ESBTPEvaluationController::class, 'quickUpdate'])
        ->middleware(['permission:evaluations.edit', 'throttle:30,1'])
        ->name('quick-update');
    Route::patch('/{evaluation}/cancel', [ESBTPEvaluationController::class, 'cancel'])->name('cancel')->middleware('permission:evaluations.edit|edit_evaluations');
    Route::patch('/{evaluation}/restore', [ESBTPEvaluationController::class, 'restore'])->name('restore')->middleware('permission:evaluations.edit|edit_evaluations');
    // whereNumber Ã©vite que evaluations/active-external-links etc. soit capturÃ© par show/update/destroy
    Route::get('/{evaluation}', [ESBTPEvaluationController::class, 'show'])->whereNumber('evaluation')->middleware('permission:evaluations.view')->name('show');
    Route::get('/{evaluation}/edit', [ESBTPEvaluationController::class, 'edit'])->whereNumber('evaluation')->middleware('permission:evaluations.edit')->name('edit');
    Route::put('/{evaluation}', [ESBTPEvaluationController::class, 'update'])->whereNumber('evaluation')->name('update')->middleware('permission:evaluations.edit|edit_evaluations');
    Route::delete('/{evaluation}', [ESBTPEvaluationController::class, 'destroy'])->whereNumber('evaluation')->name('destroy')->middleware('permission:evaluations.edit|edit_evaluations');
    Route::patch('/{evaluation}/toggle-published', [ESBTPEvaluationController::class, 'togglePublished'])->name('toggle-published')->middleware('permission:evaluations.edit|edit_evaluations');
    Route::patch('/{evaluation}/toggle-notes-published', [ESBTPEvaluationController::class, 'toggleNotesPublished'])->name('toggle-notes-published')->middleware('permission:evaluations.edit|edit_evaluations');
    Route::patch('/{evaluation}/update-status', [ESBTPEvaluationController::class, 'updateStatus'])->name('update-status')->middleware('permission:evaluations.edit|edit_evaluations');
});

// Les PDF de notes d'évaluation sont un document sensible autonome :
// evaluations.view ne les accorde plus implicitement, et une permission
// individuelle ciblée n'a pas besoin d'admin.access pour l'URL directe.
Route::middleware(['auth', 'paywall', 'permission:evaluations.notes.export'])->group(function () {
    Route::get('/esbtp/evaluations/{evaluation}/pdf', [ESBTPEvaluationController::class, 'generatePdf'])
        ->whereNumber('evaluation')->middleware('throttle:10,1')->name('esbtp.evaluations.pdf');
    Route::get('/esbtp/evaluations/{evaluation}/pdf/preview', [ESBTPEvaluationController::class, 'previewPdf'])
        ->whereNumber('evaluation')->middleware('throttle:60,1')->name('esbtp.evaluations.pdf-preview');
});

// Routes pour les notifications des Ã©tudiants
Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'role:etudiant'])->group(function () {
    Route::get('/mes-notifications', [ESBTPNotificationController::class, 'index'])->name('mes-notifications.index');
    Route::post('/mes-notifications/{id}/read', [ESBTPNotificationController::class, 'markAsRead'])->name('mes-notifications.read');
    Route::post('/mes-notifications/mark-all-read', [ESBTPNotificationController::class, 'markAllAsRead'])->name('mes-notifications.markAllAsRead');
    Route::get('/notifications/unread-count', [ESBTPNotificationController::class, 'getUnreadCount'])->name('notifications.unreadCount');

    // PWA â€” PrÃ©fÃ©rences Ã©tudiant (opt-in push + bouton installer)
    Route::get('/preferences', [\App\Http\Controllers\ESBTP\PreferencesController::class, 'index'])
        ->name('preferences.index');

    // PWA â€” Abonnements Web Push (AJAX JSON depuis la page PrÃ©fÃ©rences)
    Route::post('/push/subscribe', [\App\Http\Controllers\ESBTP\PushSubscriptionController::class, 'store'])
        ->name('push.subscribe')
        ->middleware('throttle:20,1');
    Route::post('/push/unsubscribe', [\App\Http\Controllers\ESBTP\PushSubscriptionController::class, 'destroy'])
        ->name('push.unsubscribe')
        ->middleware('throttle:20,1');
});

// Ajouter la route pour gÃ©nÃ©rer le PDF d'une Ã©valuation
// L'alias historique expose les memes notes nominatives que la route ESBTP :
// proteger les deux URLs de facon identique, meme si aucun lien ne pointe ici.
Route::get('/evaluations/{evaluation}/pdf', [ESBTPEvaluationController::class, 'generatePdf'])
    ->whereNumber('evaluation')
    ->name('evaluations.pdf')
    ->middleware([
        'auth',
        'paywall',
        'permission:evaluations.notes.export',
        'throttle:10,1',
    ]);

// Route pour l'index des bulletins ESBTP
Route::get('/esbtp/bulletins', [ESBTPBulletinController::class, 'index'])->name('esbtp.bulletins.index')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk']);

// Route spÃ©ciale pour la sÃ©lection des bulletins
Route::get('/esbtp/bulletins/select', [ESBTPBulletinController::class, 'select'])
    ->name('esbtp.bulletins.select')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk']);

// Export groupÃ© : tous les bulletins filtrÃ©s en un seul PDF, dans l'ordre choisi
// La liste est figée au lancement ; la tâche avance tant que l'onglet est
// ouvert, et la planification (bulletins:traiter-taches) la finit sinon.
Route::post('/esbtp/bulletins/export-pdf/lancer', [ESBTPBulletinController::class, 'lancerExportEnArrierePlan'])
    ->name('esbtp.bulletins.export-pdf.lancer')
    ->middleware(['auth', 'permission:bulletins.export.bulk', 'throttle:30,1']);

// Travaux longs sur les bulletins (génération d'une classe, PDF groupé).
// /esbtp-special et non /esbtp/bulletins/... : `esbtp/bulletins/{bulletin}`
// capturerait le segment. Suivi, avancée et document sont réservés au
// demandeur (contrôle dans le contrôleur).
Route::post('/esbtp-special/bulletins-taches/generation', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'lancerGeneration'])
    ->name('esbtp.bulletins.taches.generation')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'throttle:30,1']);
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/esbtp-special/bulletins-taches', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'suivi'])
        ->name('esbtp.bulletins.taches.suivi');
    Route::get('/esbtp-special/bulletins-taches/{tache}', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'etat'])
        ->whereNumber('tache')->name('esbtp.bulletins.taches.etat');
    Route::post('/esbtp-special/bulletins-taches/{tache}/avancer', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'avancer'])
        ->whereNumber('tache')->name('esbtp.bulletins.taches.avancer');
    Route::post('/esbtp-special/bulletins-taches/{tache}/vue', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'marquerVue'])
        ->whereNumber('tache')->name('esbtp.bulletins.taches.vue');
    Route::get('/esbtp-special/bulletins-taches/{tache}/fichier', [\App\Http\Controllers\ESBTPBulletinTacheController::class, 'fichier'])
        ->whereNumber('tache')->name('esbtp.bulletins.taches.fichier');
});

// Route pour tÃ©lÃ©charger un bulletin au format PDF
Route::get('/esbtp/bulletins/{bulletin}/download', [ESBTPBulletinController::class, 'genererPDF'])->name('esbtp.bulletins.download')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk']);
Route::get('/esbtp/bulletins/{bulletin}/preview-pdf', [ESBTPBulletinController::class, 'previewPDF'])
    ->name('esbtp.bulletins.preview-pdf')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'throttle:60,1']);

// Bulk actions sur la liste /esbtp/bulletins (AJAX)
Route::middleware(['auth'])->group(function () {
    Route::patch('/esbtp/bulletins/bulk-publish', [ESBTPBulletinController::class, 'bulkPublish'])
        ->middleware('permission:bulletins.publish.bulk')
        ->name('esbtp.bulletins.bulk-publish');
    Route::post('/esbtp/bulletins/bulk-regenerate', [ESBTPBulletinController::class, 'bulkRegenerate'])
        ->middleware('permission:bulletins.regenerate.bulk')
        ->name('esbtp.bulletins.bulk-regenerate');
    Route::delete('/esbtp/bulletins/bulk-delete', [ESBTPBulletinController::class, 'bulkDelete'])
        ->middleware('permission:bulletins.delete')
        ->name('esbtp.bulletins.bulk-delete');
});

// Routes pour la gestion des secrÃ©taires
Route::prefix('secretaires')->name('secretaires.')->middleware(['auth', 'permission:system.manage'])->group(function () {
    Route::get('/', [ESBTPSecretaireController::class, 'index'])->name('index');
    Route::get('/create', [ESBTPSecretaireController::class, 'create'])->name('create');
    Route::post('/', [ESBTPSecretaireController::class, 'store'])->name('store');
    Route::get('/{id}/edit', [ESBTPSecretaireController::class, 'edit'])->name('edit');
    Route::put('/{id}', [ESBTPSecretaireController::class, 'update'])->name('update');
    Route::delete('/{id}', [ESBTPSecretaireController::class, 'destroy'])->name('destroy');
    Route::post('/{id}/toggle-status', [ESBTPSecretaireController::class, 'toggleStatus'])->name('toggle-status');
});

// Routes pour la gestion des enseignants
Route::prefix('esbtp')->name('esbtp.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:module.enseignants.access', 'throttle:60,1'])->group(function () {
    // Export annuaire enseignant — AVANT la ressource /enseignants/{enseignant}
    Route::get('enseignants/preview-pdf', [\App\Http\Controllers\ESBTPEnseignantExportController::class, 'previewPdf'])->name('enseignants.preview-pdf')->middleware(['permission:teachers.view', 'throttle:30,1']);
    Route::get('enseignants/export-pdf', [\App\Http\Controllers\ESBTPEnseignantExportController::class, 'downloadPdf'])->name('enseignants.export-pdf')->middleware(['permission:teachers.view', 'throttle:10,1']);
    Route::get('enseignants/export-excel', [\App\Http\Controllers\ESBTPEnseignantExportController::class, 'downloadExcel'])->name('enseignants.export-excel')->middleware(['permission:teachers.view', 'throttle:10,1']);
    Route::get('enseignants/duplicates', [ESBTPEnseignantController::class, 'duplicates'])->name('enseignants.duplicates');
    Route::post('enseignants/quick-create', [ESBTPEnseignantController::class, 'quickStore'])->name('enseignants.quick-create');
    Route::get('enseignants/bulk-availability', [ESBTPEnseignantController::class, 'bulkAvailability'])->name('enseignants.bulk-availability');
    Route::get('enseignants/{enseignant}/availability-section', [ESBTPEnseignantController::class, 'availabilitySection'])->name('enseignants.availability-section');
    Route::get('enseignants/{enseignant}/availability-data', [ESBTPEnseignantController::class, 'availabilityData'])->name('enseignants.availability-data');
    Route::resource('enseignants', ESBTPEnseignantController::class);
    Route::get('enseignants/{teacher}/matieres', [ESBTPEnseignantController::class, 'matieres'])->name('enseignants.matieres');
    Route::post('enseignants/{teacher}/assign-matieres', [ESBTPEnseignantController::class, 'assignMatieres'])->name('enseignants.assign-matieres');
    Route::post('enseignants/{teacher}/toggle-status', [ESBTPEnseignantController::class, 'toggleStatus'])->name('enseignants.toggleStatus');
    Route::post('enseignants/{enseignant}/update-availability', [ESBTPEnseignantController::class, 'updateAvailability'])->name('enseignants.update-availability');
    Route::post('enseignants/{enseignant}/reset-password', [ESBTPEnseignantController::class, 'resetPassword'])->middleware('throttle:5,1')->name('enseignants.reset-password');
    Route::resource('specialties', ESBTPSpecialtyController::class);
    Route::put('specialties/{id}/restore', [ESBTPSpecialtyController::class, 'restore'])->name('specialties.restore');
    Route::resource('continuing-education', ESBTPContinuingEducationController::class);
    Route::put('continuing-education/{id}/restore', [ESBTPContinuingEducationController::class, 'restore'])->name('continuing-education.restore');

});

// Routes pour l'espace enseignant et coordinateur
Route::middleware(['auth', 'role:enseignant|coordinateur|directeurEtudes'])->group(function () {
    // Notes routes already defined in main group (line 910-924) with role:superAdmin|secretaire|coordinateur|enseignant|teacher

    // Gestion des prÃ©sences
    Route::prefix('attendance')->name('teacher.attendance.')->group(function () {
        Route::get('/', [ESBTPTeacherAttendanceController::class, 'index'])->name('index');
        Route::post('/sign', [ESBTPTeacherAttendanceController::class, 'sign'])->name('sign');
        Route::get('/history', [ESBTPTeacherAttendanceController::class, 'history'])->name('history');
    });

    // Emploi du temps
    Route::prefix('emploi-temps')->name('emploi-temps.')->group(function () {
        Route::get('/', [ESBTPEmploiTempsController::class, 'index'])->name('index');
        Route::get('/{emploi_temp}', [ESBTPEmploiTempsController::class, 'show'])->name('show');
    });
});

// Groupe de routes pour la comptabilitÃ©
// Legacy comptabilitÃ© redirects (modules supprimÃ©s â€” voir docs/COMPTABILITE_CLEANUP_PLAN.md)
Route::permanentRedirect('/esbtp/comptabilite', '/esbtp/comptabilite/dashboard');
Route::permanentRedirect('/esbtp/comptabilite/paiements', '/esbtp/paiements');
Route::permanentRedirect('/esbtp/comptabilite/paiements/create', '/esbtp/paiements/create');
Route::permanentRedirect('/esbtp/comptabilite/rapports', '/esbtp/comptabilite/dashboard');
Route::get('/esbtp/comptabilite/paiements/{id}', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'paiementHerite']);
Route::get('/esbtp/comptabilite/paiements/{id}/edit', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'paiementHeriteEdition']);
Route::get('/esbtp/comptabilite/paiements/{id}/recu', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'paiementHeriteRecu']);

Route::middleware(['auth', 'comptabilite.access'])->prefix('esbtp/comptabilite')->name('esbtp.comptabilite.')->group(function () {
    // KPIs temps rÃ©el
    Route::get('/kpis-temps-reel', [ESBTPComptabiliteController::class, 'kpisTempsReel'])->name('kpis-temps-reel');

    // ===== Paie enseignants =====
    Route::prefix('salaires')->name('salaires.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ESBTPSalaireController::class, 'index'])
            ->name('index')->middleware('permission:comptabilite.salaires.view');
        Route::get('/data', [\App\Http\Controllers\ESBTPSalaireController::class, 'data'])
            ->name('data')->middleware(['permission:comptabilite.salaires.view', 'throttle:120,1']);
        // Exports Ã©tat de paie (avant /{salaire} pour ne pas Ãªtre capturÃ©s comme param)
        Route::get('/export/preview-pdf', [\App\Http\Controllers\ESBTPSalaireController::class, 'previewPdf'])
            ->name('export.preview-pdf')->middleware(['permission:comptabilite.salaires.export', 'throttle:60,1']);
        Route::get('/export/pdf', [\App\Http\Controllers\ESBTPSalaireController::class, 'exportPdf'])
            ->name('export.pdf')->middleware(['permission:comptabilite.salaires.export', 'throttle:10,1']);
        Route::get('/export/excel', [\App\Http\Controllers\ESBTPSalaireController::class, 'exportExcel'])
            ->name('export.excel')->middleware(['permission:comptabilite.salaires.export', 'throttle:10,1']);
        Route::post('/prepare', [\App\Http\Controllers\ESBTPSalaireController::class, 'prepare'])
            ->name('prepare')->middleware(['permission:comptabilite.salaires.create', 'throttle:60,1']);
        Route::post('/', [\App\Http\Controllers\ESBTPSalaireController::class, 'store'])
            ->name('store')->middleware('permission:comptabilite.salaires.create');
        Route::post('/config', [\App\Http\Controllers\ESBTPSalaireController::class, 'updateConfig'])
            ->name('config')->middleware('permission:comptabilite.salaires.configure');
        Route::get('/{salaire}', [\App\Http\Controllers\ESBTPSalaireController::class, 'show'])
            ->name('show')->middleware('permission:comptabilite.salaires.view');
        // Validation : permission validate OU validate_own vÃ©rifiÃ©e dans le contrÃ´leur.
        Route::post('/{salaire}/validate', [\App\Http\Controllers\ESBTPSalaireController::class, 'approve'])
            ->name('validate');
        Route::post('/{salaire}/pay', [\App\Http\Controllers\ESBTPSalaireController::class, 'pay'])
            ->name('pay')->middleware('permission:comptabilite.salaires.pay');
        // Bulletin de paie individuel (PDF) â€” aperÃ§u inline + tÃ©lÃ©chargement
        Route::get('/{salaire}/payslip', [\App\Http\Controllers\ESBTPSalaireController::class, 'payslipPdf'])
            ->name('payslip')->middleware(['permission:comptabilite.salaires.view', 'throttle:20,1']);
        Route::get('/{salaire}/payslip/preview', [\App\Http\Controllers\ESBTPSalaireController::class, 'payslipPdfPreview'])
            ->name('payslip.preview')->middleware(['permission:comptabilite.salaires.view', 'throttle:60,1']);
    });

    // Analytics PrÃ©dictifs (Phase 3 + Phase 4)
    Route::get('/analytics', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'index'])
        ->name('analytics.index');
    Route::get('/analytics/refresh', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'refresh'])
        ->name('analytics.refresh')
        ->middleware('throttle:30,1');
    Route::get('/analytics/fiabilite', [\App\Http\Controllers\ESBTPAnalyticsReliabilityController::class, 'show'])
        ->name('analytics.fiabilite')
        ->middleware('throttle:30,1');
    Route::post('/analytics/run-now', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'runNow'])
        ->name('analytics.run-now')
        ->middleware(['permission:comptabilite.analytics.run_now', 'throttle:10,1']);
    Route::get('/analytics/settings', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'settings'])
        ->name('analytics.settings')
        ->middleware('permission:comptabilite.analytics.configure');
    Route::post('/analytics/settings', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'updateSettings'])
        ->name('analytics.settings.update')
        ->middleware(['permission:comptabilite.analytics.configure', 'throttle:20,1']);
    // Analytics â€” exports (PDF preview/download + Excel multi-sheets)
    Route::get('/analytics/preview-pdf', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'previewPdf'])
        ->name('analytics.preview-pdf')
        ->middleware(['permission:comptabilite.analytics.view', 'throttle:30,1']);
    Route::get('/analytics/export-pdf', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'exportPdf'])
        ->name('analytics.export-pdf')
        ->middleware(['permission:comptabilite.analytics.view', 'throttle:10,1']);
    Route::get('/analytics/export-excel', [\App\Http\Controllers\ESBTPAnalyticsController::class, 'exportExcel'])
        ->name('analytics.export-excel')
        ->middleware(['permission:comptabilite.analytics.view', 'throttle:10,1']);

    // Recouvrement quotidien (Sprint 11 â€” RecouvrementOptimizer + WhatsApp deeplinks)
    Route::get('/recouvrement', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'index'])
        ->name('recouvrement.index');
    Route::post('/recouvrement/log-intent', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'logIntent'])
        ->name('recouvrement.log-intent')
        // Journaliser une relance, c'est relancer : meme garde que les boutons
        // de l'ecran (@can('comptabilite.relances.send')), sinon toute personne
        // ayant comptabilite.access pouvait ecrire dans le journal des relances.
        ->middleware(['permission:comptabilite.relances.send', 'throttle:120,1']);
    Route::post('/recouvrement/confirm-sent', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'confirmSent'])
        ->name('recouvrement.confirm-sent')
        // Journaliser une relance, c'est relancer : meme garde que les boutons
        // de l'ecran (@can('comptabilite.relances.send')), sinon toute personne
        // ayant comptabilite.access pouvait ecrire dans le journal des relances.
        ->middleware(['permission:comptabilite.relances.send', 'throttle:120,1']);
    Route::post('/recouvrement/mark-done', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'markDone'])
        ->name('recouvrement.mark-done')
        // Journaliser une relance, c'est relancer : meme garde que les boutons
        // de l'ecran (@can('comptabilite.relances.send')), sinon toute personne
        // ayant comptabilite.access pouvait ecrire dans le journal des relances.
        ->middleware(['permission:comptabilite.relances.send', 'throttle:120,1']);
    // Recouvrement â€” exports (PDF preview/download + Excel + email)
    Route::get('/recouvrement/preview-pdf', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'previewPdf'])
        ->name('recouvrement.preview-pdf')
        ->middleware(['permission:comptabilite.recouvrement.access', 'throttle:30,1']);
    Route::get('/recouvrement/export-pdf', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'exportPdf'])
        ->name('recouvrement.export-pdf')
        ->middleware(['permission:comptabilite.recouvrement.access', 'throttle:10,1']);
    Route::get('/recouvrement/export-excel', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'exportExcel'])
        ->name('recouvrement.export-excel')
        ->middleware(['permission:comptabilite.recouvrement.access', 'throttle:10,1']);
    Route::post('/recouvrement/email-pdf', [\App\Http\Controllers\ESBTPRecouvrementController::class, 'emailPdf'])
        ->name('recouvrement.email-pdf')
        ->middleware(['permission:comptabilite.recouvrement.access', 'throttle:5,1']);

    // Gestion des frais de scolaritÃ©
    Route::get('/frais-scolarite', [ESBTPComptabiliteReportController::class, 'fraisScolarite'])->name('frais-scolarite');
    Route::get('/frais-scolarite/create', [ESBTPComptabiliteFraisController::class, 'createFraisScolarite'])->name('frais-scolarite.create');
    Route::post('/frais-scolarite', [ESBTPComptabiliteFraisController::class, 'storeFraisScolarite'])->name('frais-scolarite.store');
    Route::get('/frais-scolarite/{id}', [ESBTPComptabiliteFraisController::class, 'showFraisScolarite'])->name('frais-scolarite.show');
    Route::get('/frais-scolarite/{id}/edit', [ESBTPComptabiliteFraisController::class, 'editFraisScolarite'])->name('frais-scolarite.edit');
    Route::put('/frais-scolarite/{id}', [ESBTPComptabiliteFraisController::class, 'updateFraisScolarite'])->name('frais-scolarite.update');
    Route::delete('/frais-scolarite/{id}', [ESBTPComptabiliteFraisController::class, 'destroyFraisScolarite'])->name('frais-scolarite.destroy');

    // Gestion des bourses et aides
    Route::get('/bourses', [ESBTPComptabiliteFraisController::class, 'bourses'])->name('bourses');
    Route::get('/bourses/create', [ESBTPComptabiliteFraisController::class, 'createBourse'])->name('bourses.create');
    Route::post('/bourses', [ESBTPComptabiliteFraisController::class, 'storeBourse'])->name('bourses.store');
    Route::get('/bourses/{id}', [ESBTPComptabiliteFraisController::class, 'showBourse'])->name('bourses.show');
    Route::get('/bourses/{id}/edit', [ESBTPComptabiliteFraisController::class, 'editBourse'])->name('bourses.edit');
    Route::put('/bourses/{id}', [ESBTPComptabiliteFraisController::class, 'updateBourse'])->name('bourses.update');
    Route::delete('/bourses/{id}', [ESBTPComptabiliteFraisController::class, 'destroyBourse'])->name('bourses.destroy');

    // Configuration des Ã©chÃ©anciers de paiement
    Route::get('/config/echeanciers', [ESBTPEcheancierController::class, 'index'])
        ->name('echeanciers.index')
        ->middleware(['permission:comptabilite.frais.configure']);
    Route::post('/config/echeanciers', [ESBTPEcheancierController::class, 'upsert'])
        ->name('echeanciers.upsert')
        ->middleware(['permission:comptabilite.frais.configure']);
    Route::post('/config/echeanciers/copy', [ESBTPEcheancierController::class, 'copy'])
        ->name('echeanciers.copy')
        ->middleware(['permission:comptabilite.frais.configure']);
    Route::post('/config/echeanciers/bulk-status', [ESBTPEcheancierController::class, 'bulkStatus'])
        ->name('echeanciers.bulk-status')
        ->middleware(['permission:comptabilite.frais.configure']);
    Route::get('/config/echeanciers/simulate', [ESBTPEcheancierController::class, 'simulate'])
        ->name('echeanciers.simulate')
        ->middleware(['permission:comptabilite.frais.configure']);

    // Rapports â€” gÃ©nÃ©ration + planification + templates (analytics-predictifs supprimÃ©s Sprint 9, remplacÃ©s par /esbtp/comptabilite/analytics)
    Route::prefix('rapports')->name('rapports.')->group(function () {
        Route::post('/generer', [ESBTPComptabiliteAnalyticsController::class, 'genererRapportPersonnalise'])->name('generer')
            ->middleware(['permission:comptabilite.reports.export', 'throttle:10,1']);

        Route::post('/schedule', [ESBTPComptabiliteAnalyticsController::class, 'programmerRapport'])->name('schedule')
            ->middleware(['permission:comptabilite.reports.export', 'throttle:5,1']);

        Route::get('/scheduled', [ESBTPComptabiliteAnalyticsController::class, 'listeRapportsProgrammes'])->name('scheduled')
            ->middleware(['permission:comptabilite.dashboard.view']);

        Route::get('/templates', [ESBTPComptabiliteAnalyticsController::class, 'modelesRapports'])->name('templates')
            ->middleware(['permission:comptabilite.dashboard.view']);

        Route::post('/templates', [ESBTPComptabiliteAnalyticsController::class, 'sauvegarderModele'])->name('templates.save')
            ->middleware(['permission:comptabilite.config.manage']);
    });

    // Gestion des catÃ©gories de paiement
    Route::prefix('categories-paiement')->name('categories-paiement.')->group(function () {
        Route::get('/', [ESBTPCategoriePaiementController::class, 'index'])->name('index');
        Route::get('/create', [ESBTPCategoriePaiementController::class, 'create'])->name('create');
        Route::post('/', [ESBTPCategoriePaiementController::class, 'store'])->name('store');
        Route::get('/{categorie}', [ESBTPCategoriePaiementController::class, 'show'])->name('show');
        Route::get('/{categorie}/edit', [ESBTPCategoriePaiementController::class, 'edit'])->name('edit');
        Route::put('/{categorie}', [ESBTPCategoriePaiementController::class, 'update'])->name('update');
        Route::delete('/{categorie}', [ESBTPCategoriePaiementController::class, 'destroy'])->name('destroy');
        Route::patch('/{categorie}/toggle-status', [ESBTPCategoriePaiementController::class, 'toggleStatus'])->name('toggle-status');
    });

    // Gestion des relances automatisÃ©es
    Route::prefix('relances')->name('relances.')->group(function () {
        Route::get('/', [ESBTPComptabiliteRelanceController::class, 'gestionRelances'])->name('index');
        Route::get('/config', [ESBTPComptabiliteRelanceController::class, 'configurationRelances'])->name('config');
        Route::get('/planification-avancee', [ESBTPComptabiliteRelanceController::class, 'planificationAvancee'])->name('planification-avancee')
            ->middleware(['permission:comptabilite.relances.send']);
        Route::get('/export-excel', [ESBTPComptabiliteRelanceController::class, 'exportRelancesExcel'])->name('export-excel')
            ->middleware(['permission:comptabilite.reports.export']);
        Route::get('/export-pdf', [ESBTPComptabiliteRelanceController::class, 'exportRelancesPdf'])->name('export-pdf')
            ->middleware(['permission:comptabilite.reports.export']);
        Route::get('/preview-pdf', [ESBTPComptabiliteRelanceController::class, 'previewRelancesPdf'])->name('preview-pdf')
            ->middleware(['permission:comptabilite.reports.export', 'throttle:30,1']);
        Route::get('/{id}', [ESBTPComptabiliteRelanceController::class, 'showRelance'])->name('show')->where('id', '[0-9]+');

        // Actions sur les relances
        Route::post('/planifier', [ESBTPComptabiliteRelanceController::class, 'planifierRelances'])->name('planifier')
            ->middleware(['permission:comptabilite.relances.send', 'throttle:10,1']);
        Route::post('/{id}/renvoyer', [ESBTPComptabiliteRelanceController::class, 'renvoyerRelance'])->name('renvoyer')->where('id', '[0-9]+')
            ->middleware(['permission:comptabilite.relances.send', 'throttle:30,1']);
        Route::post('/executer', [ESBTPComptabiliteRelanceController::class, 'executerRelances'])->name('executer')
            ->middleware(['permission:comptabilite.relances.send', 'throttle:5,1']);

        // Configuration (superAdmin/comptable uniquement)
        Route::post('/config/templates', [ESBTPComptabiliteRelanceController::class, 'sauvegarderTemplates'])->name('config.templates')
            ->middleware(['permission:comptabilite.relances.send']);
        Route::post('/config/parametres', [ESBTPComptabiliteRelanceController::class, 'sauvegarderParametres'])->name('config.parametres')
            ->middleware(['permission:comptabilite.relances.send']);
        Route::post('/config/preview', [ESBTPComptabiliteRelanceController::class, 'previewTemplate'])->name('config.preview');

        // AperÃ§us et statistiques
        Route::get('/apercu-etudiants', [ESBTPComptabiliteRelanceController::class, 'apercuRelances'])->name('apercu');

        // NOUVELLES ROUTES ANALYTICS AVANCÃ‰ES - TÃ¢che #4
        Route::get('/analytics', [ESBTPComptabiliteRelanceController::class, 'analyticsRelances'])->name('analytics')
            ->middleware(['permission:comptabilite.dashboard.view']);

        Route::post('/planifier-avancees', [ESBTPComptabiliteRelanceController::class, 'planifierRelancesAvancees'])->name('planifier.avancees')
            ->middleware(['permission:comptabilite.relances.send', 'throttle:5,1']);

        Route::get('/export', [ESBTPComptabiliteRelanceController::class, 'exportAnalyticsRelances'])->name('export')
            ->middleware(['permission:comptabilite.reports.export']);

        Route::post('/preview-segmentation', [ESBTPComptabiliteRelanceController::class, 'previewSegmentation'])->name('preview.segmentation')
            ->middleware(['permission:comptabilite.relances.send']);

        // Fiche relance par Ã©tudiant
        Route::get('/etudiant/{inscription}', [ESBTPComptabiliteRelanceController::class, 'relanceEtudiant'])->name('etudiant');
    });

    // Dashboard comptabilitÃ©
    Route::get('/dashboard', [ESBTPComptabiliteController::class, 'dashboard'])->name('dashboard')
        ->middleware(['permission:comptabilite.dashboard.view']);
    Route::get('/dashboard/data', [ESBTPComptabiliteController::class, 'dashboardData'])->name('dashboard.data')
        ->middleware(['permission:comptabilite.dashboard.view']);
});

// Routes pour le systÃ¨me d'Ã©margement
Route::prefix('esbtp')->name('esbtp.')->middleware(['auth'])->group(function () {
    // Réclamations de notes, côté personnel : l'enseignant de l'évaluation
    // donne son avis, le porteur de notes.reclamations.traiter tranche. Le
    // contrôleur filtre (un enseignant ne voit que ses évaluations).
    Route::middleware(['paywall', 'permission:notes.reclamations.traiter|identity.teach'])->group(function () {
        Route::get('/reclamations-notes', [\App\Http\Controllers\Notes\ReclamationNoteController::class, 'index'])
            ->name('reclamations-notes.index');
        Route::post('/reclamations-notes/{id}/avis', [\App\Http\Controllers\Notes\ReclamationNoteController::class, 'avis'])
            ->whereNumber('id')->name('reclamations-notes.avis')->middleware('throttle:30,1');
        Route::post('/reclamations-notes/{id}/decision', [\App\Http\Controllers\Notes\ReclamationNoteController::class, 'decision'])
            ->whereNumber('id')->name('reclamations-notes.decision')->middleware('throttle:30,1');
        Route::get('/reclamations-notes/{id}/photo', [\App\Http\Controllers\Notes\ReclamationNoteController::class, 'photo'])
            ->whereNumber('id')->name('reclamations-notes.photo');
    });

    // Routes pour l'administration des codes (accÃ¨s restreint aux administrateurs et secrÃ©taires)
    Route::middleware(['permission:attendances.generate_codes', 'paywall'])->group(function () {
        Route::get('/attendance-codes', [ESBTPAttendanceCodeController::class, 'index'])
            ->name('attendance-codes.index');
        Route::post('/attendance-codes/generate', [ESBTPAttendanceCodeController::class, 'generate'])
            ->name('attendance-codes.generate');
        Route::post('/attendance-codes/{code}/invalidate', [ESBTPAttendanceCodeController::class, 'invalidate'])
            ->name('attendance-codes.invalidate');
        Route::post('/attendance-codes/cleanup-duplicates', [ESBTPAttendanceCodeController::class, 'cleanupDuplicates'])
            ->name('attendance-codes.cleanup-duplicates');
        Route::get('/attendance-codes/report', [ESBTPAttendanceCodeController::class, 'report'])
            ->name('attendance-codes.report');
    });

    // Routes spÃ©cifiques aux administrateurs
    Route::middleware(['permission:system.manage'])->group(function () {
        Route::get('/attendance-codes/settings', [ESBTPAttendanceCodeController::class, 'settings'])
            ->name('attendance-codes.settings');
        Route::post('/attendance-codes/settings', [ESBTPAttendanceCodeController::class, 'updateSettings'])
            ->name('attendance-codes.settings.update');
    });

    // Routes pour l'Ã©margement des enseignants
    Route::prefix('teacher-attendance')->name('teacher-attendance.')->middleware(['auth', 'role:enseignant'])->group(function () {
        Route::get('/', [TeacherAttendanceController::class, 'index'])->name('index');
        Route::get('/history', [TeacherAttendanceController::class, 'history'])->name('history');
        Route::post('/sign', [TeacherAttendanceController::class, 'sign'])->name('sign');
        Route::post('/demander-code', \App\Http\Controllers\ESBTP\DemandeDeCodeDEmargementController::class)
            ->middleware('throttle:6,1')->name('demander-code');
    });

    // Route rapport accessible aux enseignants et superadmins
    Route::get('teacher-attendance/report', [TeacherAttendanceController::class, 'report'])
        ->name('teacher-attendance.report')
        ->middleware(['auth', 'permission:attendances.view']);

    // Endpoint AJAX du rapport heures (filtres no-reload + infinity scroll)
    Route::get('teacher-attendance/report/data', [TeacherAttendanceController::class, 'reportData'])
        ->name('teacher-attendance.report.data')
        ->middleware(['auth', 'permission:attendances.view', 'throttle:120,1']);

    Route::get('teacher-attendance/teacher/{teacher}', [TeacherAttendanceController::class, 'teacherReport'])
        ->name('teacher-attendance.teacher-report')
        ->middleware(['auth', 'permission:attendances.view']);

    // Endpoint AJAX fiche enseignant (pÃ©riode no-reload + infinity scroll)
    Route::get('teacher-attendance/teacher/{teacher}/data', [TeacherAttendanceController::class, 'teacherReportData'])
        ->name('teacher-attendance.teacher-report.data')
        ->middleware(['auth', 'permission:attendances.view', 'throttle:120,1']);

    // Routes AJAX pour update statut et refresh ligne (coordinateur/admin)
    Route::post('teacher-attendance/seance/{seance}/update-status', [ESBTPTeacherAttendanceController::class, 'updateStatus'])
        ->name('esbtp.teacher-attendance.update-status')
        ->middleware(['auth', 'permission:attendances.edit']);
    Route::get('teacher-attendance/seance/{seance}/refresh-ligne', [ESBTPTeacherAttendanceController::class, 'refreshSeanceLigne'])
        ->name('esbtp.teacher-attendance.refresh-ligne')
        ->middleware(['auth', 'permission:attendances.edit']);
    Route::post('teacher-attendance/bulk-update-status', [ESBTPTeacherAttendanceController::class, 'bulkUpdateStatus'])
        ->name('esbtp.teacher-attendance.bulk-update-status')
        ->middleware(['auth', 'permission:attendances.edit']);

    // ... autres routes ...
    Route::resource('payment-categories', \App\Http\Controllers\ESBTP\PaymentCategoryController::class);
});

Route::prefix('esbtp')->middleware(['auth', 'validate.device', 'attendance.rate_limit'])->group(function () {
    Route::get('/attendance/mark', [ESBTPTeacherAttendanceController::class, 'index'])->name('esbtp.attendance.mark.index');
    Route::post('/attendance/mark', [ESBTPTeacherAttendanceController::class, 'store'])->name('esbtp.attendance.mark');
    Route::get('/teacher/attendance/history', [TeacherAttendanceHistoryController::class, 'index'])->name('esbtp.teacher.attendance.history');
    // ... existing routes ...
});

// Forgotten Codes Routes
Route::prefix('esbtp/admin/attendance')->name('esbtp.admin.attendance.')->middleware(['auth', 'permission:attendances.generate_codes'])->group(function () {
    Route::get('/forgotten-codes', [App\Http\Controllers\ESBTP\Admin\ESBTPForgottenCodeController::class, 'index'])
        ->name('forgotten-codes');
    Route::post('/generate-manual-code', [App\Http\Controllers\ESBTP\Admin\ESBTPForgottenCodeController::class, 'generateManualCode'])
        ->name('generate-manual-code');
});

// Routes pour les paramÃ¨tres systÃ¨me ESBTP (manage_system)
Route::middleware(['auth', 'permission:system.manage'])->group(function () {
    // ESBTP Settings Routes
    Route::get('/esbtp/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'index'])->name('esbtp.settings.index');
    Route::put('/esbtp/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'update'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.update');
    Route::post('/esbtp/settings', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'store'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.store');
    Route::delete('/esbtp/settings/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'destroy'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.destroy');

    // ESBTP Settings Backup Routes
    Route::get('/esbtp/settings/backups', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'backups'])->name('esbtp.settings.backups');
    Route::post('/esbtp/settings/backup', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'createBackup'])->name('esbtp.settings.backup');
    Route::post('/esbtp/settings/restore/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'restoreBackup'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.restore');
    Route::get('/esbtp/settings/backup/{id}/compare', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'compareBackup'])->name('esbtp.settings.backup.compare');
    Route::post('/esbtp/settings/backup/{id}/archive', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'archiveBackup'])->name('esbtp.settings.backup.archive');
    Route::delete('/esbtp/settings/backup/{id}', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'destroy'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.backup.delete');
    Route::post('/esbtp/settings/backups/cleanup', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'cleanupBackups'])->name('esbtp.settings.backups.cleanup');

    // ESBTP Settings Additional Routes
    Route::post('/esbtp/settings/{id}/reset', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'resetToDefault'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.reset');
    Route::get('/esbtp/settings/export', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'export'])->name('esbtp.settings.export');
    Route::post('/esbtp/settings/import', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'import'])->middleware(\App\Http\Middleware\ProtectReceiptPrintSettings::class)->name('esbtp.settings.import');
    Route::get('/esbtp/settings/status', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'checkStatus'])->name('esbtp.settings.status');
    Route::post('/esbtp/settings/validate', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'checkStatus'])->name('esbtp.settings.validate');
    Route::post('/esbtp/settings/test-reminders', [App\Http\Controllers\ESBTP\ESBTPSettingsController::class, 'testReminders'])->name('esbtp.settings.test-reminders');
    // The MailPulse settings routes live in the esbtp admin group above, behind
    // admin.access and paywall. A duplicate registration here only re-bound the
    // route names to a weaker middleware stack.

    // ESBTP Logs Routes
    Route::get('/esbtp/logs', [ESBTPLogsController::class, 'index'])->name('esbtp.logs.index');
    Route::get('/esbtp/logs/{filename}', [ESBTPLogsController::class, 'show'])->name('esbtp.logs.show');
    Route::get('/esbtp/logs/{filename}/download', [ESBTPLogsController::class, 'download'])->name('esbtp.logs.download');
    Route::post('/esbtp/logs/{filename}/clear', [ESBTPLogsController::class, 'clear'])->name('esbtp.logs.clear');
    Route::delete('/esbtp/logs/{filename}', [ESBTPLogsController::class, 'destroy'])->name('esbtp.logs.destroy');
});

// Routes pour la gestion des Ã©tudiants
Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk|identity.enrollment_officer|identity.communicate', 'paywall'])->group(function () {
    // AJAX pour charger toutes les inscriptions d'un Ã©tudiant
    Route::get('esbtp/etudiants/{etudiant}/all-inscriptions', [ESBTPStudentController::class, 'getAllInscriptions'])
        ->name('esbtp.etudiants.all-inscriptions')
        ->middleware('permission:students.view');

    // Export Ã©tudiants
    Route::get('esbtp/etudiants-export/excel', [ESBTPStudentController::class, 'exportExcel'])
        ->name('esbtp.etudiants.export.excel')
        ->middleware('permission:students.view');
    Route::get('esbtp/etudiants-export/pdf', [ESBTPStudentController::class, 'exportPdf'])
        ->name('esbtp.etudiants.export.pdf')
        ->middleware('permission:students.view');

    // Modal « Réinscription groupée » de la liste : étudiants éligibles, chargés à
    // l'ouverture (même permission que la liste qui porte le modal).
    Route::get('esbtp/etudiants-reinscription-groupee/eligibles', [ESBTPStudentController::class, 'reinscriptionEligibles'])
        ->name('esbtp.etudiants.reinscription-eligibles')
        ->middleware('permission:students.view');

    // Resource CRUD
    Route::resource('esbtp/etudiants', ESBTPStudentController::class, ['as' => 'esbtp'])
        ->parameters(['etudiants' => 'etudiant'])
        ->middleware('permission:students.view');
    Route::post('esbtp/etudiants/{id}/restore', [ESBTPStudentController::class, 'restore'])
        ->name('esbtp.etudiants.restore')
        ->middleware('permission:students.edit');
    Route::post('esbtp/etudiants/{etudiant}/update-photo', [ESBTPEtudiantController::class, 'updatePhoto'])
        ->name('esbtp.etudiants.update-photo')
        ->middleware('permission:students.edit');

    // La prise de vue au telephone, cote guichet. Meme permission que le
    // televersement classique : c'est le meme geste par un autre chemin.
    Route::prefix('esbtp')->name('esbtp.captures-photo.')
        ->middleware(['permission:students.edit', 'throttle:120,1'])
        ->group(function () {
            Route::post('/etudiants/{etudiant}/capture-photo', [\App\Http\Controllers\ESBTPCapturePhotoController::class, 'ouvrir'])->name('ouvrir');
            Route::get('/captures-photo/{capture}', [\App\Http\Controllers\ESBTPCapturePhotoController::class, 'etat'])->name('etat');
            Route::get('/captures-photo/{capture}/apercu', [\App\Http\Controllers\ESBTPCapturePhotoController::class, 'apercu'])->name('apercu');
            Route::post('/captures-photo/{capture}/accepter', [\App\Http\Controllers\ESBTPCapturePhotoController::class, 'accepter'])->name('accepter');
            Route::post('/captures-photo/{capture}/refuser', [\App\Http\Controllers\ESBTPCapturePhotoController::class, 'refuser'])->name('refuser');
        });
    Route::post('esbtp/etudiants/{etudiant}/documents', [ESBTPEtudiantController::class, 'storeDocument'])
        ->name('esbtp.etudiants.documents.store')
        ->middleware('permission:students.edit');
    Route::get('esbtp/etudiants/{etudiant}/documents/{document}/download', [ESBTPEtudiantController::class, 'downloadDocument'])
        ->name('esbtp.etudiants.documents.download')
        ->middleware('permission:students.view');
    Route::delete('esbtp/etudiants/{etudiant}/documents/{document}', [ESBTPEtudiantController::class, 'destroyDocument'])
        ->name('esbtp.etudiants.documents.destroy')
        ->middleware('permission:students.edit');

    // ===== AccessibilitÃ© (handicap, amÃ©nagements pÃ©dagogiques) =====
    Route::get('esbtp/accessibility', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'index'])
        ->name('esbtp.accessibility.index')
        ->middleware('permission:students.accessibility.view');

    Route::get('esbtp/accessibility/preview-pdf', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'previewPdf'])
        ->name('esbtp.accessibility.preview-pdf')
        ->middleware(['permission:students.accessibility.export', 'throttle:60,1']);

    Route::get('esbtp/accessibility/export-pdf', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'exportPdf'])
        ->name('esbtp.accessibility.export-pdf')
        ->middleware(['permission:students.accessibility.export', 'throttle:10,1']);

    Route::get('esbtp/accessibility/export-excel', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'exportExcel'])
        ->name('esbtp.accessibility.export-excel')
        ->middleware(['permission:students.accessibility.export', 'throttle:10,1']);

    Route::get('esbtp/etudiants/{etudiant}/accessibility', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'show'])
        ->name('esbtp.etudiants.accessibility.show')
        ->middleware('permission:students.accessibility.view');

    Route::post('esbtp/etudiants/{etudiant}/accessibility', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'store'])
        ->name('esbtp.etudiants.accessibility.store')
        ->middleware('permission:students.accessibility.edit');

    Route::delete('esbtp/etudiants/{etudiant}/accessibility', [\App\Http\Controllers\ESBTPStudentAccessibilityController::class, 'destroy'])
        ->name('esbtp.etudiants.accessibility.destroy')
        ->middleware('permission:students.accessibility.edit');
});

// ... existing code ...

// --- SUPPRESSION dans le groupe esbtp ---
// (Supprimer la section suivante du groupe)
// Route::middleware(['auth', 'role:superAdmin|secretaire'])->group(function () {
//     Route::resource('esbtp/annees-universitaires', ESBTPAnneeUniversitaireController::class)->names([
//         'index' => 'esbtp.annees-universitaires.index',
//         'create' => 'esbtp.annees-universitaires.create',
//         'store' => 'esbtp.annees-universitaires.store',
//         'show' => 'esbtp.annees-universitaires.show',
//         'edit' => 'esbtp.annees-universitaires.edit',
//         'update' => 'esbtp.annees-universitaires.update',
//         'destroy' => 'esbtp.annees-universitaires.destroy',
//     ]);
// });
// ... existing code ...
// ... existing code ...

// Route de diagnostic temporaire â€” local environment only (audit 2026-05-21).
// Avant: accessible en prod, exposait la matrice complÃ¨te rÃ´les/permissions de l'user
// connectÃ© â†’ leak d'info sensible.
if (app()->environment('local')) {
    Route::get('/debug-permissions', function () {
        $user = auth()->user();

        if (! $user) {
            return response()->json(['error' => 'Aucun utilisateur connectÃ©']);
        }

        $data = [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'roles' => $user->getRoleNames()->toArray(),
            'has_superAdmin_role' => $user->hasRole('superAdmin'),
            'permissions' => $user->getAllPermissions()->pluck('name')->toArray(),
        ];

        // Test des permissions pour les matiÃ¨res
        $matiere = \App\Models\ESBTPMatiere::first();
        if ($matiere) {
            $data['matiere_permissions'] = [
                'matiere_id' => $matiere->id,
                'matiere_nom' => $matiere->nom,
                'can_view' => $user->can('view', $matiere),
                'can_update' => $user->can('update', $matiere),
                'can_delete' => $user->can('delete', $matiere),
            ];
        }

        return response()->json($data, 200, [], JSON_PRETTY_PRINT);
    })->middleware('auth');
}

// Routes spÃ©ciales pour le workflow des bulletins â€” PROTÃ‰GÃ‰ES.
Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk'])->group(function () {
    Route::get('/esbtp-special/bulletins-pdf', [ESBTPBulletinController::class, 'genererPDFParParamsUnified'])->name('esbtp.bulletins.pdf-params');
    Route::get('/esbtp-special/bulletins-pdf/preview', [ESBTPBulletinController::class, 'previewPDFParParamsUnified'])
        ->name('esbtp.bulletins.pdf-params-preview')
        ->middleware('throttle:60,1');
    Route::get('/esbtp-special/bulletins-check', [ESBTPBulletinController::class, 'checkBulletinPrerequisites'])->name('esbtp.bulletins.check-prerequisites');
    Route::get('/esbtp-special/bulletins-check-consistency', [ESBTPBulletinController::class, 'checkBulletinConsistency'])->name('esbtp.bulletins.check-consistency');
    Route::post('/esbtp-special/bulletins-regenerate', [ESBTPBulletinController::class, 'regenerateOfficialBulletin'])
        ->middleware('permission:bulletins.edit')
        ->name('esbtp.bulletins.regenerate');
    Route::post('/esbtp-special/bulletins/inscriptions/{inscription}/regenerer', \App\Http\Controllers\ESBTPInscriptionBulletinRegenerationController::class)
        ->middleware(['permission:students.view', 'paywall'])
        ->name('esbtp.bulletins.regenerer-inscription');
    Route::get('/esbtp/bulletins/preview', [ESBTPBulletinController::class, 'previewBulletin'])->name('esbtp.bulletins.preview');
    Route::get('/esbtp/bulletins/generer-classe/preflight', [ESBTPBulletinController::class, 'preflightClasseBulletins'])->name('esbtp.bulletins.generer-classe.preflight');
    // bulletins.delete et non bulletins.generate : detruire des moyennes
    // enregistrees est un pouvoir plus etroit que generer des bulletins, et le
    // registre le distingue deja.
    // /esbtp-special et non /esbtp/bulletins/... : une route parametree
    // `esbtp/bulletins/{bulletin}` capturerait « moyennes-sans-note » comme
    // identifiant de bulletin et repondrait 404.
    Route::delete('/esbtp-special/bulletins-moyennes-sans-note', [ESBTPBulletinController::class, 'supprimerMoyennesSansNote'])
        ->middleware(['permission:bulletins.delete', 'throttle:20,1'])
        ->name('esbtp.bulletins.moyennes-sans-note.destroy');

    // Routes spÃ©ciales moyennes

    Route::get('/esbtp-special/bulletins/edit-absences', [ESBTPBulletinConfigController::class, 'editAbsences'])->name('esbtp.bulletins.edit-absences');
    Route::post('/esbtp-special/bulletins/save-absences', [ESBTPBulletinConfigController::class, 'saveAbsences'])->name('esbtp.bulletins.save-absences');
    Route::get('/esbtp-special/bulletins/generate', [ESBTPBulletinController::class, 'generate'])->name('esbtp.bulletins.generate-special');

    // Bulletins configurables
    Route::get('/bulletins/configurable', [ESBTPBulletinController::class, 'generateConfigurableBulletin'])->name('esbtp.bulletins.configurable');
    Route::post('/bulletins/configurable', [ESBTPBulletinController::class, 'generateConfigurableBulletin'])->name('esbtp.bulletins.configurable.generate');
});

// PrÃ©requis bulletin configurables via la gestion des rÃ´les.
// La permission bulletins.configure doit donner accÃ¨s uniquement Ã  config-matieres
// et edit-professeurs, pas aux Ã©tapes plus sensibles comme les absences/moyennes.
Route::middleware(['auth', 'paywall'])->group(function () {
    Route::get('/esbtp-special/bulletins/moyennes-preview', [ESBTPResultatController::class, 'previewMoyennes'])
        ->middleware('permission:bulletins.edit')->name('esbtp.bulletins.moyennes-preview');
    Route::post('/esbtp-special/bulletins/moyennes-update', [ESBTPResultatController::class, 'updateMoyennes'])
        ->middleware(['permission:bulletins.edit', 'throttle:30,1'])->name('esbtp.bulletins.moyennes-update');
    Route::delete('/esbtp-special/bulletins/moyennes-delete', [ESBTPResultatController::class, 'deleteMoyenne'])
        ->middleware(['permission:bulletins.delete', 'throttle:20,1'])->name('esbtp.bulletins.moyennes-delete');
});

Route::middleware(['auth', 'permission:bulletins.configure'])->group(function () {
    Route::get('/esbtp-special/bulletins/config-matieres', [ESBTPBulletinConfigController::class, 'configMatieresTypeFormation'])->name('esbtp.bulletins.config-matieres');
    Route::post('/esbtp-special/bulletins/save-config-matieres', [ESBTPBulletinConfigController::class, 'saveConfigMatieresTypeFormation'])->name('esbtp.bulletins.save-config-matieres');
    Route::get('/esbtp-special/bulletins/config-matieres/inline-data', [ESBTPBulletinConfigController::class, 'inlineConfigMatieresData'])->name('esbtp.bulletins.config-matieres.inline-data');
    Route::post('/esbtp-special/bulletins/config-matieres/inline-save', [ESBTPBulletinConfigController::class, 'saveInlineConfigMatieres'])->middleware('paywall')->name('esbtp.bulletins.config-matieres.inline-save');
    // Sous-lot Î´ â€” copy config-matieres entre semestres
    Route::post('/esbtp-special/bulletins/config-matieres/copy', [ESBTPBulletinConfigController::class, 'copyConfigMatieres'])->name('esbtp.bulletins.config-matieres.copy');
    // Sous-lot Î² AJAX â€” switch S1/S2/Annuel sans reload
    Route::get('/esbtp-special/bulletins/config-matieres/data', [ESBTPBulletinConfigController::class, 'configMatieresData'])->name('esbtp.bulletins.config-matieres.data');
    Route::get('/esbtp-special/bulletins/edit-professeurs', [ESBTPBulletinConfigController::class, 'editProfesseurs'])->name('esbtp.bulletins.edit-professeurs');
    Route::post('/esbtp-special/bulletins/copy-professeurs-from-other-semestre', [ESBTPBulletinConfigController::class, 'copyProfesseursFromOtherSemestre'])
        ->middleware('throttle:30,1')
        ->name('esbtp.bulletins.copy-professeurs-from-other-semestre');
    Route::post('/esbtp-special/bulletins/save-professeurs', [ESBTPBulletinConfigController::class, 'saveProfesseurs'])->name('esbtp.bulletins.save-professeurs');
});

Route::get('/esbtp-special/bulletins/configuration-groupe', \App\Http\Controllers\ESBTPPedagogicalGroupConfigurationController::class)
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:bulletins.configure|lmd.structure.view', 'paywall'])
    ->name('esbtp.bulletins.configuration-groupe');

// Chaque route de classe a sa propre permission, y compris en accès direct.
// Un titulaire de classes.view n'obtient pas les listes nominatives ni les PDF.
Route::middleware(['auth', 'paywall'])->group(function () {
    Route::prefix('esbtp')->name('esbtp.')->group(function () {
        Route::get('classes', [ESBTPClasseController::class, 'index'])->middleware('permission:classes.view')->name('classes.index');
        Route::get('classes/create', [ESBTPClasseController::class, 'create'])->middleware('permission:classes.create')->name('classes.create');
        Route::post('classes', [ESBTPClasseController::class, 'store'])->middleware('permission:classes.create')->name('classes.store');
        Route::get('classes/overcapacity', [ESBTPClasseController::class, 'getOvercapacityClasses'])->middleware('permission:classes.view')->name('classes.overcapacity');
        Route::get('classes/{classe}', [ESBTPClasseController::class, 'show'])->middleware('permission:classes.view')->whereNumber('classe')->name('classes.show');
        Route::get('classes/{classe}/edit', [ESBTPClasseController::class, 'edit'])->middleware('permission:classes.edit')->name('classes.edit');
        Route::match(['put', 'patch'], 'classes/{classe}', [ESBTPClasseController::class, 'update'])->middleware('permission:classes.edit')->name('classes.update');
        Route::delete('classes/{classe}', [ESBTPClasseController::class, 'destroy'])->middleware('permission:classes.delete')->name('classes.destroy');
        Route::get('classes/{classe}/matieres', [ESBTPClasseController::class, 'matieres'])->middleware('permission:classes.view')->name('classes.matieres');
        Route::get('classes/{classe}/matieres/api', [ESBTPClasseController::class, 'getMatieres'])->middleware('permission:classes.view')->name('classes.matieres.data');
        Route::get('classes/{id}/available-places', [ESBTPEtudiantController::class, 'getAvailablePlaces'])->middleware(['permission:classes.view', 'throttle:60,1'])->name('classes.available-places');
    });
    // Ce groupe ne gardait que « etre connecte ». Cinq de ses routes ECRIVENT :
    // elles changeaient les matieres d'une classe, y ajoutaient ou en retiraient
    // des eleves, et rejouaient la synchronisation du systeme academique — sans
    // qu'aucune permission ne soit exigee. N'importe quel compte authentifie,
    // etudiant compris, pouvait les appeler. Les FormRequest correspondantes
    // rendaient `authorize(): true`, donc rien ne rattrapait en aval.
    //
    // Les lectures restent ouvertes au groupe : elles alimentent des selecteurs
    // et des tableaux deja gardes par les ecrans qui les appellent.
    Route::post('/esbtp/classes/sync-systeme-academique', [ESBTPClasseController::class, 'syncSystemeAcademique'])
        ->middleware('permission:classes.edit')
        ->name('esbtp.classes.sync-systeme-academique');
    // Compatibilité du sélecteur utilisé aussi pour générer des bulletins.
    Route::get('/esbtp/classes/{classe}/etudiants', [ESBTPClasseController::class, 'getEtudiants'])
        ->middleware(['permission:classes.students.view|bulletins.generate|lmd.bulletins.generate', 'throttle:60,1'])
        ->name('esbtp.classes.etudiants');
    Route::get('/esbtp/classes/{classe}/semestres-lmd', [\App\Http\Controllers\Routage\RoutesSimplesController::class, 'semestresLmd'])
        ->middleware('permission:classes.view|lmd.notes.view|lmd.bulletins.view')->name('esbtp.classes.semestres-lmd');
    // Aperçu PDF natif : lecture seule, sans exiger le droit d'exporter/télécharger.
    Route::get('/esbtp/classes/{classe}/liste-appel/preview-pdf', [ESBTPClasseController::class, 'listeAppel'])
        ->middleware(['permission:classes.liste_appel.view', 'throttle:30,1'])->name('esbtp.classes.liste-appel.preview-pdf');
    Route::get('/esbtp/classes/{classe}/liste-complete/preview-pdf', [ESBTPClasseController::class, 'listeComplete'])
        ->middleware(['permission:classes.liste_complete.view', 'throttle:30,1'])->name('esbtp.classes.liste-complete.preview-pdf');
    Route::get('/esbtp/classes/{classe}/liste-appel', [ESBTPClasseController::class, 'listeAppel'])
        ->middleware(['permission:classes.liste_appel.view', 'throttle:30,1'])->name('esbtp.classes.liste-appel');
    Route::get('/esbtp/classes/{classe}/liste-appel/pdf', [ESBTPClasseController::class, 'listeAppelPDF'])
        ->middleware(['permission:classes.liste_appel.export', 'throttle:10,1'])->name('esbtp.classes.liste-appel.pdf');
    Route::get('/esbtp/classes/{classe}/liste-complete', [ESBTPClasseController::class, 'listeComplete'])
        ->middleware(['permission:classes.liste_complete.view', 'throttle:30,1'])->name('esbtp.classes.liste-complete');
    Route::get('/esbtp/classes/{classe}/liste-complete/pdf', [ESBTPClasseController::class, 'listeCompletePDF'])
        ->middleware(['permission:classes.liste_complete.export', 'throttle:10,1'])->name('esbtp.classes.liste-complete.pdf');
    Route::get('/esbtp/classes/{classe}/liste-complete/excel', [ESBTPClasseController::class, 'listeCompleteExcel'])
        ->middleware(['permission:classes.liste_complete.export', 'throttle:10,1'])->name('esbtp.classes.liste-complete.excel');
    Route::get('/esbtp/classes-export/listes-completes', [ESBTPClasseController::class, 'exportListesCompletes'])
        ->middleware(['permission:classes.liste_complete.export', 'throttle:10,1'])->name('esbtp.classes.export.listes-completes');
    Route::get('/esbtp/classes-export/excel', [ESBTPClasseController::class, 'exportExcel'])
        ->middleware(['permission:classes.export', 'throttle:10,1'])->name('esbtp.classes.export.excel');
    Route::get('/esbtp/classes-export/csv', [ESBTPClasseController::class, 'exportCsv'])
        ->middleware(['permission:classes.export', 'throttle:10,1'])->name('esbtp.classes.export.csv');
    Route::get('/esbtp/classes-export/pdf', [ESBTPClasseController::class, 'exportPdf'])
        ->middleware(['permission:classes.export', 'throttle:10,1'])->name('esbtp.classes.export.pdf');
    Route::get('/esbtp/classes/{classe}/refresh-ligne', [ESBTPClasseController::class, 'refreshLigne'])
        ->middleware('permission:classes.view')->name('esbtp.classes.refresh-ligne');
    Route::post('/esbtp/classes/{classe}/update-matieres', [ESBTPClasseController::class, 'updateMatieres'])
        ->middleware('permission:classes.edit')
        ->name('esbtp.classes.update-matieres');
    Route::get('/esbtp/classes/{classe}/search-available-students', [ESBTPClasseController::class, 'searchAvailableStudents'])
        ->middleware(['permission:students.edit', 'throttle:60,1'])->name('esbtp.classes.search-available-students');
    // Placer ou retirer un eleve d'une classe est une operation sur l'ELEVE, pas
    // sur la structure de la classe : `students.edit`, et non `classes.edit`.
    //
    // La nuance n'est pas cosmetique. La fiche de classe montre ces deux boutons
    // au coordinateur, qui s'en sert, et qui n'a pas `classes.edit` — seule la
    // secretaire l'a. Les garder sous `classes.edit` aurait ferme au
    // coordinateur une fonction dont il se sert tous les jours, alors que le
    // trou a boucher etait ailleurs : la route ne demandait AUCUNE permission,
    // et un enseignant ou un caissier pouvait retirer une promotion entiere.
    //
    // Une ecole qui veut l'ouvrir a un autre role — un directeur des etudes, par
    // exemple — lui accorde `students.edit` depuis l'ecran des roles. C'est sa
    // decision, pas celle du code.
    Route::post('/esbtp/classes/{classe}/add-students', [ESBTPClasseController::class, 'addStudents'])
        ->middleware('permission:students.edit')
        ->name('esbtp.classes.add-students');
    Route::post('/esbtp/classes/{classe}/remove-students', [ESBTPClasseController::class, 'removeStudents'])
        ->middleware('permission:students.edit')
        ->name('esbtp.classes.remove-students');
    Route::post('/esbtp/classes/{classe}/check-student-data', [ESBTPClasseController::class, 'checkStudentData'])
        ->middleware('permission:students.edit')
        ->name('esbtp.classes.check-student-data');
    Route::get('/esbtp/classes/{classe}/student-table-html', [ESBTPClasseController::class, 'studentTableHtml'])
        ->middleware('permission:classes.students.view')->name('esbtp.classes.student-table-html');
});

// ... existing code ...

// Routes pour le systÃ¨me de bulletin configurable
Route::middleware(['auth'])->group(function () {
    // Test des paramÃ¨tres de bulletin â€” local environment only (audit 2026-05-21)
    if (app()->environment('local')) {
        Route::get('/test-bulletin-parameters', [ESBTPBulletinController::class, 'testBulletinParameters'])
            ->name('test.bulletin.parameters');
    }

    // GÃ©nÃ©ration de bulletin configurable
    Route::post('/bulletin/configurable/generate', [ESBTPBulletinController::class, 'generateConfigurableBulletin'])
        ->name('bulletin.configurable.generate');

    // PrÃ©visualisation de bulletin configurable
    Route::get('/bulletin/configurable/preview', [ESBTPBulletinController::class, 'previewConfigurableBulletin'])
        ->name('bulletin.configurable.preview');

    // Interface de test pour bulletin configurable â€” local environment only (audit 2026-05-21)
    if (app()->environment('local')) {
        Route::get('/bulletin/configurable/test', function () {
            return view('esbtp.bulletins.test-configurable');
        })->name('bulletin.configurable.test');
    }
});

// ... existing code ...

// Routes ESBTP Audit et SÃ©curitÃ© (Task #10)
Route::middleware(['auth', 'throttle:audit'])->prefix('esbtp/audit')->name('esbtp.audit.')->group(function () {
    // Page principale d'audit
    Route::get('/', [ESBTPAuditController::class, 'index'])->name('index');

    // L'ancien audit comptable : l'onglet Finances du journal (avant /{id}).
    Route::get('/comptabilite', [ESBTPAuditController::class, 'comptabiliteAudits'])
        ->middleware('permission:comptabilite.audit.view')
        ->name('comptabilite');

    // Surveillance de l'activitÃ© des utilisateurs
    Route::get('/user-activity', [ESBTPAuditController::class, 'userActivity'])
        ->middleware('permission:security.users.monitor')
        ->name('user-activity');

    // Export des audits (avec rate limiting trÃ¨s strict)
    Route::middleware(['throttle:5,1', 'permission:security.audit.export'])->group(function () {
        Route::get('/export/excel', [ESBTPAuditController::class, 'exportExcel'])->name('export.excel');
        Route::get('/export/pdf', [ESBTPAuditController::class, 'exportPdf'])->name('export.pdf');
    });

    // DÃ©tails d'un audit spÃ©cifique (en dernier pour Ã©viter conflit avec routes nommÃ©es ci-dessus)
    Route::get('/{id}', [ESBTPAuditController::class, 'show'])
        ->where('id', '[0-9]+')
        ->name('show');
});

// Routes de sÃ©curitÃ© avancÃ©es (Task #10) - COMMENTED : ESBTPSecurityController NOT IMPLEMENTED YET
/*
Route::middleware(['auth', 'throttle:security'])->prefix('esbtp/security')->name('esbtp.security.')->group(function () {
    // Tableau de bord sÃ©curitÃ© (superAdmin uniquement)
    Route::get('/dashboard', [ESBTPSecurityController::class, 'dashboard'])
        ->middleware('permission:admin.system.security')
        ->name('dashboard');

    // Gestion des Ã©vÃ©nements de sÃ©curitÃ©
    Route::get('/events', [ESBTPSecurityController::class, 'securityEvents'])
        ->middleware('permission:security.events.view')
        ->name('events');

    // Monitoring des connexions suspectes
    Route::get('/suspicious-logins', [ESBTPSecurityController::class, 'suspiciousLogins'])
        ->middleware('permission:security.users.monitor')
        ->name('suspicious-logins');

    // Gestion des backups sÃ©curisÃ©s
    Route::middleware('permission:security.backup.view')->group(function () {
        Route::get('/backups', [ESBTPSecurityController::class, 'backups'])->name('backups');
        Route::post('/backups/create', [ESBTPSecurityController::class, 'createBackup'])
            ->middleware(['permission:security.backup.create', 'throttle:1,60'])
            ->name('backups.create');
        Route::post('/backups/{id}/restore', [ESBTPSecurityController::class, 'restoreBackup'])
            ->middleware(['permission:security.backup.restore', 'throttle:1,300'])
            ->name('backups.restore');
    });
});
*/

// ... existing code ...
// Route supprimÃ©e: duplicate de esbtp.comptabilite.paiements.recu (dÃ©finie ligne 1372)
// ... existing code ...

// Routes pour la gestion des comptables
Route::middleware(['auth', 'permission:system.manage', 'paywall'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::get('/comptables', [\App\Http\Controllers\ESBTPComptableController::class, 'index'])->name('comptables.index');
    Route::get('/comptables/create', [\App\Http\Controllers\ESBTPComptableController::class, 'create'])->name('comptables.create');
    Route::post('/comptables', [\App\Http\Controllers\ESBTPComptableController::class, 'store'])->name('comptables.store');
    Route::get('/comptables/{user}', [\App\Http\Controllers\ESBTPComptableController::class, 'show'])->name('comptables.show');
    Route::put('/comptables/{user}', [\App\Http\Controllers\ESBTPComptableController::class, 'update'])->name('comptables.update');
    Route::post('/comptables/{user}/toggle-status', [\App\Http\Controllers\ESBTPComptableController::class, 'toggleStatus'])->name('comptables.toggle-status');
    Route::delete('/comptables/{user}', [\App\Http\Controllers\ESBTPComptableController::class, 'destroy'])->name('comptables.destroy');
    // Lot 18d â€” bouton reset-password universel sur fiche comptable
    Route::post('/comptables/{user}/reset-password', [\App\Http\Controllers\ESBTPComptableController::class, 'resetPassword'])->middleware('throttle:5,1')->name('comptables.reset-password');

    // Caissier (create/store mutualisÃ©s avec ESBTPComptableController, le reste sur ESBTPCaissierController)
    Route::get('/caissiers/create', [\App\Http\Controllers\ESBTPComptableController::class, 'createCaissier'])->name('caissiers.create');
    Route::post('/caissiers', [\App\Http\Controllers\ESBTPComptableController::class, 'storeCaissier'])->name('caissiers.store');

    // Lot 18a â€” caissiers : show, edit, update, destroy + toggle-status + reset-password
    Route::get('/caissiers/{caissier}', [\App\Http\Controllers\ESBTPCaissierController::class, 'show'])->name('caissiers.show');
    Route::get('/caissiers/{caissier}/edit', [\App\Http\Controllers\ESBTPCaissierController::class, 'edit'])->name('caissiers.edit');
    Route::put('/caissiers/{caissier}', [\App\Http\Controllers\ESBTPCaissierController::class, 'update'])->name('caissiers.update');
    Route::patch('/caissiers/{caissier}', [\App\Http\Controllers\ESBTPCaissierController::class, 'update']);
    Route::delete('/caissiers/{caissier}', [\App\Http\Controllers\ESBTPCaissierController::class, 'destroy'])->name('caissiers.destroy');
    Route::patch('/caissiers/{caissier}/toggle-status', [\App\Http\Controllers\ESBTPCaissierController::class, 'toggleStatus'])->name('caissiers.toggle-status');
    Route::post('/caissiers/{caissier}/reset-password', [\App\Http\Controllers\ESBTPCaissierController::class, 'resetPassword'])->middleware('throttle:5,1')->name('caissiers.reset-password');
});

// Activite du personnel : des faits prevus / realises, plus de note. La liste
// exige `view_all` ; le detail s'ouvre aussi a la personne elle-meme avec
// `performance.view` (« Mon activite »), verifie dans le controleur.
Route::middleware(['auth', 'paywall'])->prefix('esbtp/personnel/performance')->name('esbtp.personnel.performance.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ESBTPPersonnelPerformanceController::class, 'index'])
        ->middleware('permission:performance.view_all')->name('index');
    Route::get('/data', [\App\Http\Controllers\ESBTPPersonnelPerformanceController::class, 'data'])
        ->middleware(['permission:performance.view_all', 'throttle:60,1'])->name('data');
    Route::get('/moi', [\App\Http\Controllers\ESBTPPersonnelPerformanceController::class, 'moi'])
        ->middleware('permission:performance.view|performance.view_all')->name('moi');
    Route::get('/{user}', [\App\Http\Controllers\ESBTPPersonnelPerformanceController::class, 'show'])
        ->whereNumber('user')
        ->middleware('permission:performance.view|performance.view_all')->name('show');
});

// Acces individuels : permissions nominatives, temporaires ou definitives.
// Les deux gardes, comme l'entree de menu, rangee sous Personnel : sans
// personnel.manage, la page existerait sans lien pour y aller.
Route::middleware(['auth', 'permission:personnel.manage', 'permission:permissions.temporaires.manage', 'paywall'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::get('/acces-individuels', [\App\Http\Controllers\AccesTemporairesController::class, 'index'])->name('acces-individuels.index');
    Route::get('/acces-temporaires', [\App\Http\Controllers\AccesTemporairesController::class, 'index'])->name('acces-temporaires.index');
    Route::get('/acces-temporaires/data', [\App\Http\Controllers\AccesTemporairesController::class, 'data'])->name('acces-temporaires.data');
    Route::post('/acces-temporaires', [\App\Http\Controllers\AccesTemporairesController::class, 'store'])
        ->middleware('throttle:30,1')->name('acces-temporaires.store');
    Route::delete('/acces-temporaires/{grant}', [\App\Http\Controllers\AccesTemporairesController::class, 'destroy'])
        ->middleware('throttle:30,1')->name('acces-temporaires.destroy');
});

Route::middleware(['auth', 'permission:personnel.manage', 'paywall'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::get('/personnel/unified', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'index'])->name('personnel.unified.index');
    Route::get('/personnel/unified/data', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'getData'])->name('personnel.unified.data');
    Route::get('/personnel/unified/stats', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'getStats'])->name('personnel.unified.stats');
    Route::post('/personnel/unified', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'store'])->name('personnel.unified.store');
    Route::put('/personnel/unified/{type}/{id}', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'update'])->name('personnel.unified.update');
    Route::delete('/personnel/unified/{type}/{id}', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'destroy'])->name('personnel.unified.destroy');
    Route::patch('/personnel/unified/{type}/{id}/toggle-status', [\App\Http\Controllers\ESBTPPersonnelUnifiedController::class, 'toggleStatus'])->name('personnel.unified.toggle-status');
});

Route::middleware(['auth', 'permission:personnel.manage', 'paywall'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::get('/custom-roles', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'index'])->name('custom-roles.index');
    Route::get('/custom-roles/create', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'create'])->name('custom-roles.create');
    Route::post('/custom-roles', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'store'])->name('custom-roles.store');
    Route::get('/custom-roles/{role}/edit', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'edit'])->name('custom-roles.edit');
    Route::put('/custom-roles/{role}', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'update'])->name('custom-roles.update');
    Route::delete('/custom-roles/{role}', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'destroy'])->name('custom-roles.destroy');
    Route::get('/custom-roles/{role}/assign-users', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'assignUsersForm'])->name('custom-roles.assign-users.form');
    Route::post('/custom-roles/{role}/assign-users', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'assignUsers'])->name('custom-roles.assign-users');
    Route::delete('/custom-roles/{role}/detach-user/{user}', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'detachUser'])->name('custom-roles.detach-user');
    Route::get('/custom-roles/standard/{role}/edit', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'editStandard'])->name('custom-roles.standard.edit');
    Route::put('/custom-roles/standard/{role}', [\App\Http\Controllers\ESBTPCustomRoleController::class, 'updateStandard'])->name('custom-roles.standard.update');
});

// Routes pour la gestion du personnel avec sliders
Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'paywall'])->prefix('esbtp')->name('esbtp.')->group(function () {
    // Vue combinÃ©e du personnel avec sliders
    Route::get('/personnel', [\App\Http\Controllers\ESBTPPersonnelController::class, 'index'])->name('personnel.index');
    Route::get('/personnel/data', [\App\Http\Controllers\ESBTPPersonnelController::class, 'getData'])->name('personnel.data');
    Route::get('/personnel/stats', [\App\Http\Controllers\ESBTPPersonnelController::class, 'getStats'])->name('personnel.stats');
    Route::post('/personnel', [\App\Http\Controllers\ESBTPPersonnelController::class, 'store'])->name('personnel.store');
    Route::put('/personnel/{personnel}', [\App\Http\Controllers\ESBTPPersonnelController::class, 'update'])->name('personnel.update');
    Route::delete('/personnel/{personnel}', [\App\Http\Controllers\ESBTPPersonnelController::class, 'destroy'])->name('personnel.destroy');
    Route::patch('/personnel/{personnel}/toggle-status', [\App\Http\Controllers\ESBTPPersonnelController::class, 'toggleStatus'])->name('personnel.toggle-status');
    Route::post('/personnel/bulk-action', [\App\Http\Controllers\ESBTPPersonnelController::class, 'bulkAction'])->name('personnel.bulk-action');
    Route::get('/personnel/export', [\App\Http\Controllers\ESBTPPersonnelController::class, 'export'])->name('personnel.export');
    // Routes pour les coordinateurs (maintien de la compatibilitÃ©)
    Route::resource('coordinateurs', \App\Http\Controllers\ESBTPCoordinateurController::class);
    Route::patch('coordinateurs/{coordinateur}/toggle-status', [\App\Http\Controllers\ESBTPCoordinateurController::class, 'toggleStatus'])->name('coordinateurs.toggle-status');
    Route::post('coordinateurs/{coordinateur}/reset-password', [\App\Http\Controllers\ESBTPCoordinateurController::class, 'resetPassword'])->middleware('throttle:5,1')->name('coordinateurs.reset-password');
    Route::resource('directeurs-etudes', \App\Http\Controllers\ESBTPDirecteurEtudesController::class)
        ->parameters(['directeurs-etudes' => 'directeurEtude']);
    Route::patch('directeurs-etudes/{directeurEtude}/toggle-status', [\App\Http\Controllers\ESBTPDirecteurEtudesController::class, 'toggleStatus'])
        ->name('directeurs-etudes.toggle-status');
    Route::post('directeurs-etudes/{directeurEtude}/reset-password', [\App\Http\Controllers\ESBTPDirecteurEtudesController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('directeurs-etudes.reset-password');
    Route::resource('responsables-scolarite', \App\Http\Controllers\ESBTPResponsableScolariteController::class)
        ->parameters(['responsables-scolarite' => 'responsableScolarite']);
    Route::patch('responsables-scolarite/{responsableScolarite}/toggle-status', [\App\Http\Controllers\ESBTPResponsableScolariteController::class, 'toggleStatus'])
        ->name('responsables-scolarite.toggle-status');
    Route::post('responsables-scolarite/{responsableScolarite}/reset-password', [\App\Http\Controllers\ESBTPResponsableScolariteController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('responsables-scolarite.reset-password');
    Route::resource('services-scolarite', \App\Http\Controllers\ESBTPServiceScolariteController::class)
        ->parameters(['services-scolarite' => 'serviceScolarite']);
    Route::patch('services-scolarite/{serviceScolarite}/toggle-status', [\App\Http\Controllers\ESBTPServiceScolariteController::class, 'toggleStatus'])
        ->name('services-scolarite.toggle-status');
    Route::post('services-scolarite/{serviceScolarite}/reset-password', [\App\Http\Controllers\ESBTPServiceScolariteController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('services-scolarite.reset-password');
    Route::resource('agents-inscription', \App\Http\Controllers\ESBTPAgentInscriptionController::class)
        ->parameters(['agents-inscription' => 'agentInscription']);
    Route::patch('agents-inscription/{agentInscription}/toggle-status', [\App\Http\Controllers\ESBTPAgentInscriptionController::class, 'toggleStatus'])
        ->name('agents-inscription.toggle-status');
    Route::post('agents-inscription/{agentInscription}/reset-password', [\App\Http\Controllers\ESBTPAgentInscriptionController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('agents-inscription.reset-password');
});

// Routes pour les coordinateurs et rÃ´les admin avec permissions spÃ©cifiques
Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk'])->prefix('esbtp')->name('esbtp.')->group(function () {
    // Routes pour les notes
    Route::prefix('notes')->name('notes.')->group(function () {
        // L'index est déclaré sous auth + module + notes.view, hors de la garde
        // d'identité administrative de ce groupe d'écriture.
        Route::get('/create', [\App\Http\Controllers\ESBTPNoteController::class, 'create'])->name('create')
            ->middleware('permission:notes.create');
        Route::post('/', [\App\Http\Controllers\ESBTPNoteController::class, 'store'])->name('store')
            ->middleware('permission:notes.create');
        Route::get('/{note}', [\App\Http\Controllers\ESBTPNoteController::class, 'show'])->name('show')
            ->middleware('permission:notes.view');
        Route::get('/{note}/edit', [\App\Http\Controllers\ESBTPNoteController::class, 'edit'])->name('edit')
            ->middleware('permission:notes.edit');
        Route::put('/{note}', [\App\Http\Controllers\ESBTPNoteController::class, 'update'])->name('update')
            ->middleware('permission:notes.edit');
        Route::delete('/{note}', [\App\Http\Controllers\ESBTPNoteController::class, 'destroy'])->name('destroy')
            ->middleware('permission:notes.delete');
        // saisie-rapide already defined in enseignant|coordinateur group (line 1347)
        
        // API routes for new notes system â€” throttle gÃ©nÃ©reux 60/min (lecture seule).
        // Consultations AJAX de la grille : déclarées hors du groupe d'identité
        // avec leur permission métier et un contrôle de cohorte serveur.
        Route::get('/api/classes/{classe}/matieres', \App\Http\Controllers\Notes\MatieresDeLaClasseController::class)
            ->middleware('throttle:60,1')
            ->name('classes.matieres');
    });

    // Routes pour les annonces - REMOVED (dÃ©jÃ  dÃ©finies ligne 617 dans le groupe esbtp)

    // Routes pour l'emploi du temps (dÃ©jÃ  accessible via permissions existantes)
    Route::get('/emploi-temps', [\App\Http\Controllers\ESBTPEmploiTempsController::class, 'index'])->name('emploi-temps.index')
        ->middleware('permission:timetables.view');
    Route::get('/emploi-temps/{emploi_temp}', [\App\Http\Controllers\ESBTPEmploiTempsController::class, 'show'])->name('emploi-temps.show')
        ->middleware('permission:timetables.view');

    // Routes pour les prÃ©sences (attendances)
    Route::get('/attendances', [\App\Http\Controllers\ESBTPAttendanceController::class, 'index'])->name('attendances.index')
        ->middleware('permission:attendances.view');
    // NB: doublon de esbtp.attendances.show (def. canonique ~ligne 876). MÃªme mÃ©thode+URI â‡’
    // Ã©crase la route canonique dans la collection : DOIT garder whereNumber sinon /attendances/justifications
    // est capturÃ© comme {attendance} (404). Voir feedback_duplicate_route_definitions.
    Route::get('/attendances/{attendance}', [\App\Http\Controllers\ESBTPAttendanceController::class, 'show'])->name('attendances.show')
        ->whereNumber('attendance')
        ->middleware('permission:attendances.view');

    // Routes pour le planning gÃ©nÃ©ral coordinateur
    Route::get('/planning-general', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'index'])->name('planning-general.index')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::get('/planning-general/reprise-annee/preview', [\App\Http\Controllers\ESBTPPlanningYearCarryoverController::class, 'preview'])->name('planning-general.reprise-annee.preview')
        ->middleware(['permission:planning.manage', 'throttle:30,1']);
    Route::post('/planning-general/reprise-annee', [\App\Http\Controllers\ESBTPPlanningYearCarryoverController::class, 'store'])->name('planning-general.reprise-annee')
        ->middleware(['permission:planning.manage', 'throttle:5,1']);
    Route::get('/planning-general/coordinateur', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'coordinateur'])->name('planning-general.coordinateur')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::get('/planning-general/repartition-matieres', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'repartitionMatieres'])->name('planning-general.repartition-matieres')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::get('/planning-general/annuel', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'annuel'])->name('planning-general.annuel')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::get('/planning-general/impact-emargements', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'impactEmargements'])->name('planning-general.impact-emargements')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::get('/planning-general/emargement', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'emargement'])->name('planning-general.emargement')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::post('/planning-general/emargement/generer-code', [\App\Http\Controllers\ESBTPPlanningGeneralController::class, 'genererCodeEmargement'])->name('planning-general.generer-code-emargement')
        ->middleware('permission:planning.manage');

    // Routes AJAX pour la configuration des volumes horaires
    Route::get('/planning-general/get-matieres-configuration', [\App\Http\Controllers\ESBTPPlanningConfigController::class, 'getMatieresPourConfiguration'])
        ->name('planning-general.get-matieres-configuration')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::post('/planning-general/save-volume-configuration', [\App\Http\Controllers\ESBTPPlanningConfigController::class, 'saveVolumeConfiguration'])
        ->name('planning-general.save-volume-configuration')
        ->middleware('permission:planning.manage');
    Route::get('/planning-general/planifications/{planification}/teachers', [\App\Http\Controllers\ESBTPPlanningConfigController::class, 'getTeachersForManagement'])
        ->name('planning-general.get-teachers')
        ->middleware('permission:planning.manage|timetables.view_all');
    Route::post('/planning-general/planifications/{planification}/manage-teachers', [\App\Http\Controllers\ESBTPPlanningConfigController::class, 'manageTeachers'])
        ->name('planning-general.manage-teachers')
        ->middleware('permission:planning.manage');
});

// Routes pour les Ã©vÃ©nements acadÃ©miques
Route::middleware(['auth', 'permission:planning.manage'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::prefix('evenements-academiques')->name('evenements-academiques.')->group(function () {
        Route::get('/', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'index'])->name('index');
        Route::get('/create', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'create'])->name('create');
        Route::post('/', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'store'])->name('store');
        Route::get('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'show'])->name('show');
        Route::get('/{evenementAcademique}/edit', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'edit'])->name('edit');
        Route::put('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'update'])->name('update');
        Route::delete('/{evenementAcademique}', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'destroy'])->name('destroy');
        Route::post('/{evenementAcademique}/duplicate', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'duplicate'])->name('duplicate');
        Route::post('/{evenementAcademique}/status', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'changeStatus'])->name('change-status');
        Route::get('/api/events', [App\Http\Controllers\ESBTPEvenementAcademiqueController::class, 'getEvents'])->name('api.events');
    });
});

// Routes pour la gestion des liens externes
Route::middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk'])->prefix('esbtp')->name('esbtp.')->group(function () {
    Route::post('/evaluations/{evaluation}/generate-external-link', [ESBTPEvaluationController::class, 'generateExternalLink'])->name('evaluations.generate-external-link');
    Route::delete('/evaluations/{evaluation}/revoke-external-link', [ESBTPEvaluationController::class, 'revokeExternalLink'])->name('evaluations.revoke-external-link');
    Route::get('/evaluations/active-external-links', [ESBTPEvaluationController::class, 'getActiveExternalLinks'])->name('evaluations.active-external-links');
});

// Routes pour la saisie externe de notes (sans authentification)
Route::prefix('external-grading')->name('external-grading.')->group(function () {
    Route::get('/{token}', [App\Http\Controllers\ExternalGradingController::class, 'show'])->name('show');
    Route::post('/{token}', [App\Http\Controllers\ExternalGradingController::class, 'store'])->name('store');
});

// Routes Chatbot IA - Accessible Ã  tous les utilisateurs authentifiÃ©s
Route::middleware(['auth', 'throttle:60,1'])->prefix('chatbot')->name('chatbot.')->group(function () {
    Route::post('/message', [App\Http\Controllers\ChatbotController::class, 'sendMessage'])->name('message');
    Route::post('/message/stream', [App\Http\Controllers\ChatbotController::class, 'sendMessageStream'])->name('message.stream');
    Route::get('/conversations', [App\Http\Controllers\ChatbotController::class, 'listConversations'])->name('conversations');
    Route::get('/conversations/{conversationId}/history', [App\Http\Controllers\ChatbotController::class, 'getHistory'])->name('history');
    Route::delete('/conversations/{conversationId}', [App\Http\Controllers\ChatbotController::class, 'deleteConversation'])->name('delete');
    Route::put('/conversations/{conversationId}/title', [App\Http\Controllers\ChatbotController::class, 'updateConversationTitle'])->name('conversations.title');
    Route::get('/preferences', [App\Http\Controllers\ChatbotController::class, 'getPreferences'])->name('preferences');
    Route::put('/preferences', [App\Http\Controllers\ChatbotController::class, 'updatePreferences'])->name('preferences.update');
    Route::post('/preferences/memory', [App\Http\Controllers\ChatbotController::class, 'saveMemory'])->name('preferences.memory');
    Route::post('/actions/{action}/approve', [App\Http\Controllers\ChatbotController::class, 'approveAction'])->name('actions.approve');
    Route::post('/actions/{action}/reject', [App\Http\Controllers\ChatbotController::class, 'rejectAction'])->name('actions.reject');
    // Propositions de l'assistant : rien n'est écrit avant ce clic.
    Route::post('/propositions/{proposition}/valider', [App\Http\Controllers\Assistant\PropositionController::class, 'valider'])
        ->middleware('throttle:20,1')->name('propositions.valider');
    Route::post('/propositions/{proposition}/refuser', [App\Http\Controllers\Assistant\PropositionController::class, 'refuser'])
        ->middleware('throttle:20,1')->name('propositions.refuser');
    // Fichier joint (Excel, CSV, Word) : lu tout de suite, seul son tableau est gardé.
    Route::post('/pieces', [App\Http\Controllers\Assistant\PieceJointeController::class, 'deposer'])
        ->middleware('throttle:10,1')->name('pieces.deposer');
    // Avis sur une réponse et signalement à KLASSCI Care.
    Route::post('/messages/{message}/retour', [App\Http\Controllers\Assistant\RetourController::class, 'enregistrer'])
        ->middleware('throttle:30,1')->name('messages.retour');
    Route::post('/messages/{message}/signaler', [App\Http\Controllers\Assistant\RetourController::class, 'signaler'])
        ->middleware('throttle:5,1')->name('messages.signaler');
    // Nanan dans « Aide & support » : un tour de conversation, sans outil ni écriture.
    Route::post('/support/tour', [App\Http\Controllers\Assistant\SupportController::class, 'tour'])
        ->middleware('throttle:30,1')->name('support.tour');
    Route::get('/forms/frais-category', [App\Http\Controllers\ChatbotController::class, 'getMandatoryFraisCategoryForm'])->name('forms.frais-category');
    Route::post('/forms/frais-category', [App\Http\Controllers\ChatbotController::class, 'storeMandatoryFraisCategory'])->name('forms.frais-category.store');
    Route::get('/forms/frais-config', [App\Http\Controllers\ChatbotController::class, 'getFraisConfigForm'])->name('forms.frais-config');
    Route::post('/forms/frais-config', [App\Http\Controllers\ChatbotController::class, 'storeFraisConfig'])->name('forms.frais-config.store');
    Route::get('/forms/inscriptions-filter', [App\Http\Controllers\ChatbotController::class, 'getInscriptionsFilterForm'])->name('forms.inscriptions-filter');
    Route::post('/forms/inscriptions-filter', [App\Http\Controllers\ChatbotController::class, 'storeInscriptionsFilter'])->name('forms.inscriptions-filter.store');
});

// ============================================================
// Routes LMD (Licence-Master-Doctorat)
// ============================================================
Route::prefix('esbtp/lmd')->name('esbtp.lmd.')->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:module.lmd.access', 'paywall'])->group(function () {

    // Lot 9 — chaque route porte desormais sa permission. Auparavant la garde de
    // groupe etait le seul filtre : tout role la franchissant pouvait supprimer un
    // domaine et sa descendance, ou publier un bulletin, sans detenir un seul droit
    // metier. La garde de groupe reste, elle ne suffit plus.

    // --- Domaines / Mentions / Parcours ---
    Route::get('parcours-domain', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'index'])
        ->middleware('permission:lmd.structure.view')->name('parcours-domain.index');
    Route::post('domaines', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'storeDomaine'])
        ->middleware('permission:lmd.structure.manage')->name('domaines.store');
    Route::put('domaines/{domaine}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'updateDomaine'])
        ->middleware('permission:lmd.structure.manage')->name('domaines.update');
    Route::delete('domaines/{domaine}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'destroyDomaine'])
        ->middleware('permission:lmd.structure.delete')->name('domaines.destroy');
    Route::post('mentions', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'storeMention'])
        ->middleware('permission:lmd.structure.manage')->name('mentions.store');
    Route::put('mentions/{mention}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'updateMention'])
        ->middleware('permission:lmd.structure.manage')->name('mentions.update');
    Route::delete('mentions/{mention}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'destroyMention'])
        ->middleware('permission:lmd.structure.delete')->name('mentions.destroy');
    Route::post('parcours', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'storeParcours'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.store');
    Route::put('parcours/{parcours}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'updateParcours'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.update');
    Route::delete('parcours/{parcours}', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'destroyParcours'])
        ->middleware('permission:lmd.structure.delete')->name('parcours.destroy');

    // --- Classes liees au parcours ---
    Route::get('parcours/{parcours}/classes-disponibles', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'getClassesDisponibles'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.classes-disponibles');
    Route::post('parcours/{parcours}/sync-classes', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'syncClasses'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.sync-classes');
    Route::post('parcours/{parcours}/classe-rapide', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'storeClasseRapide'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.classe-rapide');
    Route::get('parcours/{parcours}/ues-disponibles', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'getUesDisponibles'])
        ->middleware('permission:lmd.structure.manage')->name('parcours.ues-disponibles');
    Route::post('parcours/{parcours}/sync-ues', [\App\Http\Controllers\ESBTPLMDParcoursDomainController::class, 'syncUes'])
        ->middleware(['permission:lmd.structure.manage', 'throttle:10,1'])->name('parcours.sync-ues');

    // --- Unites d'Enseignement ---
    // La ressource est scindee en trois pour porter trois droits distincts. L'ordre
    // compte : `create` doit etre declare avant `show`, sinon GET ue/create serait
    // capte par ue/{ue}. Les noms de route restent ceux de Route::resource.
    Route::resource('ue', \App\Http\Controllers\ESBTPLMDUEController::class)
        ->parameters(['ue' => 'ue'])
        ->only(['create', 'store', 'edit', 'update'])
        ->middleware('permission:lmd.structure.manage');
    Route::resource('ue', \App\Http\Controllers\ESBTPLMDUEController::class)
        ->parameters(['ue' => 'ue'])
        ->only(['index', 'show'])
        ->middleware('permission:lmd.structure.view');
    Route::resource('ue', \App\Http\Controllers\ESBTPLMDUEController::class)
        ->parameters(['ue' => 'ue'])
        ->only(['destroy'])
        ->middleware('permission:lmd.structure.delete');
    Route::get('ue/{ue}/json', [\App\Http\Controllers\ESBTPLMDUEController::class, 'getJson'])
        ->middleware('permission:lmd.structure.view')->name('ue.json');
    Route::post('ue/{ue}/ecue', [\App\Http\Controllers\ESBTPLMDUEController::class, 'storeECUE'])
        ->middleware('permission:lmd.structure.manage')->name('ue.ecue.store');
    Route::put('ue/{ue}/ecue/{ecue}', [\App\Http\Controllers\ESBTPLMDUEController::class, 'updateECUE'])
        ->middleware('permission:lmd.structure.manage')->name('ue.ecue.update');
    Route::delete('ue/{ue}/ecue/{ecue}', [\App\Http\Controllers\ESBTPLMDUEController::class, 'destroyECUE'])
        ->middleware('permission:lmd.structure.delete')->name('ue.ecue.destroy');
    Route::get('ue/{ue}/matieres-disponibles', [\App\Http\Controllers\ESBTPLMDUEController::class, 'matieresDisponibles'])
        ->middleware('permission:lmd.structure.manage')->name('ue.matieres-disponibles');
    Route::get('ue/{ue}/parcours-disponibles', [\App\Http\Controllers\ESBTPLMDUEController::class, 'parcoursDisponibles'])
        ->middleware('permission:lmd.structure.manage')->name('ue.parcours-disponibles');
    Route::post('ue/{ue}/sync-parcours', [\App\Http\Controllers\ESBTPLMDUEController::class, 'syncParcours'])
        ->middleware('permission:lmd.structure.manage')->name('ue.sync-parcours');

    // --- Reconciliation des doublons UE/ECUE ---
    // Le controleur appelle deja authorize('lmd.reconciliation.manage') dans chacune de ses
    // methodes ; la permission est ici reportee sur la route, pour que le refus tombe
    // avant d'atteindre le controleur et pour que la garde soit lisible ici.
    Route::get('reconciliation', [\App\Http\Controllers\ESBTPLMDReconciliationController::class, 'index'])
        ->middleware('permission:lmd.reconciliation.manage')->name('reconciliation.index');
    Route::get('reconciliation/detect', [\App\Http\Controllers\ESBTPLMDReconciliationController::class, 'detect'])
        ->middleware(['permission:lmd.reconciliation.manage', 'throttle:30,1'])->name('reconciliation.detect');
    Route::post('reconciliation/merge', [\App\Http\Controllers\ESBTPLMDReconciliationController::class, 'merge'])
        ->middleware(['permission:lmd.reconciliation.manage', 'throttle:20,1'])->name('reconciliation.merge');
    Route::post('reconciliation/moyennes-en-collision/retirer', [\App\Http\Controllers\ESBTPLMDReconciliationController::class, 'retirerMoyennesEnCollision'])
        ->middleware(['permission:lmd.reconciliation.manage', 'throttle:20,1'])->name('reconciliation.moyennes-collision.retirer');

    // --- Notes ---
    // lmd.notes.manage ouvre la saisie ; le controleur restreint ensuite un
    // enseignant aux evaluations qui lui sont confiees (evaluation nommant
    // l'enseignant, ou affectation active a la matiere pour l'annee), puis
    // filtre creation et modification par notes.create / notes.edit.
    // Notes LMD (index, AJAX et saisie) : routes indépendantes ci-dessous,
    // pour ne pas imposer une identité administrative au droit individuel.
    // Régularisations d'un relevé → examens (titre et type, aucune note ne bouge).
    Route::get('notes/classe/{classe}/requalification', [\App\Http\Controllers\ESBTPLMDRequalificationController::class, 'inventaire'])
        ->middleware(['permission:lmd.notes.manage', 'permission:evaluations.edit'])->name('notes.requalification');
    Route::post('notes/classe/{classe}/requalifier-examen', [\App\Http\Controllers\ESBTPLMDRequalificationController::class, 'appliquer'])
        ->middleware(['permission:lmd.notes.manage', 'permission:evaluations.edit', 'throttle:20,1'])->name('notes.requalifier-examen');

    // --- Resultats ---
    Route::get('resultats', [\App\Http\Controllers\ESBTPLMDResultatController::class, 'index'])
        ->middleware('permission:lmd.resultats.view')->name('resultats.index');
    Route::get('resultats/classe/{classe}', [\App\Http\Controllers\ESBTPLMDResultatController::class, 'classe'])
        ->middleware('permission:lmd.resultats.view')->name('resultats.classe');
    Route::get('resultats/etudiant/{etudiant}', [\App\Http\Controllers\ESBTPLMDResultatController::class, 'etudiant'])
        ->middleware('permission:lmd.resultats.view')->name('resultats.etudiant');

    // --- Tableau de préparation du jury (document de travail, sans jury) ---
    Route::middleware(['permission:lmd.bulletins.view', 'permission:lmd.bulletins.export.bulk'])->group(function () {
        Route::get('preparation-jury', [\App\Http\Controllers\ESBTPLMDPreparationJuryController::class, 'perimetres'])
            ->middleware('throttle:60,1')->name('preparation-jury.perimetres');
        Route::get('preparation-jury/{format}', [\App\Http\Controllers\ESBTPLMDPreparationJuryController::class, 'exporter'])
            ->whereIn('format', ['excel', 'pdf'])->middleware('throttle:15,1')->name('preparation-jury.exporter');
    });

    // --- Bulletins ---
    Route::get('bulletins', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'index'])
        ->middleware('permission:lmd.bulletins.view')->name('bulletins.index');
    Route::get('bulletins/select', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'select'])
        ->middleware('permission:lmd.bulletins.generate')->name('bulletins.select');
    Route::post('bulletins/preflight', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'preflight'])
        ->middleware('permission:lmd.bulletins.generate')->name('bulletins.preflight');
    Route::post('bulletins/generer', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'generer'])
        ->middleware('permission:lmd.bulletins.generate')->name('bulletins.generer');
    Route::post('bulletins/generer-classe', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'genererClasse'])
        ->middleware('permission:lmd.bulletins.generate')->name('bulletins.generer-classe');
    // Génération d'une classe en arrière-plan (suivie par le toast des travaux).
    Route::post('bulletins/generer-classe/tache', [\App\Http\Controllers\ESBTPLMDBulletinTacheController::class, 'lancer'])
        ->middleware(['permission:lmd.bulletins.generate', 'throttle:30,1'])->name('bulletins.generer-classe.tache');
    Route::post('bulletins/preparer-fiches', [\App\Http\Controllers\ESBTPLMDBulletinTacheController::class, 'preparerFiches'])
        ->middleware(['permission:lmd.bulletins.generate', 'permission:academic_health.recalculate', 'throttle:10,1'])
        ->name('bulletins.preparer-fiches');
    Route::post('bulletins/export-pdf/lancer', [\App\Http\Controllers\ESBTPLMDBulletinExportController::class, 'lancer'])
        ->middleware(['permission:lmd.bulletins.view', 'permission:lmd.bulletins.export.bulk', 'throttle:10,1'])
        ->name('bulletins.export.lancer');
    Route::get('bulletins/{bulletin}', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'show'])
        ->middleware('permission:lmd.bulletins.view')->name('bulletins.show');
    Route::get('bulletins/{bulletin}/pdf', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'pdf'])
        ->middleware('permission:lmd.bulletins.view')->name('bulletins.pdf');
    Route::get('bulletins/{bulletin}/pdf/preview', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'pdfPreview'])
        ->name('bulletins.pdf-preview')
        ->middleware(['permission:lmd.bulletins.view', 'throttle:60,1']);
    Route::put('bulletins/{bulletin}/toggle-publication', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'togglePublication'])
        ->middleware('permission:lmd.bulletins.publish')->name('bulletins.toggle-publication');
    Route::delete('bulletins/{bulletin}', [\App\Http\Controllers\ESBTPLMDBulletinController::class, 'destroy'])
        ->middleware('permission:lmd.bulletins.delete')->name('bulletins.destroy');

    // --- Planning LMD (UEMOA) ---
    Route::get('planning', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'index'])
        ->middleware('permission:lmd.planning.view')
        ->name('planning.index');
    Route::get('planning/partial', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'partial'])
        ->middleware('permission:lmd.planning.view')
        ->name('planning.partial');
    Route::get('planning/enseignants', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'enseignants'])
        ->middleware(['permission:lmd.planning.edit', 'throttle:60,1'])
        ->name('planning.enseignants');
    Route::get('planning/volumes', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'volumes'])
        ->middleware(['permission:lmd.planning.view', 'throttle:60,1'])
        ->name('planning.volumes');
    Route::patch('planifications/{ecueId}', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'updatePlanification'])
        ->middleware(['permission:lmd.planning.edit', 'throttle:60,1'])
        ->whereNumber('ecueId')
        ->name('planifications.update');
    Route::post('planifications/bulk-update', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'bulkUpdatePlanification'])
        ->middleware(['permission:lmd.planning.edit', 'throttle:10,1'])
        ->name('planifications.bulk-update');

    // W1.2 â€” Responsable d'UE (directive UEMOA 03/2007/CM : 1 responsable par UE)
    Route::patch('ues/{ueId}/responsable', [\App\Http\Controllers\ESBTPLMDPlanningController::class, 'updateUeResponsable'])
        ->middleware(['permission:lmd.planning.edit', 'throttle:60,1'])
        ->whereNumber('ueId')
        ->name('ues.update-responsable');
});

// Accès LMD Notes granulaire, sans ouvrir le reste du module LMD aux rôles
// sans identité administrative. Chaque route garde le toggle module et la
// permission de lecture ou de saisie, et le contrôleur borne enseignants/années.
Route::prefix('esbtp/lmd/notes')->name('esbtp.lmd.notes.')
    ->middleware(['auth', 'paywall', 'permission:module.lmd.access'])->group(function () {
        Route::get('/', [\App\Http\Controllers\ESBTPLMDNoteController::class, 'index'])
            ->middleware('permission:lmd.notes.view')->name('index');
        Route::get('saisie/{evaluation}', [\App\Http\Controllers\ESBTPLMDNoteController::class, 'saisieRapide'])
            ->middleware('permission:lmd.notes.manage')->name('saisie');
        Route::post('save-bulk', [\App\Http\Controllers\ESBTPLMDNoteController::class, 'saveBulk'])
            ->middleware(['permission:lmd.notes.manage', 'throttle:30,1'])->name('save-bulk');
        Route::get('classe/{classe}/data', [\App\Http\Controllers\ESBTPLMDNoteController::class, 'classeData'])
            ->middleware(['permission:lmd.notes.view', 'throttle:120,1'])->name('classe-data');
    });

Route::get('/esbtp/lmd/ajournes', [\App\Http\Controllers\ESBTPLMDAjournesController::class, 'index'])
    ->middleware(['auth', 'permission:module.lmd.access', 'permission:lmd.ajournes.view', 'paywall'])
    ->name('esbtp.lmd.ajournes.index');

// ============================================================
// Routes Jury de dÃ©libÃ©ration LMD (PR12 â€” UI premium juy-*)
// ============================================================
Route::prefix('esbtp/lmd/jurys')->name('esbtp.lmd.jurys.')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:module.lmd.access', 'paywall'])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'index'])
            ->middleware('permission:lmd.jury.view')
            ->name('index');
        Route::post('/', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'store'])
            ->middleware(['permission:lmd.jury.preside', 'throttle:30,1'])
            ->name('store');
        Route::get('/{jury}', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'show'])
            ->middleware('permission:lmd.jury.view')
            ->name('show');
        Route::delete('/{jury}', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'destroy'])
            ->middleware('permission:lmd.jury.preside')
            ->name('destroy');

        // Membres
        Route::post('/{jury}/membres', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'addMembre'])
            ->middleware(['permission:lmd.jury.preside', 'throttle:60,1'])
            ->name('membres.store');
        Route::delete('/{jury}/membres/{membre}', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'removeMembre'])
            ->middleware('permission:lmd.jury.preside')
            ->name('membres.destroy');
        // Signer n'est pas deliberer : un enseignant membre du jury doit pouvoir
        // apposer sa signature sans detenir le droit de modifier une decision. Le
        // service verifie par ailleurs que le signataire est bien le membre vise.
        Route::post('/{jury}/membres/{membre}/signer', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'signerMembre'])
            ->middleware(['permission:lmd.jury.sign|lmd.jury.deliberate', 'throttle:30,1'])
            ->name('membres.signer');

        // DÃ©libÃ©ration
        Route::get('/{jury}/decisions/references', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'referencesCalcul'])
            ->middleware(['permission:lmd.jury.deliberate', 'throttle:30,1'])
            ->name('decisions.references');
        Route::post('/{jury}/decisions/revue-reference', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'revoirReference'])
            ->middleware(['permission:lmd.jury.deliberate', 'throttle:10,1'])
            ->name('decisions.revue-reference');
        Route::post('/{jury}/decisions/revue-reference/page', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'pageRevueReference'])
            ->middleware(['permission:lmd.jury.deliberate', 'throttle:60,1'])
            ->name('decisions.revue-reference.page');
        Route::post('/{jury}/decisions/auto', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'appliquerAuto'])
            ->middleware(['permission:lmd.jury.deliberate', 'throttle:10,1'])
            ->name('decisions.auto');
        Route::patch('/{jury}/decisions/{etudiant}', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'overrideDecision'])
            ->middleware(['permission:lmd.jury.deliberate', 'throttle:60,1'])
            ->name('decisions.override');
        Route::get('/{jury}/kpis', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'kpis'])
            ->middleware(['permission:lmd.jury.view', 'throttle:120,1'])
            ->name('kpis');

        // PV
        Route::post('/{jury}/pv/generer', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'genererPv'])
            ->middleware(['permission:lmd.jury.publish', 'throttle:10,1'])
            ->name('pv.generer');
        Route::get('/{jury}/pv/preview', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'pvPreview'])
            ->middleware(['permission:lmd.jury.view', 'throttle:60,1'])
            ->name('pv-preview');
        Route::get('/{jury}/pv/download', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'pvDownload'])
            ->middleware(['permission:lmd.jury.view', 'throttle:30,1'])
            ->name('pv-download');
        Route::get('/{jury}/pv-annuel/excel', [\App\Http\Controllers\ESBTPLMDPvExportController::class, 'excel'])
            ->middleware(['permission:lmd.pv.export', 'throttle:10,1'])
            ->name('pv-annuel.excel');
        Route::get('/{jury}/pv-annuel/pdf', [\App\Http\Controllers\ESBTPLMDPvExportController::class, 'pdf'])
            ->middleware(['permission:lmd.pv.export', 'throttle:60,1'])
            ->name('pv-annuel.pdf');
        Route::get('/{jury}/pv-semestre/excel', [\App\Http\Controllers\ESBTPLMDPvSemestreController::class, 'excel'])
            ->middleware(['permission:lmd.pv.export', 'throttle:10,1'])
            ->name('pv-semestre.excel');
        Route::get('/{jury}/pv-semestre/pdf', [\App\Http\Controllers\ESBTPLMDPvSemestreController::class, 'pdf'])
            ->middleware(['permission:lmd.pv.export', 'throttle:60,1'])
            ->name('pv-semestre.pdf');
        Route::get('/{jury}/releve-detaille', [\App\Http\Controllers\ReleveDetailleController::class, 'jury'])
            ->middleware(['permission:lmd.pv.export', 'throttle:30,1'])
            ->name('releve-detaille');
        Route::post('/{jury}/pv/reconcilier', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'reconcileLegacyPv'])
            ->middleware(['permission:lmd.jury.documents.reconcile', 'throttle:5,1'])
            ->name('pv-reconcile');
        Route::post('/{jury}/pv/revoir-rectification', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'revoirRectificationPv'])
            ->middleware(['permission:lmd.jury.publish', 'throttle:10,1'])
            ->name('pv-revoir-rectification');
        Route::post('/{jury}/pv/rectifier', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'rectifierPv'])
            ->middleware(['permission:lmd.jury.publish', 'throttle:5,1'])
            ->name('pv-rectify');
        Route::post('/{jury}/publier', [\App\Http\Controllers\ESBTPLMDJuryController::class, 'publier'])
            ->middleware(['permission:lmd.jury.publish', 'throttle:10,1'])
            ->name('publier');
    });

Route::get('/esbtp/lmd/jurys/official-documents/{document}/stream', [\App\Domain\OfficialDocuments\Http\OfficialDocumentController::class, 'stream'])
    ->middleware([
        'auth',
        'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk',
        'permission:module.lmd.access',
        'paywall',
        'permission:lmd.jury.view',
        'signed',
        'throttle:30,1',
    ])
    ->name('esbtp.lmd.jurys.official-documents.stream');

// ============================================================
// Releve de notes (document officiel)
// ============================================================
// Chaque action ci-dessous a son propre droit métier. La garde d'identité
// administrative n'est pas imposée : elle empêchait l'accès ciblé accordé à
// une personne sur les seuls relevés. Module LMD et paywall restent obligatoires.
Route::middleware([
    'auth',
    'permission:module.lmd.access',
    'paywall',
])->group(function () {
    Route::post('/esbtp/lmd/releves/{etudiant}/{annee}', [\App\Domain\OfficialDocuments\Http\LmdTranscriptController::class, 'issue'])
        ->middleware(['permission:lmd.releve.issue', 'throttle:10,1'])
        ->name('esbtp.lmd.releves.issue');
    Route::get('/esbtp/lmd/releves/{etudiant}/{annee}/etat', [\App\Domain\OfficialDocuments\Http\LmdTranscriptController::class, 'status'])
        ->middleware(['permission:lmd.releve.view', 'throttle:120,1'])
        ->name('esbtp.lmd.releves.status');
    Route::get('/esbtp/lmd/releves/{etudiant}/{annee}/apercu', [\App\Domain\OfficialDocuments\Http\LmdTranscriptController::class, 'preview'])
        ->middleware(['permission:lmd.releve.view', 'throttle:60,1'])
        ->name('esbtp.lmd.releves.preview');
    Route::get('/esbtp/lmd/releves/{etudiant}/{annee}/telecharger', [\App\Domain\OfficialDocuments\Http\LmdTranscriptController::class, 'download'])
        ->middleware(['permission:lmd.releve.view', 'throttle:30,1'])
        ->name('esbtp.lmd.releves.download');

    // Ce nom est fige dans LmdTranscriptController::STREAM_ROUTE : le renommer
    // casserait la resolution de l'URL signee de telechargement.
    Route::get('/esbtp/lmd/releves/official-documents/{document}/stream', [\App\Domain\OfficialDocuments\Http\OfficialDocumentController::class, 'stream'])
        ->middleware(['permission:lmd.releve.view', 'signed', 'throttle:30,1'])
        ->name('esbtp.lmd.releves.official-documents.stream');
});

// Relevé BTS : consultatif depuis les notes si aucun bulletin publié,
// sinon interne depuis les seuls bulletins publiés. Jamais un relevé national DEXCO.
Route::middleware([
    'auth',
    'paywall',
])->group(function () {
    Route::get('/esbtp/bts/releves/{etudiant}/{annee}/apercu', [\App\Http\Controllers\ESBTP\BtsStudentTranscriptController::class, 'preview'])
        ->middleware(['permission:bts.releve.view', 'throttle:30,1'])
        ->name('esbtp.bts.releves.preview');
    Route::get('/esbtp/bts/releves/{etudiant}/{annee}/telecharger', [\App\Http\Controllers\ESBTP\BtsStudentTranscriptController::class, 'download'])
        ->middleware(['permission:bts.releve.export', 'throttle:20,1'])
        ->name('esbtp.bts.releves.download');
});

Route::get('/verifier-document-officiel', [\App\Domain\OfficialDocuments\Http\OfficialDocumentController::class, 'showVerifyForm'])
    ->middleware('throttle:30,1')
    ->name('official-documents.verify.form');

Route::post('/verifier-document-officiel', [\App\Domain\OfficialDocuments\Http\OfficialDocumentController::class, 'verify'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('official-documents.verify');

// ============================================================
// Prise de vue au telephone — PAGE PUBLIQUE, sans compte
// ============================================================
// Celui qui photographie est souvent l'etudiant lui-meme : il n'a pas de compte,
// et n'en aura pas au moment ou on le prend en photo. Le jeton de l'adresse est
// la seule cle, et il est fait pour ne presque rien valoir — une page, un envoi,
// quelques minutes, un nom, rien du dossier.
//
// Le debit est serre : ces adresses sont publiques, et un jeton se devine par
// force brute si on laisse essayer. `throttle` porte sur l'IP.
Route::get('/photo/{jeton}', [\App\Http\Controllers\PhotoCaptureController::class, 'montrer'])
    ->where('jeton', '[A-Za-z0-9]{48}')
    ->middleware('throttle:20,1')
    ->name('photo-capture.montrer');

Route::post('/photo/{jeton}', [\App\Http\Controllers\PhotoCaptureController::class, 'envoyer'])
    ->where('jeton', '[A-Za-z0-9]{48}')
    ->middleware('throttle:10,1')
    ->name('photo-capture.envoyer');

// ============================================================
// Routes Rattrapage LMD (PR10 â€” sessions 2e session UEMOA)
// ============================================================
Route::prefix('esbtp/lmd/rattrapage')->name('esbtp.lmd.rattrapage.')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'permission:module.lmd.access', 'paywall'])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'index'])
            ->middleware('permission:lmd.rattrapage.view')
            ->name('index');
        Route::get('/{session}', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'show'])
            ->middleware('permission:lmd.rattrapage.view')
            ->name('show');
        Route::post('/sessions', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'store'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:30,1'])
            ->name('store');
        Route::post('/sessions/{session}/lancer', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'lancerRattrapage'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:10,1'])
            ->name('lancer');
        Route::post('/sessions/{session}/recalculer', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'recalculerNotes'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:30,1'])
            ->name('recalculer');
        Route::post('/sessions/{session}/inscrire', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'inscrireEligibles'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:30,1'])
            ->name('inscrire');
        Route::post('/sessions/{session}/publier', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'publier'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:30,1'])
            ->name('publier');
        Route::post('/sessions/{session}/rattacher', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'rattacher'])
            ->middleware(['permission:lmd.rattrapage.manage', 'throttle:30,1'])
            ->name('rattacher');

        // Saisie des notes de seconde session. Le controleur accepte
        // lmd.rattrapage.notes.saisir OU lmd.rattrapage.manage : la garde de route
        // reprend la meme alternative, pour qu'une ecole puisse ouvrir la seule
        // saisie a un enseignant sans lui confier le pilotage de la session.
        Route::get('/sessions/{session}/notes', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'notesRattrapage'])
            ->middleware(['permission:lmd.rattrapage.view|lmd.rattrapage.notes.saisir', 'throttle:120,1'])
            ->name('notes');
        Route::post('/sessions/{session}/notes', [\App\Http\Controllers\ESBTPLMDSessionController::class, 'enregistrerNotesRattrapage'])
            ->middleware(['permission:lmd.rattrapage.notes.saisir|lmd.rattrapage.manage', 'throttle:60,1'])
            ->name('notes.enregistrer');
    });

// ============================================================
// Routes Examens planifiÃ©s (PR9 â€” workflow UEMOA scolaritÃ©)
// ============================================================
Route::prefix('esbtp/examens')->name('esbtp.examens.')
    ->middleware(['auth', 'permission:admin.access|identity.direct_studies|identity.registrar|identity.registrar_clerk', 'paywall'])
    ->group(function () {
        // AperÃ§us / KPIs (lecture)
        Route::get('/kpis', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'kpis'])
            ->middleware(['permission:lmd.examens.view', 'throttle:120,1'])
            ->name('kpis');
        // Options pour modal AJAX (classes + matiÃ¨res + parcours + sessions)
        Route::get('/options', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'options'])
            ->middleware(['permission:lmd.examens.manage', 'throttle:60,1'])
            ->name('options');
        // UEMOA cascade : UE + ECUE pour un parcours
        Route::get('/ecues-by-parcours', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'ecuesByParcours'])
            ->middleware(['permission:lmd.examens.manage', 'throttle:60,1'])
            ->name('ecues-by-parcours');
        // Feed JSON FullCalendar pour la vue calendrier
        Route::get('/feed', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'calendarFeed'])
            ->middleware(['permission:lmd.examens.view', 'throttle:120,1'])
            ->name('feed');
        // UEMOA scope : preview des classes ciblÃ©es (scope_type/scope_id) + parcours partagÃ©s
        Route::post('/resolve-scope-classes', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'resolveScopeClasses'])
            ->middleware(['permission:lmd.examens.manage', 'throttle:60,1'])
            ->name('resolve-scope-classes');
        Route::get('/convocations/preview', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'convocationsPreview'])
            ->middleware(['permission:lmd.examens.view', 'throttle:60,1'])
            ->name('convocations.preview');
        Route::get('/convocations/download', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'convocationsDownload'])
            ->middleware(['permission:lmd.examens.view', 'throttle:10,1'])
            ->name('convocations.download');
        Route::get('/{examen}/surveillance-pv', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'surveillancePv'])
            ->middleware(['permission:lmd.examens.view', 'throttle:30,1'])
            ->name('surveillance-pv');

        // Bulk generate + actions custom
        Route::post('/bulk-generate', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'bulkGenerate'])
            ->middleware(['permission:lmd.examens.manage', 'throttle:10,1'])
            ->name('bulk-generate');
        Route::post('/{examen}/surveillants', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'assignSurveillants'])
            ->middleware(['permission:lmd.examens.manage', 'throttle:30,1'])
            ->name('surveillants.assign');
        Route::post('/{examen}/feuille-de-notes', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'ouvrirFeuilleDeNotes'])
            ->middleware(['permission:lmd.examens.manage|lmd.notes.manage', 'throttle:30,1'])
            ->name('feuille-de-notes');
        Route::post('/{examen}/lever-anonymat', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'leverAnonymat'])
            ->middleware(['permission:lmd.examens.anonymat.lever', 'throttle:10,1'])
            ->name('lever-anonymat');
        Route::post('/{examen}/lock-notes', [\App\Http\Controllers\ESBTPExamenPlanifieController::class, 'lockNotes'])
            ->middleware(['permission:lmd.examens.notes_lock', 'throttle:30,1'])
            ->name('lock-notes');

        // Resource CRUD
        Route::resource('/', \App\Http\Controllers\ESBTPExamenPlanifieController::class)
            ->parameters(['' => 'examen'])
            ->names([
                'index' => 'index',
                'create' => 'create',
                'store' => 'store',
                'show' => 'show',
                'edit' => 'edit',
                'update' => 'update',
                'destroy' => 'destroy',
            ]);
    });

/*
|--------------------------------------------------------------------------
| Chat interactif + Notifs workflow (issue #298)
|--------------------------------------------------------------------------
| Page /messages : conversations DM + groupe + workflow (action cards inline).
| Notifs in-app pour Ã©tapes workflow inscriptionâ†’paiementâ†’validation.
|
| Isolation Ã©tudiants (issue #315) : le chat user-to-user est rÃ©servÃ© aux
| utilisateurs qui ont la permission `messages.send`. Les Ã©tudiants n'ont
| que `messages.receive` + `annonces.view` et consultent leurs annonces via
| la page sÃ©parÃ©e /esbtp/mes-annonces. Un Ã©tudiant qui tape /messages
| directement dans la barre d'adresse est bloquÃ© en 403.
*/
Route::middleware(['auth', 'paywall', 'permission:messages.send'])->prefix('messages')->name('chat.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ChatController::class, 'index'])->name('index');
    Route::get('/conversations/{conversation}', [\App\Http\Controllers\ChatController::class, 'show'])
        ->whereNumber('conversation')
        ->name('show');
    Route::post('/conversations/{conversation}/messages', [\App\Http\Controllers\ChatController::class, 'send'])
        ->whereNumber('conversation')
        ->name('send')
        ->middleware('throttle:60,1');
    Route::post('/dm/start', [\App\Http\Controllers\ChatController::class, 'startDm'])->name('dm.start');
    Route::get('/users/search', [\App\Http\Controllers\ChatController::class, 'searchUsers'])->name('users.search');
    Route::get('/notifications', [\App\Http\Controllers\ChatController::class, 'notifications'])->name('notifications');
    Route::post('/notifications/{id}/read', [\App\Http\Controllers\ChatController::class, 'markNotificationRead'])->name('notifications.read');
    Route::get('/conversations-list', [\App\Http\Controllers\ChatController::class, 'conversationsList'])->name('conversations.list');

    // Action cards â€” partager une inscription/paiement comme card riche
    Route::get('/picker/inscriptions', [\App\Http\Controllers\ChatController::class, 'pickerInscriptions'])
        ->middleware('throttle:60,1')
        ->name('picker.inscriptions');
    Route::get('/picker/paiements', [\App\Http\Controllers\ChatController::class, 'pickerPaiements'])
        ->middleware('throttle:60,1')
        ->name('picker.paiements');
    // permission:messages.send dÃ©jÃ  appliquÃ© au groupe parent ci-dessus (issue #315).
    Route::post('/share/inscription/{inscription}', [\App\Http\Controllers\ChatController::class, 'shareInscription'])
        ->whereNumber('inscription')
        ->middleware('throttle:30,1')
        ->name('share.inscription');
    Route::post('/share/paiement/{paiement}', [\App\Http\Controllers\ChatController::class, 'sharePaiement'])
        ->whereNumber('paiement')
        ->middleware('throttle:30,1')
        ->name('share.paiement');
});

// ============================================================
// Routes TPE â€” Travail Personnel Ã‰tudiant (LMD UEMOA)
// Options 2 (journal Ã©tudiant) + 3 (workflow validation prof opt-in)
// ============================================================
Route::middleware(['auth', 'permission:module.tpe.access'])->group(function () {

    // --- Journal Ã©tudiant (Option 2 â€” toujours actif si module enabled) ---
    Route::middleware(['permission:tpe.declare', 'throttle:60,1'])->group(function () {
        Route::get('esbtp/tpe-journal', [\App\Http\Controllers\ESBTPTpeDeclarationController::class, 'index'])
            ->name('esbtp.tpe-journal.index');
        Route::post('esbtp/tpe-journal', [\App\Http\Controllers\ESBTPTpeDeclarationController::class, 'store'])
            ->name('esbtp.tpe-journal.store');
        Route::put('esbtp/tpe-journal/{declaration}', [\App\Http\Controllers\ESBTPTpeDeclarationController::class, 'update'])
            ->whereNumber('declaration')
            ->name('esbtp.tpe-journal.update');
        Route::delete('esbtp/tpe-journal/{declaration}', [\App\Http\Controllers\ESBTPTpeDeclarationController::class, 'destroy'])
            ->whereNumber('declaration')
            ->name('esbtp.tpe-journal.destroy');
    });

    // --- Validation enseignant (Option 3 â€” dormant tant que Setting tpe.validation.enabled = false) ---
    Route::middleware(['permission:tpe.validate', 'throttle:30,1'])->group(function () {
        Route::get('esbtp/tpe-validation', [\App\Http\Controllers\ESBTPTpeValidationController::class, 'index'])
            ->name('esbtp.tpe-validation.index');
        Route::patch('esbtp/tpe-validation/{declaration}/validate', [\App\Http\Controllers\ESBTPTpeValidationController::class, 'approve'])
            ->whereNumber('declaration')
            ->name('esbtp.tpe-validation.validate');
        Route::patch('esbtp/tpe-validation/{declaration}/reject', [\App\Http\Controllers\ESBTPTpeValidationController::class, 'reject'])
            ->whereNumber('declaration')
            ->name('esbtp.tpe-validation.reject');
    });
});

require __DIR__.'/academic-pilotage.php';
require __DIR__.'/dispenses.php';
require __DIR__.'/support.php';
require __DIR__.'/confirmation-contact.php';
require __DIR__.'/familles.php';





Route::get('/convocation-rdv/{jeton}', [\App\Http\Controllers\API\Public\ConvocationRdvPdfController::class, '__invoke'])
    ->middleware('throttle:30,1')
    ->where('jeton', '[0-9]+\.[A-Fa-f0-9]+')
    ->name('public.rdv.convocation');

// Shell mobile
// Bascule de profil mobile reservee au superAdmin (verifiee dans le controleur) :
// il possede toutes les permissions et verrait toujours la meme barre d onglets.
Route::post('/mobile/profil', [\App\Http\Controllers\PwaController::class, 'profil'])
    ->middleware(['auth', 'throttle:10,1'])
    ->name('mobile.profil');
// Console d'exploitation ADC (lecture seule, hors parcours des ecoles).
require __DIR__.'/exploitation-control-center.php';

// Nanan Connect — gestion des connexions sous session Laravel + CSRF.
require __DIR__.'/nanan-mcp-accounts.php';

// Relevé de notes détaillé d'une classe BTS (document de travail du jury).
Route::middleware(['auth', 'paywall', 'permission:bulletins.view'])->group(function () {
    Route::get('/esbtp/classes/{classe}/releve-detaille', [\App\Http\Controllers\ReleveDetailleController::class, 'classe'])
        ->whereNumber('classe')->middleware('throttle:30,1')->name('esbtp.classes.releve-detaille');
});

// Fiche de notes Excel d'une classe (BTS et LMD) : télécharger, remplir, réimporter.
Route::middleware(['auth', 'paywall', 'permission:notes.edit'])->prefix('esbtp/classes/{classe}/fiche-notes-excel')->where(['classe' => '[0-9]+'])->name('esbtp.classes.fiche-notes-excel.')->group(function () {
    Route::get('/', [\App\Http\Controllers\FicheNotesExcelController::class, 'show'])->name('index');
    Route::get('/telecharger', [\App\Http\Controllers\FicheNotesExcelController::class, 'telecharger'])->middleware('throttle:10,1')->name('telecharger');
    Route::post('/simuler', [\App\Http\Controllers\FicheNotesExcelController::class, 'simuler'])->middleware('throttle:20,1')->name('simuler');
    Route::post('/appliquer', [\App\Http\Controllers\FicheNotesExcelController::class, 'appliquer'])->middleware('throttle:10,1')->name('appliquer');
});

require __DIR__.'/diplomes.php';

require __DIR__.'/harmonisation.php';
require __DIR__.'/departements.php';
require __DIR__.'/synthese.php';

Route::get('esbtp/lmd/departements/suivi', \App\Http\Controllers\SuiviDepartementController::class)
    ->middleware(['auth', 'permission:module.lmd.access', 'paywall', 'permission:lmd.departements.view',
        'permission:lmd.departements.resultats|lmd.departements.statistiques|lmd.departements.pedagogie'])
    ->name('departements.suivi');
