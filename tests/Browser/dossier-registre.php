<?php

// Le dossier commun impose CI, base jetable locale et cookies hors dépôt.
require __DIR__.'/dossier-document.php';

$agent->assignRole('superAdmin');
foreach (['module.comptabilite.access', 'comptabilite.access', 'comptabilite.suivi_classes.view',
    'module.lmd.access', 'lmd.jury.view', 'identity.registrar', 'admin.access'] as $permission) {
    $agent->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
}
$pages = [];
foreach (['esbtp.reinscription.index', 'esbtp.lmd.jurys.index', 'esbtp.comptabilite.suivi-classes.index',
    'esbtp.academic-references.index', 'esbtp.inscriptions.show'] as $route) {
    $pages[$route] = route($route, $route === 'esbtp.inscriptions.show'
        ? App\Models\ESBTPInscription::where('etudiant_id', $eleve->id)->where('status', 'active')->sole()->id : [], false);
}
file_put_contents(getenv('RUNNER_TEMP').'/routes-recette.json', json_encode($pages, JSON_THROW_ON_ERROR));

foreach (explode(' ', 'reports.academic.trimestre reports.academic.rentree reports.academic.annuel diplomes.view diplomes.issue diplomes.request_own diplomes.templates diplomes.create diplomes.approve system.manage emplois_temps.view notes.view classes.view inscriptions.view planning.view') as $permission) {
    $agent->givePermissionTo(Spatie\Permission\Models\Permission::findOrCreate($permission, 'web'));
}
