<?php

namespace App\Http\Controllers;

use App\Domain\Students\Accessibility\Actions\AttachAccessibilityProfile;
use App\Domain\BtsTroncCommun\BtsOrientationService;
use App\Domain\BtsTroncCommun\BtsUiPresenter;
use App\Domain\Inscriptions\QuestionRedoublant;
use App\Domain\Inscriptions\StatutRedoublant;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPCandidature;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Services\Inscriptions\SelectionDInscriptions;
use App\Support\ListeInfinie;
use App\Models\ESBTPLMDMention;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPParent;
use App\Models\Setting;
use App\Services\Inscription\PreRemplissageCandidature;
use App\Services\Inscription\RattachementCandidature;
use App\Services\ComptabiliteService;
use App\Services\ESBTPInscriptionService;
use App\Services\InscriptionWorkflowService;
use App\Services\StudentDuplicateDetector;
use App\Services\EnrollmentAmountVisibility;
use App\Services\InKindDepositService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use App\Http\Requests\Inscription\AnnulerInscriptionRequest;
use App\Http\Requests\Inscription\BulkValiderRequest;
use App\Http\Requests\Inscription\ChangerClasseRequest;
use App\Http\Requests\Inscription\CheckDuplicatesRequest;
use App\Http\Requests\Inscription\SubscribeToOptionalFeeRequest;
use App\Http\Requests\Inscription\TransferOverpaymentRequest;
use App\Http\Requests\Inscription\UnsubscribeFromOptionalFeeRequest;
use App\Http\Requests\Inscription\UpdateSubscriptionRequest;
use App\Http\Requests\Inscription\ValiderAvecPaiementRequest;
use App\Http\Requests\Inscription\ValiderDefinitivementRequest;
use App\Http\Requests\Inscription\ValiderInscriptionRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ESBTPInscriptionController extends Controller
{
    use Concerns\RepondEnJsonOuRedirige;

    protected $inscriptionService;

    protected $comptabiliteService;

    protected $workflowService;

    /**
     * Constructeur avec injection du service d'inscription
     */
    protected $searchService;
    protected $btsUiPresenter;
    protected $btsOrientationService;

    public function __construct(
        ESBTPInscriptionService $inscriptionService,
        ComptabiliteService $comptabiliteService,
        InscriptionWorkflowService $workflowService,
        \App\Services\InscriptionSearchService $searchService,
        BtsUiPresenter $btsUiPresenter,
        BtsOrientationService $btsOrientationService,
        private readonly RattachementCandidature $rattachement,
    ) {
        $this->inscriptionService = $inscriptionService;
        $this->comptabiliteService = $comptabiliteService;
        $this->workflowService = $workflowService;
        $this->searchService = $searchService;
        $this->btsUiPresenter = $btsUiPresenter;
        $this->btsOrientationService = $btsOrientationService;
        $this->middleware("auth");
        $this->middleware("permission:inscriptions.view", [
            "only" => ["index", "show"],
        ]);
        $this->middleware("permission:inscriptions.create", [
            "only" => ["create", "store"],
        ]);
        $this->middleware("permission:inscriptions.edit", [
            "only" => ["edit", "update"],
        ]);
        $this->middleware("permission:inscriptions.delete", [
            "only" => ["destroy"],
        ]);
        $this->middleware("permission:inscriptions.validate", [
            "only" => ["valider"],
        ]);
    }

    /**
     * Afficher la liste des inscriptions.
     */
    public function index(Request $request)
    {
        // Les filtres structures vivent dans FiltresListeInscriptions : « Regenerer
        // les frais » doit pouvoir viser exactement ce que la liste affiche, et
        // deux copies de ces regles finiraient par designer deux ensembles
        // d'etudiants differents sans que ca se voie.
        $filtres = app(\App\Services\Inscriptions\FiltresListeInscriptions::class);

        $search = $request->input("search");
        $filiere = $request->input("filiere");
        $niveau = $request->input("niveau");
        $annee = $request->input("annee");
        $status = $request->input("status", "active");
        [$dateDebut, $dateFin] = $filtres->periode($request);
        $systemeFilter = $filtres->systeme($request);
        $mentionFilter = $request->input("mention");
        $parcoursFilter = $request->input("parcours");

        // Pagination (whitelist pour éviter DoS)
        $allowedPerPage = [15, 25, 50, 100];
        // Taille d'une TRANCHE : la liste se charge au defilement.
        $perPage = in_array((int) $request->input("per_page"), $allowedPerPage, true)
            ? (int) $request->input("per_page")
            : 25;

        // Construire la requête avec les filtres.
        // classe.parcours.mention.domaine eager-loaded pour la cellule LMD-aware
        // dans ligne-inscription.blade.php (affichage Mention + Parcours au lieu
        // du filiere->name plat). Anti N+1 : sans ça, chaque ligne LMD déclenche 3 queries.
        $baseQuery = ESBTPInscription::query()->with([
            "etudiant",
            "filiere",
            "niveau",
            "classe.parcours.mention.domaine",
            "anneeUniversitaire",
            "phases.classe.filiere",
            "inscriptionOrigine.classe.filiere",
            "inscriptionSpecialisation.classe.filiere",
            "paiements",
        ]);

        $filtres->appliquer($baseQuery, $request);
        [$sort, $dir] = $filtres->trier($baseQuery, $request);

        if ($search) {
            $inscriptions = $this->searchService->search(
                $baseQuery,
                $search,
                $perPage,
                $request->url(),
                $request->query(),
            );
        } else {
            $inscriptions = $baseQuery
                ->paginate($perPage)
                ->appends($request->query());
        }

        $inscriptions->setCollection(
            $inscriptions->getCollection()->map(function (ESBTPInscription $inscription) {
                $inscription->setAttribute('bts_journey_ui', $this->btsUiPresenter->forInscription($inscription));

                return $inscription;
            })
        );

        // Tranche suivante du defilement : les lignes seules, avant tout ce que
        // seule la page complete affiche (filtres, compteurs).
        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse(
                $inscriptions,
                fn (ESBTPInscription $inscription) => view('esbtp.inscriptions.partials.ligne-inscription', compact('inscription'))->render(),
            );
        }

        // Les six indicateurs partagent exactement la même portée filtrée.
        $statsQuery = ESBTPInscription::query();
        $filtres->appliquer($statsQuery, $request, avecStatut: false);
        $stats = $filtres->compteurs($statsQuery);

        if ($request->ajax()) {
            // Les bornes EFFECTIVES, pas celles saisies. Deux dates a l'envers
            // sont remises a l'endroit avant de filtrer : le rendu page complete
            // renvoyait donc des champs corriges, mais le rafraichissement AJAX
            // ne remplace que la liste. Les champs et les pastilles restaient
            // inverses au-dessus d'une liste juste — l'ecran affirmait « a partir
            // du 22/09 » en montrant des dossiers du 02/09.
            //
            // L'URL poussee dans l'historique doit dire la meme chose, sans quoi
            // la meme adresse rend deux etats d'interface selon qu'on y arrive
            // par un clic ou par un rechargement.
            $parametres = $request->query();
            foreach (["date_debut" => $dateDebut, "date_fin" => $dateFin] as $cle => $valeur) {
                if ($valeur === null || $valeur === "") {
                    unset($parametres[$cle]);
                } else {
                    $parametres[$cle] = $valeur;
                }
            }

            return response()->json([
                "html" => view("esbtp.inscriptions.partials.results", [
                    "inscriptions" => $inscriptions,
                    "sort" => $sort,
                    "dir" => $dir,
                    "perPage" => $perPage,
                ])->render(),
                "url" => $request->url() . ($parametres ? "?" . http_build_query($parametres) : ""),
                "periode" => ["date_debut" => $dateDebut, "date_fin" => $dateFin],
                "stats" => $stats,
                "total" => $inscriptions->total(),
            ]);
        }

        // Récupérer les listes pour les filtres
        $filieres = ESBTPFiliere::where("is_active", true)->get();
        $niveaux = ESBTPNiveauEtude::where("is_active", true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy("start_date", "desc")->get();
        $anneeEnCours = ESBTPAnneeUniversitaire::where(
            "is_current",
            true,
        )->first();
        // Données LMD pour le picker mention + cascade parcours dans la toolbar.
        $mentions = ESBTPLMDMention::with('domaine')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $parcoursList = ESBTPLMDParcours::with(['mention.domaine', 'filiere'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $hideAmounts = app(EnrollmentAmountVisibility::class)->hideAmounts(auth()->user());

        return view(
            "esbtp.inscriptions.index",
            compact(
                "inscriptions",
                "filieres",
                "niveaux",
                "annees",
                "mentions",
                "parcoursList",
                "search",
                "filiere",
                "niveau",
                "annee",
                "status",
                "dateDebut",
                "dateFin",
                "stats",
                "anneeEnCours",
                "sort",
                "dir",
                "perPage",
                "hideAmounts",
            ),
        );
    }

    /**
     * Le formulaire d'inscription, éventuellement pré-rempli par une candidature.
     *
     * La candidature vient du portail public : le futur étudiant a déjà saisi
     * son identité, sa résidence et son statut d'affectation. Les retaper
     * serait leur faire remplir deux fois le même formulaire, et introduirait
     * des écarts entre ce qu'ils ont déclaré et ce que l'école enregistre.
     *
     * Rien n'est validé pour autant : ce sont des valeurs de départ, que la
     * scolarité corrige avec les pièces sous les yeux. Le matricule, lui,
     * n'est jamais pré-rempli — une candidature n'en porte pas, il est attribué
     * ici.
     */
    public function create(Request $request)
    {
        // Le droit se verifie dans `acceptee()`, pas ici. Deux des trois
        // chemins qui lisent une candidature y passent — l'ouverture du
        // formulaire et le controle de date de naissance — et le garder au
        // passage plutot que chez chacun des passants est ce qui evite de
        // l'oublier : il manquait a l'un des deux.
        //
        // Le troisieme, `RattachementCandidature::fermer()`, le verifie
        // lui-meme, et doit le faire : il intervient APRES l'enregistrement de
        // l'inscription, ou se taire laisserait la candidature ouverte sans
        // que personne ne le sache. Il rend donc une phrase, la ou ici on
        // n'affiche rien — l'agent n'a rien demande de particulier, il a suivi
        // un lien, et un formulaire vide est ce qu'il attend d'un lien mort.
        //
        // L'identifiant vient de la query string OU de la saisie precedente.
        //
        // Le second n'est pas un luxe : tous les refus de `store()` — doublon,
        // date divergente, classe pleine, validation — repassent par
        // `redirect()->back()`, donc par l'en-tete Referer. Il porte la query
        // aujourd'hui parce qu'un middleware sans rapport pose
        // `strict-origin-when-cross-origin` ; un durcissement en
        // `same-origin`, un proxy d'entreprise ou une extension suffirait a la
        // perdre. Le formulaire reviendrait alors SANS son champ cache :
        // l'inscription se creerait, la cloture sortirait sur `id <= 0` sans
        // un mot, et la candidature garderait son bouton « Creer
        // l'inscription » — le doublon meme que tout ce dispositif empeche,
        // produit en silence.
        if (($refus = $this->rattachement->refuserSiParcoursConfigurable($request)) !== null) {
            return $refus;
        }

        $idCandidature = (int) old("candidature_id", $request->integer("candidature"));

        $candidatureSource = PreRemplissageCandidature::aInscrire($idCandidature);

        $preRemplissage = $candidatureSource === null
            ? []
            : PreRemplissageCandidature::valeurs($candidatureSource);

        $filieres = ESBTPFiliere::where("is_active", true)->get();
        $niveaux = ESBTPNiveauEtude::where("is_active", true)->get();
        $academicYears = ESBTPAnneeUniversitaire::where(
            "is_active",
            true,
        )->get();
        $anneeEnCours = ESBTPAnneeUniversitaire::where(
            "is_current",
            true,
        )->first();

        // Renommer les variables pour les utiliser dans le modal
        $anneeUniversitaires = $academicYears;
        $niveauEtudes = $niveaux;

        // Ajouter $annees pour la compatibilité avec la vue
        $annees = $academicYears;

        return view(
            "esbtp.inscriptions.create",
            compact(
                "filieres",
                "niveaux",
                "academicYears",
                "anneeEnCours",
                "anneeUniversitaires",
                "niveauEtudes",
                "annees",
            ) + [
                "hideAmounts" => app(EnrollmentAmountVisibility::class)->hideAmounts(auth()->user()),
                "confirmerStatutEtablissement" => app(\App\Services\TenantScolariteSettings::class)->confirmerStatutEtablissement(),
                "preRemplissage" => $preRemplissage,
                "candidatureSource" => $candidatureSource,
            ],
        );
    }

    /**
     * Détermine si une exception SQL correspond à un conflit d'unicité sur le matricule.
     */
    private function isMatriculeUniqueViolation(QueryException $exception): bool
    {
        $sqlState = $exception->errorInfo[0] ?? $exception->getCode();
        $driverCode = $exception->errorInfo[1] ?? null;

        if ($sqlState === "23000" && (int) $driverCode === 1062) {
            return Str::contains(
                strtolower($exception->getMessage()),
                "matricule",
            );
        }

        return false;
    }

    /**
     * Enregistrer une nouvelle inscription.
     *
     * Deux ecrans y arrivent : le formulaire complet, qui attend une
     * redirection, et la fenetre « Accepter et inscrire » des demandes, qui
     * appelle en arriere-plan. La logique est la meme ; seule la reponse est
     * traduite, par traduireRedirection().
     */
    public function store(
        \App\Http\Requests\Inscription\StoreInscriptionRequest $request,
        StudentDuplicateDetector $duplicateDetector,
    ) {
        $token = $request->validated('submission_token');
        $key = $token ? hash('sha256', $request->user()->getAuthIdentifier().':'.$token) : null;

        $setup = app(\App\Services\SchoolOnboarding::class);
        $onboarding = $setup->pending($request->user());
        if ($key && ($id = ESBTPInscription::where('creation_request_key', $key)->value('id'))) {
            if ($onboarding) {
                return $this->traduireRedirection($request, redirect()->route('onboarding.index', ['step' => 'personnel']));
            }
            return $this->traduireRedirection($request, redirect()->route('esbtp.inscriptions.show', $id));
        }

        if ($onboarding) {
            $classe = $setup->readyClass($setup->state(), $request->integer('classe_id'));
            if (!$classe) {
                return $this->traduireRedirection($request, back()->withInput()->withErrors(['classe_id' => 'Choisissez une classe active de votre formation.']));
            }
            $dossier = new ESBTPInscription($this->inscriptionService->prepareInscriptionData($classe, $request->validated()));
            $dossier->setRelation('classe', $classe);
            $fees = app(\App\Services\ApplicableFraisResolver::class)->resolveMandatoryFeesForInscription($dossier);
            if (!$setup->feesReady($fees)) {
                return $this->traduireRedirection($request, back()->withInput()->withErrors(['frais' => 'Demandez à Nanan de configurer les barèmes obligatoires ou revenez à la mise en route pour inscrire plus tard.']));
            }
        }

        return $this->traduireRedirection($request, $this->enregistrer($request, $duplicateDetector, $key, $onboarding));
    }

    private function enregistrer(
        \App\Http\Requests\Inscription\StoreInscriptionRequest $request,
        StudentDuplicateDetector $duplicateDetector,
        ?string $creationRequestKey = null,
        bool $onboarding = false,
    ) {

        // Vérification du paywall avant de permettre une nouvelle inscription
        if ($this->checkPaywallLimitsForInscription()) {
            return redirect()
                ->back()
                ->with(
                    "error",
                    'Limite d\'inscriptions atteinte pour l\'année courante. Contactez African Digit Consulting pour augmenter votre quota.',
                )
                ->with("paywall_contact", "klassci@africandigitconsulting.com")
                ->withInput();
        }

        // Vérification des places disponibles dans la classe
        if ($request->filled('classe_id')) {
            $classe = \App\Models\ESBTPClasse::find($request->input('classe_id'));
            // Les places de l'annee ou l'on inscrit, pas forcement la courante.
            if ($classe && $classe->placesDisponiblesPour($request->integer('annee_universitaire_id') ?: null) <= 0) {
                return redirect()
                    ->back()
                    ->with('error', 'La classe sélectionnée est complète. Veuillez choisir une autre classe.')
                    ->withInput();
            }
        }

        // Détection de doublons (blocage tant que non confirmé).
        //
        // LE CONTRÔLE TOURNE MÊME QUAND LA CASE DE CONFIRMATION EST COCHÉE.
        // Auparavant la confirmation le sautait entièrement : l'inscription
        // partait sans que rien, nulle part, ne garde trace de ce qui avait été
        // écarté. Des mois plus tard, devant deux dossiers actifs pour la même
        // personne dans une classe — la note saisie sur l'un, comptée manquante
        // sur l'autre — plus personne ne pouvait dire si quelqu'un avait
        // sciemment confirmé ou si le contrôle n'avait tout simplement jamais
        // mordu. La confirmation reste souveraine, elle n'est simplement plus
        // muette.
        $blockingDuplicates = $duplicateDetector->find(
            $request->input("nom", ""),
            $request->input("prenoms", ""),
            $request->input("date_naissance"),
            $request->input("sexe"),
        )->filter(function ($duplicate) {
            return ($duplicate["score"] ?? 0) >= StudentDuplicateDetector::SCORE_BLOQUANT;
        });

        if ($blockingDuplicates->isNotEmpty()) {
            if (!$request->boolean("duplicate_override")) {
                return redirect()
                    ->back()
                    ->withInput()
                    ->withErrors([
                        "duplicate" =>
                            "Un étudiant avec des informations similaires existe déjà. Veuillez confirmer avant de créer une nouvelle inscription.",
                    ])
                    ->with(
                        "duplicate_suggestions",
                        $blockingDuplicates->toArray(),
                    );
            }

            Log::warning("Inscription créée malgré un doublon probable, sur confirmation explicite.", [
                "saisi" => [
                    "nom" => $request->input("nom"),
                    "prenoms" => $request->input("prenoms"),
                    "date_naissance" => $request->input("date_naissance"),
                ],
                "classe_id" => $request->input("classe_id"),
                "annee_universitaire_id" => $request->input("annee_universitaire_id"),
                "confirme_par" => optional($request->user())->id,
                "doublons_ecartes" => $blockingDuplicates->map(fn ($doublon): array => [
                    "etudiant_id" => $doublon["id"] ?? null,
                    "nom_complet" => $doublon["full_name"] ?? null,
                    "matricule" => $doublon["matricule"] ?? null,
                    "score" => $doublon["score"] ?? null,
                ])->values()->all(),
            ]);
        }

        // Avant la creation, tant que la decision est reversible : voir
        // RattachementCandidature::refuserSiNaissanceDivergente().
        if (($refus = $this->rattachement->refuserSiParcoursConfigurable($request)) !== null) {
            return $refus;
        }
        if (($refus = $this->rattachement->refuserSiNaissanceDivergente($request)) !== null) {
            return $refus;
        }

        try {
            // Récupérer les informations complètes de la classe sélectionnée
            $classe = ESBTPClasse::with([
                "filiere",
                "niveau",
                "annee",
            ])->findOrFail($request->classe_id);

            // Préparer les données via le service
            $photoFilename = $request->hasFile('photo')
                ? $this->handlePhotoUpload($request->file('photo'))
                : null;

            $etudiantData = $this->inscriptionService->prepareEtudiantData(
                $request->validated(),
                $photoFilename,
            );

            $inscriptionData = $this->inscriptionService->prepareInscriptionData(
                $classe,
                $request->validated(),
            );
            // Le dossier et ses souscriptions utilisent le même statut validé.
            $affectationStatus = $inscriptionData['affectation_status'];

            if ($creationRequestKey !== null) {
                $inscriptionData['creation_request_key'] = $creationRequestKey;
            }

            // Ajouter filière/niveau à l'étudiant depuis la classe
            if ($classe->filiere_id) {
                $etudiantData["filiere_id"] = $classe->filiere_id;
            }
            if ($classe->niveau_etude_id) {
                $etudiantData["niveau_etude_id"] = $classe->niveau_etude_id;
            }

            // Préparer les données des parents
            $parentsData = $request->has('parents')
                ? $this->inscriptionService->prepareParentsData($request->input('parents'))
                : [];

            // Préparer les frais optionnels
            $selectedOptionals = $this->inscriptionService->prepareFraisOptionals(
                $request->input('frais', []),
            );

            $autoGenerateMatricule = empty(trim((string) $request->matricule));
            if ($autoGenerateMatricule) {
                $etudiantData["matricule"] = null;
            }

            $inscription = null;
            $maxAttempts = 3;

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                DB::beginTransaction();
                try {
                    if ($autoGenerateMatricule) {
                        $etudiantData["matricule"] = null;
                    }

                    $inscription = $this->inscriptionService->createInscription(
                        $etudiantData,
                        $inscriptionData,
                        $parentsData,
                        null,
                        auth()->id(),
                        $selectedOptionals,
                        $affectationStatus,
                        $request->input('in_kind_deposits', []),
                    );

                    // La réponse à « Redoublant ? », motif déjà vérifié par la requête.
                    $redoublant = QuestionRedoublant::reponse($request);
                    app(StatutRedoublant::class)->etablirALaCreation(
                        $inscription,
                        $redoublant,
                        $request->input('redoublant_motif'),
                        QuestionRedoublant::propositionDeLaRequete($request) ?: null,
                    );

                    DB::commit();
                    break;
                } catch (QueryException $exception) {
                    DB::rollBack();

                    if ($creationRequestKey !== null
                        && str_contains($exception->getMessage(), 'esbtp_inscriptions_creation_request_unique')
                        && ($id = ESBTPInscription::where('creation_request_key', $creationRequestKey)->value('id'))) {
                        return redirect()->route('esbtp.inscriptions.show', $id);
                    }

                    if (
                        $autoGenerateMatricule &&
                        $this->isMatriculeUniqueViolation($exception) &&
                        $attempt < $maxAttempts
                    ) {
                        Log::warning(
                            "Conflit de matricule détecté, nouvelle tentative de génération.",
                            [
                                "attempt" => $attempt,
                                "etudiant_nom" => $etudiantData["nom"],
                                "etudiant_prenoms" => $etudiantData["prenoms"],
                            ],
                        );

                        continue;
                    }

                    throw $exception;
                } catch (\Exception $exception) {
                    DB::rollBack();
                    throw $exception;
                }
            }

            if (!$inscription) {
                throw new \RuntimeException(
                    "Impossible de générer un matricule unique pour cet étudiant.",
                );
            }

            $avertissementCandidature = $this->rattachement->fermer($request, $inscription);

            // Envoyer les notifications aux admins, coordonnateurs et secrétaires
            try {
                $notificationService = app(
                    \App\Services\NotificationService::class,
                );
                $notificationService->notifyInscriptionCreated(
                    $inscription,
                    auth()->user(),
                );

                // Confirmation transactionnelle au compte partagé : chaque
                // adresse de l'étudiant et des parents reçoit le même
                // récapitulatif, sans mot de passe en clair.
                if ($inscription->etudiant?->user) {
                    $notificationService->notifyParentsInscriptionCreated(
                        $inscription, []
                    );
                }
            } catch (\Exception $e) {
                Log::error(
                    "Erreur envoi notification inscription: " .
                        $e->getMessage(),
                );
            }

            // Stocker les informations du compte dans la session
            if (
                $inscription &&
                $inscription->etudiant &&
                $inscription->etudiant->user
            ) {
                $user = $inscription->etudiant->user;
                session()->flash("account_info", [
                    "username" => $user->username,
                    "role" => "Étudiant",
                ]);
            }

            // Workflow event : notifie les holders de paiements.create (hors actor)
            // + flash modal "next step" si l'actor a déjà la permission (anti-self-notif).
            \App\Support\WorkflowFlash::dispatch(
                'inscription.created',
                auth()->user(),
                ['inscription_id' => $inscription->id, 'etudiant_id' => $inscription->etudiant_id],
            );

            // Profil d'accessibilité optionnel : si l'utilisateur a la permission et a
            // rempli la section dans le formulaire. En cas d'erreur on n'annule PAS
            // l'inscription (l'utilisateur pourra compléter via la fiche étudiant).
            $accessibilityWarning = $this->maybeAttachAccessibilityProfile(
                $request,
                $inscription->etudiant_id,
            );

            $redirect = redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with(
                    "success",
                    'Inscription enregistrée avec succès. L\'administration pourra valider l\'inscription en associant un paiement.',
                )
                // La fiche demandera la photo des l'ouverture. C'est le seul
                // moment ou l'etudiant est LA, devant le guichet : lui courir
                // apres une semaine plus tard coute infiniment plus cher que de
                // sortir un telephone maintenant.
                ->with("demander_photo", true);

            if ($onboarding) {
                app(\App\Services\SchoolOnboarding::class)->remember(['step' => 'personnel', 'enrolled_at' => now()]);
                $request->session()->forget('demander_photo');
                $redirect = redirect()->route('onboarding.index');
            }

            // Les deux avertissements partagent la même clé de session, et le
            // gabarit n'en rend qu'un. Les concaténer plutôt que de laisser le
            // second écraser le premier : ils ne se remplacent pas, ils
            // s'ajoutent — l'un parle du profil d'accessibilité, l'autre de la
            // corbeille des candidatures, et l'agent doit lire les deux.
            $avertissements = array_filter([
                $accessibilityWarning,
                $avertissementCandidature,
            ]);

            if ($avertissements !== []) {
                $redirect->with('warning', implode(' ', $avertissements));
            }

            return $redirect;
        } catch (\Exception $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            \Log::error('Erreur lors de l\'inscription: ' . $e->getMessage());
            \Log::error($e->getTraceAsString());

            return redirect()
                ->back()
                ->with(
                    "error",
                    'Une erreur est survenue lors de l\'inscription. Détails : ' .
                        $e->getMessage(),
                )
                ->withInput();
        }
    }

    /**
     * Optionally attach an accessibility profile after inscription is saved.
     * Never blocks the inscription — returns a warning message on failure.
     */
    private function maybeAttachAccessibilityProfile(Request $request, int $etudiantId): ?string
    {
        $user = $request->user();
        if (! $user || ! $user->can('students.accessibility.edit') || ! $request->has('accessibility')) {
            return null;
        }

        try {
            $profile = app(AttachAccessibilityProfile::class)->execute(
                $etudiantId,
                (array) $request->input('accessibility', []),
                $user->id,
            );

            if ($profile) {
                Log::info('Accessibility profile attached during inscription store', [
                    'etudiant_id' => $etudiantId,
                    'profile_id' => $profile->id,
                    'user_id' => $user->id,
                ]);
            }

            return null;
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::warning('Accessibility profile validation failed during inscription store', [
                'etudiant_id' => $etudiantId,
                'errors' => $e->errors(),
            ]);
            return 'Inscription enregistrée, mais le profil d\'accessibilité n\'a pas pu être sauvegardé (validation). Vous pouvez le compléter depuis la fiche de l\'étudiant.';
        } catch (\Throwable $e) {
            Log::error('Accessibility profile attach failed during inscription store: '.$e->getMessage(), [
                'etudiant_id' => $etudiantId,
            ]);
            return 'Inscription enregistrée, mais le profil d\'accessibilité n\'a pas pu être sauvegardé (erreur technique). Vous pouvez le compléter depuis la fiche de l\'étudiant.';
        }
    }

    /**
     * Afficher les détails d'une inscription.
     */
    public function show(ESBTPInscription $inscription)
    {
        $this->authorize('view', $inscription);
        $canViewFinancials = auth()->user()->can('viewFinancials', $inscription);
        $attentesParCategorie = $canViewFinancials
            ? app(\App\Services\Frais\AttentesFicheInscription::class)->pour((int) $inscription->id)
            : [];

        // Charger toutes les relations nécessaires.
        // classe.parcours.mention.domaine pour le tree LMD premium dans la zone
        // "Informations académiques" (cf inscriptions/show.blade.php).
        $inscription->load([
            "etudiant.parents",
            "filiere",
            "niveau",
            "classe.parcours.mention.domaine",
            "anneeUniversitaire",
            "paiements.fraisCategory",
            "paiements.categorie",
            "paiements.creator",
        ]);


        // Récupérer les catégories de frais avec règles pour cette inscription
        $mandatoryCategories = \App\Models\ESBTPFraisCategory::where(
            "is_mandatory",
            true,
        )
            ->active()
            ->ordered()
            ->get();
        $optionalCategories = \App\Models\ESBTPFraisCategory::where(
            "is_mandatory",
            false,
        )
            ->active()
            ->ordered()
            ->with(['options' => fn($q) => $q->where('esbtp_frais_options.is_active', true)->orderBy('esbtp_frais_options.sort_order')])
            ->get();

        // Récupérer les souscriptions actives pour cette inscription
        $subscriptions = \App\Models\ESBTPFraisSubscription::getActiveSubscriptions(
            $inscription->id,
        );
        $subscribedCategoryIds = $subscriptions
            ->pluck("frais_category_id")
            ->toArray();

        $feeCategoriesWithRules = [];
        $inKind = app(InKindDepositService::class);
        $fraisResolver = app(\App\Services\ApplicableFraisResolver::class);
        $categoriesSansSouscription = $mandatoryCategories->reject(
            fn ($category) => in_array($category->id, $subscribedCategoryIds)
        );
        $categoriesApplicables = $fraisResolver->categoriesApplicablesPourInscription(
            $categoriesSansSouscription, $inscription
        )->keyBy('id');

        // Ce que chaque frais a REELLEMENT encaisse.
        //
        // Un versement peut couvrir plusieurs frais d'un seul geste ; ses
        // allocations disent alors ou l'argent est alle. Compter par
        // `frais_category_id` seul, comme on le faisait ici, attribuait la
        // totalite du versement au frais que le caissier avait designe — d'ou
        // les 255 000 F affiches sur des frais d'inscription de 150 000, et les
        // 105 000 F d'excedent qui n'apparaissaient nulle part ailleurs.
        //
        // Un seul appel remplace une requete par categorie.
        $payeParCategorie = $canViewFinancials
            ? \App\Models\ESBTPPaiement::netPaidByCategory($inscription->id)
            : collect();


        $bilanAnnuel = $canViewFinancials
            ? \App\Services\Finances\BilanAnnuelInscription::calculer($subscriptions, $inscription->paiements, $payeParCategorie)
            : null;

        // Traiter les frais obligatoires (utiliser les souscriptions individuelles)
        foreach ($mandatoryCategories as $category) {
            $subscription = $subscriptions
                ->where("frais_category_id", $category->id)
                ->first();

            if (! $subscription && ! $categoriesApplicables->has($category->id)) {
                continue;
            }

            // Un tarif applicable signale une souscription à vérifier, jamais une dette.
            $totalPaye = (float) ($payeParCategorie[$category->id] ?? 0);
            $montantAttendu = $subscription?->chargedAmount() ?? 0.0;
            $isConfigured = $subscription !== null;
            $isSubscribed = $subscription !== null;
            $satisfiedInKind = (bool) $subscription?->satisfied_in_kind;
            $solde = $montantAttendu - $totalPaye;

            $feeCategoriesWithRules[] = [
                "category" => $category,
                "montant_attendu" => $montantAttendu,
                "total_paye" => $totalPaye,
                "solde" => $solde,
                "is_configured" => $isConfigured,
                "is_mandatory" => true,
                "is_subscribed" => $isSubscribed,
                "subscription" => $subscription,
                "satisfied_in_kind" => (bool) $satisfiedInKind,
                "can_mark_in_kind" => $inKind->canMarkCategory($inscription, $category, $subscription),
                "can_unmark_in_kind" => $subscription && $inKind->canUnmarkDeposited($subscription),
                "paiement_bloquant" => $category->accepts_in_kind ? $inKind->paiementBloquant((int) $inscription->id, (int) $category->id) : null,
                "status" => ! $isSubscribed ? "missing" : ($satisfiedInKind
                    ? "deposited"
                    : ($solde <= 0
                        ? "paid"
                        : ($totalPaye > 0
                            ? "partial"
                            : "unpaid"))),
            ];
        }

        // Traiter les frais optionnels (seulement ceux souscrits)
        foreach ($optionalCategories as $category) {
            $subscription = $subscriptions
                ->where("frais_category_id", $category->id)
                ->first();

            if ($subscription) {
                $totalPaye = (float) ($payeParCategorie[$category->id] ?? 0);
                $montantAttendu = $subscription->chargedAmount();
                $solde = $montantAttendu - $totalPaye;
                $satisfiedInKind = (bool) $subscription->satisfied_in_kind;

                $feeCategoriesWithRules[] = [
                    "category" => $category,
                    "montant_attendu" => $montantAttendu,
                    "total_paye" => $totalPaye,
                    "solde" => $solde,
                    "is_configured" => true,
                    "is_mandatory" => false,
                    "is_subscribed" => true,
                    "subscription" => $subscription,
                    "satisfied_in_kind" => $satisfiedInKind,
                    "can_mark_in_kind" => $inKind->canMarkCategory($inscription, $category, $subscription),
                "can_unmark_in_kind" => $subscription && $inKind->canUnmarkDeposited($subscription),
                "paiement_bloquant" => $category->accepts_in_kind ? $inKind->paiementBloquant((int) $inscription->id, (int) $category->id) : null,
                    "status" => $satisfiedInKind
                        ? "deposited"
                        : ($solde <= 0
                            ? "paid"
                            : ($totalPaye > 0
                                ? "partial"
                                : "unpaid")),
                ];
            }
        }

        // Récupérer les frais optionnels non souscrits (pour permettre la souscription)
        $availableOptionalCategories = $optionalCategories->filter(function (
            $category,
        ) use ($subscribedCategoryIds) {
            return !in_array($category->id, $subscribedCategoryIds);
        });

        // Récupérer les catégories de frais pour la modal de paiement
        $categoriesfrais = collect($feeCategoriesWithRules)->pluck("category");

        // Filtrer les catégories obligatoires pour le debug
        $mandatoryFeeCategoriesWithRules = collect(
            $feeCategoriesWithRules,
        )->filter(function ($item) {
            return $item["is_mandatory"];
        });

        $situationFinanciereEtudiant = $canViewFinancials
            ? app(\App\Services\Finances\SituationFinanciereEtudiant::class)
                ->pour((int) $inscription->etudiant_id, (int) $inscription->id)
            : null;
        $reportsOuverts = collect($situationFinanciereEtudiant['reliquats'] ?? [])->pluck('reliquat_id');

        // Récupérer les reliquats pour cette inscription
        // Reliquats entrants (provenant d'inscriptions précédentes)
        $reliquatsEntrants = \App\Models\ESBTPReliquatDetail::where(
            "inscription_destination_id",
            $inscription->id,
        )
            ->with([
                "inscriptionSource.anneeUniversitaire",
                "fraisSubscription.fraisCategory",
                "fraisSubscription.selectedOption",
            ])
            ->whereIn('id', $reportsOuverts)
            ->actifs()
            ->get();

        // Reliquats sortants (transférés vers des inscriptions futures)
        $reliquatsSortants = \App\Models\ESBTPReliquatDetail::where(
            "inscription_source_id",
            $inscription->id,
        )
            ->with([
                "inscriptionDestination.anneeUniversitaire",
                "fraisSubscription.fraisCategory",
                "fraisSubscription.selectedOption",
            ])
            ->get();

        // Les lignes bureau et les cartes mobiles partagent la même lecture groupée.
        $attentesParReliquat = $reliquatsEntrants->isEmpty() ? [] : \App\Models\ESBTPPaiement::query()
            ->where('type_paiement', 'reliquat')
            ->whereIn('reliquat_detail_id', $reliquatsEntrants->modelKeys())
            ->where('status', 'en_attente')->encaissements()
            ->groupBy('reliquat_detail_id')
            ->selectRaw('reliquat_detail_id, SUM(montant) AS net')
            ->pluck('net', 'reliquat_detail_id')->all();

        // Statistiques reliquats
        $statistiquesReliquats = [
            "total_reliquats_entrants" => $reliquatsEntrants->sum(
                "solde_restant",
            ),
            "total_reliquats_sortants" => $reliquatsSortants->whereIn('id', $reportsOuverts)->sum(
                "solde_restant",
            ),
            "nombre_reliquats_actifs" => $reliquatsEntrants
                ->where("statut", "actif")
                ->count(),
        ];

        // Formater les données de réinscription si c'est une réinscription
        $reinscriptionData = null;
        if (
            $inscription->type_inscription === "réinscription" ||
            $inscription->type_inscription === "reinscription"
        ) {
            $reinscriptionData = [
                "affectation_status" => $inscription->affectation_status,
                "affectation_label" => ucfirst(
                    str_replace(
                        "_",
                        " ",
                        $inscription->affectation_status ?? "Non renseigné",
                    ),
                ),
                "observations" => $inscription->reinscription_observations,
            ];

            // Parser la décision depuis observations (format: "passage - observations")
            if ($reinscriptionData["observations"]) {
                $parts = explode(" - ", $reinscriptionData["observations"], 2);
                $reinscriptionData["decision"] = ucfirst(trim($parts[0]));
                $reinscriptionData["decision_label"] = match (
                    strtolower(trim($parts[0]))
                ) {
                    "passage" => "Passage au niveau supérieur",
                    "redoublement" => "Redoublement",
                    "rattrapage" => "Session de rattrapage",
                    default => ucfirst(trim($parts[0])),
                };
                $reinscriptionData["notes"] = isset($parts[1])
                    ? trim($parts[1])
                    : null;
            }

            // Pour une réinscription, le "reliquat" = uniquement les reliquats entrants de l'année précédente
            // (pas le solde de l'inscription actuelle qui est juste les frais de l'année en cours)
            $reliquatMontant =
                $statistiquesReliquats["total_reliquats_entrants"] ?? 0;

            $reinscriptionData["reliquat_montant"] = $reliquatMontant;
            $reinscriptionData["reliquat_gere"] = $reliquatMontant <= 0;
        }

        // Charger les classes compatibles pour le modal d'affectation (si classe manquante)
        $classesDisponibles = collect();
        if (!$inscription->classe_id) {
            $anneeCouranteId = \App\Models\ESBTPAnneeUniversitaire::where('is_current', true)->value('id');

            $classesDisponibles = ESBTPClasse::where("is_active", true)
                ->where("filiere_id", $inscription->filiere_id)
                ->where("niveau_etude_id", $inscription->niveau_id)
                ->when($anneeCouranteId, fn($q) => $q->withCount([
                    'inscriptions as nombre_etudiants' => fn($sub) => $sub
                        ->where('status', 'active')
                        ->where('annee_universitaire_id', $anneeCouranteId),
                ]))
                ->orderBy("name")
                ->get()
                ->map(fn($c) => [
                    "id" => $c->id,
                    "name" => $c->name,
                    "places_totales" => $c->places_totales ?? 0,
                    "places_disponibles" => max(0, ($c->places_totales ?? 0) - ($c->nombre_etudiants ?? 0)),
                ]);
        }

        $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();

        // Other inscriptions for this student (excluding current)
        $otherInscriptions = ESBTPInscription::where('etudiant_id', $inscription->etudiant_id)
            ->where('id', '!=', $inscription->id)
            ->with(['anneeUniversitaire', 'classe', 'filiere'])
            ->orderByDesc('created_at')
            ->get();
        $inscription->loadMissing(['phases.classe.filiere', 'classe.orientationTargets.targetClasse']);
        $btsJourney = $this->btsUiPresenter->forInscription($inscription);

        // Le dossier de pieces. Une ecole qui n'a rien configure ne doit voir
        // AUCUN changement : le catalogue vide rend une collection vide, et le
        // bloc ne s'affiche pas du tout.
        $dossierPieces = app(\App\Services\DossierPiecesEtudiant::class);
        $pieces = $dossierPieces->estConfigure()
            ? $dossierPieces->pourInscription($inscription)
            : collect();
        $piecesSynthese = $dossierPieces->synthese($pieces);
        $piecesRelecture = $dossierPieces->exigeUneRelecture();
        $piecesEpuisement = $dossierPieces->epuisement();

        return view(
            "esbtp.inscriptions.show",
            compact(
                "inscription",
                "pieces",
                "piecesSynthese",
                "piecesRelecture",
                "piecesEpuisement",
                "feeCategoriesWithRules",
                "categoriesfrais",
                "mandatoryFeeCategoriesWithRules",
                "availableOptionalCategories",
                "reliquatsEntrants",
                "reliquatsSortants",
                "statistiquesReliquats",
                "reinscriptionData",
                "classesDisponibles",
                "canViewFinancials",
                "attentesParCategorie",
                "situationFinanciereEtudiant",
                "attentesParReliquat",
                "bilanAnnuel",
                "anneeCourante",
                "otherInscriptions",
                "btsJourney",
            ),
        );
    }

    /**
     * Afficher le formulaire de modification d'une inscription.
     */
    public function edit(Request $request, ESBTPInscription $inscription)
    {
        // Vérifier si l'inscription peut être modifiée
        if ($inscription->status === "terminée" && ! ESBTPInscription::peutCorrigerTerminee($request->user())) {
            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with(
                    "error",
                    "Les inscriptions terminées ne peuvent pas être modifiées.",
                );
        }

        // Charger les relations nécessaires.
        // classe.parcours.mention.domaine pour résoudre le mode initial LMD du form
        // (cf inscriptions/partials/edit-form.blade.php : init script qui détecte BTS|LMD).
        $inscription->load([
            "etudiant",
            "filiere",
            "niveau",
            "classe.parcours.mention.domaine",
            "anneeUniversitaire",
        ]);

        // Récupérer les données pour les selects (pas de relation directe filière-niveau)
        $filieres = ESBTPFiliere::where("is_active", true)
            ->orderBy("name")
            ->get();

        $niveaux = ESBTPNiveauEtude::where("is_active", true)
            ->orderBy("name")
            ->get();

        // Données LMD pour le picker mention + cascade parcours.
        // Cf rule classe-lmd-filiere-as-mention : en LMD, le picker mention sert à filtrer
        // les classes affichées dans le <select> classe (le filiere_id final est dérivé de
        // la classe sélectionnée, pas du picker — pas de submit additionnel).
        $mentions = ESBTPLMDMention::with('domaine')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $parcours = ESBTPLMDParcours::with(['mention.domaine', 'filiere'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        // Charger toutes les classes actives pour permettre le changement de filière/niveau.
        // Eager-load parcours pour exposer les data-attrs LMD (parcours_id, mention_id)
        // sur les <option> côté JS (filterClasses étendu pour LMD).
        $classes = ESBTPClasse::where("is_active", true)
            ->with(["filiere", "niveauEtude", "parcours.mention.domaine"])
            ->orderBy("name")
            ->get();

        $annees = ESBTPAnneeUniversitaire::orderBy("start_date", "desc")->get();

        $fragment = $request->ajax() && $request->boolean('fragment');
        if ($fragment || $request->boolean("embedded")) {
            $data = compact("inscription", "filieres", "niveaux", "classes", "annees", "mentions", "parcours") + [
                "hideAmounts" => app(EnrollmentAmountVisibility::class)->hideAmounts(auth()->user()),
                "confirmerStatutEtablissement" => app(\App\Services\TenantScolariteSettings::class)->confirmerStatutEtablissement(),
            ];

            if ($fragment) {
                return response()->view('esbtp.inscriptions.embed.fragment', $data)
                    ->header('Cache-Control', 'private, no-store');
            }

            return view("esbtp.inscriptions.embed.edit", $data);
        }

        return view(
            "esbtp.inscriptions.edit",
            compact("inscription", "filieres", "niveaux", "classes", "annees", "mentions", "parcours") + [
                "hideAmounts" => app(EnrollmentAmountVisibility::class)->hideAmounts(auth()->user()),
                "confirmerStatutEtablissement" => app(\App\Services\TenantScolariteSettings::class)->confirmerStatutEtablissement(),
            ],
        );
    }

    /**
     * Mettre à jour une inscription.
     */
    public function update(Request $request, ESBTPInscription $inscription)
    {
        $quickEdit = $request->expectsJson() && $request->boolean('quick_edit');
        $validationResponse = static function ($errors) use ($quickEdit) {
            if ($quickEdit) {
                return response()->json(['success' => false, 'message' => 'Vérifiez les champs indiqués.', 'errors' => $errors], 422);
            }
            return redirect()->back()->withErrors($errors)->withInput();
        };
        // Vérifier si l'inscription peut être modifiée
        if ($inscription->status === "terminée" && ! ESBTPInscription::peutCorrigerTerminee($request->user())) {
            if ($quickEdit) {
                return response()->json(['success' => false, 'message' => 'Les inscriptions terminées ne peuvent pas être modifiées.'], 409);
            }
            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with(
                    "error",
                    "Les inscriptions terminées ne peuvent pas être modifiées.",
                );
        }

        // En mode LMD : le form n'envoie PAS filiere_id (le fieldset BTS est disabled).
        // Dériver filiere_id depuis classe.filiere_id AVANT validation pour que le
        // exists:esbtp_filieres,id passe (cf rule classe-lmd-filiere-as-mention).
        if ($inscription->status === 'terminée') {
            if ($request->has('status') && $request->input('status') !== 'terminée') {
                return $validationResponse(['status' => 'La correction ne permet pas de rouvrir une inscription terminée.']);
            }
            $request->merge(['status' => 'terminée']);
        }

        if (!$request->filled('filiere_id') && $request->filled('classe_id')) {
            $classeChoisie = ESBTPClasse::find($request->input('classe_id'));
            if ($classeChoisie) {
                $request->merge(['filiere_id' => $classeChoisie->filiere_id]);
            }
        }

        // Validation des données
        $validator = Validator::make($request->all(), [
            "filiere_id" => "required|exists:esbtp_filieres,id",
            "niveau_id" => "required|exists:esbtp_niveau_etudes,id",
            "classe_id" => "nullable|exists:esbtp_classes,id",
            "date_inscription" => "required|date",
            // « transfert » n'est plus accepte : c'est une provenance, portee
            // par `est_transfert` ci-dessous, pas un type d'inscription.
            "type_inscription" =>
                "required|in:première_inscription,réinscription",
            "observations" => "nullable|string",
            "status" => "required|in:en_attente,active,annulée,terminée",
            "affectation_status" => "nullable|in:affecté,réaffecté,non_affecté",
            "est_transfert" => "nullable|boolean",
            "etablissement_origine" => "nullable|string|max:255",
            "statut_etablissement" => app(\App\Services\TenantScolariteSettings::class)->confirmerStatutEtablissement()
                ? "required|in:nouveau,ancien"
                : "nullable|in:nouveau,ancien",
            "correction_saisie" => "nullable|boolean",
            "correction_motif" => "nullable|string|max:500",
        ]);

        // ─── BTS Tronc Commun — Bug #2 : interdire orientation silencieuse via edit ───
        // Si l'inscription est en phase TC active (filière TC, pas de spé active)
        // et que la classe change, refuser sauf si "correction_saisie" est cochée.
        // L'orientation officielle TC → Spécialité doit passer par /specialisation.
        $inscription->loadMissing(['filiere', 'phases']);
        $isInTroncCommunActif = $inscription->filiere?->isTroncCommun()
            && ! $inscription->phases->contains(fn ($p) => $p->type_phase === 'specialisation' && $p->is_active);
        $isCorrectionSaisie = $request->boolean('correction_saisie', false);
        $classeChangee = $request->filled('classe_id')
            && (int) $request->input('classe_id') !== (int) $inscription->classe_id;

        if ($isInTroncCommunActif && $classeChangee && ! $isCorrectionSaisie) {
            return $validationResponse([
                'classe_id' => "Cet étudiant est en Tronc Commun actif. Pour l'orienter vers une spécialité, utilisez le bouton « Orienter vers une spécialité » sur sa fiche. Pour une correction d'erreur de saisie, cochez la case « Correction d'erreur ».",
            ]);
        }

        if ($isCorrectionSaisie && ! ESBTPInscription::reaffectationAutoriseePour(Auth::user())) {
            return $validationResponse([
                'correction_saisie' => "Votre compte n'a pas le droit de corriger une inscription déjà validée.",
            ]);
        }

        if ($isCorrectionSaisie && ! $request->filled('correction_motif')) {
            return $validationResponse([
                'correction_motif' => "Le motif de la correction est obligatoire pour la traçabilité.",
            ]);
        }

        if ($validator->fails()) {
            return $validationResponse($quickEdit ? $validator->errors() : $validator);
        }

        try {
            DB::beginTransaction();
            $courante = ESBTPInscription::query()->lockForUpdate()->findOrFail($inscription->id);
            if ($courante->status !== $inscription->status) {
                DB::rollBack();
                return $validationResponse(['status' => 'Le statut a changé. Rechargez la fiche.']);
            }
            $inscription = $courante;

            $data = $request->only([
                'filiere_id', 'niveau_id', 'classe_id', 'date_inscription',
                'type_inscription',
                'observations', 'status', 'affectation_status',
                'est_transfert', 'etablissement_origine', 'statut_etablissement',
            ]);

            // Stocker les anciennes valeurs pour détecter les changements
            $ancienneFiliere = $inscription->filiere_id;
            $ancienNiveau = $inscription->niveau_id;
            $ancienneClasse = $inscription->classe_id;
            $ancienAffectationStatus = $inscription->affectation_status;
            $ancienStatutEtablissement = $inscription->statut_etablissement;

            if (! $inscription->parcoursModifiablePar(Auth::user())) {
                // Empêcher la modification de la filière, niveau et classe pour les inscriptions actives (sauf utilisateurs autorisés)
                unset($data["filiere_id"]);
                unset($data["niveau_id"]);
                unset($data["classe_id"]);
                \Log::warning(
                    "Tentative de modification de la classe/filière/niveau après activation",
                    [
                        "inscription_id" => $inscription->id,
                        "user_id" => Auth::id(),
                    ],
                );
            }

            // Mettre à jour l'inscription
            $inscription->filiere_id =
                $data["filiere_id"] ?? $inscription->filiere_id;
            $inscription->niveau_id =
                $data["niveau_id"] ?? $inscription->niveau_id;
            $inscription->classe_id =
                $data["classe_id"] ?? $inscription->classe_id;
            $inscription->date_inscription = $data["date_inscription"];
            $inscription->type_inscription = $data["type_inscription"];
            $inscription->observations = array_key_exists('observations', $data)
                ? $data['observations'] : $inscription->observations;
            // La colonne est NOT NULL : une modification partielle ne doit pas
            // effacer l'affectation existante. "non_affecté" reste un choix explicite.
            $inscription->affectation_status =
                $data["affectation_status"] ?? $inscription->affectation_status;
            $inscription->statut_etablissement =
                $data["statut_etablissement"] ?? $inscription->statut_etablissement;

            // Mettre à jour les champs de transfert (seulement si type_inscription = 'première_inscription')
            if ($inscription->type_inscription === "première_inscription") {
                $inscription->est_transfert = $request->boolean(
                    "est_transfert",
                    false,
                );
                $inscription->etablissement_origine = $request->input(
                    "etablissement_origine",
                );
            } else {
                // Réinitialiser si ce n'est pas une première inscription
                $inscription->est_transfert = false;
                $inscription->etablissement_origine = null;
            }

            // Mettre à jour le statut et les champs associés
            $nouveauStatut = $data["status"];
            $ancienStatut = $inscription->status;

            if ($nouveauStatut !== $ancienStatut) {
                $inscription->status = $nouveauStatut;

                if ($nouveauStatut === "active" && $ancienStatut !== "active") {
                    $inscription->date_validation = now();
                    $inscription->validated_by = Auth::id();
                }

                // Si l'inscription devient inactive ou annulée, mettre à jour l'étudiant si nécessaire
                if (in_array($nouveauStatut, ["annulée", "terminée"])) {
                    $etudiant = $inscription->etudiant;
                    $autresInscriptionsActives = $etudiant
                        ->inscriptions()
                        ->where("id", "!=", $inscription->id)
                        ->whereIn("status", ["active", "en_attente"])
                        ->exists();

                    if (
                        !$autresInscriptionsActives &&
                        $etudiant->statut === "actif"
                    ) {
                        if ($nouveauStatut === "terminée") {
                            $etudiant->statut = "diplômé";
                        } else {
                            $etudiant->statut = "inactif";
                        }
                        $etudiant->save();
                    }
                }
            }

            $inscription->updated_by = Auth::id();
            $inscription->save();

            if ($ancienneClasse != $inscription->classe_id && $inscription->classe_id) {
                $nouvelleClasse = ESBTPClasse::with('filiere')->findOrFail($inscription->classe_id);
                $this->btsOrientationService->syncAfterClassChange($inscription, $nouvelleClasse);
            }

            // Mettre à jour les souscriptions de frais si la filière, niveau, classe ou statut d'affectation a changé
            if (
                $ancienneFiliere != $inscription->filiere_id ||
                $ancienNiveau != $inscription->niveau_id ||
                $ancienneClasse != $inscription->classe_id ||
                $ancienAffectationStatus != $inscription->affectation_status
            ) {
                $this->regenererFraisInscription($inscription);
            }

            $syncFrais = app(\App\Services\Frais\StatutEtablissementFeeSync::class)
                ->sync($inscription, $ancienStatutEtablissement);
            if (($syncFrais['kept_paid'] ?? 0) > 0) {
                session()->flash(
                    'warning',
                    'Des frais « nouveaux de l\'établissement » ont un paiement : ils n\'ont pas été retirés.',
                );
            }

            // ─── BTS Tronc Commun — Bug #2 fix : synchroniser les phases ───
            // Si la classe a changé ET on est en correction de saisie (admin override),
            // déléguer à BtsOrientationService::syncAfterClassChange() qui gère :
            //  - Si nouvelle filière est non-TC : supprimer toutes les phases TC/spé
            //  - Si nouvelle filière est TC : mettre à jour la phase TC initiale
            //  - Refuse si une phase spécialisation active existe (utilise /specialisation)
            // Skip explicitement le cas legacy_dual_inscription (inscription_origine_id).
            $isLegacyDual = $inscription->inscription_origine_id !== null
                || $inscription->inscriptionSpecialisation()->exists();
            if ($ancienneClasse != $inscription->classe_id
                && ! $isLegacyDual
                && $inscription->classe) {
                try {
                    $this->btsOrientationService->syncAfterClassChange(
                        $inscription,
                        $inscription->classe
                    );

                    if ($isCorrectionSaisie) {
                        \Log::info('BTS TC — correction de saisie inscription', [
                            'inscription_id' => $inscription->id,
                            'ancienne_classe_id' => $ancienneClasse,
                            'nouvelle_classe_id' => $inscription->classe_id,
                            'admin_id' => Auth::id(),
                            'motif' => $request->input('correction_motif'),
                        ]);
                    }
                } catch (\InvalidArgumentException $e) {
                    DB::rollBack();
                    return $validationResponse([
                        'classe_id' => $e->getMessage(),
                    ]);
                }
            }

            DB::commit();

            $successMessage = "Inscription mise à jour avec succès.";

            if ($quickEdit) {
                return response()->json(['success' => true, 'message' => $successMessage]);
            }
            if ($request->boolean("embedded_mode")) {
                return redirect()
                    ->route("esbtp.inscriptions.edit", [
                        "inscription" => $inscription->id,
                        "embedded" => 1,
                    ])
                    ->with("embedded_success_inscription", $successMessage);
            }

            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with("success", $successMessage);
        } catch (\Exception $e) {
            DB::rollBack();
            if ($quickEdit) {
                report($e);
                return response()->json(['success' => false, 'message' => 'La mise à jour de l’inscription a échoué.'], 500);
            }

            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors de la mise à jour: " . $e->getMessage(),
                )
                ->withInput();
        }
    }

    /**
     * Aperçu non-mutant de la validation : l'écriture refait tous les contrôles
     * sous verrou. Aucun montant privé n'est exposé dans cette réponse.
     */
    public function validationPreview(Request $request, ESBTPInscription $inscription)
    {
        $obstacle = app(\App\Domain\Inscriptions\ObstacleALaValidation::class)->pour($inscription);
        if ($obstacle !== null) {
            return response()->json([
                'eligible' => false,
                'mode' => 'blocked',
                'message' => $obstacle === \App\Domain\Inscriptions\ObstacleALaValidation::SANS_PAIEMENT
                    ? app(\App\Domain\Inscriptions\ExonerationInscription::class)->examiner($inscription)['message']
                    : \App\Domain\Inscriptions\ObstacleALaValidation::libelle($obstacle),
            ]);
        }

        $paiement = $inscription->paiements()->where('status', 'validé')->exists();
        $dispense = $paiement
            ? null
            : app(\App\Domain\Inscriptions\ExonerationInscription::class)->examiner($inscription);

        return response()->json([
            'eligible' => $paiement || ($dispense['eligible'] ?? false),
            'mode' => $paiement ? 'validated_payment' : ($dispense['mode'] ?? 'blocked'),
            'message' => $paiement
                ? 'Un paiement validé est lié à cette inscription.'
                : ($dispense['message'] ?? 'Aucun paiement validé.'),
        ]);
    }

    /**
     * Le lot ne se classe jamais d'après les attributs HTML : seule la base
     * fait foi, puis le POST final réévalue chaque inscription.
     */
    public function bulkValidationPreview(Request $request)
    {
        $data = $request->validate([
            'inscription_ids' => ['required', 'array', 'min:1', 'max:200'],
            'inscription_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $items = [];
        foreach ($data['inscription_ids'] as $id) {
            $inscription = ESBTPInscription::find($id);
            if (! $inscription) {
                $items[] = ['id' => $id, 'eligible' => false, 'mode' => 'blocked', 'message' => 'Inscription introuvable.'];
                continue;
            }
            $response = $this->validationPreview($request, $inscription)->getData(true);
            $items[] = ['id' => (int) $id] + $response;
        }

        return response()->json([
            'total' => count($items),
            'ready' => collect($items)->where('eligible', true)->count(),
            'waived' => collect($items)->where('mode', 'explicit_waiver')->count(),
            'configured_free' => collect($items)->where('mode', 'configured_free')->count(),
            'items' => $items,
        ]);
    }

    /**
     * Valider une inscription.
     */
    public function valider(ValiderInscriptionRequest $request, ESBTPInscription $inscription)
    {
        try {
            DB::beginTransaction();

            $result = $this->inscriptionService->validerInscription(
                $inscription->id,
                auth()->id(),
            );

            if (! $result['success']) {
                throw new \Exception($result['message']);
            }

            $montantPaye = $request->input("montant_paye", 0);
            if ($montantPaye > 0) {
                $this->comptabiliteService->validerPaiementInscription(
                    $inscription,
                    $montantPaye,
                );
            }

            DB::commit();

            // Workflow event : fin du chain (issue #298) — pas de notif (next_perm null)
            // mais loggé pour audit + permet hook futur (e.g. génération bulletin auto)
            \App\Support\WorkflowFlash::dispatch(
                'inscription.validated',
                Auth::user(),
                ['inscription' => $inscription->id, 'etudiant_id' => $inscription->etudiant_id],
            );

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    "success" => true,
                    "message" => "Inscription validée avec succès.",
                    "inscription_id" => $inscription->id,
                ]);
            }

            // Rediriger vers la fiche étudiant si on vient de etudiants.show
            if ($request->input('redirect_to') === 'etudiant' && $inscription->etudiant_id) {
                return redirect()
                    ->route("esbtp.etudiants.show", $inscription->etudiant_id)
                    ->with("success", "Inscription validée avec succès.");
            }

            if ($request->input('redirect_to') === 'resultats_etudiant') {
                $redirectUrl = (string) $request->input('redirect_url', '');
                if ($redirectUrl !== '' && str_starts_with($redirectUrl, url('/'))) {
                    return redirect($redirectUrl)->with("success", "Inscription validée avec succès.");
                }

                return redirect()->back()->with("success", "Inscription validée avec succès.");
            }

            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with("success", "Inscription validée avec succès.");
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    "success" => false,
                    "message" => "Erreur lors de la validation: " . $e->getMessage(),
                ], 422);
            }

            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors de la validation: " . $e->getMessage(),
                );
        }
    }

    /**
     * Annuler une inscription.
     */
    public function annuler(AnnulerInscriptionRequest $request, ESBTPInscription $inscription)
    {
        // Le FormRequest a déjà vérifié le motif ; la route exige
        // inscriptions.cancel indépendamment du droit de validation.
        try {
            $resultat = $this->inscriptionService->annulerInscription(
                $inscription->id, $request->validated('motif'), (int) Auth::id()
            );

            if (! $resultat['success']) {
                $technique = (bool) ($resultat['technical_error'] ?? false);
                $message = $technique
                    ? 'Une erreur technique empêche cette annulation.'
                    : ($resultat['message'] ?? 'Cette inscription ne peut pas être annulée.');

                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'message' => $message], $technique ? 500 : 422);
                }
                return redirect()->back()->with('error', $message);
            }

            if ($request->expectsJson()) {
                return response()->json(['success' => true, 'message' => 'Inscription annulée avec succès.']);
            }
            return redirect()->route('esbtp.inscriptions.show', $inscription->id)
                ->with('success', 'Inscription annulée avec succès.');
        } catch (\Throwable $e) {
            Log::error('Erreur technique annulation inscription', [
                'inscription_id' => $inscription->id,
                'exception_type' => $e::class,
            ]);
            $message = 'Une erreur technique empêche cette annulation.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 500);
            }
            return redirect()->back()->with('error', $message);
        }
    }

    /**
     * Interface d'administration pour la validation des inscriptions.
     */
    public function administration(Request $request)
    {
        // Récupérer les filtres
        $search = (string) $request->input("search", "");
        $filiere = $request->input("filiere");
        $niveau = $request->input("niveau");
        $annee = $request->input("annee");
        $workflow_step = $request->input("workflow_step");
        $has_payment = $request->input("has_payment");

        // Construire la requête pour les inscriptions en attente de validation
        $query = ESBTPInscription::query()
            ->with([
                "etudiant",
                "filiere",
                "niveau",
                "classe",
                "anneeUniversitaire",
                "paiements",
            ])
            // CORRECTION: inclure les inscriptions en cours de validation (pas seulement 'en_attente')
            ->where(function ($q) {
                $q->where("status", "en_attente")->orWhere(function ($subQ) {
                    $subQ
                        ->where("status", "active")
                        ->whereIn("workflow_step", [
                            "prospect",
                            "documents_complets",
                            "en_validation",
                        ]);
                });
            });

        // Appliquer les filtres
        if ($search !== "") {
            $query->whereHas("etudiant", function ($q) use ($search) {
                $q->where("matricule", "like", "%{$search}%")
                    ->orWhere("nom", "like", "%{$search}%")
                    ->orWhere("prenoms", "like", "%{$search}%");
            });
        }

        if ($filiere) {
            $query->where("filiere_id", $filiere);
        }

        if ($niveau) {
            $query->where("niveau_id", $niveau);
        }

        if ($annee) {
            $query->where("annee_universitaire_id", $annee);
        } else {
            // Par défaut, filtrer par année en cours
            $anneeEnCours = ESBTPAnneeUniversitaire::where(
                "is_current",
                true,
            )->first();
            if ($anneeEnCours) {
                $query->where("annee_universitaire_id", $anneeEnCours->id);
            }
        }

        if ($workflow_step) {
            $query->where("workflow_step", $workflow_step);
        }

        // Filtrer par statut de paiement
        if ($has_payment === "yes") {
            $query->whereHas("paiements", function ($q) {
                $q->where("status", "validé");
            });
        } elseif ($has_payment === "no") {
            $query->whereDoesntHave("paiements", function ($q) {
                $q->where("status", "validé");
            });
        }

        // Tri server-side (whitelist anti SQL injection)
        $sortableColumns = [
            "created_at",
            "updated_at",
            "workflow_step",
            "status",
        ];
        $sort = (string) $request->input("sort", "created_at");
        if (!in_array($sort, $sortableColumns, true)) {
            $sort = "created_at";
        }
        $dir = strtolower((string) $request->input("dir", "desc"));
        if (!in_array($dir, ["asc", "desc"], true)) {
            $dir = "desc";
        }
        $query->orderBy($sort, $dir)
            // Departage stable : la liste se charge par tranches.
            ->orderBy("esbtp_inscriptions.id", $dir);

        // Pagination (whitelist per_page)
        $perPage = (int) $request->input("per_page", 25);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        // Récupérer les inscriptions
        $inscriptions = $query->paginate($perPage)->appends($request->query());

        $inscriptions->getCollection()->transform(function ($inscription) {
            $availability = $this->workflowService->checkClassAvailability(
                $inscription->classe_id,
            );
            $inscription->class_availability = $availability;

            return $inscription;
        });

        // La suite de la liste : ses lignes seules, avant filtres et compteurs.
        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse(
                $inscriptions,
                fn ($inscription) => view("esbtp.inscriptions.partials.administration-ligne", compact("inscription"))->render(),
            );
        }

        // Récupérer les listes pour les filtres
        $filieres = ESBTPFiliere::where("is_active", true)->get();
        $niveaux = ESBTPNiveauEtude::where("is_active", true)->get();
        $annees = ESBTPAnneeUniversitaire::orderBy("start_date", "desc")->get();
        $anneeEnCours = ESBTPAnneeUniversitaire::where(
            "is_current",
            true,
        )->first();

        // Calculer les statistiques (CORRECTION: filtrer par année en cours comme la liste)
        $anneeStatsFilter = $annee
            ? $annee
            : ($anneeEnCours
                ? $anneeEnCours->id
                : null);

        // Requête de base pour les statistiques (même logique que la liste)
        $baseStatsQuery = function () use ($anneeStatsFilter) {
            return ESBTPInscription::where(function ($q) {
                $q->where("status", "en_attente")->orWhere(function ($subQ) {
                    $subQ
                        ->where("status", "active")
                        ->whereIn("workflow_step", [
                            "prospect",
                            "documents_complets",
                            "en_validation",
                        ]);
                });
            })->when($anneeStatsFilter, function ($q) use ($anneeStatsFilter) {
                $q->where("annee_universitaire_id", $anneeStatsFilter);
            });
        };

        $stats = [
            "total_en_attente" => $baseStatsQuery()->count(),
            "avec_paiement" => $baseStatsQuery()
                ->whereHas("paiements", function ($q) {
                    $q->where("status", "validé");
                })
                ->count(),
            "sans_paiement" => $baseStatsQuery()
                ->whereDoesntHave("paiements", function ($q) {
                    $q->where("status", "validé");
                })
                ->count(),
            "prospects" => $baseStatsQuery()
                ->where("workflow_step", "prospect")
                ->count(),
            "documents_complets" => $baseStatsQuery()
                ->where("workflow_step", "documents_complets")
                ->count(),
            "en_validation" => $baseStatsQuery()
                ->where("workflow_step", "en_validation")
                ->count(),
        ];

        // Récupérer les catégories de frais pour la modal de paiement
        $categoriesfrais = \App\Models\ESBTPFraisCategory::where(
            "is_active",
            true,
        )
            ->orderBy("name")
            ->get();

        if ($request->ajax()) {
            return response()->json([
                "html" => view(
                    "esbtp.inscriptions.partials.administration-results",
                    [
                        "inscriptions" => $inscriptions,
                    ],
                )->render(),
                "url" => $request->fullUrl(),
                "stats" => $stats,
            ]);
        }

        return view(
            "esbtp.inscriptions.administration",
            compact(
                "inscriptions",
                "filieres",
                "niveaux",
                "annees",
                "search",
                "filiere",
                "niveau",
                "annee",
                "workflow_step",
                "has_payment",
                "stats",
                "anneeEnCours",
                "categoriesfrais",
            ),
        );
    }

    /**
     * Supprimer une inscription.
     */
    public function destroy(ESBTPInscription $inscription)
    {
        try {
            $inscription->delete();

            return redirect()
                ->route("esbtp.inscriptions.index")
                ->with("success", "Inscription supprimée avec succès.");
        } catch (\Exception $e) {
            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors de la suppression: " . $e->getMessage(),
                );
        }
    }

    /**
     * Gère l'upload de la photo de l'étudiant.
     *
     * @param  \Illuminate\Http\UploadedFile  $photo
     * @return string
     */
    private function handlePhotoUpload($photo)
    {
        // Une seule facon d'ecrire une photo : voir StockagePhoto. Cette methode
        // rendait un NOM DE FICHIER nu la ou deux autres ecrans rendaient une URL
        // et un chemin relatif, et composait l'extension avec celle envoyee par le
        // navigateur — sur un disque public.
        return app(\App\Services\Photos\StockagePhoto::class)->enregistrer($photo, 'etudiant');
    }

    /**
     * Validation groupée d'inscriptions avec gestion intelligente des paiements
     */
    public function bulkValider(BulkValiderRequest $request)
    {
        $inscriptionIds = app(SelectionDInscriptions::class)->identifiants($request);
        if ($request->boolean('force') && ! $request->user()->can('inscriptions.override_capacity')) {
            abort(403, 'Dérogation de capacité non autorisée.');
        }
        $forceValidation = $request->boolean('force')
            && $request->user()->can('inscriptions.override_capacity');

        try {
            DB::beginTransaction();

            $stats = $this->inscriptionService->processBulkValidation(
                $inscriptionIds,
                $forceValidation,
                $this->workflowService,
                auth()->id(),
            );

            DB::commit();

            $message = $this->inscriptionService->buildBulkValidationMessage($stats);
            $inscriptionsAvecProblemes = $this->inscriptionService->extractBulkProblems($stats);

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    "success" => true,
                    "message" => $message ?: 'Aucune inscription n\'a été traitée.',
                    "stats" => $stats,
                    "inscriptions_problemes" => $inscriptionsAvecProblemes,
                ]);
            }

            return redirect()
                ->back()
                ->with("success", $message ?: 'Aucune inscription n\'a été traitée.')
                ->with("inscriptions_problemes", $inscriptionsAvecProblemes);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Erreur validation groupée inscriptions: " . $e->getMessage());

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(
                    [
                        "success" => false,
                        "message" => "Erreur lors de la validation groupée: " . $e->getMessage(),
                    ],
                    500,
                );
            }

            return redirect()
                ->back()
                ->with("error", "Erreur lors de la validation groupée: " . $e->getMessage());
        }
    }

    /**
     * Changer la classe d'une inscription rapidement (depuis modal AJAX)
     */
    public function changerClasseRapide(
        Request $request,
        ESBTPInscription $inscription,
    ) {
        $request->validate([
            "nouvelle_classe_id" => "required|integer|exists:esbtp_classes,id",
            "affectation_status" => "nullable|in:affecté,réaffecté,non_affecté",
        ]);

        try {
            DB::beginTransaction();

            $result = $this->inscriptionService->changerClasse(
                $inscription,
                $request->input("nouvelle_classe_id"),
                $request->input("affectation_status"),
                $this->workflowService,
            );

            if (!$result['success']) {
                DB::rollBack();
                return response()->json(
                    ['success' => false, 'message' => $result['message']],
                    400,
                );
            }

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'inscription' => $result['data'],
            ]);
        } catch (\InvalidArgumentException $e) {
            DB::rollBack();

            return response()->json(
                [
                    "success" => false,
                    "message" => $e->getMessage(),
                ],
                400,
            );
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Erreur changerClasseRapide: " . $e->getMessage(), [
                "inscription_id" => $inscription->id,
                "nouvelle_classe_id" => $request->input("nouvelle_classe_id"),
            ]);

            return response()->json(
                [
                    "success" => false,
                    "message" => "Erreur lors du changement de classe: " . $e->getMessage(),
                ],
                500,
            );
        }
    }

    /**
     * Annulation groupee (bulk) d'inscriptions selectionnees.
     */
    public function bulkAnnuler(Request $request)
    {
        $request->validate([
            "inscription_ids" => "required_unless:scope,filtre|array|min:1",
            "inscription_ids.*" => "integer|exists:esbtp_inscriptions,id",
            "motif" => "required|string|min:3|max:500",
        ]);

        $ids = app(SelectionDInscriptions::class)->identifiants($request);
        $motif = $request->input("motif");
        $userId = Auth::id();
        $successCount = 0;
        $errors = [];

        foreach ($ids as $id) {
            try {
                $result = $this->inscriptionService->annulerInscription($id, $motif, $userId);
                if ($result["success"] ?? false) {
                    $successCount++;
                } else {
                    $errors[$id] = $result["message"] ?? "Erreur inconnue";
                }
            } catch (\Exception $e) {
                $errors[$id] = $e->getMessage();
            }
        }

        return response()->json([
            "success" => $successCount > 0,
            "message" => $successCount . " inscription(s) annulee(s)." . (count($errors) > 0 ? " " . count($errors) . " echec(s)." : ""),
            "success_count" => $successCount,
            "error_count" => count($errors),
            "errors" => $errors,
            "processed_ids" => $ids,
        ]);
    }

    /**
     * Export CSV des inscriptions selectionnees.
     */
    public function bulkExport(Request $request)
    {
        $request->validate([
            "inscription_ids" => "required_unless:scope,filtre|array|min:1",
            "inscription_ids.*" => "integer|exists:esbtp_inscriptions,id",
        ]);

        $inscriptions = ESBTPInscription::whereIn("id", app(SelectionDInscriptions::class)->identifiants($request, ecriture: false))
            ->with(["etudiant", "filiere", "niveau", "classe", "anneeUniversitaire"])
            ->get();

        $filename = "inscriptions-export-" . now()->format("Y-m-d-His") . ".csv";

        return response()->streamDownload(function () use ($inscriptions) {
            $out = fopen("php://output", "w");
            // BOM UTF-8 pour Excel
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                "N° Inscription",
                "Matricule",
                "Nom",
                "Prenoms",
                "Filiere",
                "Niveau",
                "Classe",
                "Annee",
                "Statut",
                "Workflow",
                "Date inscription",
                "Redoublant",
                "Statut redoublant",
            ], ";");
            foreach ($inscriptions as $ins) {
                fputcsv($out, [
                    $ins->numero_inscription ?? "",
                    $ins->etudiant->matricule ?? "",
                    $ins->etudiant->nom ?? "",
                    $ins->etudiant->prenoms ?? "",
                    $ins->filiere->name ?? "",
                    $ins->niveau->name ?? "",
                    $ins->classe->name ?? "",
                    $ins->anneeUniversitaire->name ?? "",
                    $ins->status ?? "",
                    $ins->workflow_step ?? "",
                    optional($ins->created_at)->format("d/m/Y") ?? "",
                    $ins->is_redoublant ? "Oui" : "Non",
                    app(\App\Domain\Inscriptions\StatutRedoublant::class)->libelleSource($ins),
                ], ";");
            }
            fclose($out);
        }, $filename, [
            "Content-Type" => "text/csv; charset=UTF-8",
        ]);
    }

    /**
     * Rafraîchir une ligne d'inscription spécifique (AJAX pour mise à jour partielle)
     */
    public function refreshLigne(ESBTPInscription $inscription)
    {
        try {
            // Charger toutes les relations nécessaires.
            // classe.parcours.mention.domaine pour la cellule LMD-aware (cf ligne-inscription.blade.php).
            $inscription->load([
                "etudiant",
                "classe.parcours.mention.domaine",
                "filiere",
                "niveau",
                "anneeUniversitaire",
                "paiements",
            ]);

            // Recalculer les problèmes pour cette inscription (comme dans bulkValider)
            $inscriptionsProblemes = [];

            // Si statut pending, vérifier les problèmes potentiels
            if ($inscription->workflow_step !== 'etudiant_cree') {
                // Vérifier paiement
                $paiement = $inscription
                    ->paiements()
                    ->whereIn("status", ["validé", "en_attente"])
                    ->first();

                if (!$paiement) {
                    $inscriptionsProblemes[$inscription->id] = [
                        "type" => "warning",
                        "message" =>
                            "Aucun paiement associé à cette inscription",
                    ];
                } elseif ($paiement->status == "en_attente") {
                    $inscriptionsProblemes[$inscription->id] = [
                        "type" => "warning",
                        "message" => 'Le paiement n\'est pas encore validé',
                    ];
                } else {
                    // Vérifier disponibilité classe
                    $classeId = $inscription->classe_id;
                    $anneeId = $inscription->annee_universitaire_id;

                    if ($classeId && $anneeId) {
                        $availability = $this->workflowService->checkClassAvailability(
                            $classeId,
                            $anneeId,
                        );

                        if (!$availability["available"]) {
                            $inscriptionsProblemes[$inscription->id] = [
                                "type" => "warning",
                                "message" =>
                                    "Classe pleine - " .
                                    $availability["message"],
                            ];
                        }
                    }
                }
            }

            // Mettre les problèmes en session flash pour cette requête uniquement
            session()->flash("inscriptions_problemes", $inscriptionsProblemes);

            $context = request()->query("context", "index");
            $rowView =
                $context === "administration"
                    ? "esbtp.inscriptions.partials.administration-ligne"
                    : "esbtp.inscriptions.partials.ligne-inscription";

            // Rendu de la partial ligne-inscription
            $html = view($rowView, [
                "inscription" => $inscription,
            ])->render();

            // Recalculer stats pour l'annee courante (meme scope que index())
            $anneeEnCours = ESBTPAnneeUniversitaire::where("is_current", true)->first();
            $statsQuery = ESBTPInscription::query();
            if ($anneeEnCours) {
                $statsQuery->where("annee_universitaire_id", $anneeEnCours->id);
            }
            $stats = app(\App\Services\Inscriptions\FiltresListeInscriptions::class)->compteurs($statsQuery);

            return response()->json([
                "success" => true,
                "html" => $html,
                "inscription_id" => $inscription->id,
                "stats" => $stats,
            ]);
        } catch (\Exception $e) {
            Log::error("Erreur refreshLigne: " . $e->getMessage(), [
                "inscription_id" => $inscription->id,
                "trace" => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Erreur lors du rafraîchissement de la ligne: " .
                        $e->getMessage(),
                ],
                500,
            );
        }
    }

    /**
     * Vérifier les limites du paywall pour les inscriptions
     */
    private function checkPaywallLimitsForInscription()
    {
        $isPaywallActive = \App\Models\ESBTPSystemSetting::getValue(
            "paywall_active",
            false,
        );

        if (!$isPaywallActive) {
            return false;
        }

        $maxInscriptionsPerYear = \App\Models\ESBTPSystemSetting::getValue(
            "paywall_max_inscriptions_per_year",
            500,
        );

        $anneeCourante = \App\Models\ESBTPAnneeUniversitaire::where(
            "is_current",
            1,
        )->first();

        if (!$anneeCourante) {
            return false;
        }

        $inscriptionsActuelles = \App\Models\ESBTPInscription::where(
            "annee_universitaire_id",
            $anneeCourante->id,
        )
            ->where("status", "active")
            ->count();

        if ($inscriptionsActuelles >= $maxInscriptionsPerYear) {
            \Log::warning('Paywall: Limite d\'inscriptions atteinte', [
                "inscriptions_actuelles" => $inscriptionsActuelles,
                "limite_configuree" => $maxInscriptionsPerYear,
                "annee_courante" => $anneeCourante->nom,
                "user_id" => auth()->id(),
            ]);

            return true;
        }

        return false;
    }

    /**
     * Régénérer les frais obligatoires après changement de classe/filière/niveau.
     * Délègue au service.
     */
    private function regenererFraisInscription(\App\Models\ESBTPInscription $inscription)
    {
        $this->inscriptionService->regenererFraisInscription($inscription);
    }

    /**
     * Formulaire de pré-inscription simplifié (caissier)
     */
    public function createPreInscription()
    {
        abort_unless(app(\App\Services\TenantScolariteSettings::class)->cashierPreEnrollmentEnabled(), 403);

        $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        $classes = ESBTPClasse::with(['filiere', 'niveau'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('esbtp.inscriptions.create-pre-inscription', compact(
            'anneeCourante', 'classes'
        ));
    }

    /**
     * Analyse académique d'un étudiant pour réinscription caissier (AJAX)
     */
    public function analyseEtudiant(Request $request, $etudiantId, \App\Services\Reinscription\ClassesDeReinscription $classes)
    {
        try {
            \App\Models\ESBTPEtudiant::findOrFail($etudiantId);
            $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();

            // L'inscription quittee, definie au meme endroit que pour la
            // reinscription : derniere annee suivie, et non la derniere creee.
            $inscriptionActive = $classes->inscriptionQuittee((int) $etudiantId);

            if (!$inscriptionActive) {
                return response()->json([
                    'success' => true,
                    'has_analysis' => false,
                    'message' => 'Aucune inscription active trouvée pour cet étudiant.',
                ]);
            }

            // Analyse académique
            $reinscriptionService = app(\App\Services\ReeinscriptionService::class);
            $anneeAnalyse = $inscriptionActive->anneeUniversitaire?->name ?? ($anneeCourante?->name ?? date('Y'));

            $analysis = null;
            try {
                $analysis = $reinscriptionService->analyserSituationEtudiant($etudiantId, $anneeAnalyse);
            } catch (\Exception $e) {
                // Pas de notes = pas d'analyse possible
            }

            // Les reports sont déjà déduits de leur source dans la situation du dossier.
            $situation = app(\App\Services\Finances\SituationFinanciereEtudiant::class)
                ->pour((int) $etudiantId, (int) $inscriptionActive->id);
            $soldeRestant = $situation['total'];

            // Classes proposées
            $decision = $analysis['decision'] ?? 'passage';
            $classesProposees = $classes->pour($inscriptionActive->classe, $decision);

            return response()->json([
                'success' => true,
                'has_analysis' => true,
                'decision' => $decision,
                'moyenne_generale' => $analysis['moyenne_generale'] ?? null,
                'matieres_echouees' => count($analysis['matieres_echouees'] ?? []),
                'classe_actuelle' => $inscriptionActive->classe?->name ?? '—',
                // Le statut decide de la suite (soldé ou non) ; le montant
                // reste derriere la porte financiere.
                'solde_restant' => $request->user()->can('finances.etudiants.voir') ? $soldeRestant : null,
                'solde_status' => $soldeRestant <= 0 ? 'solde' : 'impaye',
                'classes_proposees' => collect($classesProposees)->map(fn($c) => [
                    'id' => $c->id ?? $c['id'] ?? null,
                    'name' => $c->name ?? $c['name'] ?? '',
                    'filiere' => $c->filiere->name ?? $c['filiere']['name'] ?? '',
                    'niveau' => $c->niveau->name ?? $c['niveau']['name'] ?? '',
                ])->values(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de l\'analyse : ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Recherche d'étudiants existants pour pré-inscription / réinscription (AJAX).
     *
     * Filtre strict : seuls les étudiants éligibles à une réinscription apparaissent
     * (ils ONT une inscription active sur l'année précédente ET N'ONT PAS d'inscription
     * sur l'année courante). Évite les doubles inscriptions par erreur de saisie caissier.
     *
     * Pattern aligné sur BulkReinscriptionService::listEligibleStudents() (rule
     * no-god-code-compta : source canonique unique pour l'éligibilité réinscription).
     */
    public function searchEtudiants(Request $request)
    {
        $q = trim($request->get('q', ''));
        if (strlen($q) < 2) {
            return response()->json([]);
        }

        $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        if (!$anneeCourante) {
            return response()->json([]);
        }

        $anneePrecedente = ESBTPAnneeUniversitaire::where('end_date', '<', $anneeCourante->start_date)
            ->orderBy('end_date', 'desc')
            ->first();
        if (!$anneePrecedente) {
            return response()->json([]);
        }

        $etudiants = \App\Models\ESBTPEtudiant::where(function ($query) use ($q) {
                $query->where('nom', 'like', "%{$q}%")
                      ->orWhere('prenoms', 'like', "%{$q}%")
                      ->orWhere('matricule', 'like', "%{$q}%")
                      ->orWhere('telephone', 'like', "%{$q}%");
            })
            ->where('matricule', 'NOT LIKE', 'PRE-%')
            // ÉLIGIBILITÉ RÉINSCRIPTION : inscription active sur l'année n-1
            ->whereHas('inscriptions', function ($query) use ($anneePrecedente) {
                $query->where('annee_universitaire_id', $anneePrecedente->id)
                      ->where('status', 'active')
                      ->where('workflow_step', 'etudiant_cree');
            })
            // ANTI-DOUBLON : pas d'inscription sur l'année courante
            ->whereDoesntHave('inscriptions', function ($query) use ($anneeCourante) {
                $query->where('annee_universitaire_id', $anneeCourante->id);
            })
            ->with(['inscriptions' => function ($query) use ($anneePrecedente) {
                // Pas de take(1) ici : le limit Eloquent s'applique globalement, pas par étudiant.
                // On charge toutes les inscriptions année n-1 puis on prend la dernière côté PHP.
                $query->where('annee_universitaire_id', $anneePrecedente->id)
                      ->where('status', 'active')
                      ->where('workflow_step', 'etudiant_cree')
                      ->with('classe')
                      ->latest();
            }])
            ->orderBy('nom')
            ->take(10)
            ->get()
            ->map(function ($e) {
                $derniereInscription = $e->inscriptions->first();
                return [
                    'id' => $e->id,
                    'nom' => $e->nom,
                    'prenoms' => $e->prenoms,
                    'matricule' => $e->matricule,
                    'telephone' => $e->telephone,
                    'derniere_classe' => $derniereInscription?->classe?->name ?? '—',
                ];
            });

        return response()->json($etudiants);
    }

    /**
     * Générer un matricule unique pour pré-inscription
     */
    private function generatePreInscriptionMatricule(): string
    {
        do {
            $matricule = 'PRE-' . strtoupper(Str::random(8));
        } while (\App\Models\ESBTPEtudiant::where('matricule', $matricule)->exists());

        return $matricule;
    }

    /**
     * Enregistrer une pré-inscription (caissier)
     * Crée un étudiant minimal + inscription prospect + paiement optionnel
     */
    public function storePreInscription(\App\Http\Requests\Inscription\StorePreInscriptionRequest $request)
    {
        abort_unless(app(\App\Services\TenantScolariteSettings::class)->cashierPreEnrollmentEnabled(), 403);

        $mode = $request->input('mode_paiement');
        $avecPaiement = ! empty($request->input('paiement_categories', []));
        if ($avecPaiement) {
            abort_unless(app(\App\Services\MobileMoneyPaymentGuard::class)->allowsMode($request->user(), $mode), 403);
            app(\App\Services\Caisse\CashSessionService::class)->assertEspecesAutorisees($request->user(), $mode);
        }
        $autoValider = $avecPaiement && $request->user()->can('paiements.validate.self_override');

        try {
            DB::beginTransaction();

            $classe = ESBTPClasse::findOrFail($request->classe_id);
            $anneeCourante = ESBTPAnneeUniversitaire::where('is_current', true)->firstOrFail();

            // 1. Étudiant existant (réinscription) ou nouveau (première inscription)
            $isReinscription = !empty($request->etudiant_existant_id);

            if ($isReinscription) {
                $etudiant = \App\Models\ESBTPEtudiant::findOrFail($request->etudiant_existant_id);
            } else {
                // Matricule manuel optionnel ; fallback sur génération auto PRE-XXXXXXXX.
                // Le format et l'unicité sont garantis par StorePreInscriptionRequest.
                $matriculeSaisi = $request->input('matricule');
                $matricule = is_string($matriculeSaisi) && trim($matriculeSaisi) !== ''
                    ? trim($matriculeSaisi)
                    : $this->generatePreInscriptionMatricule();

                $etudiant = \App\Models\ESBTPEtudiant::create([
                    'nom' => $request->nom,
                    'prenoms' => $request->prenoms,
                    'telephone' => $request->telephone,
                    'statut' => 'inactif',
                    'matricule' => $matricule,
                    'created_by' => Auth::id(),
                ]);
            }

            // Une reinscription passee par la caisse doit etre marquee comme un
            // redoublement au meme titre que celle passee par le service de
            // reinscription, sinon deux etudiants de la meme classe afficheraient
            // des mentions differentes selon le guichet emprunte.
            $estRedoublement = $isReinscription
                ? ESBTPInscription::estUnRedoublement(
                    ESBTPInscription::precedantAnnee($etudiant->id, $anneeCourante),
                    $classe->niveau_etude_id
                )
                : false;

            // 2. Créer l'inscription en mode prospect
            $inscription = ESBTPInscription::create([
                'etudiant_id' => $etudiant->id,
                'classe_id' => $classe->id,
                'filiere_id' => $classe->filiere_id,
                'niveau_id' => $classe->niveau_etude_id,
                'annee_universitaire_id' => $anneeCourante->id,
                'date_inscription' => now()->format('Y-m-d'),
                'status' => 'en_attente',
                'workflow_step' => 'prospect',
                'type_inscription' => $isReinscription ? 'réinscription' : 'première_inscription',
                // Le guichet SAIT deja s'il a affaire a quelqu'un de la maison : il
                // vient de le choisir dans la liste des etudiants existants, et cette
                // meme information ecrit « reinscription » juste au-dessus. Ne pas la
                // reporter ici laissait le statut vide, et la regle d'audience lit
                // « nouveau = tout ce qui n'est pas ancien » : un ancien se voyait
                // donc proposer, puis encaisser, les frais reserves aux entrants.
                'statut_etablissement' => $isReinscription
                    ? ESBTPInscription::STATUT_ETABLISSEMENT_ANCIEN
                    : ESBTPInscription::STATUT_ETABLISSEMENT_NOUVEAU,
                'is_redoublant' => $estRedoublement,
                'redoublant_source' => \App\Domain\Inscriptions\StatutRedoublant::SOURCE_DEDUIT, // la scolarité confirmera
                // Saisi au guichet, comme la classe. L'ecrire en dur ici donnait a
                // chaque pre-inscription le statut « affecte », celui qui ouvre droit
                // a la subvention : la scolarite tombait a zero et le guichet
                // n'encaissait que les frais d'inscription, sans que rien ne le dise.
                'affectation_status' => $request->validated()['affectation_status'],
                'montant_scolarite' => 0,
                'frais_inscription' => 0,
                'created_by' => Auth::id(),
            ]);

            // 3. Créer les souscriptions de frais
            //
            // La liste vient du formulaire, donc du navigateur. Elle ne fait pas foi :
            // un frais reserve aux entrants ne doit pas pouvoir etre souscrit pour un
            // ancien parce qu'il figurait encore dans la page. C'est ce qui s'est
            // produit — le guichet a encaisse une tenue a des etudiants de deuxieme
            // annee, et l'argent une fois recu, la correction du statut ne pouvait
            // plus retirer la souscription sans orpheliner le versement.
            $resolveurAudience = app(\App\Services\ApplicableFraisResolver::class);
            $categoriesConnues = ESBTPFraisCategory::whereIn('id', array_keys($request->input('frais', [])))
                ->get()
                ->keyBy('id');

            $categoriesApplicables = $resolveurAudience->categoriesApplicablesPourInscription($categoriesConnues, $inscription);
            $fraisData = $request->input('frais', []);
            $totalSouscrit = 0;
            $fraisEcartes = [];
            $fraisSouscrits = [];
            foreach ($fraisData as $categoryId => $fraisInfo) {
                $amount = floatval($fraisInfo['amount'] ?? 0);
                if ($amount <= 0) continue;

                $categorie = $categoriesConnues->get((int) $categoryId);
                if (! $categorie) {
                    continue;
                }
                if (! $categoriesApplicables->has((int) $categoryId)) {
                    $fraisEcartes[] = $categorie->name;
                    continue;
                }

                $variantId = ($fraisInfo['variant_id'] ?? null);
                $selectedOptionId = ($variantId !== 'default' && $variantId !== null) ? $variantId : null;

                ESBTPFraisSubscription::create([
                    'inscription_id' => $inscription->id,
                    'frais_category_id' => $categoryId,
                    'selected_option_id' => $selectedOptionId,
                    'amount' => $amount,
                    'is_active' => true,
                    'subscribed_at' => now(),
                    'created_by' => Auth::id(),
                ]);

                $totalSouscrit += $amount;
                $fraisSouscrits[(int) $categoryId] = $amount;
            }

            // 4. Créer les paiements par catégorie cochée (montant partiel possible)
            $paiementCategories = $request->input('paiement_categories', []);
            $paiementMontants = $request->input('paiement_montants', []);
            $totalPaye = 0;
            $firstPaiement = null;

            foreach (array_unique($paiementCategories) as $categoryId) {
                // Utiliser le montant partiel saisi, sinon le montant total de la catégorie
                $maxAmount = (float) ($fraisSouscrits[(int) $categoryId] ?? 0);
                $amount = isset($paiementMontants[$categoryId]) ? floatval($paiementMontants[$categoryId]) : $maxAmount;
                $amount = min($amount, $maxAmount); // Ne pas dépasser le montant dû
                if ($amount <= 0) continue;

                // Récupérer le nom de la catégorie pour le motif
                $categoryName = $categoriesConnues->get((int) $categoryId)?->name ?? 'Paiement';

                $paiement = app(\App\Services\Finances\RattachementPriseEnCharge::class)->creer([
                    'inscription_id' => $inscription->id,
                    'etudiant_id' => $etudiant->id,
                    'frais_category_id' => $categoryId,
                    'montant' => $amount,
                    'motif' => $categoryName,
                    'numero_recu' => 'REC-' . strtoupper(Str::random(8)),
                    'date_paiement' => now(),
                    'mode_paiement' => $mode,
                    'reference_paiement' => $request->reference_paiement,
                    'type_paiement' => 'inscription',
                    'status' => $autoValider ? 'validé' : 'en_attente',
                    'annee_universitaire_id' => $anneeCourante->id,
                    'validateur_id' => $autoValider ? Auth::id() : null,
                    'date_validation' => $autoValider ? now() : null,
                    'created_by' => Auth::id(),
                ], $request->input('organisme_financeur_id'));

                $totalPaye += $amount;
                if ($autoValider && !$firstPaiement) $firstPaiement = $paiement;
            }

            if ($firstPaiement) {
                $inscription->update(['paiement_validation_id' => $firstPaiement->id]);
            }

            DB::commit();

            $nomComplet = $isReinscription
                ? "{$etudiant->nom} {$etudiant->prenoms}"
                : "{$request->nom} {$request->prenoms}";
            $typeLabel = $isReinscription ? 'Réinscription' : 'Pré-inscription';
            $message = "{$typeLabel} créée avec succès pour {$nomComplet} (matricule : {$etudiant->matricule}).";
            if ($totalSouscrit > 0) {
                $message .= " Frais souscrits : " . number_format($totalSouscrit, 0, ',', ' ') . " FCFA.";
            }
            if ($totalPaye > 0) {
                $message .= ($autoValider ? ' Paiement validé : ' : ' Paiement en attente de validation : ') . number_format($totalPaye, 0, ',', ' ') . ' FCFA.';
            }

            $reponse = redirect()
                ->route('esbtp.inscriptions.show', $inscription->id)
                ->with('success', $message)
                ->with('demander_photo', true);

            // Un frais ecarte doit se voir. Le retirer en silence laisserait le
            // guichet croire qu'il a encaisse ce qu'il avait coche.
            if (! empty($fraisEcartes)) {
                $reponse->with('warning', count($fraisEcartes) === 1
                    ? "Le frais « ".$fraisEcartes[0]." » ne s'applique pas à un ancien de l'établissement : il n'a pas été souscrit."
                    : "Ces frais ne s'appliquent pas à un ancien de l'établissement et n'ont pas été souscrits : ".implode(', ', $fraisEcartes).".");
            }

            return $reponse;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Erreur pré-inscription caissier: ' . $e->getMessage(), [
                'trace' => config('app.debug') ? $e->getTraceAsString() : null
            ]);

            return redirect()->back()
                ->with('error', 'Erreur lors de la pré-inscription: ' . $e->getMessage())
                ->withInput();
        }
    }

    private function desactiverRappelsPaiement($paiementId)
    {
        try {
            $reminder = \App\Models\NotificationReminder::where('remindable_type', 'App\Models\ESBTPPaiement')
                ->where('remindable_id', $paiementId)
                ->first();
            if ($reminder) {
                $reminder->deactivate();
            }
        } catch (\Exception $e) {
            Log::error('Erreur désactivation reminder paiement: ' . $e->getMessage());
        }
    }

    /**
     * Afficher la page de gestion des inscriptions sous réserve.
     */
    public function sousReserveIndex(Request $request)
    {
        $anneeEnCours = ESBTPAnneeUniversitaire::where('is_current', true)->first();
        $annees = ESBTPAnneeUniversitaire::where('is_active', true)
            ->orderByDesc('start_date')
            ->get();

        // Par défaut : toutes les années (pas filtré sur l'année courante)
        $anneeFilterId = $request->input('annee_id');
        $search = (string) $request->input('search', '');
        $condition = (string) $request->input('condition', '');
        $hasPayment = (string) $request->input('has_payment', '');

        // Tri server-side (whitelist)
        $sortableColumns = ['created_at', 'condition_reserve', 'workflow_step'];
        $sort = (string) $request->input('sort', 'created_at');
        if (!in_array($sort, $sortableColumns, true)) {
            $sort = 'created_at';
        }
        $dir = strtolower((string) $request->input('dir', 'desc'));
        if (!in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        // Pagination whitelist
        $perPage = (int) $request->input('per_page', 25);
        if (!in_array($perPage, [15, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $query = ESBTPInscription::with([
                'etudiant', 'classe', 'filiere', 'niveauEtude', 'anneeUniversitaire', 'paiements'
            ])
            ->where('is_sous_reserve', true)
            ->when($anneeFilterId, fn($q) => $q->where('annee_universitaire_id', $anneeFilterId))
            ->when($search !== '', fn($q) => $q->whereHas('etudiant', fn($eq) =>
                $eq->where('nom', 'like', "%{$search}%")
                   ->orWhere('prenoms', 'like', "%{$search}%")
                   ->orWhere('matricule', 'like', "%{$search}%")
            ))
            ->when($condition !== '', fn($q) => $q->where('condition_reserve', $condition))
            ->when($hasPayment === 'yes', fn($q) => $q->whereHas('paiements', fn($pq) => $pq->where('status', 'validé')))
            ->when($hasPayment === 'no', fn($q) => $q->whereDoesntHave('paiements', fn($pq) => $pq->where('status', 'validé')))
            ->orderBy($sort, $dir)
            // Departage stable : la liste se charge par tranches.
            ->orderBy('esbtp_inscriptions.id', $dir);

        $inscriptions = $query->paginate($perPage)->appends($request->query());

        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse(
                $inscriptions,
                fn ($inscription) => view('esbtp.inscriptions.partials.sous-reserve-ligne', ['inscription' => $inscription, 'anneeEnCours' => $anneeEnCours])->render(),
            );
        }

        // Stats globales (non filtrees par filtres, juste is_sous_reserve)
        $statsBase = ESBTPInscription::where('is_sous_reserve', true)
            ->when($anneeFilterId, fn($q) => $q->where('annee_universitaire_id', $anneeFilterId));
        $stats = [
            'total' => (clone $statsBase)->count(),
            'avec_paiement' => (clone $statsBase)->whereHas('paiements', fn($q) => $q->where('status', 'validé'))->count(),
            'sans_paiement' => (clone $statsBase)->whereDoesntHave('paiements', fn($q) => $q->where('status', 'validé'))->count(),
        ];

        if ($request->ajax()) {
            return response()->json([
                'html' => view('esbtp.inscriptions.partials.sous-reserve-results', [
                    'inscriptions' => $inscriptions,
                    'anneeEnCours' => $anneeEnCours,
                ])->render(),
                'url' => $request->fullUrl(),
                'stats' => $stats,
            ]);
        }

        return view('esbtp.inscriptions.sous-reserve', compact(
            'inscriptions', 'annees', 'anneeEnCours', 'anneeFilterId', 'search', 'condition', 'hasPayment', 'stats'
        ));
    }

    /**
     * Lever la réserve d'une inscription individuelle.
     */
    public function leverReserve(ESBTPInscription $inscription)
    {
        if (!$inscription->is_sous_reserve) {
            return redirect()->back()->with('info', 'Cette inscription n\'est pas sous réserve.');
        }

        $inscription->load('etudiant');
        $inscription->leverReserve();

        return redirect()->back()->with('success',
            'La réserve a été levée pour l\'inscription de ' .
            ($inscription->etudiant->nom ?? '') . ' ' . ($inscription->etudiant->prenoms ?? '') . '.'
        );
    }

    /**
     * Lever les réserves en bulk pour les inscriptions sélectionnées.
     */
    public function leverReservesBulk(Request $request)
    {
        $ids = (array) $request->input('inscription_ids', []);

        if (empty($ids)) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune inscription sélectionnée.',
                ], 422);
            }
            return redirect()->back()->with('error', 'Aucune inscription sélectionnée.');
        }

        $count = ESBTPInscription::whereIn('id', $ids)
            ->where('is_sous_reserve', true)
            ->update(['is_sous_reserve' => false, 'condition_reserve' => null]);

        $message = $count . ' inscription(s) ont été confirmée(s). La réserve a été levée.';

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $message,
                'count' => $count,
                'processed_ids' => array_map('intval', $ids),
            ]);
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Marquer une inscription comme sous réserve (depuis show pages).
     */
    public function marquerSousReserve(Request $request, ESBTPInscription $inscription)
    {
        if ($inscription->is_sous_reserve) {
            return redirect()->back()->with('info', 'Cette inscription est déjà sous réserve.');
        }

        $inscription->is_sous_reserve = true;
        $inscription->condition_reserve = $request->input('condition_reserve', 'BACCALAURÉAT');
        $inscription->save();

        return redirect()->back()->with('success',
            'L\'inscription a été marquée sous réserve de son ' . $inscription->condition_reserve . '.'
        );
    }

    /**
     * Resynchronise les phases BTS d'une inscription (cas désynchronisation
     * historique : étudiant qui apparaît "Tronc Commun" alors que sa classe
     * actuelle est non-TC parce que la classe a été changée hors du workflow
     * officiel avant le déploiement du sync auto dans update()).
     *
     * Permission requise : admin.access (maintenance données).
     */
    public function syncBtsPhase(Request $request, ESBTPInscription $inscription)
    {
        if (! Auth::user()->can('admin.access')) {
            abort(403, 'Permission admin requise pour resynchroniser un parcours BTS.');
        }

        $result = $this->btsOrientationService->syncSingleInscription($inscription);

        \Log::info('BTS TC — sync individuel demandé', [
            'inscription_id' => $inscription->id,
            'admin_id' => Auth::id(),
            'result' => $result,
        ]);

        if ($request->wantsJson() || $request->expectsJson()) {
            $fresh = $inscription->fresh();
            $btsJourney = $fresh ? $this->btsUiPresenter->forInscription($fresh) : null;
            $html = $btsJourney
                ? view('esbtp.partials.bts-journey', ['btsJourney' => $btsJourney, 'inscription' => $fresh])->render()
                : '';

            return response()->json([
                'success' => $result['status'] !== 'error',
                'result' => $result,
                'html' => $html,
                'has_banner' => $btsJourney !== null,
            ]);
        }

        $msg = match ($result['status']) {
            'fixed' => 'Parcours BTS resynchronisé : '.$result['message'],
            'ok' => 'Aucun changement nécessaire : '.$result['message'],
            'skipped' => $result['message'],
            'error' => 'Erreur : '.$result['message'],
            default => 'Sync terminée.',
        };

        return redirect()->back()->with(
            $result['status'] === 'error' ? 'error' : 'success',
            $msg
        );
    }

    /**
     * Resynchronise en masse toutes les inscriptions BTS du tenant.
     * Idempotent : peut être relancé sans casser. Retourne un résumé
     * fixed/ok/skipped/errors.
     *
     * Permission requise : admin.access.
     */
    public function bulkSyncBtsPhases(Request $request)
    {
        if (! Auth::user()->can('admin.access')) {
            abort(403, 'Permission admin requise.');
        }

        $anneeId = $request->integer('annee_universitaire_id');
        $stats = $this->btsOrientationService->bulkSyncAll($anneeId ?: null);

        \Log::info('BTS TC — bulk sync exécuté', [
            'admin_id' => Auth::id(),
            'annee_universitaire_id' => $anneeId,
            'stats' => array_diff_key($stats, ['details' => 0]),
            'details_count' => count($stats['details']),
        ]);

        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'stats' => $stats,
            ]);
        }

        $msg = sprintf(
            'Sync BTS terminée : %d traitées · %d corrigées · %d déjà OK · %d skippées · %d erreurs',
            $stats['total'], $stats['fixed'] ?? 0, $stats['ok'] ?? 0, $stats['skipped'] ?? 0, $stats['errors'] ?? 0
        );

        return redirect()->back()->with('success', $msg);
    }
}
