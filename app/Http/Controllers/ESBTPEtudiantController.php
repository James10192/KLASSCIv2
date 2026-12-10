<?php

namespace App\Http\Controllers;

use App\Domain\BtsTroncCommun\BtsUiPresenter;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEtudiantDocument;
use App\Rules\MotDePasseNonGenerique;
use App\Services\Documents\StockageDocumentEtudiant;
use App\Services\UserService;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\User;
use App\Services\ESBTPInscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Arr;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Permission\Models\Role;
use App\Models\ESBTPParent;
use App\Models\ESBTPInscription;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Services\InscriptionWorkflowService;
use App\Services\ClasseManagementService;
use App\Services\FuzzyNameMatcher;
use App\Services\DocumentPrintGuard;
use App\Services\Documents\MoyennesAnnuellesDuCertificat;
use App\Services\Frais\SoldesParSouscription;

class ESBTPEtudiantController extends Controller
{
    protected $inscriptionService;
    protected $inscriptionWorkflowService;
    protected $classeManagementService;
    protected $btsUiPresenter;

    /**
     * Constructeur avec injection du service d'inscription
     */
    public function __construct(
        ESBTPInscriptionService $inscriptionService,
        InscriptionWorkflowService $inscriptionWorkflowService,
        ClasseManagementService $classeManagementService,
        BtsUiPresenter $btsUiPresenter
    ) {
        $this->inscriptionService = $inscriptionService;
        $this->inscriptionWorkflowService = $inscriptionWorkflowService;
        $this->classeManagementService = $classeManagementService;
        $this->btsUiPresenter = $btsUiPresenter;
        $this->middleware('auth');
        // Plus de `show` : la fiche étudiant est servie par ESBTPStudentController,
        // et la méthode morte qui vivait ici a été retirée. Laisser son nom dans
        // cette liste ne protégeait rien et entretenait la confusion entre les
        // deux contrôleurs.
        $this->middleware('permission:students.view', ['only' => ['index']]);
        $this->middleware('permission:students.create', ['only' => ['create', 'store']]);
        $this->middleware('permission:students.edit', ['only' => ['edit', 'update', 'createUserAccount', 'resetPassword']]);
        $this->middleware('permission:students.delete', ['only' => ['destroy']]);
    }

    /**
     * Afficher la liste des étudiants.
     */
    public function index(Request $request, FuzzyNameMatcher $matcher)
    {
        // Récupérer les filtres de recherche
        $search = $request->input('search');
        $filiere = $request->input('filiere');
        $niveau = $request->input('niveau');
        $annee = $request->input('annee');
        $status = $request->input('status');

        // Construire la requête avec les filtres
        $baseQuery = ESBTPEtudiant::query()
            ->with(['user', 'inscriptions' => function ($q) {
                $q->with([
                    'filiere',
                    'niveau',
                    'classe',
                    'anneeUniversitaire',
                    'phases.classe.filiere',
                    'inscriptionOrigine.classe.filiere',
                    'inscriptionSpecialisation.classe.filiere',
                ]);
            }]);

        if ($status) {
            $baseQuery->where('statut', $status);
        }

        if ($filiere || $niveau || $annee) {
            $baseQuery->whereHas('inscriptions', function ($q) use ($filiere, $niveau, $annee) {
                if ($filiere) {
                    $q->where('filiere_id', $filiere);
                }
                if ($niveau) {
                    $q->where('niveau_id', $niveau);
                }
                if ($annee) {
                    $q->where('annee_universitaire_id', $annee);
                }
            });
        }

        // Infinite scroll : 30 items par "page" (sentinel charge la suivante)
        $perPage = (int) $request->input('per_page', 30);
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        if ($search) {
            $candidatesQuery = clone $baseQuery;

            // Préfiltrage rapide pour limiter le volume de données à scorer
            $candidatesQuery->where(function ($q) use ($search) {
                $q->where('matricule', 'like', "%{$search}%")
                  ->orWhere('nom', 'like', "%{$search}%")
                  ->orWhere('prenoms', 'like', "%{$search}%")
                  ->orWhere('telephone', 'like', "%{$search}%")
                  ->orWhere('email_personnel', 'like', "%{$search}%");
            });

            $candidates = $candidatesQuery
                ->limit(200)
                ->get();

            $scored = $matcher->match($search, $candidates, function ($etudiant) {
                return [
                    'matricule' => $etudiant->matricule,
                    'nom' => $etudiant->nom,
                    'prenoms' => $etudiant->prenoms,
                    'full_name' => trim(($etudiant->prenoms ?? '') . ' ' . ($etudiant->nom ?? '')),
                    'telephone' => $etudiant->telephone,
                    'email' => $etudiant->email_personnel ?: $etudiant->email,
                ];
            }, [
                'threshold' => 35,
                'limit' => 150,
                'boosts' => [
                    'matricule' => 20,
                    'full_name' => 8,
                ],
            ]);

            $total = $scored->count();
            $items = $scored->forPage($currentPage, $perPage)->values();

            $etudiants = new LengthAwarePaginator(
                $items,
                $total,
                $perPage,
                $currentPage,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            );

            $etudiants->appends($request->query());
        } else {
            $etudiants = $baseQuery->orderByDesc('created_at')->paginate($perPage)->appends($request->query());
        }

        $etudiants->setCollection(
            $etudiants->getCollection()->map(function (ESBTPEtudiant $etudiant) {
                $etudiant->setAttribute('bts_journey_ui', $this->btsUiPresenter->forStudent($etudiant));

                return $etudiant;
            })
        );

        // Récupérer les listes pour les filtres
        $filieres = ESBTPFiliere::where('is_active', true)->get();
        $niveaux = ESBTPNiveauEtude::where('is_active', true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy('start_date', 'desc')->get();

        // Étudiants pour modal Réinscription groupée : source unique via BulkReinscriptionService
        // (utilisée aussi par reinscription.index). Garantit cohérence cross-pages.
        try {
            $etudiantsForBulk = app(\App\Services\Reinscription\BulkReinscriptionService::class)
                ->listEligibleStudents();
        } catch (\Throwable $e) {
            \Log::warning('Bulk eligible students fetch failed', ['error' => $e->getMessage()]);
            $etudiantsForBulk = collect();
        }

        if ($request->ajax()) {
            return response()->json([
                'html' => view('esbtp.etudiants.partials.results', [
                    'etudiants' => $etudiants,
                ])->render(),
                'url' => $request->fullUrl(),
            ]);
        }

        return view('esbtp.etudiants.index', compact(
            'etudiants',
            'etudiantsForBulk',
            'filieres',
            'niveaux',
            'annees',
            'search',
            'filiere',
            'niveau',
            'annee',
            'status'
        ));
    }

    /**
     * Afficher le formulaire de création d'étudiant.
     */
    public function create()
    {
        // Rediriger vers la page d'inscription qui est plus complète
        return redirect()->route('esbtp.inscriptions.create')
            ->with('info', 'Veuillez utiliser le formulaire d\'inscription pour ajouter un nouvel étudiant.');

        // Code commenté - anciennes données pour le formulaire
        /*
        $filieres = ESBTPFiliere::where('is_active', true)->get();
        $niveaux = ESBTPNiveauEtude::where('is_active', true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy('start_date', 'desc')->get();
        $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();

        return view('esbtp.etudiants.create', compact(
            'filieres',
            'niveaux',
            'annees',
            'anneeEnCours'
        ));
        */
    }

    /**
     * Enregistrer un nouvel étudiant.
     */
    public function store(Request $request)
    {
        // Ce journal ecrivait `$request->all()` : l etat civil complet d un eleve
        // souvent mineur, et les coordonnees de ses parents — soit PLUS que ce
        // que le correctif du 4 septembre a retire cent lignes plus bas, dans
        // cette meme methode. Le contournement etait ici, en premiere
        // instruction, avant meme la validation.
        //
        // On garde ce qui sert a deboguer : qui saisit, et depuis quel ecran.
        \Illuminate\Support\Facades\Log::info('Tentative de creation d un etudiant', [
            'par_utilisateur' => auth()->id(),
            'avec_photo' => $request->hasFile('photo'),
        ]);

        // Validation des données de base de l'étudiant
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'prenoms' => 'required|string|max:255',
            'genre' => 'required|in:M,F',
            'date_naissance' => 'nullable|date',
            'telephone' => 'required|string|max:20',
            ...\App\Http\Requests\Etudiants\ReglesEmailsEtudiant::creation(),
            'ville' => 'nullable|string|max:255',
            'commune' => 'nullable|string|max:255',
            'photo' => 'nullable|image|max:2048',

            // Données pour l'inscription
            'filiere_id' => 'required|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'required|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'classe_id' => 'nullable|exists:esbtp_classes,id',
            'date_admission' => 'required|date',
            'statut' => 'required|in:actif,inactif',

            // Validation conditionnelle des données des parents
            'parents.*.nom' => 'required_without:parents.*.parent_id|string|max:255|nullable',
            'parents.*.prenoms' => 'required_without:parents.*.parent_id|string|max:255|nullable',
            'parents.*.relation' => 'required_without:parents.*.parent_id|string|max:50|nullable',
            'parents.*.telephone' => 'required_without:parents.*.parent_id|string|max:20|nullable',
            'parents.*.parent_id' => 'nullable|exists:esbtp_parents,id',
        ]);

        if ($validator->fails()) {
            return redirect()
                ->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            DB::beginTransaction();

            // Ajout de logs pour déboguer
            \Illuminate\Support\Facades\Log::info('Début de la transaction pour la création d\'un étudiant');

            // Préparer les données de l'étudiant
            $etudiantData = [
                'nom' => $request->nom,
                'prenoms' => $request->prenoms,
                'sexe' => $request->genre,
                'date_naissance' => $request->date_naissance,
                'telephone' => $request->telephone,
                'email_personnel' => $request->email_personnel,
                'adresse' => ($request->ville && $request->commune) ? $request->ville . ', ' . $request->commune : null,
                'statut' => $request->statut ?? 'actif',
                'creer_compte_utilisateur' => $request->create_account ? true : false,
            ];

            // La photo se range MAINTENANT, et sa valeur part dans `photo`, qui est
            // assignable en masse.
            //
            // Cette ligne posait l objet televerse dans `photo_file`. Son unique
            // lecteur a disparu le 3 mars 2025 : depuis, la cle etait silencieusement
            // ecartee a l assignation de masse, et l ecran principal de creation
            // d etudiant JETAIT les photos. Les sauvegardes le disent — une seule
            // photo non nulle sur 1581 etudiants sur un export d abidjan, zero sur
            // 2767 sur un autre. Le formulaire acceptait la photo, prevenait qu il
            // faudrait la reselectionner apres un rechargement, et ne l enregistrait
            // jamais.
            if ($request->hasFile('photo')) {
                $etudiantData['photo'] = app(\App\Services\Photos\StockagePhoto::class)
                    ->enregistrer($request->file('photo'), 'etudiant');
            }

            // Préparer les données d'inscription
            $inscriptionData = [
                'filiere_id' => $request->filiere_id,
                'niveau_id' => $request->niveau_etude_id,
                'annee_universitaire_id' => $request->annee_universitaire_id,
                'classe_id' => $request->classe_id,
                'date_inscription' => $request->date_admission,
                'type_inscription' => 'première_inscription',
                'status' => 'en_attente',
                'montant_scolarite' => 0, // À définir plus tard
                'frais_inscription' => 0, // À définir plus tard
            ];

            // Préparer les données des parents
            $parentsData = [];
            if ($request->has('parents')) {
                foreach ($request->parents as $index => $parentData) {
                    // Vérifier si c'est un parent existant
                    if (isset($parentData['parent_id']) && !empty($parentData['parent_id'])) {
                        $parentsData[] = [
                            'id' => $parentData['parent_id'],
                            'relation' => $parentData['relation'] ?? 'tuteur',
                            'is_tuteur' => $index === 0 ? true : false,
                        ];
                        continue;
                    }

                    // Vérifier si c'est un nouveau parent valide
                    if (!empty($parentData['nom']) && !empty($parentData['prenoms']) && !empty($parentData['telephone'])) {
                        $parentsData[] = [
                            'nom' => $parentData['nom'],
                            'prenoms' => $parentData['prenoms'],
                            'relation' => $parentData['relation'] ?? 'tuteur',
                            'is_tuteur' => $index === 0 ? true : false,
                            'telephone' => $parentData['telephone'],
                            'email' => $parentData['email'] ?? null,
                            'profession' => $parentData['profession'] ?? null,
                            'adresse' => $parentData['adresse'] ?? null,
                            'creer_compte_utilisateur' => false, // Ne pas créer de compte pour les parents par défaut
                        ];
                    }
                }
            }

            // Appeler le service pour créer l'inscription
            $parentData = !empty($parentsData) ? $parentsData[0] : null;

            // Ce journal contenait `etudiantData` et `parentData` EN ENTIER : nom,
            // prenoms, date de naissance, telephone, courriel personnel, adresse —
            // l etat civil complet d un eleve souvent mineur, et les coordonnees de
            // ses parents. Ecrit a chaque creation, conserve quatorze jours, lisible
            // par le support, repris dans les sauvegardes, sur six ecoles.
            //
            // C est exactement ce que LogRequests masque deja pour le portail public
            // de candidature. Le contournement etait ici, en dur dans le controleur,
            // hors de portee de cette liste de champs.
            //
            // On garde ce qui sert a deboguer — vers quelle classe, avec ou sans
            // parent, par qui — et rien de ce qui identifie une personne.
            \Illuminate\Support\Facades\Log::info("Appel au service d'inscription", [
                'classe_id' => $inscriptionData['classe_id'] ?? null,
                'annee_universitaire_id' => $inscriptionData['annee_universitaire_id'] ?? null,
                'champs_etudiant' => count($etudiantData),
                'avec_parent' => $parentData !== null,
                'par' => Auth::id(),
            ]);

            $result = $this->inscriptionService->createInscription(
                $etudiantData,
                $inscriptionData,
                $parentData,
                null, // Pas de paiement initial pour le moment
                Auth::id()
            );

            // Ajouter les parents supplémentaires si nécessaire
            if ($result['success'] && count($parentsData) > 1) {
                $etudiant = $result['etudiant'];

                for ($i = 1; $i < count($parentsData); $i++) {
                    $parentData = $parentsData[$i];

                    // Si c'est un parent existant
                    if (isset($parentData['id'])) {
                        $etudiant->parents()->attach($parentData['id'], [
                            'relation' => $parentData['relation'],
                            'is_tuteur' => $parentData['is_tuteur'],
                        ]);
                    }
                    // Si c'est un nouveau parent
                    else {
                        $parent = $this->inscriptionService->createOrUpdateParent($parentData, Auth::id());
                        $etudiant->parents()->attach($parent->id, [
                            'relation' => $parentData['relation'],
                            'is_tuteur' => $parentData['is_tuteur'],
                        ]);
                    }
                }
            }

            DB::commit();

            // Ajout de logs pour déboguer
            \Illuminate\Support\Facades\Log::info('Transaction commitée avec succès', ['result' => $result]);

            if ($result['success']) {
                $etudiant = $result['etudiant'];

                // Préparer l'affichage des informations du compte généré
                $accountInfo = null;
                if (isset($etudiant->user_id) && $etudiant->user_id) {
                    $user = User::find($etudiant->user_id);
                    $accountInfo = [
                        'username' => $user->username,
                        'password' => $etudiantData['password_generated'] ?? null,
                    ];
                }

                return redirect()
                    ->route('esbtp.etudiants.show', $etudiant->id)
                    ->with('success', 'Étudiant inscrit avec succès!')
                    ->with('account_info', $accountInfo);
            } else {
                throw new \Exception($result['message']);
            }

        } catch (\Exception $e) {
            DB::rollBack();

            // Ajout de logs pour déboguer
            \Illuminate\Support\Facades\Log::error('Erreur lors de la création d\'un étudiant', [
                'message' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return redirect()
                ->back()
                ->with('error', 'Erreur lors de l\'inscription: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Afficher le formulaire de modification d'un étudiant.
     */
    public function edit(ESBTPEtudiant $etudiant)
    {
        // Charger les relations nécessaires
        $etudiant->load(['user', 'parents', 'inscriptions.filiere', 'inscriptions.niveau', 'inscriptions.classe']);

        // Récupérer les données pour les selects
        $filieres = ESBTPFiliere::where('is_active', true)->get();
        $niveaux = ESBTPNiveauEtude::where('is_active', true)->get();
        $classes = ESBTPClasse::where('is_active', true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy('start_date', 'desc')->get();

        // Récupérer l'inscription la plus récente pour la génération du matricule
        // Priorité : inscription de l'année courante active > inscription la plus récente (any status)
        $inscriptionRecente = $etudiant->inscriptions()
            ->with(['niveau', 'filiere', 'classe.niveau'])
            ->whereHas('anneeUniversitaire', function($query) {
                $query->where('is_current', true);
            })
            ->whereRaw('LOWER(status) = ?', ['active'])
            ->first();

        // Si pas d'inscription active cette année, prendre n'importe quelle inscription de l'année courante
        if (!$inscriptionRecente) {
            $inscriptionRecente = $etudiant->inscriptions()
                ->with(['niveau', 'filiere', 'classe.niveau'])
                ->whereHas('anneeUniversitaire', function($query) {
                    $query->where('is_current', true);
                })
                ->first();
        }

        // Si toujours rien, prendre la plus récente toutes années confondues
        if (!$inscriptionRecente) {
            $inscriptionRecente = $etudiant->inscriptions()
                ->with(['niveau', 'filiere', 'classe.niveau'])
                ->orderByDesc('created_at')
                ->first();
        }

        // Extraire les infos pour la génération du matricule
        $niveauEtudeCode = null;
        $filiereIdForMatricule = null;

        if ($inscriptionRecente) {
            // Essayer d'abord depuis la classe (plus fiable)
            if ($inscriptionRecente->classe && $inscriptionRecente->classe->niveau) {
                $niveauEtudeCode = $inscriptionRecente->classe->niveau->code;
            }
            // Sinon depuis l'inscription directement
            elseif ($inscriptionRecente->niveau) {
                $niveauEtudeCode = $inscriptionRecente->niveau->code;
            }
            // FALLBACK: Extraire depuis le nom de la classe (ex: "BTS 1A Génie Civil" → "1A")
            elseif ($inscriptionRecente->classe && $inscriptionRecente->classe->name) {
                $classeName = $inscriptionRecente->classe->name;
                // Patterns communs: "BTS 1A ...", "BTS 2A ...", "Licence 1 ...", "L1 ...", "M1 ..."
                if (preg_match('/\b(1A|2A|L1|L2|L3|L3Pro|M1|M2|5A)\b/i', $classeName, $matches)) {
                    $niveauEtudeCode = strtoupper($matches[1]);
                    \Log::debug('Niveau code extrait du nom de classe', [
                        'classe_name' => $classeName,
                        'extracted_code' => $niveauEtudeCode
                    ]);
                }
            }

            // Filière depuis l'inscription
            $filiereIdForMatricule = $inscriptionRecente->filiere_id;
        }

        // Debug détaillé pour diagnostic
        \Log::debug('Matricule generation - inscription lookup', [
            'etudiant_id' => $etudiant->id,
            'etudiant_matricule' => $etudiant->matricule,
            'inscription_found' => $inscriptionRecente ? true : false,
            'inscription_id' => $inscriptionRecente?->id,
            'inscription_status' => $inscriptionRecente?->status,
            'classe_id' => $inscriptionRecente?->classe_id,
            'classe_name' => $inscriptionRecente?->classe?->name,
            'classe_niveau_id' => $inscriptionRecente?->classe?->niveau_etude_id,
            'classe_niveau_code' => $inscriptionRecente?->classe?->niveau?->code,
            'inscription_niveau_id' => $inscriptionRecente?->niveau_id,
            'inscription_niveau_code' => $inscriptionRecente?->niveau?->code,
            'final_niveau_code' => $niveauEtudeCode,
            'filiere_id' => $filiereIdForMatricule,
        ]);

        // Logging pour debug
        \Log::info('Étudiant chargé pour édition', [
            'id' => $etudiant->id,
            'email_personnel' => $etudiant->email_personnel,
            'email_personnelArray' => $etudiant['email_personnel'] ?? null,
            'sexe' => $etudiant->sexe,
            'sexeArray' => $etudiant['sexe'] ?? null,
            'genre' => $etudiant->genre,
            'all_attributes' => $etudiant->getAttributes(),
            'inscription_recente_id' => $inscriptionRecente?->id,
            'niveau_etude_code' => $niveauEtudeCode,
            'filiere_id_matricule' => $filiereIdForMatricule,
        ]);

        return view('esbtp.etudiants.edit', compact(
            'etudiant',
            'filieres',
            'niveaux',
            'classes',
            'annees',
            'niveauEtudeCode',
            'filiereIdForMatricule',
            'inscriptionRecente'
        ));
    }

    /**
     * Mettre à jour un étudiant.
     */
    public function update(Request $request, ESBTPEtudiant $etudiant)
    {
        $quickEdit = $request->expectsJson() && $request->boolean('quick_edit');
        // Vérifier le token de prévention de double soumission
        $submittedToken = $request->input('form_submit_token');
        $sessionToken = session('form_submit_token');

        if ($sessionToken && $submittedToken === $sessionToken) {
            \Log::warning('Tentative de double soumission détectée', [
                'session_id' => session()->getId(),
                'etudiant_id' => $etudiant->id
            ]);
            if ($quickEdit) {
                return response()->json(['success' => false, 'message' => 'Cette mise à jour a déjà été soumise. Rouvrez le formulaire avant de réessayer.'], 409);
            }
            return redirect()
                ->back()
                ->with('warning', 'Cette mise à jour a déjà été soumise. Veuillez rafraîchir la page pour effectuer une nouvelle modification.');
        }

        // Stocker le token en session
        session(['form_submit_token' => $submittedToken]);

        // Ces trois journaux ecrivaient la meme chose trois fois, et le pire
        // n etait pas la redondance :
        //
        //   - `request_headers` => $request->headers->all() embarque l en-tete
        //     Cookie, donc le cookie de session ET le jeton « se souvenir de
        //     moi » EN CLAIR. Qui lit storage/logs — le support, une sauvegarde,
        //     un voisin d hebergement mutualise — pouvait rejouer la session
        //     d une secretaire. C etait la fuite la plus grave du fichier.
        //   - `requestData` et `input` vidaient la charge complete : etat civil
        //     de l eleve, courriel, ville, commune, coordonnees des parents.
        //
        // Un journal de mise a jour doit dire QUI a modifie QUOI, pas reciter le
        // formulaire. L audit du modele, lui, garde deja le detail des champs
        // changes, et il est fait pour ca.
        \Log::info('Mise a jour etudiant', [
            'etudiant_id' => $etudiant->id,
            'par_utilisateur' => auth()->id(),
            'champs_soumis' => count($request->all()),
            'avec_photo' => $request->hasFile('photo'),
        ]);

        // Validation des données - Exclus les champs non modifiables
        $validator = Validator::make($request->all(), [
            'telephone' => 'nullable|string|max:20',
            ...\App\Http\Requests\Etudiants\ReglesEmailsEtudiant::edition($etudiant),
            'photo' => 'nullable|image|max:2048',
            'statut' => 'required|in:actif,inactif,diplômé,abandon,exclu',
            'ville' => 'nullable|string|max:255',
            'commune' => 'nullable|string|max:255',
            'adresse' => 'nullable|string',
            // Les champs suivants sont en readonly et ne doivent pas être validés comme requis
            // Valider l'unicité du matricule en excluant l'étudiant actuel
            'matricule' => [
                'nullable',
                'string',
                'max:255',
                \Illuminate\Validation\Rule::unique('esbtp_etudiants', 'matricule')->ignore($etudiant->id)
            ],
            'nom' => 'nullable|string|max:255',
            'prenoms' => 'nullable|string|max:255',
            'sexe' => 'nullable|in:M,F',
            'date_naissance' => 'nullable|date',
            'lieu_naissance' => 'nullable|string|max:255',
            'ville_naissance' => 'nullable|string|max:255',
            'commune_naissance' => 'nullable|string|max:255',
            'nationalite' => 'nullable|string|max:255',
        ], [
            'matricule.unique' => 'Le matricule :input est déjà utilisé par un autre étudiant. Veuillez en choisir un différent.',
        ]);

        if ($validator->fails()) {
            \Log::error('Validation échouée lors de la mise à jour de l\'étudiant', [
                'errors' => $validator->errors()->toArray(),
                'session_id' => session()->getId()
            ]);

            if ($quickEdit) {
                session()->forget('form_submit_token');
                return response()->json(['success' => false, 'message' => 'Vérifiez les champs indiqués.', 'errors' => $validator->errors()], 422);
            }
            return redirect()
                ->back()
                ->withErrors($validator)
                ->withInput();
        }

        try {
            DB::beginTransaction();
            \Log::info('Début de la transaction de mise à jour pour l\'étudiant ' . $etudiant->id);

            // Extraire les données ville et commune spécifiquement pour s'assurer qu'elles sont correctement définies
            $ville = $request->input('ville');
            $commune = $request->input('commune');

            // Mettre à jour les champs ville et commune explicitement pour s'assurer qu'ils sont correctement enregistrés
            $etudiant->ville = !empty($ville) ? (string)$ville : null;
            $etudiant->commune = !empty($commune) ? (string)$commune : null;

            // Mettre à jour les autres données de l'étudiant
            $etudiantData = $request->only([
                'matricule', 'nom', 'prenoms', 'sexe', 'date_naissance', 'lieu_naissance',
                'ville_naissance', 'commune_naissance',
                'nationalite', 'adresse', 'telephone', 'email_personnel', 'statut'
            ]);

            \Log::info('Données à mettre à jour', [
                'etudiantData' => $etudiantData,
                'ville' => $etudiant->ville,
                'commune' => $etudiant->commune,
                'session_id' => session()->getId()
            ]);

            // Gérer la photo si présente
            if ($request->hasFile('photo')) {
                \Log::info('Traitement de la photo', [
                    'original_name' => $request->file('photo')->getClientOriginalName(),
                    'size' => $request->file('photo')->getSize(),
                    'mime_type' => $request->file('photo')->getMimeType()
                ]);

                // Le service ecrit un chemin relatif, la meme forme que partout
                // ailleurs. Cet ecran stockait une URL `/storage/…`, que le
                // lecteur re-prefixait : la photo ressortait cassee sur les
                // tableaux de bord, les bulletins et la messagerie.
                $photos = app(\App\Services\Photos\StockagePhoto::class);
                $photos->supprimer($etudiant->photo);
                $etudiantData['photo'] = $photos->enregistrer($request->file('photo'), 'etudiant-'.$etudiant->id);
            }

            // Mettre à jour l'étudiant
            $etudiant->fill($etudiantData);
            $etudiant->updated_by = Auth::id();

            \Log::info('État de l\'étudiant avant sauvegarde', [
                'ville' => $etudiant->ville,
                'commune' => $etudiant->commune,
                'nom' => $etudiant->nom,
                'prenoms' => $etudiant->prenoms,
                'attributes' => $etudiant->getAttributes(),
                'session_id' => session()->getId()
            ]);

            // Forcer un update sans détection de modification
            $result = $etudiant->save(['timestamps' => true]);

            // Auto-régénérer le matricule PRE-* quand les infos sont complétées
            if ($etudiant->matricule && str_starts_with($etudiant->matricule, 'PRE-') && $etudiant->date_naissance && $etudiant->sexe) {
                do {
                    $newMatricule = strtoupper(\Illuminate\Support\Str::random(10));
                } while (ESBTPEtudiant::where('matricule', $newMatricule)->exists());
                $etudiant->update(['matricule' => $newMatricule]);
                \Log::info('Matricule PRE- régénéré', ['old' => 'PRE-*', 'new' => $newMatricule, 'etudiant_id' => $etudiant->id]);
            }

            \Log::info('Résultat de la sauvegarde', [
                'success' => $result,
                'session_id' => session()->getId()
            ]);

            // Vérification post-sauvegarde
            $updatedEtudiant = ESBTPEtudiant::find($etudiant->id);
            \Log::info('État de l\'étudiant après sauvegarde', [
                'ville' => $updatedEtudiant->ville,
                'commune' => $updatedEtudiant->commune,
                'attributes' => $updatedEtudiant->getAttributes(),
                'session_id' => session()->getId()
            ]);

            // Mettre à jour l'utilisateur associé
            if ($etudiant->user_id) {
                $user = User::find($etudiant->user_id);
                if ($user) {
                    $user->name = $etudiantData['prenoms'] . ' ' . $etudiantData['nom'];
                    $user->email = $etudiantData['email_personnel'] ?? $user->email;
                    $user->is_active = ($etudiantData['statut'] === 'actif');
                    $user->save();
                }
            }

            // Gestion des parents (maximum 2)
            $syncParents = [];
            $existingParentsInput = $request->input('parents', []);

            foreach ($existingParentsInput as $parentInput) {
                $parentId = (int) Arr::get($parentInput, 'id');
                if (!$parentId) {
                    continue;
                }

                $parent = ESBTPParent::find($parentId);
                if (!$parent) {
                    continue;
                }

                $parent->fill([
                    'nom' => Arr::get($parentInput, 'nom', $parent->nom),
                    'prenoms' => Arr::get($parentInput, 'prenoms', $parent->prenoms),
                    'telephone' => Arr::get($parentInput, 'telephone', $parent->telephone),
                    'email' => Arr::get($parentInput, 'email', $parent->email),
                    'profession' => Arr::get($parentInput, 'profession', $parent->profession),
                    'adresse' => Arr::get($parentInput, 'adresse', $parent->adresse),
                ]);
                $parent->updated_by = Auth::id();
                $parent->save();

                $syncParents[$parent->id] = [
                    'relation' => Arr::get($parentInput, 'relation', 'Autre'),
                    'is_tuteur' => Arr::has($parentInput, 'is_tuteur') ? 1 : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $newParentInput = $request->input('new_parent', []);
            $newParentHasData = collect($newParentInput)->only([
                'nom', 'prenoms', 'telephone', 'email', 'profession', 'adresse', 'relation'
            ])->filter(fn($value) => filled($value))->isNotEmpty();

            if ($newParentHasData && filled(Arr::get($newParentInput, 'nom')) && filled(Arr::get($newParentInput, 'prenoms'))) {
                $existingParentId = (int) Arr::get($newParentInput, 'parent_id');

                if ($existingParentId) {
                    $parent = ESBTPParent::find($existingParentId);
                    if ($parent) {
                        $syncParents[$parent->id] = [
                            'relation' => Arr::get($newParentInput, 'relation', 'Autre'),
                            'is_tuteur' => Arr::has($newParentInput, 'is_tuteur') ? 1 : 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                } else {
                    $parent = ESBTPParent::create([
                        'nom' => Arr::get($newParentInput, 'nom'),
                        'prenoms' => Arr::get($newParentInput, 'prenoms'),
                        'telephone' => Arr::get($newParentInput, 'telephone'),
                        'email' => Arr::get($newParentInput, 'email'),
                        'profession' => Arr::get($newParentInput, 'profession'),
                        'adresse' => Arr::get($newParentInput, 'adresse'),
                        'created_by' => Auth::id(),
                    ]);

                    $syncParents[$parent->id] = [
                        'relation' => Arr::get($newParentInput, 'relation', 'Autre'),
                        'is_tuteur' => Arr::has($newParentInput, 'is_tuteur') ? 1 : 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            // Gérer les parents existants ajoutés
            $existingParents = $request->input('existing_parents', []);
            $existingParentsRelation = $request->input('existing_parents_relation', []);

            foreach ($existingParents as $parentId) {
                if (!isset($syncParents[$parentId])) {
                    $relation = $existingParentsRelation[$parentId] ?? 'Autre';
                    $syncParents[$parentId] = [
                        'relation' => $relation,
                        'is_tuteur' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }

            if (count($syncParents) > 2) {
                $syncParents = array_slice($syncParents, 0, 2, true);
            }

            $etudiant->parents()->sync($syncParents);
            \Log::info('Parents synchronisés pour etudiant', [
                'etudiant_id' => $etudiant->id,
                'sync_payload' => $syncParents,
                'total_parents' => $etudiant->parents()->count()
            ]);

            \Log::info('Synchronisation parents', [
                'sync_payload' => $syncParents
            ]);

            DB::commit();
            \Log::info('Transaction de mise à jour terminée avec succès', [
                'etudiant_id' => $etudiant->id,
                'session_id' => session()->getId(),
                'redirect_to' => route('esbtp.etudiants.show', $etudiant->id)
            ]);

            $successMessage = 'Informations de l\'étudiant mises à jour avec succès!';

            if ($quickEdit) {
                return response()->json(['success' => true, 'message' => $successMessage]);
            }

            if ($request->boolean('embedded_mode')) {
                return redirect()
                    ->route('esbtp.etudiants.edit', ['etudiant' => $etudiant->id, 'embedded' => 1])
                    ->with('embedded_success_student', $successMessage);
            }

            return redirect()
                ->route('esbtp.etudiants.show', $etudiant->id)
                ->with('success', $successMessage);

        } catch (\Illuminate\Database\QueryException $e) {
            DB::rollBack();

            // Gérer spécifiquement l'erreur de doublon de matricule
            if ($e->errorInfo[1] == 1062 && str_contains($e->getMessage(), 'esbtp_etudiants_matricule_unique')) {
                // Extraire le matricule en doublon du message d'erreur
                preg_match("/Duplicate entry '([^']+)'/", $e->getMessage(), $matches);
                $matriculeDupliquer = $matches[1] ?? $request->input('matricule');

                \Log::warning('Tentative de création de matricule en doublon', [
                    'matricule' => $matriculeDupliquer,
                    'etudiant_id' => $etudiant->id,
                    'user_id' => auth()->id(),
                    'session_id' => session()->getId()
                ]);

                if ($quickEdit) {
                    session()->forget('form_submit_token');
                    return response()->json(['success' => false, 'message' => 'Ce matricule est déjà utilisé.', 'errors' => ['matricule' => ['Ce matricule est déjà utilisé.']]], 422);
                }
                return redirect()
                    ->back()
                    ->with('error', "Le matricule \"{$matriculeDupliquer}\" est déjà utilisé par un autre étudiant. Veuillez en choisir un différent.")
                    ->withInput();
            }

            // Autres erreurs SQL
            \Log::error('Erreur SQL lors de la mise à jour de l\'étudiant', [
                'error' => $e->getMessage(),
                'error_code' => $e->errorInfo[1] ?? null,
                'trace' => config('app.debug') ? $e->getTraceAsString() : null,
                'session_id' => session()->getId()
            ]);

            if ($quickEdit) {
                session()->forget('form_submit_token');
                return response()->json(['success' => false, 'message' => 'La mise à jour a échoué. Veuillez vérifier les données.'], 500);
            }
            return redirect()
                ->back()
                ->with('error', 'Erreur de base de données lors de la mise à jour. Veuillez vérifier les données saisies.')
                ->withInput();

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur lors de la mise à jour de l\'étudiant', [
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null,
                'session_id' => session()->getId()
            ]);

            if ($quickEdit) {
                session()->forget('form_submit_token');
                return response()->json(['success' => false, 'message' => 'La mise à jour a échoué.'], 500);
            }
            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la mise à jour: ' . $e->getMessage())
                ->withInput();
        }
    }

    /**
     * Supprimer un étudiant.
     */
    public function destroy(ESBTPEtudiant $etudiant)
    {
        try {
            // Vérifier si l'étudiant peut être supprimé
            $hasInscriptions = $etudiant->inscriptions()->exists();

            if ($hasInscriptions) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossible de supprimer cet étudiant car il a des inscriptions. Vous pouvez le désactiver à la place.');
            }

            DB::beginTransaction();

            // Supprimer l'utilisateur associé
            if ($etudiant->user_id) {
                User::destroy($etudiant->user_id);
            }

            // Supprimer la photo
            // Derniere lecture manuelle : elle ne connaissait que l ancienne forme
            // « URL ». Pour les trois autres, le fichier restait sur le disque apres
            // suppression de l etudiant — des orphelins qui s accumulent en silence
            // sur un quota mutualise.
            app(\App\Services\Photos\StockagePhoto::class)->supprimer($etudiant->photo);

            // Supprimer l'étudiant
            $etudiant->delete();

            DB::commit();

            return redirect()
                ->route('esbtp.etudiants.index')
                ->with('success', 'Étudiant supprimé avec succès!');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la suppression: ' . $e->getMessage());
        }
    }

    /**
     * Créer un compte utilisateur pour l'étudiant.
     */
    public function createUserAccount(ESBTPEtudiant $etudiant)
    {
        try {
            if ($etudiant->user_id) {
                return redirect()
                    ->back()
                    ->with('error', 'Cet étudiant possède déjà un compte utilisateur.');
            }

            // Générer un username unique basé sur le prénom et le nom
            $prenoms = explode(' ', $etudiant->prenoms);
            $prenom = strtolower($prenoms[0] ?? '');
            $nom = strtolower($etudiant->nom ?? '');

            // Créer un username basé sur le prénom et le nom
            $baseUsername = $prenom . '.' . $nom;
            $baseUsername = preg_replace('/[^a-z0-9.]/', '', $baseUsername);
            $username = $baseUsername;

            // Si le username existe déjà, ajouter un nombre
            $count = 1;
            while (User::where('username', $username)->exists()) {
                $username = $baseUsername . '.' . $count;
                $count++;
            }

            // Jamais d'adresse fabriquee : `@esbtp.edu` n'existe pas, et tout
            // courriel qui y part rebondit. Le compte se connecte par son
            // identifiant ; sans adresse reelle, l'e-mail reste vide.
            $email = app(\App\Services\Emails\AdresseDeCompte::class)->pour($etudiant->email_personnel ?: $etudiant->email);

            // Un secret aléatoire est stocké mais jamais remis à un agent.
            // L'étudiant définit le sien par lien sécurisé.
            $password = \Illuminate\Support\Str::random(64);

            // Le tuteur peut recevoir et utiliser le même compte.
            if (! $email) {
                foreach ($etudiant->parents as $parent) {
                    $email = app(\App\Services\Emails\AdresseDeCompte::class)->pour($parent->email);
                    if ($email) {
                        break;
                    }
                }
            }

            // Créer le compte utilisateur
            $user = User::create([
                'name' => $etudiant->nom . ' ' . $etudiant->prenoms,
                'first_name' => $etudiant->prenoms,
                'last_name' => $etudiant->nom,
                'email' => $email,
                'username' => $username,
                'password' => Hash::make($password),
                'is_active' => true,
                'must_change_password' => true,
            ]);

            // Assigner le rôle étudiant
            $role = Role::where('name', 'etudiant')->first();
            if ($role) {
                $user->assignRole($role);
            }

            // Lier le compte à l'étudiant
            $etudiant->user_id = $user->id;
            $etudiant->save();

            $sent = app(\App\Services\Admissions\StudentAccessInvitation::class)->inviter($user, 'activation');

            return redirect()->back()
                ->with($sent ? 'success' : 'warning', $sent
                    ? 'Compte créé. Le même lien personnel a été envoyé à l’étudiant et à ses parents rattachés disposant d’une adresse valide.'
                    : 'Compte créé sans e-mail d’activation : renseignez une adresse valide pour l’étudiant ou un parent, puis renvoyez le lien.')
                ->with('account_created', true)
                ->with('new_username', $username);

        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Erreur lors de la création du compte: ' . $e->getMessage());
        }
    }

    /**
     * Générer un nouveau mot de passe pour l'étudiant.
     */
    public function resetPassword(ESBTPEtudiant $etudiant)
    {
        if (! $etudiant->user_id || ! ($user = User::find($etudiant->user_id))) {
            return back()->with('error', 'Aucun compte utilisateur actif associé à cet étudiant.');
        }

        // Ne jamais modifier le mot de passe en base lors de la demande.
        // Le jeton Laravel n'est utilisable qu'une fois et expire automatiquement.
        $sent = app(\App\Services\Admissions\StudentAccessInvitation::class)
            ->inviter($user, 'reinitialisation');

        \Log::info('Demande de lien de récupération étudiant', [
            'etudiant_id' => $etudiant->id,
            'user_id' => $user->id,
            'actor_id' => auth()->id(),
            'email_accepted' => $sent,
        ]);

        return back()->with($sent ? 'success' : 'error', $sent
            ? 'Le même lien sécurisé a été transmis aux adresses disponibles de l’étudiant et de ses parents rattachés. Le mot de passe actuel reste valable jusqu’à utilisation du lien.'
            : 'Le lien n’a pas pu être envoyé. Vérifiez la messagerie et réessayez.');
    }

        /**
     * Obtenir les classes disponibles pour une filière, un niveau et une année donnés.
     */
    public function getClasses(Request $request)
    {
        $filiereId = $request->input('filiere_id');
        $niveauId = $request->input('niveau_id') ?? $request->input('niveau_etude_id');
        $anneeId = $request->input('annee_id') ?? $request->input('annee_universitaire_id');

        // Ajouter des logs pour debug
        \Illuminate\Support\Facades\Log::info('Récupération des classes (Etudiant)', [
            'filiere_id' => $filiereId,
            'niveau_id' => $niveauId,
            'annee_id' => $anneeId,
            // `$request->all()` ici n apportait rien que les trois identifiants
            // au-dessus ne disent deja, et embarquait tout ce que l ecran
            // appelant avait mis dans la requete.
        ]);

        $query = ESBTPClasse::select(
                'esbtp_classes.*',
                'f.name as filiere_name',
                'n.name as niveau_name',
                'a.name as annee_name'
            )
            ->leftJoin('esbtp_filieres as f', 'esbtp_classes.filiere_id', '=', 'f.id')
            ->leftJoin('esbtp_niveau_etudes as n', 'esbtp_classes.niveau_etude_id', '=', 'n.id')
            ->leftJoin('esbtp_annee_universitaires as a', 'esbtp_classes.annee_universitaire_id', '=', 'a.id')
            ->where('esbtp_classes.is_active', true);

        // Appliquer les filtres seulement s'ils sont fournis
        if ($filiereId) {
            $query->where('esbtp_classes.filiere_id', $filiereId);
        }

        if ($niveauId) {
            $query->where('esbtp_classes.niveau_etude_id', $niveauId);
        }

        if ($anneeId) {
            $query->where('esbtp_classes.annee_universitaire_id', $anneeId);
        }

        // Log pour vérifier la requête SQL générée
        \Illuminate\Support\Facades\Log::info('Requête SQL pour les classes (Etudiant)', [
            'sql' => $query->toSql(),
            'bindings' => $query->getBindings()
        ]);

        $classes = $query->get();

        // Log pour vérifier les résultats
        \Illuminate\Support\Facades\Log::info('Classes trouvées (Etudiant)', [
            'count' => $classes->count(),
            'first_few' => $classes->take(3)
        ]);

        return response()->json($classes);
    }

    /**
     * Affiche la liste des étudiants sous forme de données JSON (pour les selects dynamiques).
     */
    public function getEtudiants(Request $request)
    {
        $search = $request->input('q');
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);

        $query = ESBTPEtudiant::query()
            ->select('id', 'matricule', 'nom', 'prenoms')
            ->where('statut', 'actif');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('matricule', 'like', "%{$search}%")
                  ->orWhere('nom', 'like', "%{$search}%")
                  ->orWhere('prenoms', 'like', "%{$search}%");
            });
        }

        $total = $query->count();
        $etudiants = $query->skip(($page - 1) * $limit)
            ->take($limit)
            ->get()
            ->map(function($etudiant) {
                return [
                    'id' => $etudiant->id,
                    'text' => "{$etudiant->matricule} - {$etudiant->nom} {$etudiant->prenoms}"
                ];
            });

        return response()->json([
            'results' => $etudiants,
            'pagination' => [
                'more' => ($page * $limit) < $total
            ]
        ]);
    }

    /**
     * Recherche d'étudiants pour le formulaire de paiement (API).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function search(Request $request)
    {
        $search = $request->input('q');
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);

        $query = ESBTPEtudiant::with('user')
            ->where('status', 'actif')
            ->whereHas('inscriptions', function($q) {
                $q->where('status', 'active');
            });

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('matricule', 'like', "%{$search}%")
                  ->orWhereHas('user', function($sq) use ($search) {
                      $sq->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                  });
            });
        }

        $total = $query->count();
        $etudiants = $query->skip(($page - 1) * $limit)
            ->take($limit)
            ->get()
            ->map(function($etudiant) {
                return [
                    'id' => $etudiant->id,
                    'text' => "{$etudiant->matricule} - {$etudiant->user->name}"
                ];
            });

        return response()->json([
            'results' => $etudiants,
            'pagination' => [
                'more' => ($page * $limit) < $total
            ]
        ]);
    }

    /**
     * Récupérer les inscriptions actives d'un étudiant (API).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getInscriptions(Request $request)
    {
        $etudiantId = $request->input('etudiant_id');

        if (!$etudiantId) {
            return response()->json([]);
        }

        $etudiant = ESBTPEtudiant::findOrFail($etudiantId);

        $inscriptions = $etudiant->inscriptions()
            ->with(['filiere', 'niveauEtude', 'anneeUniversitaire'])
            ->where('status', 'active')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function($inscription) {
                return [
                    'id' => $inscription->id,
                    'filiere' => $inscription->filiere->name,
                    'niveau' => $inscription->niveauEtude->name,
                    'annee' => $inscription->anneeUniversitaire->libelle,
                    'montant_scolarite' => $inscription->montant_scolarite,
                    'frais_inscription' => $inscription->frais_inscription,
                ];
            });

        return response()->json($inscriptions);
    }

    /**
     * Affiche le profil de l'étudiant connecté.
     *
     * @return \Illuminate\Http\Response
     */
    public function profile()
    {
        // Vérifier si l'utilisateur est un étudiant
        $user = auth()->user();

        // Rediriger les non-étudiants vers leur profil approprié
        if (!$user->can('identity.student')) {
            // Pour les administrateurs et secrétaires
            return redirect()->route('dashboard')->with('warning', 'Vous n\'avez pas accès au profil étudiant.');
        }

        $etudiant = $user->etudiant;

        // Si l'étudiant n'existe pas, afficher une erreur
        if (!$etudiant) {
            return redirect()->route('dashboard')->with('error', 'Profil étudiant non trouvé.');
        }

        // Charger l'inscription active en premier
        $inscription = ESBTPInscription::with(['filiere', 'niveau', 'classe', 'anneeUniversitaire', 'paiements'])
            ->where('etudiant_id', $etudiant->id)
            ->where('status', 'active')
            ->whereHas('anneeUniversitaire', function($query) {
                $query->where('is_active', true);
            })
            ->latest('date_inscription')
            ->first();

        // Charger l'historique des inscriptions
        $etudiant->load(['inscriptions' => function($query) {
            $query->with(['filiere', 'niveau', 'classe', 'anneeUniversitaire'])
                  ->orderBy('date_inscription', 'desc');
        }]);

        return view('esbtp.etudiants.profile', compact('etudiant', 'inscription'));
    }

    /**
     * Met à jour l'email et le téléphone de l'étudiant connecté.
     */
    public function updateProfile(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
        ]);

        $user->update([
            'email'               => $request->email,
            'phone'               => $request->phone,
            'email_verified_at'   => $user->email !== $request->email ? null : $user->email_verified_at,
        ]);

        return redirect()->route('mon-profil.index')->with('success', 'Vos coordonnées ont été mises à jour.');
    }

    /**
     * Met à jour le mot de passe de l'étudiant connecté.
     */
    public function updatePassword(Request $request)
    {
        $user = auth()->user();

        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'min:8', 'confirmed', 'different:current_password', new MotDePasseNonGenerique],
        ], [
            'password.different' => 'Le nouveau mot de passe doit être différent de l\'actuel.',
        ]);

        $user->update(['password' => bcrypt($request->password)]);

        return redirect()->route('mon-profil.index')->with('success', 'Mot de passe mis à jour avec succès.');
    }

    /**
     * Recherche des parents pour le formulaire d'ajout d'étudiant (API pour Select2)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function searchParents(Request $request)
    {
        // Contrat opt-in du sélecteur d'édition : ne change pas les anciens clients Select2.
        if ($request->boolean('modal_page')) {
            abort_unless($request->user()?->can('students.edit'), 403);
            $data = $request->validate([
                'q' => ['nullable', 'string', 'max:120'],
                'filter' => ['nullable', 'in:all,nom,prenoms,telephone'],
                'sort' => ['nullable', 'in:nom,prenoms,telephone'],
                'direction' => ['nullable', 'in:asc,desc'],
                'page' => ['nullable', 'integer', 'min:1'],
                'etudiant_id' => ['nullable', 'integer', 'min:1'],
            ]);
            $query = ESBTPParent::query()->select(['id', 'nom', 'prenoms', 'telephone', 'email', 'profession', 'adresse']);
            $search = trim($data['q'] ?? '');
            $filter = $data['filter'] ?? 'all';

            if ($search !== '') {
                $columns = $filter === 'all' ? ['nom', 'prenoms', 'telephone'] : [$filter];
                $query->where(function ($q) use ($columns, $search) {
                    foreach ($columns as $column) {
                        $q->orWhere($column, 'like', '%' . $search . '%');
                    }
                });
            }

            if (!empty($data['etudiant_id'])) {
                $query->with(['etudiants' => fn ($q) => $q
                    ->select(['esbtp_etudiants.id', 'esbtp_etudiants.nom', 'esbtp_etudiants.prenoms'])
                    ->where('esbtp_etudiants.id', '!=', $data['etudiant_id'])]);
            }

            $parents = $query->orderBy($data['sort'] ?? 'nom', $data['direction'] ?? 'asc')
                ->orderBy('id')->simplePaginate(30);
            return response()->json([
                'items' => $parents->getCollection()->map(fn ($p) => $p->only(['id', 'nom', 'prenoms', 'telephone', 'email', 'profession', 'adresse']) + [
                    'etudiants' => $p->relationLoaded('etudiants')
                        ? $p->etudiants->map(fn ($e) => $e->only(['id', 'nom', 'prenoms']))->values()
                        : [],
                ])->values(),
                'pagination' => ['more' => $parents->hasMorePages()],
            ]);
        }

        $search = $request->input('q', '');
        $etudiantId = $request->input('etudiant_id');
        $page = $request->input('page', 1);
        $perPage = 10;

        // Si la recherche est trop courte pour Select2, renvoyer un résultat vide
        if (strlen($search) < 2 && $request->has('page')) {
            return response()->json([
                'items' => [],
                'pagination' => ['more' => false]
            ]);
        }

        try {
            // Construire la requête
            $query = ESBTPParent::query();

            // Si une recherche est fournie (même 1 caractère), filtrer
            if (strlen($search) > 0) {
                $query->where(function($q) use ($search) {
                    $q->where('nom', 'like', "%{$search}%")
                      ->orWhere('prenoms', 'like', "%{$search}%")
                      ->orWhere('telephone', 'like', "%{$search}%");
                });
            }

            // Si etudiant_id est fourni, charger les étudiants liés
            if ($etudiantId) {
                $query->with(['etudiants' => function($q) use ($etudiantId) {
                    $q->where('esbtp_etudiants.id', '!=', $etudiantId);
                }]);
            }

            // Pour la modal simple (sans pagination), limiter à 100 parents
            if (!$request->has('page') && strlen($search) == 0) {
                $parents = $query->limit(100)->get();
                return response()->json($parents);
            }

            $parents = $query->skip(($page - 1) * $perPage)
                            ->take($perPage + 1)
                            ->get();

            $hasMorePages = $parents->count() > $perPage;

            if ($hasMorePages) {
                $parents = $parents->take($perPage);
            }

            // Format Select2 (pour les anciens formulaires)
            if ($request->has('page')) {
                $formattedParents = $parents->map(function($parent) {
                    return [
                        'id' => $parent->id,
                        'nom' => $parent->nom,
                        'prenoms' => $parent->prenoms,
                        'telephone' => $parent->telephone,
                        'text' => $parent->nom . ' ' . $parent->prenoms . ' (' . $parent->telephone . ')'
                    ];
                });

                return response()->json([
                    'items' => $formattedParents,
                    'pagination' => ['more' => $hasMorePages]
                ]);
            }

            // Format simple (pour la modal de recherche)
            return response()->json($parents);

        } catch (\Exception $e) {
            \Log::error('Erreur lors de la recherche des parents', [
                'error' => $e->getMessage(),
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return response()->json([
                'error' => 'Une erreur est survenue lors de la recherche des parents',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Prévisualiser un certificat de scolarité pour un étudiant.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function previewCertificat(Request $request, $id)
    {
        $integre = $request->boolean('integre');
        if ($integre) {
            abort_unless($request->user()->can('students.view'), 403);
        }
        // Pas de garde ici, a dessein : cette page EST l'endroit d'ou l'on
        // demande l'accord. Elle n'offre les boutons d'impression que si la
        // garde autorise (voir la vue), et affiche sinon « Demander
        // l'approbation ». La fermer renverrait l'agent hors du seul ecran qui
        // lui permet d'avancer.
        // Récupérer l'étudiant avec toutes ses inscriptions
        $etudiant = ESBTPEtudiant::with([
            'inscriptions.anneeUniversitaire',
            'inscriptions.classe',
            'inscriptions.filiere',
            'inscriptions.niveauEtude',
        ])->findOrFail($id);

        // Réutiliser les inscriptions et relations déjà chargées.
        $inscriptions = $etudiant->inscriptions->sortBy('annee_universitaire_id')->values();

        if ($inscriptions->isEmpty()) {
            return back()->with('error', 'Aucune inscription trouvée pour cet étudiant.');
        }

        // Calculer la moyenne générale pondérée (S1/S2) pour chaque inscription
        $inscriptions = $this->attachMoyenneCalculee($inscriptions, $etudiant->id);

        $donnees = ['etudiant' => $etudiant, 'inscriptions' => $inscriptions, 'integre' => $integre];

        return $integre
            ? response()->json(['html' => view('esbtp.etudiants.partials.preparation-certificat', $donnees)->render()])->header('Cache-Control', 'private, no-store')
            : view('esbtp.etudiants.certificat-preview', $donnees);
    }

    /**
     * Générer un certificat de scolarité pour un étudiant.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function genererCertificat($id)
    {
        return $this->respondWithCertificatPdf($id, 'attachment');
    }

    /**
     * Aperçu PDF inline du certificat de scolarité (Content-Disposition: inline).
     */
    public function previewCertificatPdf($id)
    {
        return $this->respondWithCertificatPdf($id, 'inline');
    }

    /**
     * Enregistre une moyenne annuelle historique quand l'annee BTS est terminee
     * et qu'aucune moyenne annuelle ne peut etre reconstruite selon la regle configuree.
     */
    public function enregistrerMoyenneAnnuelleHistorique(
        Request $request,
        ESBTPEtudiant $etudiant,
        ESBTPInscription $inscription,
        MoyennesAnnuellesDuCertificat $moyennes
    ) {
        abort_unless((int) $inscription->etudiant_id === (int) $etudiant->id, 404);

        $validated = $request->validate([
            'moyenne' => ['required', 'numeric', 'min:0', 'max:20'],
        ]);

        $moyennes->enregistrerHistorique($inscription, (float) $validated['moyenne'], auth()->user());

        $message = 'Moyenne annuelle historique enregistree. Elle sera utilisee uniquement tant qu\'aucune moyenne annuelle n\'est calculable selon la regle configuree.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route('esbtp.etudiants.certificat.preview', $etudiant)->with('success', $message);
    }

    /**
     * Génère la response PDF certificat avec la disposition demandée.
     */
    private function respondWithCertificatPdf($id, string $disposition)
    {
        app(DocumentPrintGuard::class)->assertPrintable(auth()->user(), 'certificat', (int) $id);

        try {
            // Récupérer l'étudiant avec toutes ses inscriptions
            $etudiant = ESBTPEtudiant::with([
                'inscriptions.anneeUniversitaire',
                'inscriptions.classe',
                'inscriptions.filiere',
                'inscriptions.niveauEtude',
            ])->findOrFail($id);

            // Réutiliser les inscriptions et relations déjà chargées.
            $inscriptions = $etudiant->inscriptions->sortBy('annee_universitaire_id')->values();

            if ($inscriptions->isEmpty()) {
                return back()->with('error', 'Aucune inscription trouvée pour cet étudiant.');
            }

            // Calculer la moyenne générale pondérée (S1/S2) pour chaque inscription
            $inscriptions = $this->attachMoyenneCalculee($inscriptions, $etudiant->id);

            // Récupérer les paramètres de l'école
            $settings = $this->getCertificateDisplaySettings();

            $hasSousReserve = $inscriptions->contains(fn($i) => $i->is_sous_reserve);

            $photos = app(\App\Services\Documents\StudentDocumentPhotoResolver::class);
            $photo = $photos->photo($etudiant->photo);
            $html = view('esbtp.etudiants.certificat', [
                'etudiant' => $etudiant,
                'photoEtudiantBase64' => $photo ?? $photos->avatar(),
                'photoEtudiantEstAvatar' => $photo === null,
                'inscriptions' => $inscriptions,
                'settings' => $settings,
                'hasSousReserve' => $hasSousReserve,
            ])->render();

            $pdfService = app(\App\Services\ESBTPPDFService::class);
            $pdf = $pdfService->genererDocumentPdfFromHtml($html, [
                'format' => 'A4',
                'landscape' => false,
                'margin' => ['top' => '10mm', 'right' => '10mm', 'bottom' => '15mm', 'left' => '10mm'],
            ]);

            // Nom du fichier
            $filename = 'certificat_scolarite_' . strtolower($etudiant->nom) . '_' . strtolower($etudiant->prenoms ?? '') . '_' . date('Y-m-d') . '.pdf';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            ]);

        } catch (\Exception $e) {
            \Log::error('Erreur génération certificat scolarité: ' . $e->getMessage(), [
                'etudiant_id' => $id,
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return back()->with('error', 'Impossible de générer le certificat. Veuillez réessayer ou contacter le support.');
        }
    }

    /**
     * Attache la moyenne générale calculée (pondération S1/S2) à chaque inscription.
     * Priorité : bulletin officiel > fallback ESBTPResultat avec pondération settings.
     */
    private function attachMoyenneCalculee($inscriptions, int $etudiantId)
    {
        return app(MoyennesAnnuellesDuCertificat::class)->attacher($inscriptions, $etudiantId);
    }

    /**
     * Récupère les configurations pour les certificats de scolarité
     *
     * @return array
     */
    public function getCertificatSettings()
    {
        $settings = [
            // Informations de l'établissement
            'school_name' => \App\Helpers\SettingsHelper::get('school_name', config('app.name', 'KLASSCI')),
            'school_address' => \App\Helpers\SettingsHelper::get('school_address', ''),
            'school_phone' => \App\Helpers\SettingsHelper::get('school_phone', ''),
            'school_email' => \App\Helpers\SettingsHelper::get('school_email', ''),
            'school_city' => \App\Helpers\SettingsHelper::get('school_city', ''),
            'school_country' => \App\Helpers\SettingsHelper::get('school_country', 'Côte d\'Ivoire'),
            
            // Responsable
            'director_name' => \App\Helpers\SettingsHelper::get('director_name', ''),
            'director_title' => \App\Helpers\SettingsHelper::get('director_title', 'Le Directeur'),
            
            // Logo
            'show_logo' => \App\Helpers\SettingsHelper::drapeau('certificat_show_logo', true),
            'school_logo' => \App\Helpers\SettingsHelper::get('school_logo'),
        ];

        // Préparer le logo en base64 si activé
        if ($settings['show_logo'] && $settings['school_logo']) {
            $settings['logo_base64'] = $this->prepareLogoBase64($settings['school_logo']);
        }

        return $settings;
    }

    private function getCertificateDisplaySettings()
    {
        $settings = \App\Helpers\SettingsHelper::getSchoolInfo();

        $showLogo = \App\Helpers\SettingsHelper::drapeau('certificat_show_logo', true);
        $logoPath = \App\Helpers\SettingsHelper::get('school_logo');
        $logoBase64 = ($showLogo && $logoPath) ? $this->prepareLogoBase64($logoPath) : null;

        $settings['show_logo']    = $showLogo;
        $settings['logo_base64']  = $logoBase64;

        // Colonnes configurables du tableau du certificat de scolarité
        $settings['show_classe']  = \App\Helpers\SettingsHelper::get('certificat_show_classe', '1') == '1';
        $settings['show_niveau']  = \App\Helpers\SettingsHelper::get('certificat_show_niveau', '1') == '1';
        $settings['show_filiere'] = \App\Helpers\SettingsHelper::get('certificat_show_filiere', '1') == '1';

        return $settings;
    }

    /**
     * Prépare le logo en base64 pour les PDFs
     * 
     * @param string $logoPath
     * @return string|null
     */
    private function prepareLogoBase64($logoPath)
    {
        if (!$logoPath) {
            return null;
        }

        $paths = [
            storage_path('app/public/' . $logoPath),
            public_path($logoPath),
            public_path('images/LOGO-KLASSCI-PNG.png'),
        ];

        foreach ($paths as $path) {
            if (file_exists($path)) {
                $imageData = file_get_contents($path);
                $extension = pathinfo($path, PATHINFO_EXTENSION);
                return 'data:image/' . $extension . ';base64,' . base64_encode($imageData);
            }
        }

        return null;
    }

    /**
     * Afficher la vue fusionnée des étudiants et inscriptions.
     */
    public function indexFusionne(Request $request)
    {
        // Récupérer les filtres de recherche pour les étudiants
        $searchEtudiants = $request->input('search_etudiants');
        $filiereEtudiants = $request->input('filiere_etudiants');
        $niveauEtudiants = $request->input('niveau_etudiants');
        $anneeEtudiants = $request->input('annee_etudiants');
        $statusEtudiants = $request->input('status_etudiants');

        // Construire la requête pour les étudiants
        $queryEtudiants = ESBTPEtudiant::query()
            ->with(['user', 'inscriptions' => function($q) {
                $q->with(['filiere', 'niveau', 'classe', 'anneeUniversitaire']);
            }]);

        // Appliquer les filtres pour les étudiants
        if ($searchEtudiants) {
            $queryEtudiants->where(function($q) use ($searchEtudiants) {
                $q->where('matricule', 'like', "%{$searchEtudiants}%")
                  ->orWhere('nom', 'like', "%{$searchEtudiants}%")
                  ->orWhere('prenoms', 'like', "%{$searchEtudiants}%")
                  ->orWhere('telephone', 'like', "%{$searchEtudiants}%");
            });
        }

        if ($statusEtudiants) {
            $queryEtudiants->where('statut', $statusEtudiants);
        }

        if ($filiereEtudiants || $niveauEtudiants || $anneeEtudiants) {
            $queryEtudiants->whereHas('inscriptions', function($q) use ($filiereEtudiants, $niveauEtudiants, $anneeEtudiants) {
                if ($filiereEtudiants) {
                    $q->where('filiere_id', $filiereEtudiants);
                }
                if ($niveauEtudiants) {
                    $q->where('niveau_id', $niveauEtudiants);
                }
                if ($anneeEtudiants) {
                    $q->where('annee_universitaire_id', $anneeEtudiants);
                }
            });
        }

        // Récupérer les étudiants paginés
        $etudiants = $queryEtudiants->latest()->paginate(15, ['*'], 'page_etudiants');

        // Récupérer les filtres de recherche pour les inscriptions
        $searchInscriptions = $request->input('search_inscriptions');
        $filiereInscriptions = $request->input('filiere_inscriptions');
        $niveauInscriptions = $request->input('niveau_inscriptions');
        $anneeInscriptions = $request->input('annee_inscriptions');
        $statusInscriptions = $request->input('status_inscriptions', 'active');

        // Construire la requête pour les inscriptions
        $queryInscriptions = ESBTPInscription::query()
            ->with(['etudiant', 'filiere', 'niveau', 'classe', 'anneeUniversitaire']);

        // Appliquer les filtres pour les inscriptions
        if ($searchInscriptions) {
            $queryInscriptions->whereHas('etudiant', function($q) use ($searchInscriptions) {
                $q->where('matricule', 'like', "%{$searchInscriptions}%")
                  ->orWhere('nom', 'like', "%{$searchInscriptions}%")
                  ->orWhere('prenoms', 'like', "%{$searchInscriptions}%");
            });
        }

        if ($filiereInscriptions) {
            $queryInscriptions->where('filiere_id', $filiereInscriptions);
        }

        if ($niveauInscriptions) {
            $queryInscriptions->where('niveau_id', $niveauInscriptions);
        }

        if ($anneeInscriptions) {
            $queryInscriptions->where('annee_universitaire_id', $anneeInscriptions);
        } else {
            // Par défaut, filtrer par année en cours
            $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();
            if ($anneeEnCours) {
                $queryInscriptions->where('annee_universitaire_id', $anneeEnCours->id);
            }
        }

        if ($statusInscriptions) {
            $queryInscriptions->where('status', $statusInscriptions);
        }

        // Récupérer les inscriptions paginées
        $inscriptions = $queryInscriptions->latest()->paginate(15, ['*'], 'page_inscriptions');

        // Récupérer les listes pour les filtres
        $filieres = ESBTPFiliere::where('is_active', true)->get();
        $niveaux = ESBTPNiveauEtude::where('is_active', true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy('start_date', 'desc')->get();
        $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();

        return view('esbtp.etudiants.index_fusionne', compact(
            'etudiants',
            'inscriptions',
            'filieres',
            'niveaux',
            'annees',
            'anneeEnCours',
            'searchEtudiants',
            'filiereEtudiants',
            'niveauEtudiants',
            'anneeEtudiants',
            'statusEtudiants',
            'searchInscriptions',
            'filiereInscriptions',
            'niveauInscriptions',
            'anneeInscriptions',
            'statusInscriptions'
        ));
    }

    /**
     * Create a new student from a validated inscription.
     * This method is intended to be called by the InscriptionWorkflowService.
     *
     * @param ESBTPInscription $inscription
     * @return ESBTPEtudiant
     */
    public function createFromInscription(ESBTPInscription $inscription)
    {
        // TODO: Implement the logic to create a student from an inscription.
        // This will involve mapping fields from the inscription to the student,
        // creating a user account if necessary, and saving the new student.

        $etudiant = new ESBTPEtudiant();
        // Map fields from $inscription to $etudiant
        // ...

        $etudiant->save();

        return $etudiant;
    }

    /**
     * Assign a student to a class.
     * This method is intended to be called by the ClasseManagementService.
     *
     * @param ESBTPEtudiant $etudiant
     * @param ESBTPClasse $classe
     * @return bool
     */
    public function assignClasse(ESBTPEtudiant $etudiant, ESBTPClasse $classe)
    {
        // Logique pour assigner un étudiant à une classe
        $this->classeManagementService->assignToClass($etudiant, $classe);

        return redirect()->route('esbtp.etudiants.show', $etudiant->id)
            ->with('success', 'Étudiant assigné à la classe avec succès.');
    }

    /**
     * Get available places for a given class.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAvailablePlaces($id)
    {
        $classe = ESBTPClasse::find($id);
        if (!$classe) {
            return response()->json([
                'available_places' => 0,
                'capacity' => 0
            ], 404);
        }
        
        // ?annee_universitaire_id= : les places de l'annee choisie dans le
        // formulaire ; sans, celles de l'annee courante (comportement d'avant).
        $annee = \App\Models\ESBTPAnneeUniversitaire::find(request()->integer('annee_universitaire_id') ?: null);

        return response()->json([
            'available_places' => $classe->placesDisponiblesPour($annee?->id),
            'capacity' => $classe->places_totales ?? 0,
            'annee_universitaire_id' => $annee?->id,
        ]);
    }

    /**
     * Validate inscription data via AJAX.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function validateInscription(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nom' => 'required|string|max:255',
            'prenoms' => 'required|string|max:255',
            'genre' => 'required|in:M,F',
            'date_naissance' => 'nullable|date',
            'telephone' => 'required|string|max:20',
            ...\App\Http\Requests\Etudiants\ReglesEmailsEtudiant::creation(),
            'ville' => 'nullable|string|max:255',
            'commune' => 'nullable|string|max:255',
            'photo' => 'nullable|image|max:2048',
            'filiere_id' => 'required|exists:esbtp_filieres,id',
            'niveau_etude_id' => 'required|exists:esbtp_niveau_etudes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'classe_id' => 'nullable|exists:esbtp_classes,id',
            'date_admission' => 'required|date',
            'statut' => 'required|in:actif,inactif',
            'parents.*.nom' => 'required_without:parents.*.parent_id|string|max:255|nullable',
            'parents.*.prenoms' => 'required_without:parents.*.parent_id|string|max:255|nullable',
            'parents.*.relation' => 'required_without:parents.*.parent_id|string|max:50|nullable',
            'parents.*.telephone' => 'required_without:parents.*.parent_id|string|max:20|nullable',
            'parents.*.parent_id' => 'nullable|exists:esbtp_parents,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        return response()->json(['success' => true]);
    }

    /**
     * API: Rechercher des étudiants pour Select2
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function searchForApi(Request $request)
    {
        $query = $request->get('q', '');
        $page = $request->get('page', 1);
        $perPage = 10;

        if (strlen($query) < 3) {
            return response()->json([
                'results' => [],
                'pagination' => ['more' => false]
            ]);
        }

        // On cherche MOT A MOT, pas sur une chaine contigue.
        //
        // « YAO PARFAIT » ne rendait rien pour YAO FRANCK PARFAIT KONE : le LIKE
        // exigeait les deux mots colles, et « FRANCK » se trouve entre les deux.
        // Or la caissiere tape ce dont elle se souvient, pas l'etat civil dans
        // l'ordre. Chaque mot doit donc matcher QUELQUE PART, et tous doivent
        // matcher — ce qui reste selectif tout en acceptant n'importe quel ordre.
        //
        // On interroge aussi `nom` et `prenoms` de l'etudiant, et plus seulement
        // `users.name` : un etudiant sans compte utilisateur etait introuvable.
        //
        // Le tout dans une SEULE closure : le `orWhere` a plat qui se trouvait
        // ici s'echappait du groupe et neutralisait les conditions posees avant,
        // dont le filtre de suppression douce — un etudiant supprime pouvait
        // ressortir par son matricule.
        $termes = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY);

        $etudiants = ESBTPEtudiant::with('user')
            ->where(function ($groupe) use ($termes) {
                foreach ($termes as $terme) {
                    $groupe->where(function ($champ) use ($terme) {
                        $champ->where('nom', 'like', "%{$terme}%")
                            ->orWhere('prenoms', 'like', "%{$terme}%")
                            ->orWhere('matricule', 'like', "%{$terme}%")
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$terme}%"));
                    });
                }
            })
            ->orderBy('matricule')
            ->skip(($page - 1) * $perPage)
            ->take($perPage + 1) // +1 pour savoir s'il y a plus de résultats
            ->get();

        $hasMore = $etudiants->count() > $perPage;
        if ($hasMore) {
            $etudiants = $etudiants->take($perPage);
        }

        $results = $etudiants->map(function($etudiant) {
            return [
                'id' => $etudiant->id,
                // `user` peut etre absent — un etudiant existe sans compte.
                'text' => trim($etudiant->matricule.' - '.($etudiant->user->name
                    ?? trim(($etudiant->prenoms ?? '').' '.($etudiant->nom ?? '')))),
            ];
        });

        return response()->json([
            'results' => $results,
            'pagination' => [
                'more' => $hasMore
            ]
        ]);
    }

    /**
     * API: Récupérer les inscriptions d'un étudiant
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getInscriptionsForApi(Request $request)
    {
        $etudiantId = $request->get('etudiant_id');
        
        if (!$etudiantId) {
            return response()->json([]);
        }

        $inscriptions = ESBTPInscription::with(['filiere', 'niveauEtude', 'anneeUniversitaire'])
            ->where('etudiant_id', $etudiantId)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function($inscription) {
                $annee = $inscription->anneeUniversitaire;
                $anneeLabel = $annee->libelle ?? $annee->name ?? 'Non définie';

                return [
                    'id' => $inscription->id,
                    'filiere' => $inscription->filiere->name ?? 'Non définie',
                    'niveau' => $inscription->niveauEtude->name ?? 'Non défini',
                    'annee' => $anneeLabel,
                    'annee_universitaire_id' => $inscription->annee_universitaire_id,
                    'is_current_year' => (bool) ($annee->is_current ?? false),
                ];
            });

        return response()->json($inscriptions);
    }

    /**
     * API: Récupérer les soldes d'un étudiant par catégorie de frais
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getSoldesForApi(Request $request)
    {
        try {
            $etudiantId = $request->get('etudiant_id');
            $requestedInscriptionId = $request->get('inscription_id');
            
            if (!$etudiantId) {
                return response()->json([
                    'categories' => [],
                    'total_paid' => 0,
                    'total_due' => 0
                ]);
            }

            $etudiant = ESBTPEtudiant::with(['inscriptions', 'paiements'])->find($etudiantId);
        
        if (!$etudiant) {
            return response()->json([
                'academic' => ['total' => 0, 'paid' => 0, 'remaining' => 0],
                'service' => ['total' => 0, 'paid' => 0, 'remaining' => 0],
                'administrative' => ['total' => 0, 'paid' => 0, 'remaining' => 0]
            ]);
        }

        // Récupérer l'inscription cible:
        // 1) inscription explicitement demandée
        // 2) sinon inscription de l'année courante
        // 3) sinon dernière inscription disponible
        $inscriptionsQuery = $etudiant->inscriptions()
            ->with(['filiere', 'niveauEtude', 'anneeUniversitaire'])
            ->latest('created_at');

        $inscriptionActive = null;

        if (!empty($requestedInscriptionId)) {
            $inscriptionActive = (clone $inscriptionsQuery)
                ->where('id', $requestedInscriptionId)
                ->first();
        }

        if (!$inscriptionActive) {
            $inscriptionActive = (clone $inscriptionsQuery)
                ->whereHas('anneeUniversitaire', function($q) {
                    $q->where('is_current', true);
                })
                ->first();
        }

        if (!$inscriptionActive) {
            $inscriptionActive = (clone $inscriptionsQuery)->first();
        }

        $soldes = $inscriptionActive
            ? app(SoldesParSouscription::class)->pourInscription($inscriptionActive)
            : [
                'academic' => ['total' => 0, 'paid' => 0, 'remaining' => 0, 'percentage' => 0, 'categories' => []],
                'service' => ['total' => 0, 'paid' => 0, 'remaining' => 0, 'percentage' => 0, 'categories' => []],
                'administrative' => ['total' => 0, 'paid' => 0, 'remaining' => 0, 'percentage' => 0, 'categories' => []],
                'categories' => [],
                'total_paid' => 0.0,
                'total_due' => 0.0,
                'total_remaining' => 0.0,
            ];

        return response()->json(array_merge($soldes, [
            'selected_inscription_id' => $inscriptionActive?->id,
            'selected_inscription_is_current_year' => (bool) ($inscriptionActive?->anneeUniversitaire?->is_current ?? false),
        ]));
        } catch (\Exception $e) {
            \Log::error('Erreur dans getSoldesForApi: ' . $e->getMessage());
            return response()->json([
                'error' => 'Erreur lors de la récupération des soldes',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Prévisualiser une attestation de fréquentation pour un étudiant.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function previewAttestationFrequentation(Request $request, $id)
    {
        $integre = $request->boolean('integre');
        if ($integre) {
            abort_unless($request->user()->can('students.view'), 403);
        }
        // Meme raison que pour le certificat : cette page porte la demande
        // d'accord, elle reste ouverte et masque ses boutons d'impression.
        // Récupérer l'étudiant avec ses inscriptions
        $etudiant = ESBTPEtudiant::with([
            'inscriptions.anneeUniversitaire',
            'inscriptions.classe',
            'inscriptions.filiere',
            'inscriptions.niveauEtude',
        ])->findOrFail($id);

        // Prendre l'inscription active + etudiant_cree la plus récente (par start_date de l'année)
        $inscription = $etudiant->inscriptions
            ->filter(fn($i) => $i->status === 'active' && $i->workflow_step === 'etudiant_cree')
            ->sortByDesc(fn($i) => optional($i->anneeUniversitaire)->start_date ?? '0000-00-00')
            ->first();

        // Pas d'inscription valide → alerte toast (l'inscription doit être finalisée)
        $alerteWorkflow = !$inscription;

        // Si pas d'inscription active+etudiant_cree, prendre quand même la plus récente pour afficher
        if (!$inscription) {
            $inscription = $etudiant->inscriptions
                ->sortByDesc(fn($i) => optional($i->anneeUniversitaire)->start_date ?? '0000-00-00')
                ->first();
        }

        if (!$inscription) {
            return back()->with('error', 'Aucune inscription trouvée pour cet étudiant.');
        }

        // Détecter si l'étudiant a une inscription future sous réserve
        $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        $hasFutureSousReserve = $anneeCourante
            ? $etudiant->inscriptions->contains(fn($i) =>
                $i->is_sous_reserve
                && $i->anneeUniversitaire
                && optional($i->anneeUniversitaire)->start_date > $anneeCourante->start_date
            )
            : false;

        $donnees = [
            'etudiant' => $etudiant,
            'inscription' => $inscription,
            'alerteWorkflow' => $alerteWorkflow,
            'hasFutureSousReserve' => $hasFutureSousReserve,
            'integre' => $integre,
        ];

        return $integre
            ? response()->json(['html' => view('esbtp.etudiants.partials.preparation-attestation', $donnees)->render()])->header('Cache-Control', 'private, no-store')
            : view('esbtp.etudiants.attestation-frequentation-preview', $donnees);
    }

    /**
     * Générer une attestation de fréquentation pour un étudiant.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function genererAttestationFrequentation($id)
    {
        return $this->respondWithAttestationPdf($id, 'attachment');
    }

    /**
     * Aperçu PDF inline de l'attestation de fréquentation.
     */
    public function previewAttestationFrequentationPdf($id)
    {
        return $this->respondWithAttestationPdf($id, 'inline');
    }

    /**
     * Génère la response PDF attestation avec la disposition demandée.
     */
    private function respondWithAttestationPdf($id, string $disposition)
    {
        app(DocumentPrintGuard::class)->assertPrintable(auth()->user(), 'attestation', (int) $id);

        try {
            // Récupérer l'étudiant avec ses inscriptions
            $etudiant = ESBTPEtudiant::with([
                'inscriptions.anneeUniversitaire',
                'inscriptions.classe',
                'inscriptions.filiere',
                'inscriptions.niveauEtude',
            ])->findOrFail($id);

            // Prendre l'inscription active + etudiant_cree la plus récente (par start_date de l'année)
            $inscription = $etudiant->inscriptions
                ->filter(fn($i) => $i->status === 'active' && $i->workflow_step === 'etudiant_cree')
                ->sortByDesc(fn($i) => optional($i->anneeUniversitaire)->start_date ?? '0000-00-00')
                ->first();

            if (!$inscription) {
                return back()->with('error', 'Une inscription active et finalisée est nécessaire pour délivrer une attestation de fréquentation.');
            }

            // Récupérer les paramètres de l'école
            $settings = $this->getCertificateDisplaySettings();

            $photos = app(\App\Services\Documents\StudentDocumentPhotoResolver::class);
            $photo = $photos->photo($etudiant->photo);
            $html = view('esbtp.etudiants.attestation-frequentation', [
                'etudiant' => $etudiant,
                'photoEtudiantBase64' => $photo ?? $photos->avatar(),
                'photoEtudiantEstAvatar' => $photo === null,
                'inscription' => $inscription,
                'settings' => $settings
            ])->render();

            $pdfService = app(\App\Services\ESBTPPDFService::class);
            $pdf = $pdfService->genererDocumentPdfFromHtml($html, [
                'format' => 'A4',
                'landscape' => false,
                'margin' => ['top' => '10mm', 'right' => '10mm', 'bottom' => '15mm', 'left' => '10mm'],
            ]);

            // Nom du fichier
            $filename = 'attestation_frequentation_' . strtolower($etudiant->nom) . '_' . strtolower($etudiant->prenoms ?? '') . '_' . date('Y-m-d') . '.pdf';

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            ]);

        } catch (\Exception $e) {
            \Log::error('Erreur génération attestation fréquentation: ' . $e->getMessage(), [
                'etudiant_id' => $id,
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return back()->with('error', 'Impossible de générer l\'attestation. Veuillez réessayer ou contacter le support.');
        }
    }

    /**
     * Mettre à jour la photo de profil d'un étudiant
     */
    public function updatePhoto(Request $request, ESBTPEtudiant $etudiant)
    {
        $validator = Validator::make($request->all(), [
            'photo' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120', // 5MB max
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Le fichier doit être une image valide (jpeg, png, jpg, gif) de maximum 5MB.'
            ], 422);
        }

        try {
            DB::beginTransaction();

            $photos = app(\App\Services\Photos\StockagePhoto::class);

            // Passe par le service : il sait retrouver le fichier quelle que soit
            // la forme historique stockee. Le test direct sur $etudiant->photo
            // laissait derriere lui les photos ecrites sous les anciens dossiers.
            $photos->supprimer($etudiant->photo);

            $path = $photos->enregistrer($request->file('photo'), 'etudiant-'.$etudiant->id);

            $etudiant->update(['photo' => $path]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Photo mise à jour avec succès',
                'photo_url' => $photos->url($path),
            ]);

        } catch (\Exception $e) {
            DB::rollback();

            \Log::error('Erreur upload photo étudiant: ' . $e->getMessage(), [
                'etudiant_id' => $etudiant->id,
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de la photo: ' . $e->getMessage()
            ], 500);
        }
    }

    public function storeDocument(Request $request, ESBTPEtudiant $etudiant)
    {
        $request->validate([
            'titre'       => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'fichier'     => 'required|file|mimes:pdf,jpg,jpeg,png,docx,doc|max:10240',
        ]);

        $file = $request->file('fichier');
        // Disque PRIVE. Ces fichiers partaient sur le disque `public`, que le
        // serveur web sert directement : un extrait de naissance etait lisible
        // par qui devinait l'adresse, sans authentification ni trace. Les routes
        // etaient pourtant gardees — le trou etait a cote d'elles.
        $path = app(StockageDocumentEtudiant::class)->enregistrer($file, (int) $etudiant->id);

        $document = ESBTPEtudiantDocument::create([
            'etudiant_id' => $etudiant->id,
            'titre'       => $request->titre,
            'description' => $request->description,
            'file_path'   => $path,
            'file_name'   => $file->getClientOriginalName(),
            'file_size'   => $file->getSize(),
            'file_type'   => $file->getMimeType(),
            'uploaded_by' => Auth::id(),
        ]);

        $docArray = $document->toDocumentArray();
        $docArray['uploaded_by'] = Auth::user()?->name;

        return response()->json([
            'success'  => true,
            'message'  => 'Document ajouté avec succès.',
            'document' => $docArray,
        ]);
    }

    public function downloadDocument(ESBTPEtudiant $etudiant, ESBTPEtudiantDocument $document, Request $request)
    {
        abort_if($document->etudiant_id !== $etudiant->id, 403);

        // Le disque se resout : les depots d'avant la mise a l'abri dorment
        // encore sur le disque expose, et doivent continuer de s'ouvrir tant que
        // la commande de reprise n'est pas passee sur l'instance.
        $stockage = app(StockageDocumentEtudiant::class);
        $disque = $stockage->disqueDe($document->file_path);
        abort_unless($disque !== null, 404);

        if ($request->boolean('force')) {
            return Storage::disk($disque)->download($document->file_path, $document->file_name);
        }

        return Storage::disk($disque)->response($document->file_path, $document->file_name);
    }

    public function destroyDocument(ESBTPEtudiant $etudiant, ESBTPEtudiantDocument $document)
    {
        abort_if($document->etudiant_id !== $etudiant->id, 403);

        $document->delete();

        return response()->json([
            'success' => true,
            'message' => 'Document supprimé.',
        ]);
    }
}
