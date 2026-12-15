<?php

namespace App\Services\Documents;

use App\Models\ESBTPInscription as Inscription;

final class ValidationHistorique
{
    public static function prouvee(Inscription $i): bool
    {
        if ($i->workflow_step === 'etudiant_cree') {
            return true;
        }
        if ($i->status !== 'terminée') {
            return false;
        }
        foreach (['date_validation' => 'validated_by', 'reinscription_validated_at' => 'reinscription_validated_by'] as $date => $acteur) {
            $valeur = (string) ($i->getAttributes()[$date] ?? '');
            if ((int) $i->$acteur > 0 && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?: \d{2}:\d{2}:\d{2})?$/', $valeur, $m)
                && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $valeur <= now()->toDateTimeString()) {
                return true;
            }
        }

        return false;
    }
}
