<?php

namespace App\Console\Commands;

use App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse;
use App\Services\ExtensionsDeRole;
use App\Services\Frais\RembourserTropPercu;
use App\Services\PermissionRegistry;
use App\Support\CodeInstance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Décision locale, indépendante des profils par défaut et révocable dans la matrice. */
final class HabiliterRegistreCaisse extends Command
{
    protected $signature = 'caisse:habiliter {--instance= : Code exact de l’établissement actif}
        {--appliquer : Ajouter les droits affichés aux deux profils}';

    protected $description = 'Prévisualiser ou attribuer les habilitations de trop-perçu et de régularisation.';

    public function handle(PermissionRegistry $registry, ExtensionsDeRole $extensions): int
    {
        $instance = CodeInstance::resoudre();
        if (! $instance || $instance !== strtoupper(trim((string) $this->option('instance')))) {
            $this->error('Indiquez le code exact de cette instance configurée.');

            return self::FAILURE;
        }
        if (! Schema::hasTable(ExtensionsDeRole::TABLE)) {
            $this->error('Le registre des extensions de rôle est absent.');

            return self::FAILURE;
        }

        $matrice = [
            'caissier' => [RembourserTropPercu::DROIT],
            'comptable' => [RembourserTropPercu::DROIT, DateOperationCaisse::ANTIDATER, DateOperationCaisse::CLOTURE],
        ];
        $appliquer = $this->option('appliquer');
        if ($appliquer && ! $this->laravel->environment('testing')
            && ! $this->confirm("Appliquer les droits de caisse uniquement à {$instance} ?")) {
            return self::FAILURE;
        }
        DB::transaction(function () use ($instance, $matrice, $registry, $extensions, $appliquer) {
            foreach ($matrice as $nom => $droits) {
                $role = Role::where(['guard_name' => 'web', 'name' => $nom])->lockForUpdate()->firstOrFail();
                $existants = $role->permissions()->pluck('name')->all();
                foreach ($droits as $droit) {
                    throw_unless($registry->isCanonical($droit), \LogicException::class, 'Permission inconnue.');
                    $this->line($instance.' · '.$nom.' · '.$droit.(in_array($droit, $existants, true) ? ' (déjà attribué)' : ' (à ajouter)'));
                }
                if (! $appliquer) {
                    continue;
                }
                foreach ($droits as $nomDroit) {
                    $role->givePermissionTo(Permission::findOrCreate($nomDroit, 'web'));
                }
                $extensions->ajouter($nom, $droits,
                    'Remboursement de trop-perçu et régularisation de caisse à la demande de l’établissement');
                throw_if(array_diff($droits, $role->permissions()->pluck('name')->all()), \LogicException::class);
            }
        });
        if ($appliquer) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        return self::SUCCESS;
    }
}
