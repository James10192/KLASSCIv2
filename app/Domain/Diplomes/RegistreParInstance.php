<?php

namespace App\Domain\Diplomes;

use Illuminate\Database\Eloquent\Builder;

trait RegistreParInstance
{
    protected static function bootRegistreParInstance(): void
    {
        static::addGlobalScope('instance', fn (Builder $query) => $query->where(
            $query->qualifyColumn('instance'), ModeleDiplome::instance()
        ));
        static::creating(function ($ligne) {
            $ligne->instance = ModeleDiplome::instance();
        });
        static::updating(function ($ligne) {
            if ($ligne->isDirty('instance') || $ligne->instance !== ModeleDiplome::instance()) {
                throw new \LogicException('Le document appartient à un autre établissement.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Les éléments du registre doivent être conservés.'));
    }
}
