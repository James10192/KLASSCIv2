<?php

namespace App\Services;

use App\Domain\Students\StudentCountService;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPPaiement;
use App\Services\Frais\MontantsParFrais;
use Illuminate\Database\QueryException;

class UnpaidStudentCountService
{
    public function count(?int $anneeId = null): ?int
    {
        $anneeId ??= ESBTPAnneeUniversitaire::where('is_current', true)->value('id');
        if (! $anneeId) {
            return null;
        }

        try {
            $inscrits = app(StudentCountService::class)->requeteInscrits($anneeId)
                ->whereNotNull('etudiant_id')->select(['id', 'etudiant_id'])->toBase();
            $du = ESBTPFraisSubscription::charged()->toBase()
                ->joinSub(clone $inscrits, 'i', 'i.id', '=', 'inscription_id')
                ->selectRaw('i.etudiant_id, inscription_id, frais_category_id, SUM(amount) AS total_du')
                ->groupBy('i.etudiant_id', 'inscription_id', 'frais_category_id');

            // Les deux orthographes existent dans les anciennes écritures.
            $versements = ESBTPPaiement::whereIn('status', ['valide', 'validé'])
                ->horsReliquat()->whereIn('inscription_id', $inscrits->select('id'));
            $repartition = app(MontantsParFrais::class);
            $payes = $repartition->parInscriptionEtFrais((clone $versements)->encaissements());
            $avoirs = $repartition->parInscriptionEtFrais($versements->avoires());
            $soldes = [];
            foreach ($du->cursor() as $ligne) {
                $id = $ligne->inscription_id;
                $frais = $ligne->frais_category_id;
                $net = max(0, ($payes[$id][$frais] ?? 0) - ($avoirs[$id][$frais] ?? 0));
                $eleve = $ligne->etudiant_id;
                $soldes[$eleve] = ($soldes[$eleve] ?? 0) + $ligne->total_du - $net;
            }

            return count(array_filter($soldes, fn ($solde) => round($solde, 2) > 0));
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }
}
