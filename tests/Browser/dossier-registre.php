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

foreach (['Bâtiment et travaux publics','Géomètre topographe','Urbanisme et aménagement du territoire','Génie civil'] as $i => $specialite) {
    $section = App\Models\ESBTPClasse::factory()->create(['annee_universitaire_id'=>$annee->id,'name'=>'BTS '.(1+$i%2).' · '.$specialite]);
    for ($j=0;$j<7+$i*3;$j++) {
        $student=App\Models\ESBTPEtudiant::factory()->create(['nom'=>'EXEMPLE','prenoms'=>'Élève '.$i.'-'.$j,'matricule'=>'RAP-DEMO-'.$i.'-'.$j]);
        App\Models\ESBTPInscription::factory()->create(['etudiant_id'=>$student->id,'annee_universitaire_id'=>$annee->id,
            'classe_id'=>$section->id,'filiere_id'=>$section->filiere_id,'niveau_id'=>$section->niveau_etude_id,
            'created_by'=>$agent->id,'status'=>'active','is_sous_reserve'=>false,'date_validation'=>null,
            'reinscription_validated_at'=>null,'workflow_step'=>'etudiant_cree']);
    }
}

$matiere = App\Models\ESBTPMatiere::factory()->create(['name'=>'Conception et dimensionnement des structures en béton armé']);
$classes=App\Models\ESBTPClasse::where('annee_universitaire_id',$annee->id)->where('name','like','BTS %')->orderBy('id')->get();
foreach ($classes as $i=>$section) {
    $eleves=App\Models\ESBTPInscription::where('classe_id',$section->id)->pluck('etudiant_id');
    foreach ([1,2] as $semestre) {
        $ev=App\Models\ESBTPEvaluation::factory()->create(['classe_id'=>$section->id,'annee_universitaire_id'=>$annee->id,'matiere_id'=>$matiere->id,'date_evaluation'=>today()->subDays(8-$semestre),'type'=>'Devoir','status'=>'completed','periode'=>'semestre'.$semestre]);
        if($i===3 && $semestre===1)continue;
        foreach ($eleves as $j=>$id){
            if ($i===1 && $j>3)break;
            $note=($j*3+$semestre*4)%18+2;
            App\Models\ESBTPNote::factory()->create(['evaluation_id'=>$ev->id,'matiere_id'=>$matiere->id,'classe_id'=>$section->id,'annee_universitaire'=>$annee->name,'is_absent'=>false,'etudiant_id'=>$id,'note'=>$note,'valeur'=>$note]);
        }
    }
}
$etudiant=App\Models\ESBTPEtudiant::factory()->create(['nom'=>'EXEMPLE-DÉMONSTRATION','prenoms'=>'Anne-Marie Emmanuelle Dominique','matricule'=>'DOC-DEMO-999']);
$piece=Illuminate\Http\UploadedFile::fake()->createWithContent('justificatif.png',file_get_contents(public_path('images/LOGO-KLASSCI-PNG.png')));
$prêt=app(App\Domain\Diplomes\SaisieDiplome::class)->enregistrer(['matricule'=>$etudiant->matricule,'decision'=>'admis','diplome'=>'Licence','specialite'=>'Génie civil et aménagement du territoire','annee'=>'2025-2026','date_jury'=>today()->subDays(12)->format('Y-m-d')],$piece);
$direction=App\Models\User::factory()->create();
$direction->givePermissionTo('diplomes.approve');
auth()->setUser($direction);
app(App\Domain\Diplomes\ApprobationDiplome::class)->traiter($prêt,$prêt->revision,null,$prêt->empreinteControle());
auth()->setUser($agent);
if(!$prêt->refresh()->eligible())throw new RuntimeException('Dossier non éligible');

if($classes->count()!==4 || App\Models\ESBTPNote::count() < 64)throw new RuntimeException('Notes incomplètes');
file_put_contents(getenv('RUNNER_TEMP').'/recette-prete','OK');
