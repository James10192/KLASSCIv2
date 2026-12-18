<?php

namespace App\Domain\EmploiTemps;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEmploiTemps;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AnneeDuPlanning
{
    public function selection(Request $request): ?ESBTPAnneeUniversitaire
    {
        if (! $request->filled('annee_universitaire_id')) {
            return ESBTPAnneeUniversitaire::getCurrent();
        }

        $id = $request->validate(['annee_universitaire_id' => 'integer|min:1'])['annee_universitaire_id'];

        return ESBTPAnneeUniversitaire::findOrFail($id);
    }

    public function verifierPeriode(?ESBTPAnneeUniversitaire $annee, $debut, $fin): void
    {
        if (! $annee?->is_active || ! $annee->start_date || ! $annee->end_date) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'annee_universitaire_id' => 'Choisissez une année active avec des dates de début et de fin.',
            ]);
        }

        if (! $debut || ! $fin || Carbon::parse($debut)->lt($annee->start_date)
            || Carbon::parse($fin)->gt($annee->end_date->copy()->endOfDay())
            || Carbon::parse($fin)->lt(Carbon::parse($debut))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'date_debut' => 'Choisissez une semaine comprise entre le '.$annee->start_date->format('d/m/Y')
                    .' et le '.$annee->end_date->format('d/m/Y').'.',
            ]);
        }
    }

    /** Les anciens emplois du temps ont parfois un seul des deux indicateurs. */
    public function actifDeLaClasse(int $classeId, int $anneeId, bool $courantSeulement = false): ?ESBTPEmploiTemps
    {
        return ESBTPEmploiTemps::where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeId)
            ->where(function ($query) use ($courantSeulement) {
                $query->where('is_current', true);
                if (! $courantSeulement) {
                    $query->orWhere('is_active', true);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    public function activerLesPlusRecents(ESBTPAnneeUniversitaire $annee): int
    {
        return DB::transaction(function () use ($annee) {
            $base = ESBTPEmploiTemps::query()
                ->where('annee_universitaire_id', $annee->id)
                ->whereNotNull('classe_id');

            $retenus = (clone $base)->where('date_debut', '>=', $annee->start_date)
                ->where('date_fin', '<=', $annee->end_date->copy()->endOfDay())
                ->whereColumn('date_fin', '>=', 'date_debut')
                ->orderByDesc('created_at')->orderByDesc('id')
                ->lockForUpdate()->get(['id', 'classe_id'])->uniqueStrict('classe_id');
            $ids = $retenus->modelKeys();
            if ($ids) {
                (clone $base)->whereIn('classe_id', $retenus->pluck('classe_id'))->whereNotIn('id', $ids)
                    ->where(fn ($q) => $q->where('is_active', true)->orWhere('is_current', true))
                    ->update(['is_active' => false, 'is_current' => false]);
                (clone $base)->whereKey($ids)->update(['is_active' => true, 'is_current' => true]);
            }

            return count($ids);
        });
    }
}
