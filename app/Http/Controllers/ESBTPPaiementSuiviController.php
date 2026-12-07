<?php

namespace App\Http\Controllers;

use App\Models\ESBTPPaiement;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPInscription;
use App\Models\ESBTPAnneeUniversitaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use App\Services\FeeCalculationService;
use App\Services\PaymentStatsService;
use App\Services\FuzzyNameMatcher;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\QueryException;

class ESBTPPaiementSuiviController extends Controller
{
    /**
     * Constructeur du contrôleur.
     */
    public function __construct(private readonly PaymentStatsService $statsService)
    {
        $this->middleware('auth');
        $this->middleware('permission:paiements.view', ['only' => ['index', 'show', 'paiementsEtudiant']]);
        $this->middleware('permission:paiements.create', ['only' => ['create', 'store']]);
        $this->middleware('permission:paiements.edit', ['only' => ['edit', 'update']]);
        $this->middleware('permission:paiements.delete', ['only' => ['destroy']]);
        $this->middleware('permission:paiements.validate', ['only' => ['valider', 'rejeter', 'genererRecu']]);
    }


    /**
     * Affiche le suivi des paiements par catégorie de frais.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function suiviCategories(Request $request)
    {
        // Récupérer les paramètres de filtrage
        $filiereId = $request->input('filiere_id');
        $niveauId = $request->input('niveau_id');
        $anneeId = $request->input('annee_id');
        $categoryId = $request->input('category_id');

        // Récupérer les années universitaires pour le filtre
        $annees = ESBTPAnneeUniversitaire::orderBy('annee_debut', 'desc')->get();
        $filieres = \App\Models\ESBTPFiliere::where('is_active', true)->get();
        $niveaux = \App\Models\ESBTPNiveauEtude::where('is_active', true)->get();
        $categories = \App\Models\ESBTPFraisCategory::where('is_active', true)->get();

        // Année par défaut (année en cours)
        if (!$anneeId) {
            $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();
            $anneeId = $anneeEnCours ? $anneeEnCours->id : null;
        }

        // Construire la requête pour les inscriptions actives avec toutes les relations nécessaires
        $inscriptionsQuery = \App\Models\ESBTPInscription::with([
            'etudiant.user',
            'filiere',
            'niveauEtude',
            'anneeUniversitaire'
        ])->whereIn('status', ['active', 'en_attente', 'validée']);

        // Appliquer les filtres
        if ($anneeId) {
            $inscriptionsQuery->where('annee_universitaire_id', $anneeId);
        }
        if ($filiereId) {
            $inscriptionsQuery->where('filiere_id', $filiereId);
        }
        if ($niveauId) {
            $inscriptionsQuery->where('niveau_id', $niveauId);
        }

        $inscriptions = $inscriptionsQuery->get();

        // OPTIMISATION: Pré-charger toutes les données nécessaires en une seule fois
        $inscriptionIds = $inscriptions->pluck('id')->toArray();

        // Pré-charger toutes les configurations de frais
        $configurations = collect();
        if (!empty($inscriptions)) {
            $configurations = \App\Models\ESBTPFraisConfiguration::where('is_active', true)
                ->whereIn('frais_category_id', $categories->pluck('id'))
                ->get()
                ->groupBy(function($config) {
                    return $config->frais_category_id . '_' . $config->filiere_id . '_' . $config->niveau_id;
                });
        }

        // Pré-charger toutes les souscriptions
        $subscriptions = collect();
        if (!empty($inscriptionIds)) {
            $subscriptions = \App\Models\ESBTPFraisSubscription::where('is_active', true)
                ->whereIn('inscription_id', $inscriptionIds)
                ->get()
                ->groupBy('inscription_id');
        }

        // Pré-charger tous les paiements validés
        // Allocation-aware : un versement reparti compte pour chacun des frais
        // qu'il a couverts, et seulement a hauteur de sa part.
        ['paye' => $payeParFrais, 'versements' => $paiements, 'prises_en_charge' => $prisesEnCharge] = $this->statsService->preparerPaiements($inscriptionIds);

        // Si une catégorie spécifique est sélectionnée, analyser en détail
        $detailsCategorie = null;
        if ($categoryId) {
            $category = \App\Models\ESBTPFraisCategory::find($categoryId);
            if ($category) {
                $detailsCategorie = $this->analyserCategorieDetailleOptimisee($category, $inscriptions, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);
            }
        }

        // Statistiques globales par catégorie - version optimisée
        $statistiquesCategories = $this->calculerStatistiquesCategoriesOptimisees($inscriptions, $categories, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);

        // Vue d'ensemble des étudiants par statut de paiement - version optimisée
        // Si un filtre par catégorie est appliqué, les KPIs doivent refléter seulement cette catégorie
        $categoriesForKPI = $categoryId ? $categories->where('id', $categoryId) : $categories;
        $vueEnsemble = $this->calculerVueEnsembleOptimisee($inscriptions, $categoriesForKPI, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);

        return view('esbtp.paiements.suivi-categories', compact(
            'inscriptions',
            'annees',
            'filieres',
            'niveaux',
            'categories',
            'statistiquesCategories',
            'vueEnsemble',
            'detailsCategorie',
            'anneeId',
            'filiereId',
            'niveauId',
            'categoryId'
        ));
    }


    /**
     * Rafraîchir les données de suivi par catégorie via AJAX
     */
    public function suiviCategoriesRefresh(Request $request)
    {
        // Si accès direct (non-AJAX), rediriger vers la page principale avec les mêmes filtres
        if (!$request->ajax() && !$request->wantsJson()) {
            return redirect()->route('esbtp.paiements.suivi-categories', $request->query());
        }

        // Récupérer les paramètres de filtrage
        $filiereId = $request->input('filiere_id');
        $niveauId = $request->input('niveau_id');
        $anneeId = $request->input('annee_id');
        $categoryId = $request->input('category_id');

        // Récupérer les données nécessaires pour les filtres
        $categories = \App\Models\ESBTPFraisCategory::where('is_active', true)->get();

        // Année par défaut (année en cours)
        if (!$anneeId) {
            $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();
            $anneeId = $anneeEnCours ? $anneeEnCours->id : null;
        }

        // Construire la requête pour les inscriptions actives avec toutes les relations nécessaires
        $inscriptionsQuery = \App\Models\ESBTPInscription::with([
            'etudiant.user',
            'filiere',
            'niveauEtude',
            'anneeUniversitaire'
        ])->whereIn('status', ['active', 'en_attente', 'validée']);

        // Appliquer les filtres
        if ($anneeId) {
            $inscriptionsQuery->where('annee_universitaire_id', $anneeId);
        }
        if ($filiereId) {
            $inscriptionsQuery->where('filiere_id', $filiereId);
        }
        if ($niveauId) {
            $inscriptionsQuery->where('niveau_id', $niveauId);
        }

        $inscriptions = $inscriptionsQuery->get();

        // OPTIMISATION: Pré-charger toutes les données nécessaires en une seule fois
        $inscriptionIds = $inscriptions->pluck('id')->toArray();

        // Pré-charger toutes les configurations de frais
        $configurations = collect();
        if (!empty($inscriptions)) {
            $configurations = \App\Models\ESBTPFraisConfiguration::where('is_active', true)
                ->whereIn('frais_category_id', $categories->pluck('id'))
                ->get()
                ->groupBy(function($config) {
                    return $config->frais_category_id . '_' . $config->filiere_id . '_' . $config->niveau_id;
                });
        }

        // Pré-charger toutes les souscriptions
        $subscriptions = collect();
        if (!empty($inscriptionIds)) {
            $subscriptions = \App\Models\ESBTPFraisSubscription::where('is_active', true)
                ->whereIn('inscription_id', $inscriptionIds)
                ->get()
                ->groupBy('inscription_id');
        }

        // Pré-charger tous les paiements validés
        // Allocation-aware : un versement reparti compte pour chacun des frais
        // qu'il a couverts, et seulement a hauteur de sa part.
        ['paye' => $payeParFrais, 'versements' => $paiements, 'prises_en_charge' => $prisesEnCharge] = $this->statsService->preparerPaiements($inscriptionIds);

        // Si une catégorie spécifique est sélectionnée, analyser en détail
        $detailsCategorie = null;
        if ($categoryId) {
            $category = $categories->firstWhere('id', $categoryId);
            if ($category) {
                $detailsCategorie = $this->analyserCategorieDetailleOptimisee($category, $inscriptions, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);
            }
        }

        // Statistiques globales par catégorie - version optimisée
        $statistiquesCategories = $this->calculerStatistiquesCategoriesOptimisees($inscriptions, $categories, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);

        // Vue d'ensemble des étudiants par statut de paiement - version optimisée
        // Si un filtre par catégorie est appliqué, les KPIs doivent refléter seulement cette catégorie
        $categoriesForKPI = $categoryId ? $categories->where('id', $categoryId) : $categories;
        $vueEnsemble = $this->calculerVueEnsembleOptimisee($inscriptions, $categoriesForKPI, $configurations, $subscriptions, $paiements, $payeParFrais, $prisesEnCharge);

        // Retourner JSON avec les partiels rendus
        return response()->json([
            'metrics' => view('esbtp.paiements.partials.suivi-metrics', compact('vueEnsemble'))->render(),
            'content' => view('esbtp.paiements.partials.suivi-content', compact(
                'vueEnsemble',
                'statistiquesCategories',
                'detailsCategorie',
                'categoryId'
            ))->render(),
            'url' => $request->fullUrl(),
            'last_updated_at' => now()->toIso8601String(),
        ]);
    }


    /**
     * Calculer les statistiques par catégorie
     */
    private function calculerStatistiquesCategories($inscriptions)
    {
        $categories = \App\Models\ESBTPFraisCategory::where('is_active', true)->get();
        $statistiques = [];

        foreach ($categories as $category) {
            $stats = [
                'category' => $category,
                'total_etudiants' => $inscriptions->count(),
                'etudiants_concernes' => 0, // Nouveaux: étudiants concernés par ce frais
                'etudiants_a_jour' => 0,
                'etudiants_en_retard' => 0,
                'etudiants_non_payes' => 0,
                'montant_total_attendu' => 0,
                'montant_total_recu' => 0,
                'taux_recouvrement' => 0,
                'prises_en_charge' => [],
            ];

            foreach ($inscriptions as $inscription) {
                $montantAttendu = \App\Services\FeeCalculationService::getMontantAttendu($category, $inscription);
                $estConcerne = $montantAttendu > 0;

                if ($estConcerne) {
                    $stats['etudiants_concernes']++;
                    $stats['montant_total_attendu'] += $montantAttendu;

                    // Paiements de l'étudiant pour cette catégorie
                    $montantPaye = ESBTPPaiement::netPaidForInscription((int) $inscription->id, (int) $category->id);

                    $stats['montant_total_recu'] += $montantPaye;

                    // Catégorisation
                    if ($montantPaye >= $montantAttendu) {
                        $stats['etudiants_a_jour']++;
                    } elseif ($montantPaye > 0) {
                        $stats['etudiants_en_retard']++;
                    } else {
                        $stats['etudiants_non_payes']++;
                    }
                }
            }

            // Calcul du taux de recouvrement basé sur les montants attendus réels
            $stats['taux_recouvrement'] = $stats['montant_total_attendu'] > 0 
                ? round(($stats['montant_total_recu'] / $stats['montant_total_attendu']) * 100, 1) 
                : 0;

            $statistiques[] = $stats;
        }

        return collect($statistiques);
    }

    // getMontantAttendu() and buildConfigKey() extracted to FeeCalculationService

    /**
     * Version optimisée : utilise les données pré-chargées au lieu de requêtes N+1
     */
    private function calculerStatistiquesCategoriesOptimisees($inscriptions, $categories, $configurations, $subscriptions, $paiements, array $payeParFrais = [], array $prisesEnCharge = [])
    {
        $statistiques = [];

        foreach ($categories as $category) {
            $stats = [
                'category' => $category,
                'total_etudiants' => $inscriptions->count(),
                'etudiants_concernes' => 0,
                'etudiants_a_jour' => 0,
                'etudiants_en_retard' => 0,
                'etudiants_non_payes' => 0,
                'montant_total_attendu' => 0,
                'montant_total_recu' => 0,
                'taux_recouvrement' => 0,
                'prises_en_charge' => [],
            ];

            foreach ($inscriptions as $inscription) {
                $montantAttendu = FeeCalculationService::getMontantAttendu($category, $inscription, $configurations, $subscriptions);

                if ($montantAttendu > 0) {
                    $stats['etudiants_concernes']++;
                    $stats['montant_total_attendu'] += $montantAttendu;

                    $paiementKey = $inscription->id . '_' . $category->id;
                    // Le montant vient de la regle unique (MontantsParFrais), pas d'une
            // somme des versements affiches : un versement reparti n'a laisse
            // sur ce frais que sa part.
            $montantPaye = (float) ($payeParFrais[$inscription->id][$category->id] ?? 0);
                    $stats['montant_total_recu'] += $montantPaye;
                    foreach ($prisesEnCharge[$inscription->id][$category->id] ?? [] as $mode => $montant) {
                        $stats['prises_en_charge'][$mode] = ($stats['prises_en_charge'][$mode] ?? 0.0) + $montant;
                    }

                    if ($montantPaye >= $montantAttendu) {
                        $stats['etudiants_a_jour']++;
                    } elseif ($montantPaye > 0) {
                        $stats['etudiants_en_retard']++;
                    } else {
                        $stats['etudiants_non_payes']++;
                    }
                }
            }

            $stats['taux_recouvrement'] = $stats['montant_total_attendu'] > 0
                ? round(($stats['montant_total_recu'] / $stats['montant_total_attendu']) * 100, 1)
                : 0;

            $statistiques[] = $stats;
        }

        return collect($statistiques);
    }

    /**
     * Vue d'ensemble optimisée : KPIs globaux depuis données pré-chargées
     */
    private function calculerVueEnsembleOptimisee($inscriptions, $categories, $configurations, $subscriptions, $paiements, array $payeParFrais = [], array $prisesEnCharge = [])
    {
        $enRegle = 0;
        $enRetard = 0;
        $nonPayes = 0;
        $montantTotalAttendu = 0;
        $montantTotalRecu = 0;
        $totalPrisesEnCharge = [];

        foreach ($inscriptions as $inscription) {
            $totalDu = 0;
            $totalPaye = 0;

            foreach ($categories as $category) {
                $montantAttendu = FeeCalculationService::getMontantAttendu($category, $inscription, $configurations, $subscriptions);

                if ($montantAttendu > 0) {
                    $totalDu += $montantAttendu;
                    $totalPaye += (float) ($payeParFrais[$inscription->id][$category->id] ?? 0);
                    foreach ($prisesEnCharge[$inscription->id][$category->id] ?? [] as $mode => $montant) {
                        $totalPrisesEnCharge[$mode] = ($totalPrisesEnCharge[$mode] ?? 0.0) + $montant;
                    }
                }
            }

            $montantTotalAttendu += $totalDu;
            $montantTotalRecu += $totalPaye;

            if ($totalDu <= 0 || $totalPaye >= $totalDu) {
                $enRegle++;
            } elseif ($totalPaye > 0) {
                $enRetard++;
            } else {
                $nonPayes++;
            }
        }

        return [
            'etudiants_en_regle' => $enRegle,
            'etudiants_en_retard' => $enRetard,
            'etudiants_non_payes' => $nonPayes,
            'montant_total_attendu' => $montantTotalAttendu,
            'montant_total_recu' => $montantTotalRecu,
            'prises_en_charge' => $totalPrisesEnCharge,
            'taux_recouvrement_global' => $montantTotalAttendu > 0
                ? round(($montantTotalRecu / $montantTotalAttendu) * 100, 1)
                : 0,
        ];
    }

    /**
     * Analyse détaillée d'une catégorie optimisée : listes d'étudiants par statut
     */
    private function analyserCategorieDetailleOptimisee($category, $inscriptions, $configurations, $subscriptions, $paiements, array $payeParFrais = [], array $prisesEnCharge = [])
    {
        $aJour = collect();
        $enRetard = collect();
        $nonPayes = collect();
        $montantTotalAttendu = 0;
        $montantTotalRecu = 0;
        $totalPrisesEnCharge = [];

        foreach ($inscriptions as $inscription) {
            $montantAttendu = FeeCalculationService::getMontantAttendu($category, $inscription, $configurations, $subscriptions);

            if ($montantAttendu <= 0) continue;

            $paiementKey = $inscription->id . '_' . $category->id;
            // Le montant vient de la regle unique (MontantsParFrais), pas d'une
            // somme des versements affiches : un versement reparti n'a laisse
            // sur ce frais que sa part.
            $montantPaye = (float) ($payeParFrais[$inscription->id][$category->id] ?? 0);
            $montantTotalAttendu += $montantAttendu;
            $montantTotalRecu += $montantPaye;
            foreach ($prisesEnCharge[$inscription->id][$category->id] ?? [] as $mode => $montant) {
                $totalPrisesEnCharge[$mode] = ($totalPrisesEnCharge[$mode] ?? 0.0) + $montant;
            }

            $row = (object) [
                'inscription' => $inscription,
                'montant_attendu' => $montantAttendu,
                'montant_paye' => $montantPaye,
                'reste' => max(0, $montantAttendu - $montantPaye),
            ];

            if ($montantPaye >= $montantAttendu) {
                $aJour->push($row);
            } elseif ($montantPaye > 0) {
                $enRetard->push($row);
            } else {
                $nonPayes->push($row);
            }
        }

        return [
            'category' => $category,
            'etudiants_a_jour' => $aJour,
            'etudiants_en_retard' => $enRetard,
            'etudiants_non_payes' => $nonPayes,
            'montant_total_attendu' => $montantTotalAttendu,
            'montant_total_recu' => $montantTotalRecu,
            'prises_en_charge' => $totalPrisesEnCharge,
        ];
    }

}
