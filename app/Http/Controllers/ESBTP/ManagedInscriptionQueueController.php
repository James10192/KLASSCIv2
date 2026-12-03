<?php

namespace App\Http\Controllers\ESBTP;

use App\Http\Controllers\Controller;
use App\Services\Admissions\InscriptionWorkflowSettings;
use App\Services\Admissions\ManagedInscriptionSequence;
use Illuminate\Http\Request;

final class ManagedInscriptionQueueController extends Controller
{
    public function __construct(
        private readonly ManagedInscriptionSequence $sequence,
        private readonly InscriptionWorkflowSettings $settings,
    ) {
    }

    public function index(Request $request)
    {
        abort_unless($this->settings->usesManagedWorkflow(), 404);

        $etapes = [
            ManagedInscriptionSequence::ETAPE_CAISSE => 'À encaisser',
            ManagedInscriptionSequence::ETAPE_PIECES => 'Pièces à contrôler',
            ManagedInscriptionSequence::ETAPE_SUITE => 'Activation, classe, finalisation',
            ManagedInscriptionSequence::ETAPE_TOUS => 'Tous les dossiers en cours',
        ];
        $etape = (string) $request->query('etape', $this->etapeParDefaut($request));
        if (! array_key_exists($etape, $etapes)) {
            $etape = ManagedInscriptionSequence::ETAPE_TOUS;
        }

        $filtres = $request->validate(['q' => ['nullable', 'string', 'max:150']]);
        $recherche = $filtres['q'] ?? '';
        $candidatures = $this->sequence->dossiers($etape, $recherche);
        $data = [
            'candidatures' => $candidatures,
            'recherche' => $recherche,
            'etape' => $etape,
            'etapes' => $etapes,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('esbtp.admissions.workflow.partials.queue-rows', $data)->render(),
                'next_page_url' => $candidatures->nextPageUrl(),
                'total' => $candidatures->total(),
                'etape' => $etape,
                'q' => $recherche,
            ]);
        }

        return view('esbtp.admissions.workflow.index', $data);
    }

    /** L'agent arrive sur ce qu'il peut traiter, sans réglage. */
    private function etapeParDefaut(Request $request): string
    {
        $user = $request->user();

        return match (true) {
            app(\App\Services\MobileMoneyPaymentGuard::class)->managedAdmissionOptions($user) !== [] && ! $user->can('pieces_dossier.suivre') => ManagedInscriptionSequence::ETAPE_CAISSE,
            $user->can('pieces_dossier.suivre') && ! $user->can('inscriptions.validate') => ManagedInscriptionSequence::ETAPE_PIECES,
            default => ManagedInscriptionSequence::ETAPE_TOUS,
        };
    }
}
