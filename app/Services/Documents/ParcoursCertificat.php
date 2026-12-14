<?php

namespace App\Services\Documents;

use App\Domain\Academique\ResolveurInscriptions;
use Illuminate\Support\Collection;

final class ParcoursCertificat
{
    /** Conserver les mentions de réserve et ne jamais étendre une régularisation d'attestation au certificat. */
    public function preparer(Collection $lignes): array
    {
        $parcours = new ResolveurInscriptions($lignes);
        $inscriptions = $parcours->vivantes();
        $alertesCertificat = [];
        foreach ($inscriptions as $i) {
            $debut = ResolveurInscriptions::debut($i);
            $motif = match (true) {
                ! $debut => 'Dates universitaires à vérifier.',
                $debut > today()->toDateString() => 'Année à venir.',
                $parcours->conflit($i) => 'Inscriptions concurrentes à vérifier.',
                ! in_array($i->status, ['active', 'terminée'], true) => 'Inscription non finalisée.',
                ! ValidationHistorique::prouvee($i) => 'Validation scolaire à vérifier.',
                default => null,
            };
            if ($motif) {
                $alertesCertificat[$i->id] = $motif;
            }
        }

        return compact('inscriptions', 'alertesCertificat');
    }
}
