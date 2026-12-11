<?php

namespace App\Services\LMD;

use App\Models\ESBTPLMDJuryDecision;

final class JuryDecisionPresentation
{
    public static function ligne(ESBTPLMDJuryDecision $d): array
    {
        return [
            'id' => $d->id, 'etudiant_id' => $d->etudiant_id,
            'etudiant_name' => trim(($d->etudiant?->nom ?? '').' '.($d->etudiant?->prenoms ?? '')) ?: ('Étudiant #'.$d->etudiant_id),
            'decision_auto' => $d->decision_auto,
            'decision_auto_label' => ESBTPLMDJuryDecision::libelleDecision($d->decision_auto),
            'decision' => $d->decision,
            'decision_label' => ESBTPLMDJuryDecision::libelleDecision($d->decision),
            'mention' => $d->mention,
            'mention_label' => ESBTPLMDJuryDecision::libelleMention($d->mention),
            'override_par_jury' => (bool) $d->override_par_jury,
            'motif_override' => $d->motif_override, 'vote_resultat' => $d->vote_resultat,
            'moyenne_generale' => $d->moyenne_generale,
            'credits_obtenus' => (int) $d->credits_obtenus, 'credits_attendus' => (int) $d->credits_attendus,
        ];
    }
}
