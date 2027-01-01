<?php

use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use Spatie\Permission\Models\Permission;

// Le dossier commun impose CI, base jetable locale et cookies hors dépôt.
require __DIR__.'/dossier-document.php';

$agent->assignRole('superAdmin');
foreach (['admin.access', 'inscriptions.view', 'finances.etudiants.voir', 'paiements.create'] as $droit) {
    $agent->givePermissionTo(Permission::findOrCreate($droit, 'web'));
}

$dossier = ESBTPInscription::where('etudiant_id', $eleve->id)->where('status', 'active')->sole();
// Le document de base porte sur une ancienne inscription. L'encaissement
// depuis la liste exige l'année courante. Utiliser la classe correspondante.
$classe = App\Models\ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
$dossier->forceFill([
    'annee_universitaire_id' => $annee->id,
    'classe_id' => $classe->id,
    'filiere_id' => $classe->filiere_id,
    'niveau_id' => $classe->niveau_etude_id,
    'date_inscription' => today(),
])->saveQuietly();
$frais = ESBTPFraisCategory::create([
    'name' => 'Frais d’inscription',
    'code' => 'FRAIS_DEMO_01',
    'is_mandatory' => true,
    'is_active' => true,
    'category_type' => 'academic',
    'sort_order' => 1,
    'default_amount' => 150000,
    'payment_deadline_days' => 30,
]);
ESBTPFraisSubscription::factory()->create([
    'inscription_id' => $dossier->id, 'frais_category_id' => $frais->id,
    'amount' => 150000, 'created_by' => $agent->id,
]);

file_put_contents(getenv('RUNNER_TEMP').'/versement.json', json_encode([
    'path' => route('esbtp.inscriptions.index', [], false),
    'id' => $dossier->id,
    'category' => $frais->id,
], JSON_THROW_ON_ERROR));
