<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Référentiel par instance. Un organisme désactivé reste consultable dans
 * l'historique ; la désactivation ne supprime aucune écriture financière.
 */
class ESBTPOrganismeFinanceur extends Model implements Auditable
{
    use AuditableTrait;

    protected $table = 'esbtp_organismes_financeurs';

    protected $fillable = [
        'nom', 'code', 'categorie', 'email', 'telephone', 'adresse',
        'responsable', 'observations', 'is_active',
    ];

    protected $auditInclude = [
        'nom', 'code', 'categorie', 'email', 'telephone', 'adresse',
        'responsable', 'observations', 'is_active',
    ];

    protected $auditEvents = ['created', 'updated'];

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::updating(function (self $organisme): void {
            if ($organisme->isDirty('code')) {
                throw new \LogicException('Le code d’un organisme financeur est immuable.');
            }
        });

        static::deleting(function (self $organisme): void {
            throw new \LogicException('Archiver un organisme financeur au lieu de le supprimer.');
        });
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(ESBTPPaiement::class, 'organisme_financeur_id');
    }
}
