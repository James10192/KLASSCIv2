<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\ArchiveAttestation;
use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\OfficialDocuments\Services\OfficialDocumentEventRecorder;
use App\Domain\OfficialDocuments\Services\OfficialDocumentIntegrityException;
use Illuminate\Http\Response;

final class VerificationAttestationController
{
    public function __invoke(string $jeton, ArchiveAttestation $archive, OfficialDocumentEventRecorder $journal): Response
    {
        $attestation = AttestationDiplome::where('empreinte_qr', hash('sha256', $jeton))->first();
        $resultat = null;
        if ($attestation) {
            try {
                $document = $archive->verifier($attestation);
                if ($attestation->statut === 'valide') {
                    $archive->original($document);
                }
                $journal->record($document, 'verified');
                // Projection publique explicite. Ni le dossier ni le modèle complet ne passent à la vue.
                $resultat = [
                    'statut' => $attestation->statut,
                    'fictif' => \App\Domain\Diplomes\SimulationCev::fictif($document->snapshot['donnees'] ?? []),
                    'etablissement' => $document->snapshot['etablissement'],
                    'type' => AttestationDiplome::TYPES[$attestation->type],
                    'reference' => $attestation->reference,
                    'date' => $document->issued_at->format('d/m/Y'),
                ];
            } catch (OfficialDocumentIntegrityException) {
                // Le contrôle d'intégrité est déjà journalisé par le service.
            }
        }

        return response()->view('diplomes.emission.verification', compact('resultat') + ($resultat ? \App\Domain\Diplomes\IdentiteCev::parametres() : []), $resultat ? 200 : 404, [
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        ]);
    }
}
