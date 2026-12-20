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
auth()->setUser($agent);
$jury = App\Domain\Diplomes\SessionJury::create([
    'reference'=>'PV-DEMO-01', 'date_jury'=>'2026-06-30', 'diplome'=>'Licence', 'promotion'=>'Licence 2026',
    'type_jury'=>'Soutenance','annee_universitaire_id'=>$annee->id, 'created_by'=>$agent->id,
]);
$dossier = app(App\Domain\Diplomes\SaisieDiplome::class)->enregistrer([
    'matricule'=>$eleve->matricule, 'decision'=>'admis', 'diplome'=>'Licence',
    'specialite'=>'Génie civil','annee'=>'2025-2026','date_jury'=>'2026-06-30',
], null);
file_put_contents(getenv('RUNNER_TEMP').'/demo.json',json_encode(['fiche'=>'diplomes/dossiers/'.$dossier->id,'correction'=>'diplomes/dossiers/'.$dossier->id.'/modifier','jury'=>'diplomes/sessions/'.$jury->id]));
\App\Models\ESBTPEtudiant::whereKey($eleve->id)->update(["user_id"=>$agent->id]);

foreach (['Génie civil', 'Topographie', 'Bâtiment et urbanisme', 'Travaux publics', 'Géologie et mines', 'Hydraulique'] as $i => $specialite) {
    $student = App\Models\ESBTPEtudiant::factory()->create(['nom'=>'EXEMPLE', 'prenoms'=>['Awa','Ali','Sarah','Abel','Mariam','Yao'][$i],'matricule'=>'DOC-DEMO-01'.$i]);
    $record = app(App\Domain\Diplomes\SaisieDiplome::class)->enregistrer([
        'matricule'=>$student->matricule,'decision'=>['admis','ajourne','en_attente'][$i%3],
        'diplome'=>'Licence','specialite'=>$specialite,'annee'=>'2025-2026','date_jury'=>'2026-06-30',
    ],null);
    if($i%3===1) $record->forceFill(['statut'=>'correction','motif_retour'=>'Vérifier la page du procès-verbal.'])->save();
}
