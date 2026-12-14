<?php

declare(strict_types=1);

namespace App\Services\Reinscription;

use App\Domain\AcademicPilotage\Services\AcademicPeriodNormalizer;
use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Lecture transactionnelle d'un bulletin BTS existant sous référence explicite.
 * Contrat interne : l'appelant autorise le dossier et résout sa classe physique.
 * Ne prouve pas la fraîcheur des notes, l'assiduité ou la décision officielle.
 */
final class BtsApprovedSemesterEvidence
{
    public function __construct(
        private readonly AcademicReferenceApprovals $approvals,
        private readonly AcademicPeriodNormalizer $periods,
        private readonly BtsRetainedAggregateVerifier $verifier,
        private readonly BtsRetainedAttendanceVerifier $assiduite,
    ) {}

    public function lire(
        int $etudiantId, int $classeId, int $anneeId, string $periode,
        int $referenceId, int $approvalId, string $empreinte
    ): array {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Une transaction du consommateur est obligatoire.');
        }
        $preuve = $this->approvals->maquetteBtsPourCalcul(
            $referenceId, $approvalId, $empreinte, $classeId, $anneeId, $periode);

        // Ne pas élire arbitrairement une ligne : des alias de période peuvent
        // coexister. Lire le dossier indexé, borner et normaliser hors SQL.
        $bulletins = DB::table('esbtp_bulletins')
            ->where('etudiant_id', $etudiantId)->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $anneeId)
            ->whereNull('deleted_at')->whereNull('archived_at')
            ->orderBy('id')->limit(17)->lockForUpdate()
            ->get(['id', 'periode', 'moyenne_generale', 'note_assiduite', 'absences_justifiees', 'absences_non_justifiees']);
        abort_if($bulletins->count() > 16, 409, 'Historique de bulletins ambigu : vérification nécessaire.');
        $candidats = $bulletins->filter(function ($bulletin) use ($periode): bool {
            try {
                return $this->periods->normalize($bulletin->periode) === $periode;
            } catch (InvalidArgumentException|\TypeError) {
                abort(409, 'Période de bulletin illisible : vérification nécessaire.');
            }
        })->values();
        abort_unless($candidats->count() === 1, 409, 'Bulletin actif absent ou ambigu pour ce semestre.');
        $bulletin = $candidats->first();
        $lignes = DB::table('esbtp_resultats_matieres')->where('bulletin_id', $bulletin->id)
            ->whereNull('deleted_at')->orderBy('id')->lockForUpdate()
            ->get(['id', 'matiere_id', 'moyenne', 'coefficient', 'statut', 'dispense_id', 'motif_dispense']);
        $controle = $this->verifier->verifier($preuve['reference']['contenu'], $lignes, $bulletin->moyenne_generale);
        abort_unless($controle['concordance'], 409, 'Concordance BTS refusée : '.$controle['motif']);

        $controleAssiduite = $this->assiduite->verifier($preuve['reference']['contenu'],
            $bulletin->absences_justifiees, $bulletin->absences_non_justifiees,
            $bulletin->note_assiduite, $controle['moyenne_rejouee']);

        return [
            'scope' => 'stored_bts_aggregate_only',
            'mode_moyenne_conserve' => $preuve['reference']['contenu']->regles_observees->mode_moyenne,
            'etudiant_id' => $etudiantId, 'classe_id' => $classeId, 'annee_universitaire_id' => $anneeId,
            'periode' => $periode, 'bulletin_id' => (int) $bulletin->id,
            'reference_id' => $referenceId, 'approval_id' => $approvalId, 'empreinte' => $preuve['empreinte'],
            'moyenne_brute_rejouee' => $controle['moyenne_rejouee'],
            'note_assiduite_enregistree' => $bulletin->note_assiduite,
            'concordance_assiduite_enregistree' => $controleAssiduite,
            'compteurs_absences' => ['justifiees' => $bulletin->absences_justifiees, 'non_justifiees' => $bulletin->absences_non_justifiees],
            'lignes' => $lignes->all(),
            'sources_notes_verifiees' => false, 'assiduite_verifiee' => false, 'decision_officielle' => false,
        ];
    }
}
