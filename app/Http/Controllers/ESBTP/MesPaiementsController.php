<?php

namespace App\Http\Controllers\ESBTP;

use App\Http\Controllers\Controller;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPInscription;
use App\Models\ESBTPFraisSubscription;
use App\Services\Finances\ResumeEtudiant;
use App\Models\ESBTPAnneeUniversitaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class MesPaiementsController extends Controller
{
    /**
     * Afficher la page "Mes Paiements" pour l'étudiant connecté
     */
    public function index(Request $request)
    {
        try {
            // 1. Récupérer l'étudiant connecté
            $user = Auth::user();
            $etudiant = ESBTPEtudiant::where('user_id', $user->id)->first();

            if (!$etudiant) {
                return redirect()->route('dashboard')->with('error', 'Aucun étudiant associé à ce compte.');
            }

            // 2. Récupérer l'année universitaire courante
            $anneeCourante = ESBTPAnneeUniversitaire::getCurrent();

            if (!$anneeCourante) {
                return view('etudiants.mes-paiements.index', [
                    'etudiant' => $etudiant,
                    'inscription' => null,
                    'anneeCourante' => null,
                    'paiements' => collect([]),
                    'kpiStats' => [
                        'totalFrais' => 0,
                        'totalPaye' => 0,
                        'resteDu' => 0,
                        'tauxPaiement' => 0,
                        'nombrePaiements' => 0,
                    ],
                ]);
            }

            // 3. Récupérer l'inscription de l'année courante avec relations
            $inscription = ESBTPInscription::where('etudiant_id', $etudiant->id)
                ->where('annee_universitaire_id', $anneeCourante->id)
                ->where('status', 'active')
                ->with(['classe.filiere', 'classe.niveauEtude', 'anneeUniversitaire'])
                ->first();

            if (!$inscription) {
                return view('etudiants.mes-paiements.index', [
                    'etudiant' => $etudiant,
                    'inscription' => null,
                    'anneeCourante' => $anneeCourante,
                    'paiements' => collect([]),
                    'kpiStats' => [
                        'totalFrais' => 0,
                        'totalPaye' => 0,
                        'resteDu' => 0,
                        'tauxPaiement' => 0,
                        'nombrePaiements' => 0,
                    ],
                ])->with('warning', 'Vous n\'avez pas d\'inscription active pour l\'année en cours. Veuillez contacter l\'administration.');
            }

            $resume = app(ResumeEtudiant::class)->pour($inscription);
            $inKindDeposited = ESBTPFraisSubscription::query()
                ->where('inscription_id', $inscription->id)
                ->where('is_active', true)
                ->where('satisfied_in_kind', true)
                ->with('fraisCategory')
                ->get();

            // 5. Récupérer tous les paiements de l'inscription courante
            $paiements = ESBTPPaiement::where('inscription_id', $inscription->id)
                ->with(['inscription.classe', 'inscription.anneeUniversitaire', 'validatedBy'])
                ->orderBy('created_at', 'desc')
                ->get();

            // 6. Préparer les stats KPI
            $kpiStats = [
                'totalFrais' => $resume['du'],
                'totalPaye' => $resume['paye'],
                'resteDu' => $resume['total'],
                'resteAnnuel' => $resume['courant'],
                'arrieres' => $resume['arrieres'],
                'credit' => $resume['credit'],
                'tauxPaiement' => $resume['taux'],
                'nombrePaiements' => $paiements->count(),
                'nombreValides' => $paiements->where('status', 'validé')->count(),
                'nombreEnAttente' => $paiements->where('status', 'en_attente')->count(),
                'nombreRejetes' => $paiements->where('status', 'rejeté')->count(),
            ];

            return view('etudiants.mes-paiements.index', compact(
                'etudiant',
                'paiements',
                'kpiStats',
                'inscription',
                'anneeCourante',
                'inKindDeposited'
            ));

        } catch (\Exception $e) {
            Log::error('Erreur mes-paiements.index: ' . $e->getMessage());
            return redirect()->route('dashboard')->with('error', 'Une erreur est survenue.');
        }
    }
}
