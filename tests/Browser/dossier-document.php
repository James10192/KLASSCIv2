<?php

use App\Models\ESBTPAnneeUniversitaire as Annee;
use App\Models\ESBTPInscription as Inscription;
use App\Models\User;
use Illuminate\Cookie\CookieValuePrefix;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || DB::connection()->getDatabaseName() !== 'klassci_testing'
    || config('session.driver') !== 'file' || config('app.url') !== 'http://127.0.0.1:8000') {
    throw new RuntimeException('Uniquement sur le runner de recette isolé.');
}
User::factory()->create()->assignRole(Role::findOrCreate('superAdmin', 'web'));
$agent = User::factory()->create();
$role = Role::findOrCreate('serviceScolarite', 'web');
$agent->assignRole($role);
foreach (['identity.registrar_clerk', 'students.view', 'documents.view', 'documents.print'] as $droit) {
    $agent->givePermissionTo(Permission::findOrCreate($droit, 'web'));
}
$eleve = App\Models\ESBTPEtudiant::factory()->create(['nom' => 'RECETTE', 'prenoms' => 'Étudiant fictif', 'matricule' => 'DOC-DEMO-001']);
\App\Helpers\SettingsHelper::setOrCreate(\App\Services\TenantScolariteSettings::PRINT_REQUIRES_APPROVAL, '0', 'scolarite', 'boolean');
foreach ([1, 2, 0] as $recul) {
    $debut = today()->subYears($recul)->subMonths(2);
    $annee = Annee::factory()->create(['name' => $debut->year.'-'.($debut->year + 1),
        'start_date' => $debut, 'end_date' => $debut->copy()->addMonths(10), 'is_current' => ! $recul]);
    if ($recul) {
        $classe = App\Models\ESBTPClasse::factory()->create(['annee_universitaire_id' => $annee->id]);
        Inscription::factory()->create(['etudiant_id' => $eleve->id, 'annee_universitaire_id' => $annee->id,
            'classe_id' => $classe->id, 'filiere_id' => $classe->filiere_id, 'niveau_id' => $classe->niveau_etude_id,
            'created_by' => $agent->id, 'status' => $recul === 1 ? 'terminée' : 'active',
            'is_sous_reserve' => false, 'date_validation' => null, 'reinscription_validated_at' => null,
            'workflow_step' => $recul === 1 ? 'documents_complets' : 'etudiant_cree']);
    }
}
$session = app('session')->driver();
$session->start();
auth()->login($agent);
$session->save();
$name = $session->getName();
$prefix = CookieValuePrefix::create($name, app('encrypter')->getKey());
$value = urlencode(app('encrypter')->encrypt($prefix.$session->getId(), false));
file_put_contents(getenv('SESSION_COOKIES'), json_encode([compact('name', 'value') + ['domain' => '127.0.0.1', 'path' => '/']], JSON_THROW_ON_ERROR));
file_put_contents(getenv('GITHUB_ENV'), 'STUDENT_URL='.config('app.url').route('esbtp.etudiants.show', $eleve->id, false).PHP_EOL, FILE_APPEND);
