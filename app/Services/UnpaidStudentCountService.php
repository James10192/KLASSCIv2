<?php

namespace App\Services;

use App\Domain\Students\StudentCountService;
use App\Models\ESBTPAnneeUniversitaire;
use App\Services\Finances\SoldeAnnuel;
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
            $nonSoldes = [];
            app(StudentCountService::class)->requeteInscrits($anneeId)
                ->whereNotNull('etudiant_id')
                ->select(['id', 'etudiant_id'])
                ->chunkById(500, function ($lot) use (&$nonSoldes) {
                    $restes = SoldeAnnuel::restesParInscription($lot->modelKeys());
                    foreach ($lot as $inscription) {
                        if ($restes[$inscription->id] > 0) {
                            $nonSoldes[$inscription->etudiant_id] = true;
                        }
                    }
                });

            return count($nonSoldes);
        } catch (QueryException $exception) {
            report($exception);

            return null;
        }
    }
}
