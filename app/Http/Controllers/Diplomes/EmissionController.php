<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\ArchiveAttestation;
use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\EmissionDiplomeService;
use App\Domain\Diplomes\RenduDiplome;
use App\Domain\OfficialDocuments\Services\OfficialDocumentEventRecorder;
use App\Domain\OfficialDocuments\Services\OfficialDocumentIntegrityException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EmissionController
{
    public function emettre(Request $request, DossierDiplome $dossier, string $type, EmissionDiplomeService $service): Response
    {
        $attestation = $service->emettre($dossier, $type, $request->user());

        return $this->retour($request, $dossier, 'Original disponible sous la référence '.$attestation->reference.'.');
    }

    public function annuler(Request $request, AttestationDiplome $attestation, EmissionDiplomeService $service): Response
    {
        $service->annuler($attestation, $request->user(), $request->validate(['motif' => 'required|string'])['motif']);

        return $this->retour($request, $attestation->dossier, 'Attestation annulée. Le QR indique désormais son annulation.');
    }

    public function reemettre(Request $request, AttestationDiplome $attestation, EmissionDiplomeService $service): Response
    {
        $nouvelle = $service->reemettre($attestation, $request->user(), $request->validate(['motif' => 'required|string'])['motif']);

        return $this->retour($request, $attestation->dossier, 'Attestation réémise sous la référence '.$nouvelle->reference.'.');
    }

    public function apercu(DossierDiplome $dossier, string $type, RenduDiplome $rendu): Response
    {
        $modele = $rendu->modelePublie($type);
        $donnees = $dossier->donnees_approuvees ?? $dossier->donnees();
        $donnees['date_emission'] = now()->format('d/m/Y');

        return $this->pdf($rendu->pdf($modele, $donnees, 'BROUILLON', ''), 'brouillon.pdf', true);
    }

    public function telecharger(Request $request, AttestationDiplome $attestation, ArchiveAttestation $archive, OfficialDocumentEventRecorder $journal): Response
    {
        $acteur = $request->user();
        $personnel = $acteur->can('diplomes.view');
        if (! $personnel) {
            abort_unless($acteur->can('diplomes.request_own') && $attestation->dossier->etudiant()->where('user_id', $acteur->id)->exists(), 403);
        }
        abort_unless($attestation->statut === 'valide', 409, 'Cette attestation a été annulée ou remplacée.');
        try {
            $document = $archive->verifier($attestation, $acteur->id);
            if (! $personnel) {
                abort_unless((int) $document->snapshot['etudiant_id'] === (int) $attestation->dossier->etudiant_id, 403);
            }
            $octets = $archive->original($document, $acteur->id);
        } catch (OfficialDocumentIntegrityException) {
            abort(409, 'L’original ne peut pas être vérifié. Contactez la scolarité.');
        }
        $journal->record($document, 'downloaded', $acteur->id);

        return $this->pdf($octets, $document->original_name, false);
    }

    private function retour(Request $request, DossierDiplome $dossier, string $message): Response
    {
        if (! $request->expectsJson()) {
            return redirect()->route('esbtp.diplomes.show', $dossier)->with('success', $message);
        }

        return response()->json([
            'message' => $message,
            'html' => view('diplomes.emission.actions', ['dossier' => $dossier, 'blocage' => $dossier->blocage()])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function pdf(string $octets, string $nom, bool $inline): Response
    {
        return response($octets, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$nom.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
