<?php

namespace App\Http\Controllers;

use App\Domain\Notes\ChangementDeStatut;
use App\Domain\Notes\MoyennesLaissees;
use App\Domain\Notes\RecalculApresDeplacement;
use App\Domain\Notes\SuppressionDEvaluation;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Domain\Evaluations\ReglesCreationEvaluation;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPMatiereCoefficient;
use App\Models\ESBTPMatiereFilierNiveau;
use App\Models\ESBTPNote;
use App\Models\Setting;
use App\Models\User;
use App\Support\ListeInfinie;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ESBTPEvaluationController extends Controller
{
    /**
     * Affiche la liste des évaluations.
     *
     * @return Response
     */
    public function index(Request $request)
    {
        $anneeUniversitaire = $this->anneeDemandeeOuCourante($request);
        $anneeAcademique = $anneeUniversitaire ? $anneeUniversitaire->name : date('Y').'-'.(date('Y') + 1);
        $anneesUniversitaires = ESBTPAnneeUniversitaire::orderByDesc('id')->get();

        $query = ESBTPEvaluation::with(['classe', 'matiere', 'createdBy'])
            ->withCount('notes')
            ->orderBy('date_evaluation', 'desc')
            // Departage stable : la liste se charge par tranches, deux
            // evaluations du meme jour ne doivent pas changer de place entre
            // deux tranches.
            ->orderBy('id', 'desc');

        if ($anneeUniversitaire) {
            $query->where('annee_universitaire_id', $anneeUniversitaire->id);
        }

        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($subQuery) use ($search) {
                $subQuery->where('titre', 'like', '%'.$search.'%')
                    ->orWhereHas('classe', function ($classeQuery) use ($search) {
                        $classeQuery->where('name', 'like', '%'.$search.'%');
                    })
                    ->orWhereHas('matiere', function ($matiereQuery) use ($search) {
                        $matiereQuery->where('name', 'like', '%'.$search.'%');
                    });
            });
        }

        // Filtres
        if ($request->filled('classe_id')) {
            $query->where('classe_id', $request->input('classe_id'));
        }

        if ($request->filled('matiere_id')) {
            $query->where('matiere_id', $request->input('matiere_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('date_debut')) {
            $query->where('date_evaluation', '>=', $request->input('date_debut'));
        }

        if ($request->filled('date_fin')) {
            $query->where('date_evaluation', '<=', $request->input('date_fin'));
        }

        // Paginer les résultats
        $perPage = min(100, max(1, (int) $request->input('per_page', 15)));
        $evaluations = $query->paginate($perPage)->appends($request->query());

        // Synchroniser les statuts automatiques pour les évaluations visibles
        $evaluations->each(function (ESBTPEvaluation $evaluation) {
            $evaluation->syncAutomaticStatus();
            $evaluation->loadMissing(['classe', 'matiere', 'createdBy']);
        });

        // La suite de la liste : ses lignes seules, avant les compteurs.
        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse(
                $evaluations,
                fn ($evaluation) => view('esbtp.evaluations.partials.evaluation-row', compact('evaluation'))->render(),
            );
        }

        $statsQuery = ESBTPEvaluation::query();
        if ($anneeUniversitaire) {
            $statsQuery->where('annee_universitaire_id', $anneeUniversitaire->id);
        }

        $totalEvaluations = (clone $statsQuery)->count();
        $evaluationsPubliees = (clone $statsQuery)->where('is_published', true)->count();
        $examens = (clone $statsQuery)->where('type', 'examen')->count();
        $devoirs = (clone $statsQuery)->where('type', 'devoir')->count();

        // Récupération des classes pour le filtre
        $classes = ESBTPClasse::where('is_active', true)->orderBy('name')->get();

        // Récupération des matières pour le filtre
        $matieres = ESBTPMatiere::whereNull('unite_enseignement_id') // BTS only : exclure les ECUE LMD
            ->orderBy('name')->get();

        // Récupération des types d'évaluation pour le filtre
        $types = ESBTPEvaluation::select('type')->distinct()->pluck('type');

        $filters = [
            'classe_id' => $request->input('classe_id'),
            'matiere_id' => $request->input('matiere_id'),
            'type' => $request->input('type'),
            'search' => $search,
            'date_debut' => $request->input('date_debut'),
            'date_fin' => $request->input('date_fin'),
            'per_page' => $perPage,
            'annee_universitaire_id' => $anneeUniversitaire?->id,
        ];

        $summary = [
            'counts' => [
                'total' => $totalEvaluations,
                'published' => $evaluationsPubliees,
                'examens' => $examens,
                'devoirs' => $devoirs,
                'filtered' => $evaluations->total(),
            ],
            'pagination' => [
                'first_item' => $evaluations->firstItem(),
                'last_item' => $evaluations->lastItem(),
                'total' => $evaluations->total(),
            ],
        ];

        // Pour les rôles non-enseignants, récupérer les évaluations pour la gestion des liens externes
        $evaluationsForExternalLinks = collect();
        $currentUser = \Auth::user();
        if (! $currentUser->hasAnyPermission(['identity.teach', 'identity.student'])) {
            $evaluationsForExternalLinks = ESBTPEvaluation::with(['classe', 'matiere'])
                ->when($anneeUniversitaire, fn ($q) => $q->where('annee_universitaire_id', $anneeUniversitaire->id))
                ->where('is_published', true)
                ->whereDoesntHave('notes')
                ->whereNull('enseignant_id') // Sans enseignant assigné
                ->where(function ($query) {
                    $query->whereNull('token_saisie_externe') // Pas de token généré
                        ->orWhere('token_expire_at', '<', now()); // Token expiré
                })
                ->orderBy('date_evaluation', 'desc')
                ->get();
        }

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => view('esbtp.evaluations.partials.results', [
                    'evaluations' => $evaluations,
                ])->render(),
                'summary' => $summary,
                'rows_html' => $evaluations->getCollection()->map(fn ($evaluation) => view('esbtp.evaluations.partials.evaluation-row', compact('evaluation'))->render())->implode(''),
                'pagination' => [
                    'current_page' => $evaluations->currentPage(),
                    'next_page' => $evaluations->hasMorePages() ? $evaluations->currentPage() + 1 : null,
                    'has_more' => $evaluations->hasMorePages(),
                ],
                'url' => $request->fullUrl(),
            ]);
        }

        return view('esbtp.evaluations.index', compact(
            'evaluations',
            'classes',
            'matieres',
            'types',
            'totalEvaluations',
            'evaluationsPubliees',
            'examens',
            'devoirs',
            'evaluationsForExternalLinks',
            'anneeAcademique',
            'anneeUniversitaire',
            'anneesUniversitaires',
            'filters',
            'summary'
        ));
    }

    /**
     * Rafraîchit la ligne d'une évaluation pour un rendu AJAX.
     */
    public function refreshRow(ESBTPEvaluation $evaluation)
    {
        try {
            $evaluation->load(['classe', 'matiere', 'createdBy'])
                ->loadCount('notes');
            $evaluation->syncAutomaticStatus();

            return response()->json([
                'success' => true,
                'html' => view('esbtp.evaluations.partials.evaluation-row', [
                    'evaluation' => $evaluation,
                ])->render(),
            ]);
        } catch (\Throwable $throwable) {
            \Log::error('Erreur lors du rafraîchissement de l\'évaluation', [
                'evaluation_id' => $evaluation->id,
                'error' => $throwable->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Impossible de rafraîchir l\'évaluation demandée.',
            ], 500);
        }
    }

    /**
     * Annule une évaluation (statut -> annulé, dépublication).
     */
    public function cancel(Request $request, ESBTPEvaluation $evaluation)
    {
        if ($evaluation->status === ESBTPEvaluation::STATUS_CANCELLED) {
            return $this->evaluationActionResponse(
                $request,
                $evaluation,
                'Cette évaluation est déjà annulée.',
                'cancel'
            );
        }

        try {
            $suite = ChangementDeStatut::annuler($evaluation, Auth::user());
        } catch (\Exception $e) {
            return $this->erreurChangementStatut($request, $evaluation, $e);
        }

        return $this->evaluationActionResponse($request, $evaluation, 'Évaluation annulée avec succès.', 'cancel', suite: $suite);
    }

    /**
     * Réactive une évaluation annulée.
     */
    public function restore(Request $request, ESBTPEvaluation $evaluation)
    {
        try {
            $suite = ChangementDeStatut::reactiver($evaluation, $request->boolean('publish', true), Auth::user());
        } catch (\Exception $e) {
            return $this->erreurChangementStatut($request, $evaluation, $e);
        }

        return $this->evaluationActionResponse($request, $evaluation, 'Évaluation réactivée avec succès.', 'restore', suite: $suite);
    }

    private function erreurChangementStatut(Request $request, ESBTPEvaluation $evaluation, \Exception $e)
    {
        $conflit = $e instanceof \DomainException
            || ($e instanceof \Illuminate\Database\QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true));
        $message = $conflit ? 'L’évaluation ou un dossier a changé. Actualisez avant de réessayer.' : 'Erreur lors de la mise à jour du statut.';
        if (! $conflit) {
            Log::error('Changement de statut evaluation en echec', ['evaluation_id' => $evaluation->id, 'exception' => $e]);
        }

        return $request->wantsJson()
            ? response()->json(['success' => false, 'message' => $message], $conflit ? 409 : 500)
            : back()->with('error', $message);
    }

    /**
     * Génère une réponse adaptée (JSON ou redirect) après une action sur l'évaluation.
     */
    protected function evaluationActionResponse(Request $request, ESBTPEvaluation $evaluation, string $message, string $action = 'update', int $status = 200, array $suite = [])
    {
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'warning' => $suite['avertissement'] ?? null,
                'warning_links' => $suite['liens'] ?? [],
                'action' => $action,
                'evaluation_id' => $evaluation->id,
            ], $status);
        }

        return redirect()->route('esbtp.evaluations.index', ['annee_universitaire_id' => $evaluation->annee_universitaire_id])
            ->with('success', $message)->with('warning', $suite['avertissement'] ?? null);
    }

    /**
     * Affiche le formulaire de création d'une évaluation.
     *
     * @return Response
     */
    /**
     * Vrai pour qui enseigne sans piloter. Gate::before donne identity.teach a un
     * super administrateur : can() seul le prenait pour un enseignant.
     */
    private function estEnseignantSansCoordination(?User $user): bool
    {
        return $user !== null && $user->can('identity.teach') && ! $user->can('identity.coordinate');
    }

    public function create(Request $request)
    {
        // Get the matiere_id and classe_id from the request
        $matiere_id = $request->input('matiere_id');
        $classe_id = $request->input('classe_id');

        $anneeUniversitaire = $this->anneeDemandeeOuCourante($request);
        $classes = ESBTPClasse::where('is_active', true)->orderBy('name')->get();
        // Ce formulaire ne propose que des matieres BTS : une classe LMD n'y
        // trouverait aucune matiere. Ses evaluations se creent depuis les notes LMD.
        // Une classe deja choisie (fenetre integree) reste proposee telle quelle.
        $classesLmdEcartees = 0;
        if (! $classe_id) {
            $classesLmdEcartees = $classes->where('systeme_academique', 'LMD')->count();
            $classes = $classes->reject(fn ($classe) => $classe->systeme_academique === 'LMD')->values();
        }
        $matieres = ESBTPMatiere::where('is_active', true)
            ->whereNull('unite_enseignement_id') // BTS only : exclure les ECUE LMD
            ->orderBy('name')->get();
        $types = ESBTPEvaluation::getTypes();

        // Récupérer la liste des enseignants pour l'assignation (seulement pour les non-enseignants)
        $enseignants = collect();
        $currentUser = \Auth::user();
        $assigneUnEnseignant = ! $this->estEnseignantSansCoordination($currentUser);
        if ($assigneUnEnseignant) {
            // User::permission() leve une exception si la permission n'existe pas encore
            // en base (instance ou permissions:fix n'a pas tourne) : une liste vide vaut mieux qu'une page en erreur.
            if (\Spatie\Permission\Models\Permission::where('name', 'identity.teach')->where('guard_name', 'web')->exists()) {
                $enseignants = User::permission('identity.teach')->with('roles:id,name')->orderBy('name')->get();
            }
        }

        // Une evaluation de deux heures au premier creneau de l'ecole.
        $plage = app(\App\Services\Planning\PlageHoraireJournee::class);
        $heureDebutParDefaut = $plage->debut();
        $heureFinParDefaut = min($plage->debut() + 2, $plage->fin());

        // Prepare subjects for JavaScript
        $matieresJson = $matieres->map(function ($matiere) {
            return [
                'id' => $matiere->id,
                'name' => $matiere->nom ?? $matiere->name ?? 'Matière '.$matiere->id,
                'code' => $matiere->code ?? '',
                'coefficient' => $matiere->coefficient ?? 1,
            ];
        });

        return view('esbtp.evaluations.create', compact('classes', 'matieres', 'matieresJson', 'matiere_id', 'classe_id', 'types', 'enseignants', 'anneeUniversitaire', 'assigneUnEnseignant', 'classesLmdEcartees', 'heureDebutParDefaut', 'heureFinParDefaut'));
    }

    /**
     * Avertissement non bloquant : une matière classée « specialite » pour le combo
     * (filière, niveau) saisie sur une classe de tronc commun est probablement une
     * erreur (mauvaise classe / mauvais semestre). Basé sur la classe cible, PAS sur
     * le numéro de semestre. BTS uniquement.
     *
     * @see \App\Domain\BtsTroncCommun\BtsBulletinSubjectResolver
     */
    private function troncCommunSpecialiteWarning(?ESBTPClasse $classe, ?ESBTPMatiere $matiere): ?string
    {
        if (! $classe || ! $matiere || ! $classe->filiere_id || ! $classe->niveau_etude_id) {
            return null;
        }

        $classe->loadMissing('filiere');
        if (! $classe->filiere || ! $classe->filiere->isTroncCommun()) {
            return null;
        }

        $isSpecialite = ESBTPMatiereFilierNiveau::query()
            ->where('filiere_id', $classe->filiere_id)
            ->where('niveau_etude_id', $classe->niveau_etude_id)
            ->where('matiere_id', $matiere->id)
            ->where('classification', ESBTPMatiereFilierNiveau::SPECIALITE)
            ->exists();

        if (! $isSpecialite) {
            return null;
        }

        $nom = $matiere->name ?? $matiere->nom ?? 'sélectionnée';

        return 'La matière « '.$nom.' » est marquée Spécialité pour ce tronc commun. '
            .'Vérifiez que cette évaluation est saisie sur la bonne classe (spécialité) et le bon semestre.';
    }

    /**
     * Enregistre une nouvelle évaluation.
     *
     * @return Response
     */
    public function store(Request $request)
    {
        $isEmbedRequest = $request->boolean('embed') || $request->ajax() || $request->wantsJson();

        // La fenêtre des notes LMD envoie « 1 » : refusé depuis que la période
        // est contrôlée, il bloquait toute création d'évaluation LMD.
        $request->merge(['periode' => ReglesCreationEvaluation::normaliserPeriode($request->input('periode'))]);
        $classeCible = ESBTPClasse::find($request->input('classe_id'));

        // Garde-fou critique : bareme strictement > 0 (sinon division par zéro
        // dans ESBTPNote::getNoteVingtAttribute), coefficient strictement borné.
        $validator = \Validator::make($request->all(), array_merge(ReglesCreationEvaluation::champs($classeCible), [
            'titre' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'date_evaluation' => 'required|date',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
            'classe_id' => 'required|exists:esbtp_classes,id',
            'matiere_id' => 'required|exists:esbtp_matieres,id',
            'duree_minutes' => 'nullable|integer|min:1|max:480',
            'is_published' => 'nullable|boolean',
        ]), [
            'titre.required' => 'Le titre est obligatoire',
            'type.required' => 'Le type d\'évaluation est obligatoire',
            'type.in' => 'Le type d\'évaluation doit être valide',
            'date_evaluation.required' => 'La date est obligatoire',
            'date_evaluation.date' => 'Le format de la date est invalide',
            'classe_id.required' => 'La classe est obligatoire',
            'classe_id.exists' => 'La classe sélectionnée n\'existe pas',
            'matiere_id.required' => 'La matière est obligatoire',
            'matiere_id.exists' => 'La matière sélectionnée n\'existe pas',
            'bareme.required' => 'Le barème est obligatoire',
            'bareme.min' => 'Le barème doit être strictement supérieur à zéro.',
            'bareme.max' => 'Le barème ne peut pas dépasser '.ESBTPEvaluation::BAREME_MAX.'.',
            'coefficient.required' => 'Le coefficient de l\'évaluation est obligatoire',
            'coefficient.numeric' => 'Le coefficient doit être un nombre',
            'coefficient.min' => 'Le coefficient doit être strictement supérieur à zéro.',
            'coefficient.max' => 'Le coefficient ne peut pas dépasser '.ESBTPEvaluation::COEFFICIENT_MAX.'.',
            'duree_minutes.max' => 'La durée ne peut pas dépasser 480 minutes (8h).',
        ]);

        if ($validator->fails()) {
            \Log::warning('ESBTPEvaluation@store validation failed', [
                'errors' => $validator->errors()->toArray(),
                'user_id' => auth()->id(),
            ]);

            if ($isEmbedRequest) {
                return response()->json([
                    'success' => false,
                    'errors' => $validator->errors(),
                ], 422);
            }

            return redirect()->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            $anneeUniversitaire = $this->anneeDemandeeOuCourante($request);

            if (! $anneeUniversitaire) {
                \Log::error('Aucune année universitaire courante trouvée');

                return redirect()->back()
                    ->with('error', 'Aucune année universitaire courante n\'a été trouvée. Veuillez en créer une avant d\'ajouter une évaluation.')
                    ->withInput();
            }

            $startAt = Carbon::createFromFormat('Y-m-d H:i', $request->date_evaluation.' '.$request->heure_debut);
            $endAt = Carbon::createFromFormat('Y-m-d H:i', $request->date_evaluation.' '.$request->heure_fin);
            if ($endAt->lessThanOrEqualTo($startAt)) {
                // Des heures inversées donnaient 22 h d'épreuve (1 320 min) en
                // passant au lendemain. Une évaluation ne dure pas une nuit : on refuse.
                return redirect()->back()
                    ->with('error', 'L’heure de fin doit suivre l’heure de début.')
                    ->withInput();
            }

            $evaluation = new ESBTPEvaluation;

            // Récupérer le coefficient depuis le formulaire (priorité haute)
            $coefficient = $request->input('coefficient');
            if (empty($coefficient) || $coefficient <= 0) {
                // Si pas de coefficient dans le formulaire, essayer de récupérer depuis la matière
                $coefficient = $this->getCoefficientForCombination($request->classe_id, $request->matiere_id, $anneeUniversitaire->id);
                if ($coefficient === null) {
                    // Fallback: utiliser 1 comme valeur par défaut au lieu de bloquer
                    $coefficient = 1;
                }
            }
            ReglesCreationEvaluation::remplir($evaluation, [
                'titre' => $request->titre,
                'description' => $request->description,
                'type' => $request->type,
                'debut' => $startAt,
                'fin' => $endAt,
                'duree_saisie' => $request->input('duree_minutes'),
                'coefficient' => $coefficient,
                'bareme' => $request->bareme,
                'classe_id' => $request->classe_id,
                'matiere_id' => $request->matiere_id,
                'periode' => $request->periode ?? 'semestre1',
                'is_published' => $request->has('is_published'),
            ], $anneeUniversitaire->id, \Auth::id());

            // Auto-assigner l'enseignant si c'est un rôle enseignant qui crée l'évaluation
            $user = \Auth::user();
            if ($this->estEnseignantSansCoordination($user)) {
                $evaluation->enseignant_id = \Auth::id();
            } else {
                // Pour les autres rôles, utiliser l'assignation du formulaire
                if ($request->has('enseignant_id') && $request->enseignant_id) {
                    $evaluation->enseignant_id = $request->enseignant_id;
                } elseif ($request->has('enseignant_externe_nom') && $request->enseignant_externe_nom) {
                    $evaluation->enseignant_externe_nom = $request->enseignant_externe_nom;
                    if ($request->has('generer_lien_externe') && $request->generer_lien_externe) {
                        $evaluation->token_saisie_externe = \Str::random(64);
                        $evaluation->token_expire_at = now()->addDays(30);
                    }
                }
            }

            \Log::info('Tentative de sauvegarde de l\'évaluation:', [
                'titre' => $evaluation->titre,
                'matiere_id' => $evaluation->matiere_id,
                'classe_id' => $evaluation->classe_id,
                'date_evaluation' => $evaluation->date_evaluation,
                'created_by' => $evaluation->created_by,
                'duree_minutes' => $evaluation->duree_minutes,
                'is_published' => $evaluation->is_published,
                'periode' => $evaluation->periode,
                'annee_universitaire_id' => $evaluation->annee_universitaire_id,
            ]);

            // Vérifier que la classe et la matière existent
            $classe = ESBTPClasse::find($evaluation->classe_id);
            $matiere = ESBTPMatiere::find($evaluation->matiere_id);

            \Log::info('Vérification de la classe et de la matière:', [
                'classe_exists' => $classe ? 'oui' : 'non',
                'classe_nom' => $classe ? ($classe->nom ?? $classe->name ?? 'N/A') : 'N/A',
                'matiere_exists' => $matiere ? 'oui' : 'non',
                'matiere_nom' => $matiere ? ($matiere->nom ?? $matiere->name ?? 'N/A') : 'N/A',
            ]);

            // Log aussi les attributs du modèle avant sauvegarde
            \Log::info('Attributs du modèle avant sauvegarde:', $evaluation->getAttributes());

            $evaluation->save();

            \Log::info('Évaluation créée avec succès. ID: '.$evaluation->id);

            $successMessage = 'L\'évaluation a été créée avec succès';
            $successMessagePlain = 'L\'évaluation a été créée avec succès';

            // Si un lien externe a été généré, l'ajouter au message
            if ($evaluation->token_saisie_externe) {
                $externalLink = route('external-grading.show', $evaluation->token_saisie_externe);
                $successMessage .= '. <br><strong>Lien de saisie externe généré :</strong><br>';
                $successMessage .= '<div class="mt-2"><input type="text" class="form-control" value="'.$externalLink.'" onclick="this.select()" readonly></div>';
                $successMessage .= '<small class="text-muted">Copiez ce lien et envoyez-le à l\'enseignant externe. Le lien expire le '.$evaluation->token_expire_at->format('d/m/Y à H:i').'</small>';
            }

            // Garde-fou non bloquant TC/Spécialité (basé sur la classe cible).
            $tcWarning = $this->troncCommunSpecialiteWarning($classe, $matiere);

            if ($isEmbedRequest) {
                return response()->json([
                    'success' => true,
                    'message' => $successMessagePlain,
                    'warning' => $tcWarning,
                    'evaluation' => [
                        'id' => $evaluation->id,
                        'titre' => $evaluation->titre,
                        'bareme' => $evaluation->bareme,
                        'coefficient' => $evaluation->coefficient,
                        'type' => $evaluation->type,
                    ],
                ]);
            }

            $redirect = redirect()->route('esbtp.evaluations.index', ['annee_universitaire_id' => $evaluation->annee_universitaire_id])
                ->with('success', $successMessage);
            if ($tcWarning) {
                $redirect->with('warning', $tcWarning);
            }

            return $redirect;
        } catch (ValidationException $e) {
            if ($isEmbedRequest) {
                return response()->json([
                    'success' => false,
                    'message' => collect($e->errors())->flatten()->first(),
                    'errors' => $e->errors(),
                ], 422);
            }

            return redirect()->back()->withErrors($e->errors())->withInput();
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la création de l\'évaluation: '.$e->getMessage());
            \Log::error('Trace: '.$e->getTraceAsString());

            if ($isEmbedRequest) {
                return response()->json([
                    'success' => false,
                    'message' => 'Une erreur est survenue lors de la création de l\'évaluation.',
                ], 500);
            }

            return redirect()->back()
                ->with('error', 'Une erreur est survenue lors de la création de l\'évaluation: '.$e->getMessage())
                ->withInput();
        }
    }

    /**
     * Affiche les détails d'une évaluation spécifique.
     *
     * @return Response
     */
    public function show(ESBTPEvaluation $evaluation)
    {
        $evaluation->load(['classe', 'matiere', 'createdBy', 'updatedBy', 'notes.etudiant']);

        // Une évaluation connaît déjà son année : ne pas la remplacer par is_current.
        $anneeEvaluationId = (int) $evaluation->annee_universitaire_id;

        $etudiantsAnneeCourante = ESBTPEtudiant::whereHas('inscriptions', function ($query) use ($evaluation, $anneeEvaluationId) {
            $query->where('classe_id', $evaluation->classe_id)
                ->where('status', 'active')
                ->where('workflow_step', 'etudiant_cree')
                ->where('annee_universitaire_id', $anneeEvaluationId);
        })
            ->orderBy('nom')
            ->get();

        // Filtrer les notes pour ne garder que celles des étudiants de l'année courante
        $etudiantsAnneeCouranteIds = $etudiantsAnneeCourante->pluck('id');
        $notesAnneeCourante = $evaluation->notes->whereIn('etudiant_id', $etudiantsAnneeCouranteIds);
        $etudiantsAvecNote = $notesAnneeCourante->pluck('etudiant_id')->toArray();

        // Récupérer les étudiants de l'année courante qui n'ont pas encore de note
        $etudiantsSansNote = $etudiantsAnneeCourante->whereNotIn('id', $etudiantsAvecNote);

        return view('esbtp.evaluations.show', compact('evaluation', 'etudiantsSansNote', 'notesAnneeCourante'));
    }

    /**
     * Affiche le formulaire de modification d'une évaluation.
     *
     * @return Response
     */
    public function edit(ESBTPEvaluation $evaluation)
    {
        $classes = ESBTPClasse::where('is_active', true)->orderBy('name')->get();
        $matieres = $this->matieresPourEdition($evaluation);
        $types = ESBTPEvaluation::getTypes();
        $dateEval = $evaluation->date_evaluation ? Carbon::parse($evaluation->date_evaluation) : null;
        $heureDebut = $dateEval?->format('H:i');
        $heureFin = null;
        if ($dateEval) {
            $minutes = $evaluation->duree_minutes ?? 0;
            if ($minutes <= 0) {
                $minutes = 120;
            }
            $heureFin = $dateEval->copy()->addMinutes($minutes)->format('H:i');
        }

        $periodes = $evaluation->periodesProposables();

        return view('esbtp.evaluations.edit', compact('evaluation', 'classes', 'matieres', 'types', 'periodes', 'heureDebut', 'heureFin'));
    }

    /**
     * Matières proposées pour modifier une évaluation : celles de SA classe.
     *
     * Le formulaire proposait le catalogue BTS quelle que soit la classe. Une
     * évaluation de classe LMD (ECUE) n'y trouvait pas sa matière : la liste
     * s'ouvrait sans sélection, et l'évaluation ne pouvait plus être enregistrée.
     * La matière actuelle est toujours proposée, même hors maquette.
     *
     * @return \Illuminate\Support\Collection<int, object{id: int, name: string}>
     */
    private function matieresPourEdition(ESBTPEvaluation $evaluation): \Illuminate\Support\Collection
    {
        $lignes = collect();
        if ($evaluation->classe) {
            $lignes = collect(app(\App\Services\Notes\MatieresSaisissables::class)
                ->pour($evaluation->classe, $evaluation->annee_universitaire_id ? (int) $evaluation->annee_universitaire_id : null)['matieres']);
        }

        $actuelle = $evaluation->matiere;
        if ($actuelle && ! $lignes->contains('id', (int) $actuelle->id)) {
            $lignes->prepend(['id' => (int) $actuelle->id, 'name' => $actuelle->name ?: 'Matière sans nom']);
        }

        return $lignes->map(fn (array $l) => (object) ['id' => (int) $l['id'], 'name' => (string) $l['name']])->values();
    }

    /**
     * Met à jour une évaluation spécifique.
     *
     * @return Response
     */
    public function update(Request $request, ESBTPEvaluation $evaluation)
    {
        try {
            // Garde-fou critique : bareme strictement > 0 (sinon division par zéro
            // dans ESBTPNote::getNoteVingtAttribute), coefficient strictement borné.
            $request->validate(array_merge(ReglesCreationEvaluation::bornes(), [
                'titre' => 'required|string|max:255',
                'description' => 'nullable|string|max:1000',
                'date_evaluation' => 'required|date',
                'heure_debut' => 'required|date_format:H:i',
                'heure_fin' => 'required|date_format:H:i|after:heure_debut',
                'classe_id' => 'required|exists:esbtp_classes,id',
                'matiere_id' => 'required|exists:esbtp_matieres,id',
                'coefficient' => 'nullable|numeric|min:'.ESBTPEvaluation::COEFFICIENT_MIN.'|max:'.ESBTPEvaluation::COEFFICIENT_MAX,
                'duree_minutes' => 'nullable|integer|min:1|max:480',
                'periode' => ['required', Rule::in(array_keys($evaluation->periodesProposables()))],
            ]), [
                'titre.required' => 'Le titre est obligatoire',
                'type.required' => 'Le type d\'évaluation est obligatoire',
                'date_evaluation.required' => 'La date est obligatoire',
                'classe_id.required' => 'La classe est obligatoire',
                'matiere_id.required' => 'La matière est obligatoire',
                'bareme.required' => 'Le barème est obligatoire',
                'bareme.min' => 'Le barème doit être strictement supérieur à zéro.',
                'bareme.max' => 'Le barème ne peut pas dépasser '.ESBTPEvaluation::BAREME_MAX.'.',
                'coefficient.min' => 'Le coefficient doit être strictement supérieur à zéro.',
                'coefficient.max' => 'Le coefficient ne peut pas dépasser '.ESBTPEvaluation::COEFFICIENT_MAX.'.',
                'duree_minutes.max' => 'La durée ne peut pas dépasser 480 minutes (8h).',
            ]);
        } catch (ValidationException $e) {
            \Log::warning('ESBTPEvaluation@update validation failed', [
                'errors' => $e->errors(),
                'evaluation_id' => $evaluation->id,
                'user_id' => auth()->id(),
            ]);
            throw $e; // Re-lancer l'exception pour que Laravel la gère normalement
        }

        try {
            $resultat = $this->modifierEvaluationSousVerrou($evaluation, function (ESBTPEvaluation $evaluation, $notes) use ($request) {
                $hasNotes = $notes->isNotEmpty();
                $isChangingScope = $evaluation->classe_id != $request->classe_id || $evaluation->matiere_id != $request->matiere_id;
                $canBypassLock = auth()->user()->can('evaluations.edit_locked');

                // Si l'évaluation a déjà des notes et que l'utilisateur essaie de changer la classe ou la matière
                // sans la permission evaluations.edit_locked, bloquer.
                if ($hasNotes && $isChangingScope && ! $canBypassLock) {
                    return redirect()->back()
                        ->with('error', 'Impossible de modifier la classe ou la matière car des notes sont déjà associées. Demandez la permission evaluations.edit_locked pour bypasser cette protection.')
                        ->withInput();
                }

                $baremeMinimal = $this->baremeMinimalDesNotes($notes);
                if ($this->baremeDescendSousUneNote($evaluation, (float) $request->bareme, $baremeMinimal)) {
                    return redirect()->back()
                        ->with('error', $this->messageBaremeSousUneNote($baremeMinimal))
                        ->withInput();
                }

                $startAt = Carbon::createFromFormat('Y-m-d H:i', $request->date_evaluation.' '.$request->heure_debut);
                $endAt = Carbon::createFromFormat('Y-m-d H:i', $request->date_evaluation.' '.$request->heure_fin);
                if ($endAt->lessThanOrEqualTo($startAt)) {
                    // Des heures inversées donnaient 22 h d'épreuve (1 320 min) en
                    // passant au lendemain. Une évaluation ne dure pas une nuit : on refuse.
                    return redirect()->back()
                        ->with('error', 'L’heure de fin doit suivre l’heure de début.')
                        ->withInput();
                }

                $evaluation->titre = $request->titre;
                $evaluation->description = $request->description;
                $evaluation->type = $request->type;
                $evaluation->date_evaluation = $startAt;
                $anneeUniversitaireId = (int) $evaluation->annee_universitaire_id;

                // Récupérer le coefficient depuis le formulaire (priorité haute)
                $coefficient = $request->input('coefficient');
                if (empty($coefficient) || $coefficient <= 0) {
                    // Si pas de coefficient dans le formulaire, essayer de récupérer depuis la matière
                    $coefficient = $this->getCoefficientForCombination($request->classe_id, $request->matiere_id, $anneeUniversitaireId);
                    if ($coefficient === null) {
                        // Fallback: utiliser 1 comme valeur par défaut au lieu de bloquer
                        $coefficient = 1;
                    }
                }
                $evaluation->coefficient = (float) $coefficient;
                $evaluation->bareme = $request->bareme;
                $evaluation->duree_minutes = ReglesCreationEvaluation::dureeMinutes($startAt, $endAt, $request->input('duree_minutes'));

                // Capture des anciennes valeurs pour détecter changements (avant assignation)
                $oldClasseId = $evaluation->getOriginal('classe_id');
                $oldMatiereId = $evaluation->getOriginal('matiere_id');
                $oldPeriode = $evaluation->getOriginal('periode');
                $oldBareme = $evaluation->getOriginal('bareme');
                $oldCoefficient = $evaluation->getOriginal('coefficient');

                // Met à jour classe/matière si pas de notes OU si user a la permission de bypass
                if (! $hasNotes || $canBypassLock) {
                    $evaluation->classe_id = $request->classe_id;
                    $evaluation->matiere_id = $request->matiere_id;
                }
                // Periode (semestre1/semestre2) — toujours modifiable
                if ($request->filled('periode')) {
                    $evaluation->periode = $request->periode;
                }

                $evaluation->updated_by = Auth::id();
                if ($evaluation->status !== ESBTPEvaluation::STATUS_CANCELLED) {
                    $evaluation->status = ReglesCreationEvaluation::statut((bool) $evaluation->is_published, $evaluation);
                }
                if (! $evaluation->save()) {
                    throw new \RuntimeException('Évaluation non enregistrée.');
                }

                $avant = [
                    'classe_id' => (int) $oldClasseId,
                    'matiere_id' => (int) $oldMatiereId,
                    'periode' => (string) $oldPeriode,
                    'bareme' => $oldBareme,
                    'coefficient' => $oldCoefficient,
                ];
                $deplacee = RecalculApresDeplacement::recopierSurLesNotes($evaluation, $avant, $notes->pluck('id')->all());
                // Relire les arrondis SQL avant de libérer le verrou, sans
                // attribuer au geste les coordonnées d'une édition ultérieure.
                $evaluation->refresh();

                return [$evaluation, $avant, $deplacee];
            });
            if (! is_array($resultat)) {
                return $resultat;
            }
            [$evaluation, $avant, $deplacee] = $resultat;
            $recalcul = $deplacee
                ? RecalculApresDeplacement::pour($evaluation, $avant + ['annee_universitaire_id' => $evaluation->annee_universitaire_id], Auth::id())
                : RecalculApresDeplacement::apresChangementDePonderation($evaluation, $avant, Auth::id());

            // Garde-fou non bloquant TC/Spécialité (basé sur la classe cible).
            $tcWarning = $this->troncCommunSpecialiteWarning(
                ESBTPClasse::find($evaluation->classe_id),
                ESBTPMatiere::find($evaluation->matiere_id)
            );

            $redirect = redirect()->route('esbtp.evaluations.show', $evaluation)
                ->with('success', 'L\'évaluation a été mise à jour avec succès');

            if ($tcWarning !== null) {
                $redirect->with('warning', $tcWarning);
            }

            if ($recalcul['orphelins'] !== [] || $recalcul['echecs'] > 0) {
                $redirect->with('moyennes_laissees', MoyennesLaissees::pourLEcran($recalcul, $evaluation, $avant));
            }

            return $redirect;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            $conflit = $this->estConflitModificationEvaluation($e);
            $message = $conflit ? 'L’évaluation ou un dossier a changé. Actualisez avant de réessayer.' : 'Une erreur est survenue lors de la mise à jour de l’évaluation.';
            if (! $conflit) {
                Log::error('Modification evaluation en echec', ['evaluation_id' => $evaluation->id, 'exception' => $e]);
            }

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $message], $conflit ? 409 : 500)
                : back()->with('error', $message)->withInput();
        }
    }

    /**
     * Écriture web complète ou rapide : même ordre de verrous que la saisie.
     * La lecture courante des notes fournit aussi le plancher du barème.
     */
    private function modifierEvaluationSousVerrou(ESBTPEvaluation $evaluation, \Closure $modifier)
    {
        $dossiers = ESBTPNote::where('evaluation_id', $evaluation->id)->distinct()->pluck('etudiant_id')
            ->map(fn ($id) => (int) $id)->sort()->values()->all();

        return DB::transaction(function () use ($evaluation, $modifier, $dossiers) {
            foreach (array_chunk($dossiers, 100) as $lot) {
                if (ESBTPEtudiant::withTrashed()->whereIn('id', $lot)->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($lot)) {
                    throw new \DomainException('Un dossier étudiant a changé.');
                }
            }
            $courante = ESBTPEvaluation::query()->lockForUpdate()->find($evaluation->getKey());
            if (! $courante) {
                throw new \DomainException('Cette évaluation n’est plus disponible.');
            }
            foreach (['classe_id', 'matiere_id', 'annee_universitaire_id', 'periode', 'status', 'is_published', 'notes_published', 'bareme', 'coefficient', 'titre', 'description', 'type', 'date_evaluation', 'duree_minutes'] as $champ) {
                if ((string) $courante->getRawOriginal($champ) !== (string) $evaluation->getRawOriginal($champ)) {
                    throw new \DomainException('L’évaluation a changé.');
                }
            }
            $query = ESBTPNote::where('evaluation_id', $courante->id);
            if ((clone $query)->whereNotIn('etudiant_id', $dossiers)->lockForUpdate()->first(['id'])) {
                throw new \DomainException('Les dossiers de l’évaluation ont changé.');
            }
            $notes = $query->whereIn('etudiant_id', $dossiers)->orderBy('id')
                ->lockForUpdate()->get(['id', 'note', 'is_absent']);

            return $modifier($courante, $notes);
        });
    }

    private function baremeMinimalDesNotes(\Illuminate\Support\Collection $notes): ?float
    {
        $max = $notes->filter(fn ($note) => $note->is_absent !== null && ! $note->is_absent)->max('note');

        return $max === null ? null : (float) $max;
    }

    private function estConflitModificationEvaluation(\Throwable $e): bool
    {
        return $e instanceof \DomainException
            || ($e instanceof \Illuminate\Database\QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true));
    }

    /**
     * Refuse seulement un barème qui BAISSE sous une note saisie. Une
     * évaluation déjà dans cet état (le code d'avant le permettait) doit rester
     * modifiable — titre, date, période — sans qu'on touche à son barème.
     */
    private function baremeDescendSousUneNote(ESBTPEvaluation $evaluation, float $nouveau, ?float $baremeMinimal): bool
    {
        return $baremeMinimal !== null
            && $nouveau < $baremeMinimal
            && $nouveau < (float) $evaluation->getOriginal('bareme');
    }

    private function messageBaremeSousUneNote(float $baremeMinimal): string
    {
        $note = rtrim(rtrim(number_format($baremeMinimal, 2, ',', ''), '0'), ',');

        return "Le barème ne peut pas descendre sous {$note} : une note déjà saisie vaut {$note}. "
            .'Corrigez d\'abord cette note, ou gardez un barème au moins égal.';
    }

    /**
     * Quick edit (titre + barème + coefficient seulement).
     * Utilisé par le modal de saisie de notes (PR #4 — édition rapide depuis l'en-tête de colonne).
     *
     * @return JsonResponse
     */
    public function quickUpdate(Request $request, ESBTPEvaluation $evaluation)
    {
        $validated = $request->validate([
            'titre' => 'required|string|max:255',
            'bareme' => 'required|numeric|min:1|max:100',
            'coefficient' => 'required|numeric|min:'.ESBTPEvaluation::COEFFICIENT_MIN.'|max:'.ESBTPEvaluation::COEFFICIENT_MAX,
        ], [
            'titre.required' => 'Le titre est obligatoire.',
            'bareme.required' => 'Le barème est obligatoire.',
            'bareme.min' => 'Le barème doit être au moins 1.',
            'bareme.max' => 'Le barème ne peut pas dépasser '.ESBTPEvaluation::BAREME_MAX.'.',
            'coefficient.required' => 'Le coefficient est obligatoire.',
            'coefficient.min' => 'Le coefficient doit être au moins 0,1.',
            'coefficient.max' => 'Le coefficient ne peut pas dépasser '.ESBTPEvaluation::COEFFICIENT_MAX.'.',
        ]);

        try {
            [$evaluation, $avant] = $this->modifierEvaluationSousVerrou($evaluation, function (ESBTPEvaluation $evaluation, $notes) use ($validated) {
                $baremeMinimal = $this->baremeMinimalDesNotes($notes);
                if ($this->baremeDescendSousUneNote($evaluation, (float) $validated['bareme'], $baremeMinimal)) {
                    throw ValidationException::withMessages(['bareme' => $this->messageBaremeSousUneNote($baremeMinimal)]);
                }
                $avant = ['bareme' => $evaluation->bareme, 'coefficient' => $evaluation->coefficient];

                $evaluation->fill([
                    'titre' => trim($validated['titre']),
                    'bareme' => (float) $validated['bareme'],
                    'coefficient' => (float) $validated['coefficient'],
                    'updated_by' => Auth::id(),
                ]);
                if (! $evaluation->save()) {
                    throw new \RuntimeException('Évaluation non enregistrée.');
                }

                $evaluation->refresh();

                return [$evaluation, $avant];
            });

            // Sans ce recalcul, la moyenne enregistree d'avant garde la main
            // sur l'ancien bareme ou l'ancien coefficient.
            $recalcul = RecalculApresDeplacement::apresChangementDePonderation($evaluation, $avant, Auth::id());

            // Les valeurs ont été relues sous verrou : le coefficient
            // renvoyé correspond à l'enregistrement de cette édition.
            return response()->json([
                'success' => true,
                'evaluation' => [
                    'id' => $evaluation->id,
                    'titre' => $evaluation->titre,
                    'bareme' => (float) $evaluation->bareme,
                    'coefficient' => (float) $evaluation->coefficient,
                ],
                'moyennes_non_recalculees' => $recalcul['echecs'],
                // Sans nombre : une interruption ne dit pas combien d'élèves restaient.
                'message' => $recalcul['echecs'] > 0
                    ? 'Évaluation mise à jour, mais des moyennes n\'ont pas pu être recalculées. Relancez le recalcul de la classe.'
                    : 'Évaluation mise à jour.',
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            if ($this->estConflitModificationEvaluation($e)) {
                return response()->json(['success' => false, 'message' => 'L’évaluation ou un dossier a changé. Actualisez avant de réessayer.'], 409);
            }
            \Log::error('quickUpdate evaluation failed', [
                'evaluation_id' => $evaluation->id,
                'user_id' => Auth::id(),
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de l\'évaluation.',
            ], 500);
        }
    }

    /**
     * Supprime une évaluation spécifique.
     *
     * @return Response
     */
    public function destroy(Request $request, ESBTPEvaluation $evaluation)
    {
        try {
            if (! $evaluation->isDeletable()) {
                $message = 'Cette évaluation ne peut pas être supprimée dans son état actuel.';

                if ($request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => $message,
                    ], 422);
                }

                return back()->with('error', $message);
            }

            $evaluationId = $evaluation->id;
            $suite = SuppressionDEvaluation::supprimer($evaluation, Auth::user());

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'deleted' => true,
                    'evaluation_id' => $evaluationId,
                    'message' => 'Évaluation supprimée avec succès.',
                    'warning' => $suite['avertissement'],
                    'warning_links' => $suite['liens'],
                ]);
            }

            return redirect()->route('esbtp.evaluations.index')
                ->with('success', 'Évaluation supprimée avec succès.')
                ->with('warning', $suite['avertissement']);
        } catch (\Exception $e) {
            $conflit = $e instanceof \DomainException
                || ($e instanceof \Illuminate\Database\QueryException && in_array((int) ($e->errorInfo[1] ?? 0), [1205, 1213], true));
            $message = $e instanceof \DomainException ? $e->getMessage()
                : ($conflit ? 'Une modification du dossier est en cours. Actualisez avant de supprimer.' : 'Une erreur est survenue lors de la suppression.');
            if (! $conflit) {
                Log::error('Suppression evaluation en echec', ['evaluation_id' => $evaluation->id, 'exception' => $e]);
            }

            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $message], $conflit ? 409 : 500)
                : back()->with('error', $message);
        }
    }

    /**
     * Affiche les examens de l'étudiant connecté.
     *
     * @return Response
     */
    public function etudiant(Request $request)
    {
        // Récupérer l'utilisateur connecté
        $user = Auth::user();

        // Récupérer l'étudiant associé à l'utilisateur
        $etudiant = $user->etudiant;

        if (! $etudiant) {
            return redirect()->route('dashboard')
                ->with('error', 'Votre compte utilisateur n\'est pas associé à un étudiant.');
        }

        // Récupérer la classe de l'étudiant
        $inscription = $etudiant->inscriptions()->where('statut', 'active')->first();

        if (! $inscription || ! $inscription->classe) {
            return redirect()->route('dashboard')
                ->with('error', 'Vous n\'êtes inscrit dans aucune classe pour le moment.');
        }

        $classe = $inscription->classe;

        // Récupérer les paramètres de filtre
        $anneeId = $request->input('annee_universitaire_id',
            ESBTPAnneeUniversitaire::where('is_current', true)->first()->id ?? null);
        $periode = $request->input('periode');
        $statut = $request->input('statut');

        // Initialiser la requête pour récupérer les évaluations
        $query = ESBTPEvaluation::with(['matiere', 'classe'])
            ->where('classe_id', $classe->id);

        // Filtrer par année universitaire
        if ($anneeId) {
            $query->where('annee_universitaire_id', $anneeId);
        }

        // Filtrer par période
        if ($periode) {
            $query->where('periode', $periode);
        }

        // Filtrer par statut
        if ($statut) {
            if ($statut === 'passees') {
                $query->where('date_evaluation', '<', now());
            } elseif ($statut === 'a_venir') {
                $query->where('date_evaluation', '>=', now());
            }
        }

        // Récupérer les évaluations paginées
        $evaluations = $query->orderBy('date_evaluation', 'asc')->paginate(10);

        // Récupérer toutes les années universitaires pour le filtre
        $anneesUniversitaires = ESBTPAnneeUniversitaire::orderBy('annee_debut', 'desc')->get();

        // Compter les évaluations passées et à venir
        $evaluationsPassees = ESBTPEvaluation::where('classe_id', $classe->id)
            ->where('date_evaluation', '<', now())->count();

        $evaluationsAVenir = ESBTPEvaluation::where('classe_id', $classe->id)
            ->where('date_evaluation', '>=', now())->count();

        // Prochaine évaluation
        $prochaineEvaluation = ESBTPEvaluation::where('classe_id', $classe->id)
            ->where('date_evaluation', '>=', now())
            ->orderBy('date_evaluation', 'asc')
            ->first();

        return view('esbtp.evaluations.etudiant', compact(
            'etudiant',
            'classe',
            'evaluations',
            'anneesUniversitaires',
            'anneeId',
            'periode',
            'statut',
            'evaluationsPassees',
            'evaluationsAVenir',
            'prochaineEvaluation'
        ));
    }

    public function studentEvaluations()
    {
        $student = Auth::user()->etudiant;

        if (! $student) {
            return redirect()->route('dashboard')
                ->with('error', 'Accès non autorisé.');
        }

        // 1. Récupérer l'année universitaire courante
        $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();

        if (! $anneeCourante) {
            return view('etudiants.evaluations', [
                'evaluations' => collect([]),
                'anneeCourante' => null,
                'inscription' => null,
            ]);
        }

        // 2. Vérifier si l'étudiant a une inscription active pour l'année courante
        $inscription = $student->inscriptions()
            ->where('status', 'active')
            ->where('annee_universitaire_id', $anneeCourante->id)
            ->with(['classe.filiere', 'classe.niveauEtude', 'anneeUniversitaire'])
            ->first();

        if (! $inscription) {
            return view('etudiants.evaluations', [
                'evaluations' => collect([]),
                'anneeCourante' => $anneeCourante,
                'inscription' => null,
            ])->with('warning', 'Vous n\'avez pas d\'inscription active pour l\'année en cours. Veuillez contacter l\'administration.');
        }

        // 3. Récupérer les évaluations de l'année courante uniquement
        $evaluations = ESBTPEvaluation::with(['matiere', 'classe'])
            ->forStudent($student->id)
            ->where('is_published', true)
            ->where('annee_universitaire_id', $anneeCourante->id)
            ->whereIn('status', ['scheduled', 'in_progress', 'completed'])
            ->orderBy('date_evaluation', 'desc')
            ->get()
            ->groupBy('type');

        return view('etudiants.evaluations', compact('evaluations', 'anneeCourante', 'inscription'));
    }

    public function updateStatus(Request $request, ESBTPEvaluation $evaluation)
    {
        try {
            $validated = $request->validate([
                'status' => 'required|in:'.implode(',', [
                    ESBTPEvaluation::STATUS_DRAFT,
                    ESBTPEvaluation::STATUS_SCHEDULED,
                    ESBTPEvaluation::STATUS_IN_PROGRESS,
                    ESBTPEvaluation::STATUS_COMPLETED,
                    ESBTPEvaluation::STATUS_CANCELLED,
                ]),
            ]);

            $suite = ChangementDeStatut::poser($evaluation, $validated['status'], Auth::user());

            \Log::info('Statut mis à jour avec succès', [
                'evaluation_id' => $evaluation->id,
                'new_status' => $validated['status'],
                'is_published' => $evaluation->is_published,
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Statut mis à jour avec succès',
                    'warning' => $suite['avertissement'],
                    'warning_links' => $suite['liens'],
                    'evaluation' => $evaluation,
                ]);
            }

            $statusLabels = [
                'draft' => 'Brouillon',
                'scheduled' => 'Planifiée',
                'in_progress' => 'En cours',
                'completed' => 'Terminée',
                'cancelled' => 'Annulée',
            ];

            $statusLabel = $statusLabels[$validated['status']] ?? $validated['status'];
            $message = "Statut de l'évaluation \"{$evaluation->titre}\" mis à jour : {$statusLabel}";

            if ($validated['status'] === 'scheduled' && $evaluation->is_published) {
                $message .= ' (automatiquement publiée pour les étudiants)';
            }

            return redirect()->back()->with('success', $message)->with('warning', $suite['avertissement']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            return $this->erreurChangementStatut($request, $evaluation, $e);
        }
    }

    public function togglePublished(Request $request, ESBTPEvaluation $evaluation)
    {
        // Champ optionnel : les anciens formulaires de show et fiche-notes restent compatibles.
        // Les appels AJAX de l'index envoient l'état cible pour rendre le PATCH idempotent.
        $validated = $request->validate([
            'is_published' => ['sometimes', 'required', 'boolean'],
        ]);

        try {
            $result = DB::transaction(function () use ($evaluation, $validated) {
                $locked = ESBTPEvaluation::query()->lockForUpdate()->findOrFail($evaluation->getKey());
                $target = array_key_exists('is_published', $validated)
                    ? (bool) $validated['is_published']
                    : ! (bool) $locked->is_published;
                $changed = (bool) $locked->is_published !== $target;

                if ($changed) {
                    $locked->update([
                        'is_published' => $target,
                        'notes_published' => $target ? $locked->notes_published : false,
                        'updated_by' => Auth::id(),
                    ]);
                    if ($locked->status !== ESBTPEvaluation::STATUS_CANCELLED) {
                        $locked->syncAutomaticStatus();
                    }
                }

                return ['is_published' => (bool) $locked->is_published, 'unchanged' => ! $changed];
            });

            $message = $result['is_published']
                ? 'Évaluation publiée avec succès.'
                : 'Évaluation dépubliée avec succès. Les notes ont été masquées.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'evaluation_id' => $evaluation->id,
                    'is_published' => $result['is_published'],
                    'unchanged' => $result['unchanged'],
                ]);
            }

            return back()->with('success', $message);
        } catch (\Exception $e) {
            Log::error('Échec de publication d\'évaluation', [
                'evaluation_id' => $evaluation->getKey(),
                'exception' => $e,
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Une erreur est survenue lors de la modification de la publication.',
                ], 500);
            }

            return back()->with('error', 'Une erreur est survenue lors de la modification de la publication.');
        }
    }

    public function toggleNotesPublished(Request $request, ESBTPEvaluation $evaluation)
    {
        $validated = $request->validate([
            'notes_published' => ['sometimes', 'required', 'boolean'],
        ]);

        try {
            $result = DB::transaction(function () use ($evaluation, $validated) {
                $locked = ESBTPEvaluation::query()->lockForUpdate()->findOrFail($evaluation->getKey());
                $target = array_key_exists('notes_published', $validated)
                    ? (bool) $validated['notes_published']
                    : ! (bool) $locked->notes_published;
                $changed = (bool) $locked->notes_published !== $target;

                if ($changed && $target && ! $locked->canPublishNotes()) {
                    return ['not_allowed' => true];
                }

                if ($changed) {
                    if ($target && ! $locked->is_published) {
                        $locked->is_published = true;
                        $locked->updated_by = Auth::id();
                        if ($locked->status !== ESBTPEvaluation::STATUS_CANCELLED) {
                            $locked->syncAutomaticStatus();
                        }
                    }
                    $locked->update([
                        'notes_published' => $target,
                        'updated_by' => Auth::id(),
                    ]);
                }

                return ['notes_published' => (bool) $locked->notes_published, 'unchanged' => ! $changed];
            });

            if (! empty($result['not_allowed'])) {
                $message = 'Les notes ne peuvent pas être publiées pour cette évaluation.';

                return $request->wantsJson()
                    ? response()->json(['success' => false, 'message' => $message], 422)
                    : back()->with('error', $message);
            }

            $message = $result['notes_published']
                ? 'Notes publiées avec succès.'
                : 'Notes dépubliées avec succès.';

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'evaluation_id' => $evaluation->id,
                    'notes_published' => $result['notes_published'],
                    'unchanged' => $result['unchanged'],
                ]);
            }

            return back()->with('success', $message);
        } catch (\Exception $e) {
            Log::error('Échec de publication des notes d\'évaluation', [
                'evaluation_id' => $evaluation->getKey(),
                'exception' => $e,
            ]);

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Une erreur est survenue lors de la modification de la publication des notes.',
                ], 500);
            }

            return back()->with('error', 'Une erreur est survenue lors de la modification de la publication des notes.');
        }
    }

    /**
     * Télécharge le PDF de l'évaluation (attachment).
     */
    public function generatePdf(ESBTPEvaluation $evaluation)
    {
        try {
            [$pdf, $filename] = $this->buildEvaluationPdf($evaluation);

            return $pdf->download($filename);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return back()->with('error', 'Erreur lors de la génération du PDF : '.$e->getMessage());
        }
    }

    /**
     * Aperçu inline du PDF de l'évaluation.
     */
    public function previewPdf(ESBTPEvaluation $evaluation)
    {
        try {
            [$pdf, $filename] = $this->buildEvaluationPdf($evaluation);

            return $pdf->stream($filename);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Exception $e) {
            return back()->with('error', 'Erreur lors de la prévisualisation du PDF : '.$e->getMessage());
        }
    }

    /**
     * Construit le PDF d'une évaluation avec les notes des étudiants.
     * Retourne [PDF, filename].
     */
    private function buildEvaluationPdf(ESBTPEvaluation $evaluation): array
    {
        $user = Auth::user();
        abort_unless($user?->can('evaluations.notes.export'), 403);

        // Le droit d'export ne donne pas accès aux relevés d'une autre classe.
        if ($user->can('identity.teach') && ! $user->can('identity.coordinate')) {
            $owner = (int) $evaluation->enseignant_id === (int) $user->id
                || (int) $evaluation->created_by === (int) $user->id;
            $teacherId = $user->teacherProfile?->id;
            $classeConfiee = ! $owner && $teacherId && \App\Models\ESBTPSeanceCours::query()
                ->join('esbtp_emploi_temps', 'esbtp_seance_cours.emploi_temps_id', '=', 'esbtp_emploi_temps.id')
                ->where('esbtp_seance_cours.teacher_id', $teacherId)
                ->where('esbtp_seance_cours.classe_id', $evaluation->classe_id)
                ->where('esbtp_emploi_temps.annee_universitaire_id', $evaluation->annee_universitaire_id)
                ->exists();
            $matiereConfiee = ! $owner && $classeConfiee && $evaluation->matiere_id
                && DB::table('esbtp_enseignant_matiere')
                    ->where('enseignant_id', $user->id)
                    ->where('matiere_id', $evaluation->matiere_id)
                    ->where('annee_universitaire_id', $evaluation->annee_universitaire_id)
                    ->where('is_active', true)
                    ->exists();

            abort_unless($owner || $matiereConfiee, 403, 'Cette évaluation ne vous est pas confiée.');
        }

        $evaluation->load(['classe', 'matiere', 'notes.etudiant']);

        $anneeCourante = ESBTPAnneeUniversitaire::find($evaluation->annee_universitaire_id);

        $etudiants = ESBTPEtudiant::whereHas('inscriptions', function ($query) use ($evaluation) {
            $query->where('classe_id', $evaluation->classe_id)
                ->where('status', 'active')
                ->where('workflow_step', 'etudiant_cree')
                ->where('annee_universitaire_id', $evaluation->annee_universitaire_id);
        })
            ->with(['notes' => function ($query) use ($evaluation) {
                $query->where('evaluation_id', $evaluation->id);
            }])
            ->orderBy('nom')
            ->get();

        $notesByEtudiant = $evaluation->notes
            ->whereIn('etudiant_id', $etudiants->pluck('id'))
            ->keyBy('etudiant_id');

        $etablissement = [
            'nom' => Setting::get('school_name', 'KLASSCI'),
            'adresse' => Setting::get('school_address', ''),
            'telephone' => Setting::get('school_phone', ''),
            'email' => Setting::get('school_email', ''),
            'logo' => Setting::get('school_logo', ''),
        ];

        $isBlank = false;
        $pdf = Pdf::loadView(
            'esbtp.notes.saisie-rapide-pdf',
            compact('evaluation', 'etudiants', 'anneeCourante', 'etablissement', 'notesByEtudiant', 'isBlank')
        );
        $pdf->setPaper('A4', 'portrait');

        $filename = 'evaluation_'.Str::slug($evaluation->titre).'_'.$evaluation->date_evaluation->format('d-m-Y').'.pdf';

        return [$pdf, $filename];
    }

    /**
     * Génère un lien externe temporaire pour une évaluation
     */
    public function generateExternalLink(Request $request, ESBTPEvaluation $evaluation)
    {
        $request->validate([
            'duree_heures' => 'required|integer|min:1|max:168', // Max 7 jours
            'enseignant_externe_nom' => 'nullable|string|max:255',
        ]);

        try {
            $evaluation->update([
                'token_saisie_externe' => \Str::random(64),
                'token_expire_at' => now()->addHours($request->duree_heures),
                'enseignant_externe_nom' => $request->enseignant_externe_nom,
            ]);

            $externalLink = route('external-grading.show', $evaluation->token_saisie_externe);

            return response()->json([
                'success' => true,
                'link' => $externalLink,
                'expires_at' => $evaluation->token_expire_at->format('d/m/Y à H:i'),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la génération du lien',
            ], 500);
        }
    }

    /**
     * Révoque un lien externe
     */
    public function revokeExternalLink(ESBTPEvaluation $evaluation)
    {
        try {
            $evaluation->update([
                'token_saisie_externe' => null,
                'token_expire_at' => null,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Lien révoqué avec succès',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la révocation',
            ], 500);
        }
    }

    /**
     * Récupère les évaluations avec liens externes actifs
     */
    public function getActiveExternalLinks()
    {
        $evaluations = ESBTPEvaluation::whereNotNull('token_saisie_externe')
            ->where('token_expire_at', '>', now())
            ->with(['classe', 'matiere', 'createdBy'])
            ->orderBy('token_expire_at', 'asc')
            ->get()
            ->map(function ($eval) {
                return [
                    'id' => $eval->id,
                    'titre' => $eval->titre,
                    'classe' => $eval->classe->name ?? 'N/A',
                    'matiere' => $eval->matiere->name ?? 'N/A',
                    'enseignant_externe_nom' => $eval->enseignant_externe_nom,
                    'expires_at' => $eval->token_expire_at->format('d/m/Y H:i'),
                    'expires_in_hours' => round($eval->token_expire_at->diffInHours(now(), false), 1),
                    'link' => route('external-grading.show', $eval->token_saisie_externe),
                ];
            });

        return response()->json($evaluations);
    }

    /**
     * Charge les matières disponibles pour une classe via AJAX (combinaisons globales).
     * Pattern identique à attendances.create pour cohérence UX.
     *
     * @return Response
     */
    public function loadMatieres(Request $request)
    {
        \Log::info('📚 [AJAX] loadMatieres - Début', [
            'classe_id' => $request->input('classe_id'),
            'user_id' => \Auth::id(),
        ]);

        try {
            $classeId = $request->input('classe_id');

            if (! $classeId) {
                return response()->json([
                    'success' => false,
                    'message' => 'ID de classe manquant',
                ], 400);
            }

            $classe = ESBTPClasse::findOrFail($classeId);

            // Récupérer les matières disponibles via combinaisons STRICTES filière+niveau
            // (pivot esbtp_matiere_filiere_niveau). 2 whereHas séparés donnaient un OR-logic
            // sur les combinaisons → matière liée à GTP-1A OU GBAT-2A apparaissait à tort
            // comme liée à GTP-2A.
            // Les listings GLOBAUX de ce controleur ont ete gardes en juin 2026,
            // pas ceux-ci : on les croyait proteges par leur portee. Ils ne le
            // sont pas — une ECUE ayant une ligne dans ce pivot y remonte.
            $matieres = ESBTPMatiere::where('is_active', true)
                ->btsOnly()
                ->whereHas('liaisonsFilieresNiveaux', function ($q) use ($classe) {
                    $q->where('filiere_id', $classe->filiere_id)
                        ->where('niveau_etude_id', $classe->niveau_etude_id);
                })
                ->orderBy('name')
                ->get();

            \Log::info('✅ [AJAX] loadMatieres - Matières trouvées', [
                'classe_id' => $classeId,
                'classe_nom' => $classe->name,
                'filiere_id' => $classe->filiere_id,
                'niveau_id' => $classe->niveau_etude_id,
                'nb_matieres' => $matieres->count(),
            ]);

            // Générer les options HTML pour le select
            $options = '<option value="">-- Sélectionner une matière --</option>';
            foreach ($matieres as $matiere) {
                $matiereNom = $matiere->name ?? 'Matière '.$matiere->id;
                $matiereCode = $matiere->code ? ' ('.$matiere->code.')' : '';
                $options .= '<option value="'.$matiere->id.'">'.$matiereNom.$matiereCode.'</option>';
            }

            return response()->json([
                'success' => true,
                'options' => $options,
                'count' => $matieres->count(),
                'classe' => [
                    'id' => $classe->id,
                    'nom' => $classe->name,
                    'filiere' => $classe->filiere->name ?? 'N/A',
                    'niveau' => $classe->niveau->name ?? 'N/A',
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('❌ [AJAX] loadMatieres - Erreur', [
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors du chargement des matières: '.$e->getMessage(),
            ], 500);
        }
    }

    public function coefficientsModal(Request $request)
    {
        try {
            if (! \Schema::hasTable('esbtp_matiere_coefficients')) {
                return response()->json([
                    'success' => false,
                    'message' => 'La table des coefficients est absente. Lancez la migration avant de configurer les coefficients.',
                ]);
            }

            $anneeUniversitaire = $this->anneeDemandeeOuCourante($request);
            if (! $anneeUniversitaire) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune année universitaire courante trouvée.',
                ], 404);
            }

            $classes = ESBTPClasse::where('is_active', true)
                ->with(['filiere', 'niveau'])
                ->get();

            $combos = $classes
                ->filter(function ($classe) {
                    return $classe->filiere_id
                        && $classe->niveau_etude_id
                        && $classe->filiere
                        && $classe->niveau;
                })
                ->unique(function ($classe) {
                    return $classe->filiere_id.'-'.$classe->niveau_etude_id;
                })
                ->values();

            $cards = $combos->map(function ($classe) use ($anneeUniversitaire) {
                $filiere = $classe->filiere;
                $niveau = $classe->niveau;

                if (! $filiere || ! $niveau) {
                    return null;
                }

                $matieres = ESBTPMatiere::where('is_active', true)
                    ->btsOnly()
                    ->whereHas('liaisonsFilieresNiveaux', function ($query) use ($filiere, $niveau) {
                        $query->where('filiere_id', $filiere->id)
                            ->where('niveau_etude_id', $niveau->id);
                    })
                    ->orderBy('name')
                    ->get();

                $coefficients = ESBTPMatiereCoefficient::where('filiere_id', $filiere->id)
                    ->where('niveau_etude_id', $niveau->id)
                    ->where('annee_universitaire_id', $anneeUniversitaire->id)
                    ->get()
                    ->keyBy('matiere_id');

                $configuredCount = 0;
                $matieresData = $matieres->map(function ($matiere) use ($coefficients, &$configuredCount) {
                    $coefficient = $coefficients[$matiere->id]->coefficient ?? null;
                    if ($coefficient !== null) {
                        $configuredCount++;
                    }

                    return [
                        'id' => $matiere->id,
                        'name' => $matiere->name,
                        'code' => $matiere->code,
                        'coefficient' => $coefficient,
                    ];
                });

                $totalCount = $matieres->count();
                $status = $totalCount === 0
                    ? 'empty'
                    : ($configuredCount === 0
                        ? 'missing'
                        : ($configuredCount === $totalCount ? 'complete' : 'partial'));

                return [
                    'filiere' => $filiere,
                    'niveau' => $niveau,
                    'matieres' => $matieresData,
                    'total' => $totalCount,
                    'configured' => $configuredCount,
                    'status' => $status,
                ];
            })->filter()->values();

            $html = view('esbtp.evaluations.partials.coefficients-modal', compact('cards', 'anneeUniversitaire'))->render();

            return response()->json([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $throwable) {
            \Log::error('Erreur chargement coefficients modal', [
                'error' => $throwable->getMessage(),
                'trace' => config('app.debug') ? $throwable->getTraceAsString() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur serveur lors du chargement des coefficients.',
            ], 500);
        }
    }

    public function updateCoefficients(Request $request)
    {
        $validated = $request->validate([
            'filiere_id' => 'required|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'required|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'periode' => 'nullable|in:semestre1,semestre2',
            'coefficients' => 'required|array',
            'coefficients.*' => 'nullable|numeric|min:0.1',
        ]);

        // Sous-lot α : coefficients par-période (default S1 si absent)
        $periode = $validated['periode'] ?? 'semestre1';

        $saved = 0;
        foreach ($validated['coefficients'] as $matiereId => $value) {
            if ($value === null || $value === '') {
                ESBTPMatiereCoefficient::where('matiere_id', $matiereId)
                    ->where('filiere_id', $validated['filiere_id'])
                    ->where('niveau_etude_id', $validated['niveau_etude_id'])
                    ->where('annee_universitaire_id', $validated['annee_universitaire_id'])
                    ->where('periode', $periode)
                    ->delete();

                continue;
            }

            ESBTPMatiereCoefficient::updateOrCreate([
                'matiere_id' => $matiereId,
                'filiere_id' => $validated['filiere_id'],
                'niveau_etude_id' => $validated['niveau_etude_id'],
                'annee_universitaire_id' => $validated['annee_universitaire_id'],
                'periode' => $periode,
            ], [
                'coefficient' => $value,
                'updated_by' => Auth::id(),
                'created_by' => Auth::id(),
            ]);
            $saved++;
        }

        return response()->json([
            'success' => true,
            'message' => 'Coefficients enregistrés.',
            'saved' => $saved,
            'periode' => $periode,
        ]);
    }

    /**
     * GET /coefficients/read — lit les coefficients pour une combinaison+période donnée.
     * Réutilisé par le modal coefficients étudiant pour switch S1/S2 sans reload page.
     */
    public function readCoefficients(Request $request)
    {
        $validated = $request->validate([
            'filiere_id' => 'required|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'required|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'periode' => 'required|in:semestre1,semestre2',
        ]);

        $rows = ESBTPMatiereCoefficient::where('filiere_id', $validated['filiere_id'])
            ->where('niveau_etude_id', $validated['niveau_etude_id'])
            ->where('annee_universitaire_id', $validated['annee_universitaire_id'])
            ->where('periode', $validated['periode'])
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->matiere_id] = (float) $r->coefficient;
        }

        return response()->json([
            'success' => true,
            'periode' => $validated['periode'],
            'coefficients' => $map,
        ]);
    }

    /**
     * Sous-lot δ — POST /coefficients/copy
     * Copie les coefficients d'une période vers une autre.
     * Modes :
     *   - override : remplace les cibles existantes
     *   - merge : skip les cibles déjà configurées
     * dry_run=1 : retourne juste un preview (matières affectées + valeurs)
     */
    public function copyCoefficients(Request $request)
    {
        $validated = $request->validate([
            'filiere_id' => 'required|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'required|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'source_periode' => 'required|in:semestre1,semestre2',
            'target_periode' => 'required|in:semestre1,semestre2|different:source_periode',
            'mode' => 'required|in:override,merge',
            'dry_run' => 'nullable|boolean',
        ]);

        $dryRun = (bool) ($validated['dry_run'] ?? false);
        $sources = ESBTPMatiereCoefficient::with('matiere:id,name,code')
            ->where('filiere_id', $validated['filiere_id'])
            ->where('niveau_etude_id', $validated['niveau_etude_id'])
            ->where('annee_universitaire_id', $validated['annee_universitaire_id'])
            ->where('periode', $validated['source_periode'])
            ->get();

        $targets = ESBTPMatiereCoefficient::where('filiere_id', $validated['filiere_id'])
            ->where('niveau_etude_id', $validated['niveau_etude_id'])
            ->where('annee_universitaire_id', $validated['annee_universitaire_id'])
            ->where('periode', $validated['target_periode'])
            ->get()
            ->keyBy('matiere_id');

        $preview = ['create' => [], 'update' => [], 'skip' => []];
        foreach ($sources as $src) {
            $existing = $targets->get($src->matiere_id);
            $row = [
                'matiere_id' => $src->matiere_id,
                'matiere_name' => $src->matiere->name ?? '#'.$src->matiere_id,
                'matiere_code' => $src->matiere->code ?? null,
                'source_value' => (float) $src->coefficient,
                'target_existing_value' => $existing ? (float) $existing->coefficient : null,
            ];

            if (! $existing) {
                $preview['create'][] = $row;
            } elseif ($validated['mode'] === 'override') {
                $row['action'] = $existing->coefficient == $src->coefficient ? 'unchanged' : 'overridden';
                $preview['update'][] = $row;
            } else {
                $preview['skip'][] = $row + ['reason' => 'Cible déjà configurée (mode merge)'];
            }
        }

        if ($dryRun) {
            return response()->json([
                'success' => true,
                'dry_run' => true,
                'summary' => [
                    'will_create' => count($preview['create']),
                    'will_update' => count($preview['update']),
                    'will_skip' => count($preview['skip']),
                    'source_total' => $sources->count(),
                ],
                'preview' => $preview,
            ]);
        }

        // Real run
        $created = 0;
        $updated = 0;
        $skipped = 0;
        foreach ($sources as $src) {
            $existing = $targets->get($src->matiere_id);
            if ($existing && $validated['mode'] === 'merge') {
                $skipped++;

                continue;
            }
            ESBTPMatiereCoefficient::updateOrCreate([
                'matiere_id' => $src->matiere_id,
                'filiere_id' => $validated['filiere_id'],
                'niveau_etude_id' => $validated['niveau_etude_id'],
                'annee_universitaire_id' => $validated['annee_universitaire_id'],
                'periode' => $validated['target_periode'],
            ], [
                'coefficient' => $src->coefficient,
                'updated_by' => Auth::id(),
                'created_by' => Auth::id(),
            ]);
            if ($existing) {
                $updated++;
            } else {
                $created++;
            }
        }

        return response()->json([
            'success' => true,
            'dry_run' => false,
            'message' => "Copie {$validated['source_periode']} → {$validated['target_periode']} effectuée.",
            'summary' => ['created' => $created, 'updated' => $updated, 'skipped' => $skipped],
        ]);
    }

    /**
     * Sous-lot δ — GET /coefficients/completion
     * Retourne le statut de complétude d'une combinaison (filière+niveau+année+période).
     */
    public function coefficientsCompletion(Request $request)
    {
        $validated = $request->validate([
            'classe_id' => 'nullable|exists:esbtp_classes,id',
            'filiere_id' => 'nullable|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'nullable|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'periode' => 'required|in:semestre1,semestre2',
        ]);

        $filiereId = $validated['filiere_id'] ?? null;
        $niveauId = $validated['niveau_etude_id'] ?? null;
        if (! empty($validated['classe_id'])) {
            $classe = ESBTPClasse::find($validated['classe_id']);
            $filiereId = $filiereId ?: $classe?->filiere_id;
            $niveauId = $niveauId ?: $classe?->niveau_etude_id;
        }

        if (! $filiereId || ! $niveauId) {
            return response()->json([
                'success' => false,
                'message' => 'classe_id (ou filiere_id+niveau_etude_id) requis pour calculer la complétude.',
            ], 422);
        }

        // Matières applicables. Attention, le commentaire d'origine annonçait ici
        // le pivot canonique `esbtp_matiere_filiere_niveau` : c'est faux, ce sont
        // les deux pivots PLATS, dont le produit invente des couples que la
        // maquette ne porte pas.
        //
        // CETTE METHODE A UN APPELANT, contrairement a ce que cette ligne a
        // affirme un temps : `student-coefficients-modal.blade.php`
        // (`refreshCompletion()`) l'appelle a chaque changement de periode et
        // en remplit la barre « Complet / Incomplet » du modal des
        // coefficients. Une revue s'est appuyee sur cette phrase fausse pour
        // recommander de SUPPRIMER la route — ce qui aurait casse la barre sur
        // les huit instances. Le cout d'un commentaire faux n'est pas qu'il
        // trompe : c'est qu'il est cru.
        //
        // On ne change donc pas la lecture des pivots ici — elle est affichee,
        // et la corriger deplacerait un chiffre visible sans mesure prealable.
        // C'est une dette nommee, pas une dette ignoree : le decompte peut
        // surestimer le total sur une filiere dont les deux pivots plats se
        // croisent. On ferme en revanche la porte aux ECUE, comme les deux
        // methodes voisines du meme fichier.
        $matieresQuery = ESBTPMatiere::query()
            ->where('is_active', true)
            ->btsOnly()
            ->whereHas('filieres', fn ($q) => $q->where('esbtp_filieres.id', $filiereId))
            ->whereHas('niveaux', fn ($q) => $q->where('esbtp_niveau_etudes.id', $niveauId));

        $allMatieres = $matieresQuery->get(['id', 'name', 'code']);
        $total = $allMatieres->count();

        $configured = ESBTPMatiereCoefficient::where('filiere_id', $filiereId)
            ->where('niveau_etude_id', $niveauId)
            ->where('annee_universitaire_id', $validated['annee_universitaire_id'])
            ->where('periode', $validated['periode'])
            ->pluck('coefficient', 'matiere_id');

        $missing = $allMatieres->filter(fn ($m) => ! $configured->has($m->id))->values();

        $status = $total === 0
            ? 'unknown'
            : ($configured->count() >= $total ? 'complete'
                : ($configured->count() === 0 ? 'unconfigured' : 'incomplete'));

        return response()->json([
            'success' => true,
            'periode' => $validated['periode'],
            'configured_count' => $configured->count(),
            'total_count' => $total,
            'status' => $status,
            'missing_matieres' => $missing->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'code' => $m->code])->all(),
        ]);
    }

    public function checkCoefficient(Request $request)
    {
        $validated = $request->validate([
            'classe_id' => 'required|exists:esbtp_classes,id',
            'matiere_id' => 'required|exists:esbtp_matieres,id',
        ]);
        $anneeUniversitaire = $this->anneeDemandeeOuCourante($request);
        if (! $anneeUniversitaire) {
            return response()->json([
                'success' => false,
                'missing' => true,
                'message' => 'Aucune année universitaire courante trouvée.',
            ], 404);
        }

        $coefficient = $this->getCoefficientForCombination(
            $validated['classe_id'],
            $validated['matiere_id'],
            $anneeUniversitaire->id
        );

        if ($coefficient === null) {
            return response()->json([
                'success' => false,
                'missing' => true,
                'message' => 'Coefficient non configuré pour cette combinaison.',
                'config_url' => route('esbtp.evaluations.index', ['open_coefficients' => 1]),
            ]);
        }

        return response()->json([
            'success' => true,
            'coefficient' => $coefficient,
        ]);
    }

    private function getCoefficientForCombination($classeId, $matiereId, $anneeUniversitaireId)
    {
        $classe = ESBTPClasse::find($classeId);
        if (! $classe || ! $classe->filiere_id || ! $classe->niveau_etude_id) {
            return null;
        }

        $record = ESBTPMatiereCoefficient::where('matiere_id', $matiereId)
            ->where('filiere_id', $classe->filiere_id)
            ->where('niveau_etude_id', $classe->niveau_etude_id)
            ->where('annee_universitaire_id', $anneeUniversitaireId)
            ->first();

        return $record?->coefficient;
    }

    private function anneeDemandeeOuCourante(Request $request): ?ESBTPAnneeUniversitaire
    {
        $request->validate(['annee_universitaire_id' => ['nullable', 'integer', 'exists:esbtp_annee_universitaires,id']]);

        return $request->filled('annee_universitaire_id')
            ? ESBTPAnneeUniversitaire::findOrFail($request->integer('annee_universitaire_id'))
            : ESBTPAnneeUniversitaire::anneeCourante();
    }

    /**
     * Get evaluations for a specific class and subject (AJAX API)
     * Used in the new notes system for grid display
     *
     * @param  int  $classId
     * @param  int  $matiereId
     * @return JsonResponse
     */
    public function byClassMatiere(Request $request, $classId, $matiereId)
    {
        // Ces données contiennent les notes nominatives. Les droits et le
        // périmètre enseignant se vérifient AVANT le try/catch métier afin
        // qu'un refus 403 ne soit jamais converti en erreur serveur 500.
        $user = $request->user();
        abort_unless($user && (
            $user->can('notes.view') || $user->can('notes.view_own')
            || $user->can('notes.create') || $user->can('notes.edit')
            || $user->can('notes.manage_own') || $user->can('lmd.notes.view')
            || $user->can('lmd.notes.manage')
        ), 403);

        $anneeAutorisee = $this->anneeDemandeeOuCourante($request);
        if ($anneeAutorisee && $user->can('identity.teach') && ! $user->can('identity.coordinate')) {
            $evaluationConfiee = ESBTPEvaluation::query()
                ->where('classe_id', $classId)
                ->where('matiere_id', $matiereId)
                ->where('annee_universitaire_id', $anneeAutorisee->id)
                ->where(fn ($q) => $q
                    ->where('enseignant_id', $user->id)
                    ->orWhere('created_by', $user->id))
                ->exists();

            $teacherId = $user->teacherProfile?->id;
            $classePlanifiee = $teacherId && \App\Models\ESBTPSeanceCours::query()
                ->join('esbtp_emploi_temps', 'esbtp_seance_cours.emploi_temps_id', '=', 'esbtp_emploi_temps.id')
                ->where('esbtp_seance_cours.teacher_id', $teacherId)
                ->where('esbtp_seance_cours.classe_id', $classId)
                ->where('esbtp_emploi_temps.annee_universitaire_id', $anneeAutorisee->id)
                ->exists();

            // Le pivot matière vaut pour l'année, pas pour une classe : il ne
            // suffit pas à lui seul pour lire les notes d'une autre cohorte.
            $matiereConfiee = ! $evaluationConfiee && $classePlanifiee && DB::table('esbtp_enseignant_matiere')
                ->where('enseignant_id', $user->id)
                ->where('matiere_id', $matiereId)
                ->where('annee_universitaire_id', $anneeAutorisee->id)
                ->where('is_active', true)
                ->exists();

            $seanceConfiee = ! $evaluationConfiee && ! $matiereConfiee && $teacherId
                && \App\Models\ESBTPSeanceCours::query()
                    ->join('esbtp_emploi_temps', 'esbtp_seance_cours.emploi_temps_id', '=', 'esbtp_emploi_temps.id')
                    ->where('esbtp_seance_cours.teacher_id', $teacherId)
                    ->where('esbtp_seance_cours.classe_id', $classId)
                    ->where('esbtp_seance_cours.matiere_id', $matiereId)
                    ->where('esbtp_emploi_temps.annee_universitaire_id', $anneeAutorisee->id)
                    ->exists();

            abort_unless($evaluationConfiee || $matiereConfiee || $seanceConfiee, 403,
                'Cette classe et cette matière ne vous sont pas confiées pour cette année.');
        }

        try {
            \Log::info('📚 [API] byClassMatiere - Request received', [
                'class_id' => $classId,
                'matiere_id' => $matiereId,
                'user_id' => auth()->id(),
            ]);

            // Validate class exists
            $classe = ESBTPClasse::find($classId);
            if (! $classe) {
                return response()->json([
                    'success' => false,
                    'message' => 'Classe non trouvée.',
                ], 404);
            }

            // Validate subject exists
            $matiere = ESBTPMatiere::find($matiereId);
            if (! $matiere) {
                return response()->json([
                    'success' => false,
                    'message' => 'Matière non trouvée.',
                ], 404);
            }

            $anneeCourante = $anneeAutorisee;
            if (! $anneeCourante) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune année universitaire active.',
                ], 400);
            }

            // Get evaluations for this class, subject, and academic year
            $evaluations = ESBTPEvaluation::with(['notes.etudiant'])
                ->where('classe_id', $classId)
                ->where('matiere_id', $matiereId)
                ->where('annee_universitaire_id', $anneeCourante->id)
                ->whereIn('status', ['scheduled', 'in_progress', 'completed'])
                ->orderBy('date_evaluation', 'desc')
                ->get()
                ->map(function ($evaluation) {
                    return [
                        'id' => $evaluation->id,
                        'titre' => $evaluation->titre,
                        'date_evaluation' => $evaluation->date_evaluation,
                        'bareme' => $evaluation->bareme,
                        'coefficient' => $evaluation->coefficient,
                        'type' => $evaluation->type,
                        'periode' => $evaluation->periode,
                        'notes' => $evaluation->notes->map(function ($note) {
                            return [
                                'id' => $note->id,
                                'etudiant_id' => $note->etudiant_id,
                                'note' => $note->note,
                                'is_absent' => $note->is_absent ?? false,
                                'observation' => $note->observation,
                                'submission_status' => $note->submission_status ?? ESBTPNote::SUBMISSION_SUBMITTED,
                            ];
                        })->keyBy('etudiant_id'),
                    ];
                });

            // Les copies d'un examen encore anonyme ne se saisissent que par
            // numéro : la grille nominative ne reçoit ni leurs notes, ni les
            // noms en face. Elle renvoie vers la saisie par numéros.
            $sousAnonymat = app(\App\Domain\Examens\FeuilleDeNotesDeLExamen::class)
                ->evaluationsSousAnonymat($evaluations->pluck('id'));
            $evaluations = $evaluations->map(function (array $e) use ($sousAnonymat) {
                if (! $sousAnonymat->contains((int) $e['id'])) {
                    return $e + ['anonyme' => false];
                }

                return array_merge($e, [
                    'anonyme' => true,
                    'notes' => collect(),
                    'saisie_url' => route('esbtp.lmd.notes.saisie', $e['id']),
                ]);
            });

            \Log::info('✅ [API] byClassMatiere - Success', [
                'class_id' => $classId,
                'class_name' => $classe->name,
                'matiere_id' => $matiereId,
                'matiere_name' => $matiere->name,
                'evaluation_count' => $evaluations->count(),
            ]);

            // Construire notesData au format attendu par le frontend :
            // { studentId: { evaluationId: noteValue, evaluationId_absent: true/false } }
            $notesMap = [];
            $notesMetaMap = [];
            $canEditNotes = Auth::user()?->can('notes.edit') ?? false;
            foreach ($evaluations as $eval) {
                foreach ($eval['notes'] as $etudiantId => $noteData) {
                    $notesMap[$etudiantId][$eval['id']] = $noteData['note'];
                    $notesMap[$etudiantId][$eval['id'].'_absent'] = ($noteData['is_absent'] ?? false) ? true : false;
                    $status = $noteData['submission_status'] ?? ESBTPNote::SUBMISSION_SUBMITTED;
                    $notesMetaMap[$etudiantId][$eval['id']] = [
                        'submission_status' => $status,
                        'is_locked' => $status === ESBTPNote::SUBMISSION_SUBMITTED && ! $canEditNotes,
                    ];
                }
            }

            return response()->json([
                'success' => true,
                'class' => [
                    'id' => $classe->id,
                    'name' => $classe->name,
                    'filiere' => $classe->filiere->name ?? null,
                    'niveau' => $classe->niveau->name ?? null,
                ],
                'matiere' => [
                    'id' => $matiere->id,
                    'name' => $matiere->name,
                    'code' => $matiere->code,
                ],
                'evaluations' => $evaluations,
                'notes' => $notesMap,
                'notes_meta' => $notesMetaMap,
                'can_edit_submitted_notes' => $canEditNotes,
                'evaluation_count' => $evaluations->count(),
            ]);

        } catch (\Exception $e) {
            \Log::error('❌ [API] byClassMatiere - Error', [
                'class_id' => $classId,
                'matiere_id' => $matiereId,
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération des évaluations.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}

