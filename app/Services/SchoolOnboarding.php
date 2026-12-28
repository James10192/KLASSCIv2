<?php

namespace App\Services;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class SchoolOnboarding
{
    public const STEPS = ['mode', 'academique', 'inscription', 'personnel', 'bilan'];

    public function start(User $owner): void
    {
        DB::table('school_onboarding')->insertOrIgnore(['id' => 1, 'user_id' => $owner->getKey()]);
    }

    public function pending(?User $user): bool
    {
        if (!$user || !$user->hasRole('superAdmin')) {
            return false;
        }

        try {
            return DB::table('school_onboarding')->where('id', 1)
                ->where('user_id', $user->getKey())->whereNull('completed_at')->exists();
        } catch (QueryException $e) {
            // Ancienne instance en cours de mise à jour. Ne pas masquer les autres erreurs SQL.
            if (in_array($e->getCode(), ['42S02', '42P01'], true)
                || str_contains($e->getMessage(), 'no such table: school_onboarding')) {
                return false;
            }
            throw $e;
        }
    }

    public function state(): object
    {
        return DB::table('school_onboarding')->where('id', 1)->firstOrFail();
    }

    public function mode(): ?string
    {
        return $this->state()->mode;
    }

    public function remember(array $values): void
    {
        DB::table('school_onboarding')->where('id', 1)->whereNull('completed_at')->update($values);
    }

    public function readyClass(object $state, ?int $id = null): ?ESBTPClasse
    {
        if (!$state->mode || ESBTPAnneeUniversitaire::where('is_current', true)->where('is_active', true)->count() !== 1) {
            return null;
        }

        return ESBTPClasse::where('is_active', true)->where('places_totales', '>', 0)
            ->whereHas('niveau', fn ($q) => $q->where('is_active', true))
            ->whereHas('filiere', fn ($q) => $q->where('is_active', true))
            ->whereIn('systeme_academique', ['BTS', 'LMD'])
            ->when($state->mode !== 'mixte', fn ($q) => $q->where('systeme_academique', strtoupper($state->mode)))
            ->when($id, fn ($q) => $q->whereKey($id))->orderBy('id')->first();
    }

    public function feesReady(\Illuminate\Support\Collection $fees): bool
    {
        if ($fees->isEmpty() || $fees->whereNotNull('bareme_error')->isNotEmpty()) {
            return false;
        }

        // Le lecteur historique tranche les doublons par first(). À la mise en route,
        // exiger un seul barème au niveau de priorité effectivement sélectionné.
        $scope = $fees->first()['scope'];
        $candidates = \App\Models\ESBTPFraisConfiguration::queryForScope($scope)->active()->valid()
            ->whereIn('frais_category_id', $fees->pluck('category.id'))
            ->where(fn ($q) => $q->whereNull('annee_universitaire_id')
                ->orWhere('annee_universitaire_id', $scope['annee_universitaire_id'] ?? null))
            ->get(['frais_category_id', 'annee_universitaire_id'])->groupBy('frais_category_id');

        return $fees->every(function ($fee) use ($candidates) {
            return $candidates->get($fee['category']->id, collect())
                ->where('annee_universitaire_id', $fee['configuration']->annee_universitaire_id)->count() === 1;
        });
    }

    public function finish(User $user): void
    {
        DB::transaction(function () use ($user) {
            $state = DB::table('school_onboarding')->where('id', 1)->where('user_id', $user->getKey())
                ->whereNull('completed_at')->lockForUpdate()->first();
            abort_unless($state && $user->hasRole('superAdmin'), 403);
            if (!$this->readyClass($state, $state->classe_id)) {
                throw ValidationException::withMessages(['classe' => 'Confirmez une année courante et une classe active avant de terminer.']);
            }
            app(AcademicDisplay::class)->setMode($state->mode);
            $this->remember(['completed_at' => now(), 'academic_draft' => null]);
        });
    }
}
