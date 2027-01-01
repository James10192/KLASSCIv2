<?php

use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPPaiement;
use Spatie\Permission\Models\Permission;

// Le dossier commun impose CI, base jetable locale et cookies hors dépôt.
require __DIR__.'/dossier-document.php';

$agent->assignRole('superAdmin');
foreach (['module.comptabilite.access', 'comptabilite.access', 'comptabilite.suivi_classes.view',
    'module.lmd.access', 'lmd.jury.view', 'identity.registrar', 'admin.access'] as $permission) {
    $agent->givePermissionTo(Permission::findOrCreate($permission, 'web'));
}

// Un seul frais, une seule quittance fictive. Le même cas sert de témoin aux deux versions.
foreach (['paiements.rembourser_trop_percu', 'inscriptions.view', 'finances.etudiants.voir', 'paiements.antidater', 'paiements.regulariser_caisse_cloturee'] as $droit) {
    $agent->givePermissionTo(Permission::findOrCreate($droit, 'web'));
}
$dossier = ESBTPInscription::where('etudiant_id', $eleve->id)->where('status', 'active')->sole();
$frais = ESBTPFraisCategory::create([
    'name' => 'Frais d’inscription',
    'code' => 'FRAIS_DEMO_01',
    'is_mandatory' => true,
    'is_active' => true,
    'category_type' => 'academic',
    'sort_order' => 1,
    'default_amount' => 210000,
    'payment_deadline_days' => 30,
]);
ESBTPFraisSubscription::factory()->create([
    'inscription_id' => $dossier->id, 'frais_category_id' => $frais->id,
    'amount' => 210000, 'created_by' => $agent->id,
]);
$reste = ESBTPFraisCategory::create([
    'name' => 'Scolarité',
    'code' => 'FRAIS_DEMO_02',
    'is_mandatory' => true,
    'is_active' => true,
    'category_type' => 'academic',
    'sort_order' => 2,
    'default_amount' => 6000,
    'payment_deadline_days' => 30,
]);
ESBTPFraisSubscription::factory()->create([
    'inscription_id' => $dossier->id, 'frais_category_id' => $reste->id,
    'amount' => 6000, 'created_by' => $agent->id,
]);
$montant = 220000;
ESBTPPaiement::create([
    'inscription_id' => $dossier->id,
    'etudiant_id' => $dossier->etudiant_id,
    'annee_universitaire_id' => $dossier->annee_universitaire_id,
    'frais_category_id' => $frais->id,
    'montant' => $montant,
    'mode_paiement' => 'espèces',
    'date_paiement' => now()->toDateString(),
    'status' => 'validé',
    'nature' => 'encaissement',
    'created_by' => $agent->id,
    'numero_recu' => 'REC-DEMO-01',
]);

$pages = [];
foreach (['esbtp.reinscription.index', 'esbtp.lmd.jurys.index', 'esbtp.comptabilite.suivi-classes.index',
    'esbtp.academic-references.index', 'esbtp.inscriptions.show'] as $route) {
    $pages[$route] = route($route, $route === 'esbtp.inscriptions.show'
        ? ESBTPInscription::where('etudiant_id', $eleve->id)->where('status', 'active')->sole()->id : [], false);
}
file_put_contents(getenv('RUNNER_TEMP').'/routes-recette.json', json_encode($pages, JSON_THROW_ON_ERROR));
