<?php

namespace App\Services\Documents;

use App\Domain\Academique\ResolveurInscriptions;
use App\Models\ESBTPInscription as Inscription;

final class EligibiliteAttestation
{
    public const PREUVE_MANQUANTE = 'Inscription terminée sans preuve de validation. Vérification sur justificatif nécessaire.';

    public function motif(Inscription $i, ?ResolveurInscriptions $parcours = null): ?string
    {
        if ($i->trashed() || in_array($i->status, Inscription::STATUTS_ANNULES, true)) {
            return 'Inscription annulée ou supprimée.';
        }
        $debut = ResolveurInscriptions::debut($i);
        if (! $debut) {
            return 'Dates universitaires à vérifier.';
        }
        if ($debut > today()->toDateString()) {
            return 'Année universitaire à venir.';
        }
        if ($i->is_sous_reserve) {
            return 'Inscription sous réserve.';
        }
        if (! in_array($i->status, ['active', 'terminée'], true)) {
            return 'Inscription non finalisée.';
        }

        // Pour les décisions individuelles, relire aussi les autres dossiers du même rang.
        $conflit = $parcours ? $parcours->conflit($i) : Inscription::query()
            ->where('etudiant_id', $i->etudiant_id)->where('id', '<>', $i->id)
            ->whereNotIn('status', Inscription::STATUTS_ANNULES)
            ->whereHas('anneeUniversitaire', fn ($q) => $q->whereDate('start_date', $debut))->exists();
        if ($conflit) {
            return 'Plusieurs inscriptions sur la même période. Vérifier le parcours.';
        }
        if ($i->workflow_step === 'etudiant_cree') {
            return null;
        }
        if ($i->status !== 'terminée') {
            return 'Validation de l’inscription incomplète.';
        }
        if ($i->relationLoaded('regularisationDocumentaire') && $i->getRelation('regularisationDocumentaire')) {
            return null;
        }
        foreach (['date_validation' => 'validated_by', 'reinscription_validated_at' => 'reinscription_validated_by'] as $date => $acteur) {
            $valeur = (string) ($i->getAttributes()[$date] ?? '');
            if ((int) $i->$acteur > 0 && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: \d{2}:\d{2}:\d{2})?$/', $valeur, $m)
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $valeur <= now()->toDateTimeString()) {
                return null;
            }
        }

        return self::PREUVE_MANQUANTE;
    }
}
