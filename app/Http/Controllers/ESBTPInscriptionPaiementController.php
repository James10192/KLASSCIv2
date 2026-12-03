<?php

namespace App\Http\Controllers;

use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPFraisCategory;
use App\Models\ESBTPFraisConfiguration;
use App\Models\ESBTPFraisSubscription;
use App\Models\ESBTPInscription;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPParent;
use App\Models\Setting;
use App\Services\ComptabiliteService;
use App\Services\ESBTPInscriptionService;
use App\Services\FuzzyNameMatcher;
use App\Services\InscriptionWorkflowService;
use App\Services\StudentDuplicateDetector;
use App\Services\EnrollmentAmountVisibility;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\QueryException;
use App\Http\Requests\Inscription\AnnulerInscriptionRequest;
use App\Http\Requests\Inscription\BulkValiderRequest;
use App\Http\Requests\Inscription\ChangerClasseRequest;
use App\Http\Requests\Inscription\CheckDuplicatesRequest;
use App\Http\Requests\Inscription\PayerFraisCategorieRequest;
use App\Http\Requests\Inscription\SubscribeToOptionalFeeRequest;
use App\Http\Requests\Inscription\TransferOverpaymentRequest;
use App\Http\Requests\Inscription\UnsubscribeFromOptionalFeeRequest;
use App\Http\Requests\Inscription\UpdateSubscriptionRequest;
use App\Http\Requests\Inscription\ValiderAvecPaiementRequest;
use App\Http\Requests\Inscription\ValiderDefinitivementRequest;
use App\Http\Requests\Inscription\ValiderInscriptionRequest;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ESBTPInscriptionPaiementController extends Controller
{
    private $inscriptionService;
    private $comptabiliteService;
    private $workflowService;

    public function __construct(
        \App\Services\ESBTPInscriptionService $inscriptionService,
        \App\Services\ComptabiliteService $comptabiliteService,
        \App\Services\InscriptionWorkflowService $workflowService,
    ) {
        $this->inscriptionService = $inscriptionService;
        $this->comptabiliteService = $comptabiliteService;
        $this->workflowService = $workflowService;
        $this->middleware('auth');
    }

    /**
     * Refuser un encaissement en disant pourquoi, quel que soit l'appelant.
     *
     * Les deux refus metier de validerAvecPaiement (frais non souscrit,
     * montant superieur au reste du), repondaient par une redirection HTML.
     * L'ecran de la liste des inscriptions, lui, soumet en AJAX et lit du
     * JSON : la redirection faisait echouer la lecture, et le caissier voyait
     * « Erreur lors de la soumission » a la place d'un message qui existait
     * pourtant et disait exactement quoi corriger.
     */
    private function veutDuJson(Request $request): bool
    {
        return $request->ajax() || $request->wantsJson();
    }

    private function refuser(Request $request, string $champ, string $message)
    {
        if ($this->veutDuJson($request)) {
            return response()->json(
                [
                    "success" => false,
                    "message" => $message,
                    "errors" => [$champ => [$message]],
                ],
                422,
            );
        }

        return redirect()
            ->back()
            ->withErrors([$champ => $message])
            ->withInput();
    }

    /**
     * Valider une inscription avec paiement associé.
     */
    public function validerAvecPaiement(
        ValiderAvecPaiementRequest $request,
        ESBTPInscription $inscription,
    ) {
        // Ce flux valide une inscription académique : l'ancienne caisse ne
        // doit pas modifier son workflow lorsque l'étudiant règle un arriéré.
        $anneeCourante = ESBTPAnneeUniversitaire::query()->where('is_current', true)->first();
        $anneeInscription = $inscription->anneeUniversitaire;
        $anneePasse = $anneeCourante?->start_date && $anneeInscription?->start_date
            && $anneeInscription->start_date < $anneeCourante->start_date;
        if (in_array($inscription->status, ESBTPInscription::STATUTS_ANNULES, true) || $anneePasse || in_array($inscription->status, ['terminée', 'terminee'], true)) {
            return $this->refuser(
                $request, 'inscription_id',
                'Cette ancienne inscription ne peut pas être remise en validation. Enregistrez son paiement via la caisse (paiements.create).'
            );
        }

        abort_unless(
            app(\App\Services\MobileMoneyPaymentGuard::class)->allowsMode($request->user(), $request->input('mode_paiement')),
            403,
            'Ce mode de paiement n est pas autorisé pour votre rôle.'
        );

        $validatePayment = $request->boolean("validate_payment");
        $autoValidateInscription = $request->boolean(
            "auto_validate_inscription",
        );

        // S1.1 anti-fraude : créateur = validateur exige self_override.
        // Sans la permission, on dégrade silencieusement → paiement créé en_attente.
        if ($validatePayment && !auth()->user()?->can('paiements.validate.self_override')) {
            $validatePayment = false;
        }

        // L'auto-validation de l'inscription exige une permission séparée.
        if ($autoValidateInscription && !auth()->user()?->can('inscriptions.validate')) {
            abort(403, 'Vous n\'avez pas la permission de valider cette inscription.');
        }

        if ($autoValidateInscription && !$validatePayment) {
            $message =
                'La validation de l\'inscription nécessite la validation du paiement.';

            if ($this->veutDuJson($request)) {
                return response()->json(
                    [
                        "success" => false,
                        "message" => $message,
                    ],
                    422,
                );
            }

            return redirect()->back()->with("error", $message)->withInput();
        }

        // Validation personnalisée : vérifier que le montant ne dépasse pas le montant restant
        $subscription = \App\Models\ESBTPFraisSubscription::where(
            "inscription_id",
            $inscription->id,
        )
            ->where("frais_category_id", $request->fee_category_id)
            ->first();

        if (!$subscription) {
            return $this->refuser(
                $request,
                "fee_category_id",
                'L\'étudiant n\'est pas souscrit à cette catégorie de frais.',
            );
        }

        // Calculer le total déjà payé (validé + en_attente)
        $totalPaye = \App\Models\ESBTPPaiement::netPaidForInscription(
            (int) $inscription->id,
            (int) $request->fee_category_id,
            true,
        );

        $plafonds = app(\App\Services\Frais\RepartitionDuVersement::class)->resteConnuParFrais((int) $inscription->id);
        $montantRestant = $plafonds[(int) $subscription->frais_category_id] ?? ($subscription->chargedAmount() - $totalPaye);

        // Vérifier que le montant ne dépasse pas le montant restant
        if ($request->montant > $montantRestant) {
            $fraisCategory = \App\Models\ESBTPFraisCategory::find(
                $request->fee_category_id,
            );
            $errorMessage = sprintf(
                'Le montant saisi (%s FCFA) dépasse le montant restant à payer pour "%s" (%s FCFA). Montant total: %s FCFA, Déjà payé: %s FCFA.',
                number_format($request->montant, 0, ",", " "),
                $fraisCategory->name ?? "ce frais",
                number_format($montantRestant, 0, ",", " "),
                number_format($subscription->chargedAmount(), 0, ",", " "),
                number_format($totalPaye, 0, ",", " "),
            );

            return $this->refuser($request, "montant", $errorMessage);
        }

        try {
            // Normaliser le mode de paiement (première lettre en majuscule)
            // Pour correspondre aux valeurs du select edit (Espèces, Chèque, Virement bancaire, Mobile Money)
            $modePaiementNormalized = $request->mode_paiement;
            if ($modePaiementNormalized === "especes") {
                $modePaiementNormalized = "Espèces";
            } elseif ($modePaiementNormalized === "cheque") {
                $modePaiementNormalized = "Chèque";
            } elseif ($modePaiementNormalized === "virement") {
                $modePaiementNormalized = "Virement bancaire";
            } elseif ($modePaiementNormalized === "mobile_money") {
                $modePaiementNormalized = "Mobile Money";
            }

            $paiementData = [
                "montant" => $request->montant,
                "fee_category_id" => $request->fee_category_id,
                "mode_paiement" => $modePaiementNormalized,
                "reference_paiement" => $request->reference_paiement,
                "date_paiement" => $request->date_paiement,
                "observations" => $request->observations,
            ];

            $result = $this->workflowService->associerPaiement(
                $inscription,
                $paiementData,
            );

            $paiement = $result["data"]["paiement"] ?? null;
            if (!$paiement && !empty($result["duplicate_id"])) {
                $paiement = \App\Models\ESBTPPaiement::find(
                    $result["duplicate_id"],
                );
            }

            $validationResult = null;
            if ($result["success"] && $paiement && $validatePayment) {
                $paiement->update([
                    "status" => "validé",
                    "date_validation" => now(),
                    "validateur_id" => auth()->id(),
                ]);

                if ($autoValidateInscription) {
                    $validationResult = $this->workflowService->convertProspectToStudent(
                        $inscription->fresh(),
                        $request->input("observations") ?:
                        "Validation directe après paiement",
                    );
                }
            }

            // Si le client attend du JSON, le lui donner — refus comme succes.
            // Repondre en redirection a un appel AJAX faisait echouer la lecture
            // cote ecran et transformait un message precis en « Erreur ».
            if ($this->veutDuJson($request)) {
                if (
                    $result["success"] &&
                    (!$autoValidateInscription ||
                        ($validationResult && $validationResult["success"]))
                ) {
                    return response()->json([
                        "success" => true,
                        "message" =>
                            $validationResult["message"] ?? $result["message"],
                        "inscription_id" => $inscription->id,
                    ]);
                }

                $errorMessage =
                    $validationResult["message"] ?? $result["message"];

                return response()->json(
                    [
                        "success" => false,
                        "message" => $errorMessage,
                    ],
                    400,
                );
            }

            // Sinon, redirection standard
            if (
                $result["success"] &&
                (!$autoValidateInscription ||
                    ($validationResult && $validationResult["success"]))
            ) {
                return redirect()
                    ->route("esbtp.inscriptions.show", $inscription->id)
                    ->with(
                        "success",
                        $validationResult["message"] ?? $result["message"],
                    );
            }

            return redirect()
                ->back()
                ->with(
                    "error",
                    $validationResult["message"] ?? $result["message"],
                );
        } catch (\Exception $e) {
            Log::error(
                'Erreur lors de l\'association du paiement: ' .
                    $e->getMessage(),
            );

            // Si le client attend du JSON, le lui donner.
            if ($this->veutDuJson($request)) {
                return response()->json(
                    [
                        "success" => false,
                        "message" =>
                            'Erreur lors de l\'association du paiement: ' .
                            $e->getMessage(),
                    ],
                    500,
                );
            }

            return redirect()
                ->back()
                ->with(
                    "error",
                    'Erreur lors de l\'association du paiement: ' .
                        $e->getMessage(),
                );
        }
    }


    /**
     * Valider définitivement une inscription (conversion prospect -> étudiant).
     */
    public function validerDefinitivement(
        ValiderDefinitivementRequest $request,
        ESBTPInscription $inscription,
    ) {
        // Même moteur de validation que la fiche étudiant : le workflow
        // documents_complets d'une réinscription n'est pas un dossier traité.
        try {
            $result = DB::transaction(function () use ($inscription, $request) {
                $dossier = ESBTPInscription::query()->lockForUpdate()->findOrFail($inscription->id);
                $etapeAvant = $dossier->workflow_step;
                $resultat = $this->inscriptionService->validerInscription(
                    (int) $dossier->id, (int) Auth::id()
                );

                if (! ($resultat['success'] ?? false)) {
                    return $resultat;
                }

                // Les observations de la modale et l'identité de l'auteur
                // appartiennent à la même transaction que la validation.
                $paiementValide = $dossier->paiements()->where('status', 'validé')->exists();
                $dispense = $paiementValide
                    ? null
                    : app(\App\Domain\Inscriptions\ExonerationInscription::class)->examiner($dossier);
                $mode = $paiementValide ? 'paiement_valide'
                    : (($dispense['mode'] ?? null) === 'configured_free'
                        ? 'gratuite_bareme' : 'exoneration_sans_paiement');

                \App\Models\ESBTPInscriptionWorkflowHistory::createEntry(
                    (int) $dossier->id, $etapeAvant, 'etudiant_cree',
                    'validation_finale', (int) Auth::id(),
                    $request->validated('observations'),
                    [
                        'validated_by' => (int) Auth::id(),
                        'validation_date' => now(),
                        'paiement_id' => $dossier->fresh()->paiement_validation_id,
                        'mode_validation' => $mode,
                    ]
                );

                return $resultat;
            });

            if (! ($result['success'] ?? false)) {
                $message = $result['message'] ?? "Cette inscription ne peut pas être validée.";
                if ($request->expectsJson()) {
                    return response()->json([
                        'success' => false, 'message' => $message,
                        'inscription_id' => $inscription->id,
                    ], 422);
                }
                return redirect()->back()->with('error', $message);
            }

            \App\Support\WorkflowFlash::dispatch(
                'inscription.validated', Auth::user(),
                ['inscription' => $inscription->id, 'etudiant_id' => $inscription->etudiant_id]
            );

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Inscription validée avec succès.',
                    'inscription_id' => $inscription->id,
                ]);
            }

            return redirect()->route('esbtp.inscriptions.show', $inscription->id)
                ->with('success', 'Inscription validée avec succès.');
        } catch (\Throwable $e) {
            Log::error('Erreur technique lors de la validation définitive', [
                'inscription_id' => $inscription->id,
                'exception_type' => $e::class,
            ]);
            $message = 'Erreur technique lors de la validation. Contactez le support.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 500);
            }
            return redirect()->back()->with('error', $message);
        }
    }

    /**
     * Effectuer un paiement pour une catégorie de frais spécifique.
     */
    public function payerFraisCategorie(
        PayerFraisCategorieRequest $request,
        ESBTPInscription $inscription,
    ) {
        abort_unless(app(\App\Services\MobileMoneyPaymentGuard::class)->allowsMode($request->user(), $request->input('mode_paiement')), 403);
        app(\App\Services\Caisse\CashSessionService::class)->assertEspecesAutorisees($request->user(), $request->input('mode_paiement'), $request->input('date_paiement'));
        try {
            DB::beginTransaction();

            // Vérifier que la catégorie de frais est bien configurée pour cette inscription
            $category = ESBTPFraisCategory::findOrFail(
                $request->frais_category_id,
            );

            // Pour les frais optionnels, vérifier qu'il y a une souscription active
            if (!$category->is_mandatory) {
                $subscription = ESBTPFraisSubscription::where(
                    "inscription_id",
                    $inscription->id,
                )
                    ->where("frais_category_id", $category->id)
                    ->where("is_active", true)
                    ->first();

                if (!$subscription) {
                    return redirect()
                        ->back()
                        ->with(
                            "error",
                            'Vous n\'êtes pas souscrit à ce frais optionnel.',
                        );
                }
            }

            // Créer le paiement
            $paiement = ESBTPPaiement::create([
                "inscription_id" => $inscription->id,
                "etudiant_id" => $inscription->etudiant_id,
                "annee_universitaire_id" =>
                    $inscription->annee_universitaire_id,
                "frais_category_id" => $request->frais_category_id,
                "type_paiement" => $category->is_mandatory
                    ? "frais_obligatoire"
                    : "frais_optionnel",
                "motif" => "Paiement " . $category->name,
                "montant" => $request->montant,
                "mode_paiement" => $request->mode_paiement,
                "reference_paiement" => $request->reference_paiement,
                "date_paiement" => $request->date_paiement,
                "commentaire" => $request->commentaire,
                "numero_recu" => ESBTPPaiement::genererNumeroRecu(),
                "status" => "en_attente",
                "created_by" => auth()->id(),
                "updated_by" => auth()->id(),
            ]);

            DB::commit();

            return redirect()
                ->back()
                ->with(
                    "success",
                    "Paiement de " .
                        number_format($request->montant, 0, ",", " ") .
                        " FCFA enregistré avec succès pour " .
                        $category->name,
                );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Erreur lors du paiement de frais: " . $e->getMessage());

            return redirect()
                ->back()
                ->with(
                    "error",
                    'Erreur lors de l\'enregistrement du paiement: ' .
                        $e->getMessage(),
                );
        }
    }


    /**
     * Transférer un trop-perçu d'une catégorie de frais vers une autre.
     */
    public function transferOverpayment(
        Request $request,
        ESBTPInscription $inscription,
    ) {
        try {
            DB::beginTransaction();

            $sourceCategory = ESBTPFraisCategory::findOrFail(
                $request->source_category_id,
            );

            // Calculer le solde source
            $sourceBalanceInfo = $this->calculerSoldeCategorie(
                $inscription,
                $sourceCategory,
            );

            // Vérifier qu'il y a bien un trop-perçu sur la source
            if ($sourceBalanceInfo["solde"] >= 0) {
                return redirect()
                    ->back()
                    ->with(
                        "error",
                        "Aucun trop-perçu disponible pour cette catégorie de frais.",
                    );
            }

            $availableAmount = abs($sourceBalanceInfo["solde"]);

            // Calculer le total à transférer
            $totalToTransfer = 0;
            $destinationCategories = [];

            foreach ($request->destinations as $destination) {
                $totalToTransfer += $destination["amount"];
                $destinationCategories[] = ESBTPFraisCategory::findOrFail(
                    $destination["category_id"],
                );
            }

            // Vérifier que le total ne dépasse pas le trop-perçu disponible
            if ($totalToTransfer > $availableAmount) {
                return redirect()
                    ->back()
                    ->with(
                        "error",
                        "Le montant total à transférer (" .
                            number_format($totalToTransfer, 0, ",", " ") .
                            " FCFA) " .
                            "dépasse le trop-perçu disponible (" .
                            number_format($availableAmount, 0, ",", " ") .
                            " FCFA).",
                    );
            }

            // Vérifier qu'il n'y a pas de doublons dans les destinations
            $categoryIds = array_column($request->destinations, "category_id");
            if (count($categoryIds) !== count(array_unique($categoryIds))) {
                return redirect()
                    ->back()
                    ->with(
                        "error",
                        "Impossible de transférer vers la même catégorie plusieurs fois.",
                    );
            }

            // Créer une référence unique pour ce transfert multiple
            $transferReference = "MULTI-TRANSFER-" . time();
            $createdPayments = [];

            // Créer les paiements sortants (un seul retrait global)
            $retrait = ESBTPPaiement::create([
                "inscription_id" => $inscription->id,
                "etudiant_id" => $inscription->etudiant_id,
                "annee_universitaire_id" =>
                    $inscription->annee_universitaire_id,
                "frais_category_id" => $sourceCategory->id,
                "type_paiement" => "transfert_sortant_multi",
                "motif" =>
                    "Transfert vers " .
                    count($destinationCategories) .
                    " destinations",
                "montant" => -$totalToTransfer, // Montant négatif pour réduire le trop-perçu
                "mode_paiement" => "transfert",
                "reference_paiement" => $transferReference . "-OUT",
                "date_paiement" => now(),
                "commentaire" =>
                    $request->comment ?:
                    "Transfert multiple automatique de trop-perçu",
                "numero_recu" => ESBTPPaiement::genererNumeroRecu(),
                "status" => "en_attente",
                "created_by" => auth()->id(),
                "updated_by" => auth()->id(),
            ]);

            $createdPayments[] = $retrait;

            // Créer les paiements entrants pour chaque destination
            foreach ($request->destinations as $index => $destination) {
                $destinationCategory = ESBTPFraisCategory::findOrFail(
                    $destination["category_id"],
                );
                $amount = $destination["amount"];

                $credit = ESBTPPaiement::create([
                    "inscription_id" => $inscription->id,
                    "etudiant_id" => $inscription->etudiant_id,
                    "annee_universitaire_id" =>
                        $inscription->annee_universitaire_id,
                    "frais_category_id" => $destinationCategory->id,
                    "type_paiement" => "transfert_entrant_multi",
                    "motif" =>
                        "Transfert depuis " .
                        $sourceCategory->name .
                        " (partie " .
                        ($index + 1) .
                        ")",
                    "montant" => $amount, // Montant positif pour créditer
                    "mode_paiement" => "transfert",
                    "reference_paiement" =>
                        $transferReference . "-IN-" . ($index + 1),
                    "date_paiement" => now(),
                    "commentaire" =>
                        $request->comment ?:
                        "Réception transfert multiple de trop-perçu",
                    "numero_recu" => ESBTPPaiement::genererNumeroRecu(),
                    "status" => "en_attente",
                    "created_by" => auth()->id(),
                    "updated_by" => auth()->id(),
                ]);

                $createdPayments[] = $credit;
            }

            DB::commit();

            // Préparer le message de succès
            $destinationNames = collect($request->destinations)
                ->map(function ($dest) {
                    $category = ESBTPFraisCategory::find($dest["category_id"]);

                    return $category->name .
                        " (" .
                        number_format($dest["amount"], 0, ",", " ") .
                        " FCFA)";
                })
                ->join(", ");

            return redirect()
                ->back()
                ->with(
                    "success",
                    "Transfert multiple de " .
                        number_format($totalToTransfer, 0, ",", " ") .
                        " FCFA effectué avec succès " .
                        "de '{$sourceCategory->name}' vers: " .
                        $destinationNames .
                        ".",
                );
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Erreur lors du transfert multiple de trop-perçu", [
                "inscription_id" => $inscription->id,
                "source_category_id" => $request->source_category_id,
                "destinations" => $request->destinations ?? null,
                "total_amount" => $totalToTransfer ?? null,
                "error" => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors du transfert: " . $e->getMessage(),
                );
        }
    }


    /**
     * Mettre à jour le montant d'une souscription (SuperAdmin uniquement).
     */
    public function updateSubscription(
        Request $request,
        ESBTPInscription $inscription,
        ESBTPFraisSubscription $subscription,
    ) {
        // Vérifier que la souscription appartient bien à cette inscription
        if ($subscription->inscription_id !== $inscription->id) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        'Cette souscription n\'appartient pas à cette inscription.',
                ],
                403,
            );
        }

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);
        if (! $subscription->is_active) {
            return response()->json(['success' => false, 'message' => 'Cette souscription est inactive.'], 422);
        }

        try {
            DB::beginTransaction();
            $subscription = ESBTPFraisSubscription::query()->lockForUpdate()->findOrFail($subscription->id);
            $paid = (float) \App\Models\ESBTPPaiement::netPaidForInscription(
                (int) $inscription->id,
                (int) $subscription->frais_category_id,
                true
            );
            if ($subscription->inscription_id !== $inscription->id || ! $subscription->is_active) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Souscription invalide ou inactive.'], 422);
            }
            if ((float) $validated['amount'] < $paid) {
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'message' => 'Le nouveau montant ne peut pas être inférieur au total des paiements validés (' . number_format($paid, 0, ',', ' ') . ' FCFA).',
                ], 422);
            }

            $oldAmount = $subscription->amount;
            $newAmount = $validated['amount'];

            // Motif pérenne et audit immuable : seul un ajustement autorisé
            // permet d'exonérer explicitement une souscription à 0 FCFA.
            app(\App\Domain\Comptabilite\Souscriptions\PreuveExonerationSouscription::class)->ajuster(
                $subscription, (float) $newAmount, $validated['reason'], (int) auth()->id()
            );

            // Créer un log de l'activité pour audit
            Log::info("Modification de souscription par SuperAdmin", [
                "user_id" => auth()->id(),
                "user_name" => auth()->user()->name,
                "inscription_id" => $inscription->id,
                "subscription_id" => $subscription->id,
                "etudiant_matricule" =>
                    $inscription->etudiant->matricule ?? "N/A",
                "frais_category" => $subscription->fraisCategory->name ?? "N/A",
                "old_amount" => $oldAmount,
                "new_amount" => $newAmount,
                "difference" => $newAmount - $oldAmount,
                "reason" => $validated["reason"],
                "ip_address" => request()->ip(),
                "user_agent" => request()->header("User-Agent"),
            ]);

            // Optionnel: créer une entrée dans une table d'audit si elle existe
            // ESBTPSubscriptionAudit::create([...]);

            DB::commit();

            return response()->json([
                "success" => true,
                "message" => sprintf(
                    "Souscription mise à jour avec succès. Montant: %s FCFA → %s FCFA (différence: %s%s FCFA)",
                    number_format($oldAmount, 0, ",", " "),
                    number_format($newAmount, 0, ",", " "),
                    $newAmount >= $oldAmount ? "+" : "",
                    number_format($newAmount - $oldAmount, 0, ",", " "),
                ),
                "data" => [
                    "subscription_id" => $subscription->id,
                    "old_amount" => $oldAmount,
                    "new_amount" => $newAmount,
                    "difference" => $newAmount - $oldAmount,
                ],
            ]);
        } catch (\DomainException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();

            Log::error("Erreur lors de la mise à jour de souscription", [
                "user_id" => auth()->id(),
                "inscription_id" => $inscription->id,
                "subscription_id" => $subscription->id,
                "error" => $e->getMessage(),
                "trace" => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        "Échec technique lors de la mise à jour de la souscription.",
                ],
                500,
            );
        }
    }


    /**
     * Souscrire à un frais optionnel
     */
    public function subscribeToOptionalFee(
        SubscribeToOptionalFeeRequest $request,
        ESBTPInscription $inscription,
    ) {
        $avecPaiement = $request->boolean('create_and_pay');
        if ($avecPaiement) {
            abort_unless(app(\App\Services\MobileMoneyPaymentGuard::class)->allowsMode($request->user(), $request->input('mode_paiement')), 403);
            app(\App\Services\Caisse\CashSessionService::class)->assertEspecesAutorisees($request->user(), $request->input('mode_paiement'));
        }
        $autoValider = $avecPaiement && $request->user()->can('paiements.validate.self_override');

        try {
            return DB::transaction(function () use ($request, $inscription, $avecPaiement, $autoValider) {
            // Vérifier que c'est bien un frais optionnel
            $category = ESBTPFraisCategory::findOrFail(
                $request->frais_category_id,
            );
            if ($category->is_mandatory) {
                return redirect()
                    ->back()
                    ->with(
                        "error",
                        "Impossible de souscrire à un frais obligatoire.",
                    );
            }

            // Créer la souscription
            ESBTPFraisSubscription::subscribe(
                $inscription->id,
                $request->frais_category_id,
                $request->amount,
                Auth::id(),
                $request->notes,
            );

            $message = "Souscription au frais optionnel réussie !";

            // Optionnel : créer et valider immédiatement un paiement
            if ($avecPaiement) {
                $paiement = \App\Models\ESBTPPaiement::create([
                    "inscription_id" => $inscription->id,
                    "etudiant_id" => $inscription->etudiant_id,
                    "annee_universitaire_id" => $inscription->annee_universitaire_id,
                    "frais_category_id" => $request->frais_category_id,
                    "montant" => $request->amount,
                    "mode_paiement" => $request->mode_paiement,
                    "reference_paiement" => $request->reference_paiement,
                    "numero_recu" => ESBTPPaiement::genererNumeroRecu(),
                    "motif" => $category->name,
                    "date_paiement" => now(),
                    "status" => $autoValider ? "validé" : "en_attente",
                    "date_validation" => $autoValider ? now() : null,
                    "validateur_id" => $autoValider ? Auth::id() : null,
                    "created_by" => Auth::id(),
                ]);
                $message = $autoValider ? "Souscription et paiement validé avec succès !" : "Souscription créée, paiement en attente de validation.";
            }

            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with("success", $message);
            });
        } catch (\Exception $e) {
            Log::error(
                "Erreur lors de la souscription au frais optionnel: " .
                    $e->getMessage(),
            );

            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors de la souscription au frais optionnel: " . $e->getMessage(),
                );
        }
    }


    /**
     * Se désabonner d'un frais optionnel
     */
    public function unsubscribeFromOptionalFee(
        Request $request,
        ESBTPInscription $inscription,
    ) {
        try {
            ESBTPFraisSubscription::unsubscribe(
                $inscription->id,
                $request->frais_category_id,
            );

            return redirect()
                ->route("esbtp.inscriptions.show", $inscription->id)
                ->with("success", "Désabonnement du frais optionnel réussi !");
        } catch (\Exception $e) {
            Log::error(
                "Erreur lors du désabonnement du frais optionnel: " .
                    $e->getMessage(),
            );

            return redirect()
                ->back()
                ->with(
                    "error",
                    "Erreur lors du désabonnement du frais optionnel.",
                );
        }
    }


    /**
     * Prévisualiser la situation financière de l'étudiant pour cette inscription
     */
    public function previewSituationFinanciere(ESBTPInscription $inscription)
    {
        app(EnrollmentAmountVisibility::class)->abortIfHidden(auth()->user());

        // Charger toutes les données nécessaires
        $inscription->load([
            "etudiant.user",
            "etudiant.parents",
            "filiere",
            "niveau",
            "classe",
            "classe.filiere",
            "classe.niveau",
            "anneeUniversitaire",
            "paiements.fraisCategory",
        ]);

        // Récupérer les frais souscrits pour cette inscription
        $fraisSouscrits = ESBTPFraisSubscription::where(
            "inscription_id",
            $inscription->id,
        )
            ->charged()
            ->with(["fraisCategory"])
            ->get();

        // Récupérer les reliquats liés à cette inscription (entrants) - comme inscriptions.show
        $reliquatsEntrants = \App\Models\ESBTPReliquatDetail::where(
            "inscription_destination_id",
            $inscription->id,
        )
            ->with([
                "inscriptionSource.anneeUniversitaire",
                "fraisSubscription.fraisCategory",
                "fraisSubscription.selectedOption",
            ])
            ->actifs()
            ->get();

        $totalReliquats = $reliquatsEntrants->sum("solde_restant");

        // Calculer les totaux
        $totalFraisAnnee = ESBTPFraisSubscription::dueAmountForInscription($inscription->id);
        $totalAttendu = $totalFraisAnnee + $totalReliquats; // Total = Année courante + Reliquats

        // Inclure TOUS les paiements validés (y compris reliquats)
        $totalPaye = \App\Models\ESBTPPaiement::netPaidForInscription((int) $inscription->id);

        $soldeRestant = $totalAttendu - $totalPaye;

        // Statistiques
        $statistiques = [
            "total_frais_annee" => $totalFraisAnnee, // Frais année courante uniquement
            "total_attendu" => $totalAttendu, // Frais année + reliquats
            "total_paye" => $totalPaye, // Tous les paiements validés
            "total_reliquats" => $totalReliquats,
            "solde_restant" => $soldeRestant,
            "pourcentage_paye" =>
                $totalAttendu > 0
                    ? round(($totalPaye / $totalAttendu) * 100, 2)
                    : 0,
        ];

        // Récupérer les paramètres de l'établissement
        $etablissement = [
            "nom" => Setting::get("school_name", "KLASSCI"),
            "adresse" => Setting::get("school_address", ""),
            "telephone" => Setting::get("school_phone", ""),
            "email" => Setting::get("school_email", ""),
            "logo" => Setting::get("school_logo", ""),
        ];

        $fournituresDeposees = $this->depositedSuppliesFor($inscription);

        return view(
            "esbtp.inscriptions.situation-financiere-preview",
            compact(
                "inscription",
                "fraisSouscrits",
                "fournituresDeposees",
                "reliquatsEntrants",
                "statistiques",
                "etablissement",
            ),
        );
    }


    /**
     * Aperçu PDF inline de la situation financière (Content-Disposition: inline).
     */
    public function previewSituationFinancierePdf(ESBTPInscription $inscription)
    {
        return $this->exportSituationFinanciere($inscription, true);
    }

    /**
     * Exporter la situation financière en PDF. Si $inline est true, le PDF est
     * streamé inline (preview), sinon téléchargé en attachment (download).
     */
    public function exportSituationFinanciere(ESBTPInscription $inscription, bool $inline = false)
    {
        app(EnrollmentAmountVisibility::class)->abortIfHidden(auth()->user());

        // Récupérer les mêmes données que pour la preview
        $inscription->load([
            "etudiant.user",
            "etudiant.parents",
            "filiere",
            "niveau",
            "classe",
            "classe.filiere",
            "classe.niveau",
            "anneeUniversitaire",
            "paiements.fraisCategory",
        ]);

        $fraisSouscrits = ESBTPFraisSubscription::where(
            "inscription_id",
            $inscription->id,
        )
            ->charged()
            ->with(["fraisCategory"])
            ->get();

        // Récupérer les reliquats liés à cette inscription (entrants) - comme inscriptions.show
        $reliquatsEntrants = \App\Models\ESBTPReliquatDetail::where(
            "inscription_destination_id",
            $inscription->id,
        )
            ->with([
                "inscriptionSource.anneeUniversitaire",
                "fraisSubscription.fraisCategory",
                "fraisSubscription.selectedOption",
            ])
            ->actifs()
            ->get();

        $totalReliquats = $reliquatsEntrants->sum("solde_restant");

        // Utiliser la même logique que la page show: PRIORITÉ à la souscription
        $totalFraisAnnee = ESBTPFraisSubscription::dueAmountForInscription($inscription->id);
        $totalAttendu = $totalFraisAnnee + $totalReliquats; // Total = Année courante + Reliquats

        // Inclure TOUS les paiements validés (y compris reliquats)
        $totalPaye = \App\Models\ESBTPPaiement::netPaidForInscription((int) $inscription->id);

        $soldeRestant = $totalAttendu - $totalPaye;

        $statistiques = [
            "total_frais_annee" => $totalFraisAnnee, // Frais année courante uniquement
            "total_attendu" => $totalAttendu, // Frais année + reliquats
            "total_paye" => $totalPaye, // Tous les paiements validés
            "total_reliquats" => $totalReliquats,
            "solde_restant" => $soldeRestant,
            "pourcentage_paye" =>
                $totalAttendu > 0
                    ? round(($totalPaye / $totalAttendu) * 100, 2)
                    : 0,
        ];

        // Récupérer les paramètres de l'établissement
        $etablissement = [
            "nom" => Setting::get("school_name", "KLASSCI"),
            "adresse" => Setting::get("school_address", ""),
            "telephone" => Setting::get("school_phone", ""),
            "email" => Setting::get("school_email", ""),
            "logo" => Setting::get("school_logo", null),
        ];

        // Settings PDF (couleurs, logo, signature)
        $settings = \App\Helpers\SettingsHelper::getPdfSettings();
        $settings['city'] = Setting::get('school_city', '');
        $settings['director_title'] = Setting::get('director_title', 'Le Directeur');
        $settings['director_name'] = Setting::get('director_name', '');

        // Préparer le logo en base64
        $logoPath = Setting::get('school_logo');
        $settings['logo_base64'] = null;
        $settings['show_logo'] = false;
        if ($logoPath) {
            foreach ([
                storage_path('app/public/' . $logoPath),
                public_path($logoPath),
            ] as $path) {
                if (file_exists($path)) {
                    $ext = pathinfo($path, PATHINFO_EXTENSION);
                    $settings['logo_base64'] = 'data:image/' . $ext . ';base64,' . base64_encode(file_get_contents($path));
                    $settings['show_logo'] = true;
                    break;
                }
            }
        }

        // Augmenter le temps d'exécution pour le PDF
        set_time_limit(120);
        ini_set("memory_limit", "512M");

        // Générer le PDF
        $fournituresDeposees = $this->depositedSuppliesFor($inscription);

        $pdf = Pdf::loadView(
            "esbtp.inscriptions.situation-financiere-pdf",
            compact(
                "inscription",
                "fraisSouscrits",
                "fournituresDeposees",
                "reliquatsEntrants",
                "statistiques",
                "etablissement",
                "settings",
            ),
        );

        $pdf->setPaper("A4", "portrait");

        $pdf->setOptions([
            "isHtml5ParserEnabled" => true,
            "isRemoteEnabled" => false,
            "defaultFont" => "DejaVu Sans",
            "dpi" => 150,
            "isFontSubsettingEnabled" => true,
            "isPhpEnabled" => false,
        ]);

        $filename =
            "situation_financiere_" .
            $inscription->etudiant->matricule .
            "_" .
            $inscription->anneeUniversitaire->name .
            "_" .
            now()->format("Y-m-d") .
            ".pdf";

        return $inline ? $pdf->stream($filename) : $pdf->download($filename);
    }


    /**
     * API pour récupérer le montant restant à payer pour une catégorie de frais.
     * Utilisé par le modal de paiement pour valider que le montant ne dépasse pas le solde.
     *
     * @param  int  $category  ID de la catégorie de frais
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMontantRestant(ESBTPInscription $inscription, $category)
    {
        app(EnrollmentAmountVisibility::class)->abortIfHidden(auth()->user());

        // Vérifier que la catégorie existe
        $fraisCategory = \App\Models\ESBTPFraisCategory::find($category);
        if (!$fraisCategory) {
            return response()->json(
                [
                    "success" => false,
                    "message" => "Catégorie de frais introuvable.",
                ],
                404,
            );
        }

        // Récupérer la souscription pour cette inscription + catégorie
        $subscription = \App\Models\ESBTPFraisSubscription::where(
            "inscription_id",
            $inscription->id,
        )
            ->where("frais_category_id", $category)
            ->first();

        // Si l'étudiant n'est pas souscrit à ce frais
        if (!$subscription) {
            return response()->json(
                [
                    "success" => false,
                    "message" =>
                        'L\'étudiant n\'est pas souscrit à cette catégorie de frais.',
                    "is_subscribed" => false,
                ],
                400,
            );
        }

        // Calculer le total déjà payé (validé + en_attente)
        // Exclure les paiements rejetés et soft deleted
        $etat = app(\App\Services\Frais\EtatFraisAvantVersement::class)->pour((int) $inscription->id);
        $totalPaye = (float) ($etat['paye'][(int) $category] ?? 0);

        // Même lecture des paiements pour le plafond et le montant affiché.
        $plafonds = $etat['reste'];
        $montantRestant = $plafonds[(int) $subscription->frais_category_id] ?? ($subscription->chargedAmount() - $totalPaye);

        // Sécurité : si le montant restant est négatif (corruption de données), le forcer à 0
        if ($montantRestant < 0) {
            \Log::warning("Montant restant négatif détecté", [
                "inscription_id" => $inscription->id,
                "category_id" => $category,
                "subscription_amount" => $subscription->chargedAmount(),
                "total_paye" => $totalPaye,
                "montant_restant_calcule" => $montantRestant,
            ]);
            $montantRestant = 0;
        }

        return response()->json([
            "success" => true,
            "is_subscribed" => true,
            "montant_total" => $subscription->chargedAmount(),
            "montant_paye" => $totalPaye,
            "montant_restant" => $montantRestant,
            "nom_categorie" => $fraisCategory->name,
        ]);
    }


    private function depositedSuppliesFor(ESBTPInscription $inscription)
    {
        return ESBTPFraisSubscription::where('inscription_id', $inscription->id)
            ->where('is_active', true)
            ->where('satisfied_in_kind', true)
            ->with(['fraisCategory'])
            ->get();
    }

    /**
     * Lister les catégories de frais d'une inscription avec montants restants.
     */
    public function getFraisRestants(ESBTPInscription $inscription)
    {
        app(EnrollmentAmountVisibility::class)->abortIfHidden(auth()->user());

        $inscription->load(['fraisSubscriptions.fraisCategory', 'classe', 'anneeUniversitaire']);

        // Single grouped query instead of N individual SUM queries
        $paiementsParCategorie = \App\Models\ESBTPPaiement::netPaidByCategory($inscription->id);
        $enAttente = \App\Models\ESBTPPaiement::where('inscription_id', $inscription->id)
            ->enAttente()
            ->encaissements()
            ->groupBy('frais_category_id')
            ->selectRaw('frais_category_id, SUM(montant) as total_paye')
            ->pluck('total_paye', 'frais_category_id');
        foreach ($enAttente as $categoryId => $total) {
            $paiementsParCategorie[$categoryId] = (float) ($paiementsParCategorie[$categoryId] ?? 0) + (float) $total;
        }

        $plafonds = app(\App\Services\Frais\RepartitionDuVersement::class)->resteConnuParFrais((int) $inscription->id);
        $categories = $inscription->fraisSubscriptions
            ->filter(fn ($sub) => $sub->chargedAmount() > 0)
            ->map(function ($sub) use ($paiementsParCategorie, $plafonds) {
            $totalPaye = $paiementsParCategorie[$sub->frais_category_id] ?? 0;
            $restant = $plafonds[(int) $sub->frais_category_id] ?? max(0, $sub->chargedAmount() - $totalPaye);

            return [
                'category_id' => $sub->frais_category_id,
                'name' => $sub->fraisCategory->name ?? 'Catégorie #' . $sub->frais_category_id,
                'montant_total' => $sub->chargedAmount(),
                'montant_paye' => $totalPaye,
                'montant_restant' => $restant,
            ];
        })->filter(fn($c) => $c['montant_restant'] > 0)->values();

        return response()->json([
            'success' => true,
            'classe' => $inscription->classe?->name,
            'annee' => $inscription->anneeUniversitaire?->name,
            'categories' => $categories,
        ]);
    }

    /**
     * Calculer le solde d'une catégorie de frais pour une inscription.
     */
    private function calculerSoldeCategorie(
        ESBTPInscription $inscription,
        ESBTPFraisCategory $category,
    ) {
        // Récupérer la configuration ou le montant par défaut
        $configuration = ESBTPFraisConfiguration::where(
            "frais_category_id",
            $category->id,
        )
            ->where("filiere_id", $inscription->filiere_id)
            ->where("niveau_id", $inscription->niveau_id)
            ->where("is_active", true)
            ->first();

        $montantAttendu = $configuration
            ? $configuration->amount
            : $category->default_amount;

        // Calculer le total payé pour cette catégorie
        $totalPaye = ESBTPPaiement::netPaidForInscription(
            (int) $inscription->id,
            (int) $category->id,
        );

        $solde = $montantAttendu - $totalPaye;

        return [
            "montant_attendu" => $montantAttendu,
            "total_paye" => $totalPaye,
            "solde" => $solde,
            "is_configured" => (bool) $configuration,
        ];
    }


    /**
     * Générer un numéro de reçu unique.
     */
    private function genererNumeroRecu()
    {
        $year = date("Y");
        $month = date("m");
        $prefix = "REC-{$year}{$month}-";

        $lastPayment = ESBTPPaiement::where(
            "numero_recu",
            "like",
            $prefix . "%",
        )
            ->orderBy("numero_recu", "desc")
            ->first();

        if ($lastPayment) {
            $lastNumber = intval(substr($lastPayment->numero_recu, -4));
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }

        return $prefix . str_pad($newNumber, 4, "0", STR_PAD_LEFT);
    }


    /**
     * Régénérer les frais d'inscription après changement de classe/filière/niveau
     */
    private function regenererFraisInscription(ESBTPInscription $inscription)
    {
        try {
            \Log::info("Régénération des frais pour inscription", [
                "inscription_id" => $inscription->id,
                "filiere_id" => $inscription->filiere_id,
                "niveau_id" => $inscription->niveau_id,
                "classe_id" => $inscription->classe_id,
            ]);

            // Charger les relations nécessaires
            $inscription->load(["filiere", "niveau", "classe"]);

            // Récupérer les catégories de frais obligatoires actives
            $categoriesObligatoires = ESBTPFraisCategory::where(
                "is_mandatory",
                true,
            )
                ->where("is_active", true)
                ->orderBy("sort_order")
                ->get();

            foreach ($categoriesObligatoires as $category) {
                // Chercher une configuration de frais pour cette catégorie et cette filière/niveau
                $fraisConfig = ESBTPFraisConfiguration::where(
                    "frais_category_id",
                    $category->id,
                )
                    ->where("filiere_id", $inscription->filiere_id)
                    ->where("niveau_id", $inscription->niveau_id)
                    ->where("is_active", true)
                    ->first();

                if ($fraisConfig) {
                    // Déterminer le montant selon le statut d'affectation
                    $affectationStatus =
                        $inscription->affectation_status ?? ESBTPInscription::DEFAULT_AFFECTATION_STATUS;
                    $montant = $fraisConfig->getMontantByStatus(
                        $affectationStatus,
                    );

                    // Créer ou mettre à jour la souscription (évite la duplication)
                    ESBTPFraisSubscription::updateOrCreate(
                        [
                            "inscription_id" => $inscription->id,
                            "frais_category_id" => $category->id,
                        ],
                        [
                            "selected_option_id" => null,
                            "amount" => $montant,
                            "is_active" => true,
                            "subscribed_at" => now(),
                            "created_by" => Auth::id(),
                            "notes" =>
                                "Régénéré automatiquement après changement de classe/filière/niveau",
                        ],
                    );

                    \Log::info("Souscription créée/mise à jour", [
                        "inscription_id" => $inscription->id,
                        "category_id" => $category->id,
                        "amount" => $montant,
                        "affectation_status" => $affectationStatus,
                    ]);
                }
            }

            // Note: Les frais optionnels ne sont pas automatiquement régénérés
            // L'utilisateur devra les resouscrire manuellement si nécessaire
        } catch (\Exception $e) {
            \Log::error(
                'Erreur lors de la régénération des frais d\'inscription',
                [
                    "inscription_id" => $inscription->id,
                    "error" => $e->getMessage(),
                    "trace" => config('app.debug') ? $e->getTraceAsString() : null,
                ],
            );
            throw $e;
        }
    }


    /**
     * Vérifier les limites du paywall pour les inscriptions
     */
    private function checkPaywallLimitsForInscription()
    {
        // Vérifier si le paywall est actif
        $isPaywallActive = \App\Models\ESBTPSystemSetting::getValue(
            "paywall_active",
            false,
        );

        if (!$isPaywallActive) {
            return false; // Pas de limitation
        }

        // Obtenir les limites configurées
        $maxInscriptionsPerYear = \App\Models\ESBTPSystemSetting::getValue(
            "paywall_max_inscriptions_per_year",
            500,
        );

        // Compter les inscriptions actuelles pour l'année courante
        $anneeCourante = \App\Models\ESBTPAnneeUniversitaire::where(
            "is_current",
            1,
        )->first();

        if (!$anneeCourante) {
            return false; // Pas d'année courante, on laisse passer
        }

        $inscriptionsActuelles = \App\Models\ESBTPInscription::where(
            "annee_universitaire_id",
            $anneeCourante->id,
        )
            ->where("status", "active")
            ->count();

        // Vérifier si on dépasse la limite
        if ($inscriptionsActuelles >= $maxInscriptionsPerYear) {
            \Log::warning('Paywall: Limite d\'inscriptions atteinte', [
                "inscriptions_actuelles" => $inscriptionsActuelles,
                "limite_configuree" => $maxInscriptionsPerYear,
                "annee_courante" => $anneeCourante->nom,
                "user_id" => auth()->id(),
            ]);

            return true; // Limite atteinte, bloquer
        }

        return false; // Limite pas atteinte, autoriser
    }


    /**
     * Désactiver les rappels pour une inscription
     */
    private function desactiverRappelsInscription($inscriptionId)
    {
        try {
            $reminder = \App\Models\NotificationReminder::where(
                "remindable_type",
                "App\Models\ESBTPInscription",
            )
                ->where("remindable_id", $inscriptionId)
                ->first();
            if ($reminder) {
                $reminder->deactivate();
            }
        } catch (\Exception $e) {
            Log::error(
                "Erreur désactivation reminder inscription: " .
                    $e->getMessage(),
            );
        }
    }


    /**
     * Désactiver les rappels pour un paiement
     */
    private function desactiverRappelsPaiement($paiementId)
    {
        try {
            $reminder = \App\Models\NotificationReminder::where(
                "remindable_type",
                "App\Models\ESBTPPaiement",
            )
                ->where("remindable_id", $paiementId)
                ->first();
            if ($reminder) {
                $reminder->deactivate();
            }
        } catch (\Exception $e) {
            Log::error(
                "Erreur désactivation reminder paiement: " . $e->getMessage(),
            );
        }
    }

}
