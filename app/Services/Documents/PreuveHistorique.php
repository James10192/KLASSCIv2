<?php

namespace App\Services\Documents;

use App\Models\ESBTPInscription;
use App\Models\ESBTPInscriptionWorkflowHistory as Historique;
use Illuminate\Support\Collection;

final class PreuveHistorique
{
    private const ACTION = 'regularisation_attestation';

    public static function charger(Collection $inscriptions): void
    {
        $dossiers = $inscriptions->each(fn ($i) => $i->unsetRelation('regularisationDocumentaire'))
            ->where('status', 'terminée')->keyBy('id');
        if ($dossiers->isEmpty()) {
            return;
        }

        // Les commentaires et les informations personnelles restent dans le journal.
        $preuves = Historique::query()->whereIn('inscription_id', $dossiers->keys())
            ->where('action', self::ACTION)->where('user_id', '>', 0)
            ->whereNotNull('action_timestamp')->whereNotNull('commentaires')
            ->get(['id', 'inscription_id', 'metadata']);

        foreach ($preuves as $preuve) {
            $dossier = $dossiers->get($preuve->inscription_id);
            if (($preuve->metadata['empreinte'] ?? null) === self::empreinte($dossier)) {
                $dossier->setRelation('regularisationDocumentaire', $preuve);
            }
        }
    }

    public static function enregistrer(ESBTPInscription $dossier, int $acteur, string $justification): void
    {
        Historique::createEntry(
            $dossier->id, $dossier->workflow_step, $dossier->workflow_step ?? 'non_renseigne',
            self::ACTION, $acteur, $justification, ['empreinte' => self::empreinte($dossier)]
        );
    }

    private static function empreinte(ESBTPInscription $dossier): string
    {
        $valeurs = [];
        foreach (['id', 'etudiant_id', 'annee_universitaire_id', 'classe_id', 'filiere_id', 'niveau_id',
            'status', 'workflow_step', 'is_sous_reserve', 'updated_at'] as $champ) {
            $valeurs[] = (string) $dossier->getRawOriginal($champ);
        }

        return hash('sha256', json_encode($valeurs, JSON_THROW_ON_ERROR));
    }
}
