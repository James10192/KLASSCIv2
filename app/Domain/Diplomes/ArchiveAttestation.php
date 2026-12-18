<?php

namespace App\Domain\Diplomes;

use App\Domain\OfficialDocuments\Models\OfficialDocument;
use App\Domain\OfficialDocuments\Services\OfficialDocumentEventRecorder;
use App\Domain\OfficialDocuments\Services\OfficialDocumentIntegrityException;
use App\Domain\OfficialDocuments\Services\OfficialDocumentSnapshotIntegrity;
use App\Domain\OfficialDocuments\Services\OfficialDocumentStorage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ArchiveAttestation
{
    public function __construct(
        private OfficialDocumentStorage $stockage,
        private OfficialDocumentSnapshotIntegrity $integrite,
        private OfficialDocumentEventRecorder $journal,
    ) {}

    public function conserver(
        DossierDiplome $dossier,
        ModeleDiplome $modele,
        User $acteur,
        string $reference,
        string $jeton,
        string $pdf,
        array $donnees,
        ?AttestationDiplome $ancienne,
        ?string $motif,
    ): AttestationDiplome {
        $type = $modele->type;
        $serie = 'diplomes:'.ModeleDiplome::instance().':'.$dossier->id.':'.$type;
        $version = ($ancienne?->document->version ?? 0) + 1;
        $empreinte = hash('sha256', $jeton);
        $snapshot = [
            'document' => compact('reference', 'version', 'type', 'empreinte'),
            'dossier_id' => $dossier->id,
            'etudiant_id' => $dossier->etudiant_id,
            'approbateur' => $dossier->approved_by,
            'approbation' => $dossier->approved_at->toIso8601String(),
            'donnees' => $donnees,
            'modele_id' => $modele->id,
            'etablissement' => $modele->configuration['etablissement'],
            'instance' => ModeleDiplome::instance(),
        ];

        // Ne jamais utiliser la référence personnalisée comme nom de fichier.
        $chemin = $this->stockage->storePdf($serie, $version, bin2hex(random_bytes(16)), $pdf);
        DB::afterRollBack(fn () => $this->stockage->delete($chemin));
        $checksum = hash('sha256', $pdf);
        if (! str_starts_with($pdf, '%PDF-') || ! hash_equals($checksum, $this->stockage->checksum($chemin))) {
            throw ValidationException::withMessages(['archive' => 'Le PDF n’a pas pu être archivé intégralement. Vérifiez le stockage privé.']);
        }

        $document = OfficialDocument::create([
            'source_type' => DossierDiplome::class, 'source_id' => $dossier->id,
            'document_type' => 'attestation_'.$type, 'series_key' => $serie,
            'version' => $version, 'reference' => $reference,
            'status' => OfficialDocument::STATUS_VALID, 'valid_series_key' => $serie,
            'disk' => OfficialDocumentStorage::DISK, 'path' => $chemin,
            'original_name' => 'attestation-'.$type.'-'.$dossier->id.'-v'.$version.'.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => strlen($pdf),
            'checksum_sha256' => $checksum, 'snapshot' => $snapshot,
            'snapshot_sha256' => hash('sha256', $this->integrite->canonicalJson($snapshot)),
            'template_version' => $modele->version, 'rules_version' => 'diplomes-1',
            'issued_by' => $acteur->id, 'issued_at' => now(),
            'supersedes_document_id' => $ancienne?->document_id,
        ]);
        $attestation = AttestationDiplome::create([
            'document_id' => $document->id, 'dossier_id' => $dossier->id, 'modele_id' => $modele->id,
            'remplace_id' => $ancienne?->id, 'type' => $type, 'reference' => $reference,
            'empreinte_qr' => $empreinte, 'jeton_qr' => $jeton, 'statut' => 'valide',
        ]);
        $this->journal->record($document, 'issued', $acteur->id, ['remplace' => $ancienne?->reference], $motif);

        return $attestation->setRelation('document', $document);
    }

    /** Vérifier les données avant toute restitution, même pour un ancien QR. */
    public function verifier(AttestationDiplome $attestation, ?int $acteur = null): OfficialDocument
    {
        $document = $attestation->document;
        $this->integrite->assert($document, false, $acteur);
        $snapshot = $document->snapshot;
        $statut = match ($attestation->statut) {
            'valide' => OfficialDocument::STATUS_VALID,
            'annule' => OfficialDocument::STATUS_REVOKED,
            'remplace' => OfficialDocument::STATUS_SUPERSEDED,
            default => null,
        };
        if ($document->status !== $statut || $document->reference !== $attestation->reference
            || ($snapshot['instance'] ?? null) !== ModeleDiplome::instance()
            || ($snapshot['document']['empreinte'] ?? null) !== $attestation->empreinte_qr
            || ($snapshot['document']['type'] ?? null) !== $attestation->type
            || (int) $snapshot['dossier_id'] !== (int) $attestation->dossier_id
            || (int) $snapshot['modele_id'] !== (int) $attestation->modele_id) {
            $this->echec($document, $acteur);
        }

        return $document;
    }

    public function original(OfficialDocument $document, ?int $acteur = null): string
    {
        try {
            $contenu = $this->stockage->contents($document->path);
        } catch (\Throwable) {
            $this->echec($document, $acteur);
        }
        if (! $document->isAccessible() || ! hash_equals($document->checksum_sha256, hash('sha256', $contenu))) {
            $this->echec($document, $acteur);
        }

        return $contenu;
    }

    private function echec(OfficialDocument $document, ?int $acteur): never
    {
        $this->journal->record($document, 'integrity_failed', $acteur);
        throw new OfficialDocumentIntegrityException($document->id, $document->reference);
    }
}
