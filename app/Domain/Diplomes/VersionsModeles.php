<?php

namespace App\Domain\Diplomes;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class VersionsModeles
{
    public function __construct(private readonly ImagesModele $images) {}

    public function creer(string $type, array $config, ?ModeleDiplome $source, int $auteur): ModeleDiplome
    {
        if ($source && ($source->instance !== ModeleDiplome::instance() || $source->type !== $type)) {
            abort(404);
        }
        try {
            return DB::transaction(function () use ($type, $config, $source, $auteur) {
                $derniere = ModeleDiplome::where('type', $type)->orderByDesc('version')->lockForUpdate()->first();
                return ModeleDiplome::create([
                    'type' => $type, 'configuration' => $config, 'source_id' => $source?->id,
                    'version' => ($derniere?->version ?? 0) + 1, 'created_by' => $auteur,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['modele' => 'Une version vient d’être créée. Relancez la sauvegarde.']);
        }
    }

    public function publier(ModeleDiplome $version, int $acteur): void
    {
        ConfigurationModele::valider($version->type, $version->configuration, true);
        $this->images->embarquer($version->configuration);

        DB::transaction(function () use ($version, $acteur) {
            $derniere = ModeleDiplome::where('type', $version->type)->orderByDesc('version')->lockForUpdate()->firstOrFail();
            if ($derniere->id !== $version->id || $derniere->publie_le) {
                throw ValidationException::withMessages(['modele' => 'Cette version a changé de statut ou une version plus récente existe. Enregistrez une nouvelle copie avant publication.']);
            }
            if (! $derniere->apercu_le) {
                throw ValidationException::withMessages(['modele' => 'Vérifiez d’abord l’aperçu du brouillon.']);
            }
            ModeleDiplome::where('type', $version->type)->where('actif', true)->update(['actif' => null]);
            $derniere->forceFill(['actif' => true, 'publie_le' => now(), 'publie_par' => $acteur])->save();
        }, 3);
    }
}
