<?php

namespace App\Domain\Diplomes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Une ligne par version. Une nouvelle configuration crée toujours une autre ligne. */
final class ModeleDiplome extends Model
{
    use RegistreParInstance;

    public const TYPES = [
        'diplome' => 'Attestation de diplôme',
        'authenticite' => 'Attestation d’authenticité',
        'pv' => 'Procès-verbal de jury',
    ];

    protected $table = 'diplome_modeles';

    protected $fillable = ['type', 'configuration', 'version', 'source_id', 'created_by'];

    protected $casts = [
        'configuration' => 'array',
        'version' => 'integer',
        'actif' => 'boolean',
        'apercu_le' => 'datetime',
        'publie_le' => 'datetime',
    ];

    public static function instance(): string
    {
        return hash('sha256', config('app.tenant_code').'|'.(new self)->getConnection()->getDatabaseName());
    }

    protected static function booted(): void
    {
        static::updating(function (self $modele) {
            if ($modele->isDirty(['type', 'configuration', 'instance', 'version', 'created_by', 'source_id'])) {
                throw new \LogicException('Créez une nouvelle version du modèle.');
            }
        });
    }

    public function reference(int $sequence, int $annee): string
    {
        if ($sequence < 1 || $annee < 1000 || $annee > 9999) {
            throw ValidationException::withMessages(['numero' => 'Vérifiez le compteur et l’année de numérotation.']);
        }

        return strtr($this->configuration['numerotation'], [
            '{TYPE}' => match ($this->type) {
                'diplome' => 'DIP', 'authenticite' => 'AUT', 'pv' => 'PV',
            },
            '{ANNEE}' => (string) $annee,
            '{NUM}' => str_pad((string) $sequence, 6, '0', STR_PAD_LEFT),
        ]);
    }
}
