<?php

namespace App\Domain\Diplomes;

use App\Domain\OfficialDocuments\Models\OfficialDocument;
use App\Domain\OfficialDocuments\Services\OfficialDocumentEventRecorder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class EmissionDiplomeService
{
    public function __construct(
        private RenduDiplome $rendu,
        private NumerotationAttestation $numerotation,
        private ArchiveAttestation $archive,
        private OfficialDocumentEventRecorder $journal,
    ) {}

    public function emettre(DossierDiplome $dossier, string $type, User $acteur): AttestationDiplome
    {
        return $this->produire($dossier->id, $type, $acteur);
    }

    public function reemettre(AttestationDiplome $original, User $acteur, string $motif): AttestationDiplome
    {
        return $this->produire($original->dossier_id, $original->type, $acteur, $original->id, $motif);
    }

    public function annuler(AttestationDiplome $original, User $acteur, string $motif): void
    {
        Gate::forUser($acteur)->authorize('diplomes.issue');
        $motif = $this->motif($motif);

        DB::transaction(function () use ($original, $acteur, $motif) {
            $dossier = DossierDiplome::lockForUpdate()->findOrFail($original->dossier_id);
            $attestation = $dossier->attestations()->lockForUpdate()->findOrFail($original->id);
            if ($attestation->statut !== 'valide') {
                throw ValidationException::withMessages(['attestation' => 'Seule une attestation valide peut être annulée.']);
            }
            $document = $this->archive->verifier($attestation, $acteur->id);
            $document->update([
                'status' => OfficialDocument::STATUS_REVOKED, 'valid_series_key' => null,
                'revoked_at' => now(), 'revoked_by' => $acteur->id, 'revocation_reason' => $motif,
            ]);
            $attestation->update(['statut' => 'annule']);
            $this->journal->record($document, 'revoked', $acteur->id, [], $motif, OfficialDocument::STATUS_VALID);
            $this->tracer($dossier, $acteur, $attestation, 'Attestation annulée', $motif);
        });
    }

    private function produire(int $id, string $type, User $acteur, ?int $remplace = null, ?string $motif = null): AttestationDiplome
    {
        Gate::forUser($acteur)->authorize('diplomes.issue');
        if (! isset(AttestationDiplome::TYPES[$type])) {
            throw ValidationException::withMessages(['type' => 'Sélectionnez un type d’attestation.']);
        }
        if ($remplace !== null) {
            $motif = $this->motif($motif);
        }

        return DB::transaction(function () use ($id, $type, $acteur, $remplace, $motif) {
            $dossier = DossierDiplome::lockForUpdate()->findOrFail($id);
            // Émission et annulation prennent d’abord le même verrou sur le dossier.
            // Un FOR UPDATE sur une attestation absente verrouillerait aussi la plage
            // d’insertion des autres dossiers lors des premières émissions InnoDB.
            $derniere = $dossier->attestations()->where('type', $type)->latest('id')->first();
            if ($derniere?->statut === 'valide' && (! $remplace || (int) $derniere->remplace_id === $remplace)) {
                return $derniere;
            }
            if ($derniere && ($derniere->statut !== 'annule' || $derniere->id !== $remplace)) {
                throw ValidationException::withMessages(['attestation' => 'Réémettez depuis la dernière attestation annulée.']);
            }
            if (! $derniere && $remplace) {
                abort(404);
            }
            if ($blocage = $dossier->blocage()) {
                throw ValidationException::withMessages(['dossier' => $blocage]);
            }

            $modele = $this->rendu->modelePublie($type);
            $date = now();
            $reference = $this->numerotation->reserver($modele, $type, $date->year);
            $jeton = bin2hex(random_bytes(32));
            $donnees = $dossier->donnees_approuvees;
            $donnees['date_emission'] = $date->format('d/m/Y');
            $pdf = $this->rendu->pdf($modele, $donnees, $reference, AttestationDiplome::urlVerification($jeton));

            if ($derniere) {
                $ancien = $this->archive->verifier($derniere, $acteur->id);
                if ((int) ($ancien->snapshot['etudiant_id'] ?? 0) !== (int) $dossier->etudiant_id) {
                    throw ValidationException::withMessages(['attestation' => 'Le bénéficiaire de l’attestation précédente est différent.']);
                }
                $ancien->update(['status' => OfficialDocument::STATUS_SUPERSEDED]);
                $derniere->update(['statut' => 'remplace']);
                $this->journal->record($ancien, 'superseded', $acteur->id, ['reference' => $reference], $motif, OfficialDocument::STATUS_REVOKED);
            }

            $nouvelle = $this->archive->conserver($dossier, $modele, $acteur, $reference, $jeton, $pdf, $donnees, $derniere, $motif);
            $this->tracer($dossier, $acteur, $nouvelle, $derniere ? 'Attestation réémise' : 'Attestation émise', $motif);

            return $nouvelle;
        }, 3);
    }

    private function motif(string $motif): string
    {
        return validator(['motif' => trim($motif)], ['motif' => 'required|string|min:5|max:1000'])->validate()['motif'];
    }

    private function tracer(DossierDiplome $dossier, User $acteur, AttestationDiplome $attestation, string $action, ?string $motif): void
    {
        $dossier->evenements()->create([
            'session_id' => $dossier->session_id, 'acteur_id' => $acteur->id, 'action' => $action,
            'details' => [
                'reference' => $attestation->reference, 'type' => $attestation->type,
                'modele_id' => $attestation->modele_id, 'remplace_id' => $attestation->remplace_id, 'motif' => $motif,
            ],
        ]);
    }
}
