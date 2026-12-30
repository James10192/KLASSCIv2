<?php

namespace App\Services;

use App\Models\ESBTPInscription;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPPaiement;
use App\Models\ESBTPClasse;
use App\Models\ESBTPInscriptionWorkflowHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class InscriptionWorkflowService
{
    /**
     * Valider une inscription (vérifier les prérequis).
     *
     * @param  ESBTPInscription  $inscription
     * @return array
     */
    public function validateInscription(ESBTPInscription $inscription)
    {
        try {
            // Une inscription annulée ne se revalide jamais (réinscription comprise,
            // que le test ci-dessous ne jugeait que sur le workflow_step).
            if (\App\Domain\Inscriptions\ObstacleALaValidation::estAnnulee($inscription)) {
                return [
                    'success' => false,
                    'message' => 'Cette inscription est annulée : elle ne peut pas être validée.'
                ];
            }

            // Pour les réinscriptions, vérifier le workflow_step au lieu du status
            if ($inscription->type_inscription === 'réinscription' || $inscription->type_inscription === 'reinscription') {
                // Pour les réinscriptions, vérifier le workflow_step
                if ($inscription->workflow_step !== 'en_validation') {
                    return [
                        'success' => false,
                        'message' => 'Cette réinscription a déjà été traitée ou n\'est pas prête pour validation.'
                    ];
                }
            } else {
                // Pour les premières inscriptions, vérifier le status
                if ($inscription->status !== 'en_attente') {
                    if ($inscription->status === 'active') {
                        if ($inscription->workflow_step === 'etudiant_cree') {
                            return [
                                'success' => false,
                                'message' => 'Cette inscription a déjà été validée.'
                            ];
                        }
                        // Statut active mais workflow incomplet : autoriser la reprise du workflow
                    } else {
                        return [
                            'success' => false,
                            'message' => 'Seules les inscriptions en attente peuvent être validées.'
                        ];
                    }
                }
            }

            // Vérifier que les infos obligatoires de l'étudiant sont complètes (pré-inscription caissier)
            $etudiant = $inscription->etudiant;
            if ($etudiant && $etudiant->matricule && str_starts_with($etudiant->matricule, 'PRE-')) {
                $missing = [];
                if (!$etudiant->date_naissance) $missing[] = 'date de naissance';
                if (!$etudiant->sexe) $missing[] = 'sexe';
                if (count($missing) > 0) {
                    return [
                        'success' => false,
                        'message' => 'Pré-inscription incomplète. Veuillez d\'abord compléter : ' . implode(', ', $missing) . '.'
                    ];
                }
            }

            // Vérifier qu'au moins un paiement validé existe sur cette inscription
            $paiement = $inscription->paiement_validation_id
                ? $inscription->paiements()->whereKey($inscription->paiement_validation_id)->first()
                : null;
            if (!$paiement || $paiement->status !== 'validé') {
                // Chercher un autre paiement validé sur cette inscription
                $autrePaiementValide = $inscription->paiements()->where('status', 'validé')->first();
                if ($autrePaiementValide) {
                    $inscription->update(['paiement_validation_id' => $autrePaiementValide->id]);
                    $paiement = $autrePaiementValide;
                } else {
                    $dispense = app(\App\Domain\Inscriptions\ExonerationInscription::class)->examiner($inscription);
                    if (! $dispense['eligible']) {
                        return [
                            'success' => false,
                            'message' => $dispense['message'].' Aucun paiement validé trouvé sur cette inscription.',
                        ];
                    }
                    $inscription->paiement_validation_id = null;
                }
            }

            // Vérifier la disponibilité de la classe
            $classAvailability = $this->checkClassAvailability($inscription->classe_id, $inscription->annee_universitaire_id);
            if (!$classAvailability['available']) {
                return [
                    'success' => false,
                    'message' => 'La classe sélectionnée n\'a plus de places disponibles.',
                    'alternatives' => $classAvailability['alternatives']
                ];
            }

            // Vérifier que l'étudiant n'a pas déjà une inscription active validée pour cette année
            $existingInscription = ESBTPInscription::where('etudiant_id', $inscription->etudiant_id)
                ->where('annee_universitaire_id', $inscription->annee_universitaire_id)
                ->where('status', 'active')
                ->where('workflow_step', 'etudiant_cree')
                ->where('id', '!=', $inscription->id)
                ->first();

            if ($existingInscription) {
                return [
                    'success' => false,
                    'message' => 'L\'étudiant a déjà une inscription active pour cette année universitaire.'
                ];
            }

            return [
                'success' => true,
                'message' => 'Inscription prête pour validation.',
                'data' => [
                    'paiement' => $paiement ?? null,
                    'classe' => $inscription->classe
                ]
            ];

        } catch (\Exception $e) {
            \Log::error('Erreur lors de la validation de l\'inscription: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erreur lors de la validation: ' . $e->getMessage()
            ];
        }
    }

    /**
     * L'état des places d'une classe pour une année, sans rien journaliser :
     * ce que lit une proposition (Nanan) avant toute écriture.
     *
     * @return array{classe: ESBTPClasse, annee_id: int, inscrits: int, places: ?int, pleine: bool, derogation: bool}|null
     *         null si la classe ou l'année est introuvable
     */
    public function etatDesPlaces($classeId, $anneeUniversitaireId = null): ?array
    {
        $classe = ESBTPClasse::find($classeId);
        // Les places se comptent sur l'année de l'inscription quand elle est
        // connue : une classe est universelle, c'est l'inscription qui porte
        // l'année. Sans année explicite, comportement historique (année courante).
        $annee = $anneeUniversitaireId
            ? \App\Models\ESBTPAnneeUniversitaire::find($anneeUniversitaireId)
            : \App\Models\ESBTPAnneeUniversitaire::where('is_current', true)->first();
        if (! $classe || ! $annee) {
            return null;
        }

        // Inscriptions validées (active + workflow complet) pour cette classe
        $inscrits = ESBTPInscription::where('classe_id', $classeId)
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->where('annee_universitaire_id', $annee->id)
            ->count();
        $pleine = $classe->places_totales && $inscrits >= $classe->places_totales;
        $user = auth()->user();

        return [
            'classe' => $classe,
            'annee_id' => (int) $annee->id,
            'inscrits' => $inscrits,
            'places' => $classe->places_totales ? (int) $classe->places_totales : null,
            'pleine' => (bool) $pleine,
            // Qui peut dépasser la capacité : une permission que l'école attribue
            // (rule customizable-roles), jamais un nom de rôle.
            'derogation' => (bool) ($user && $user->can('inscriptions.override_capacity')),
        ];
    }

    /**
     * Vérifier la disponibilité d'une classe.
     *
     * @param  int  $classeId
     * @return array
     */
    public function checkClassAvailability($classeId, $anneeUniversitaireId = null)
    {
        try {
            $etat = $this->etatDesPlaces($classeId, $anneeUniversitaireId);
            if (! $etat) {
                $sansClasse = ! ESBTPClasse::whereKey($classeId)->exists();
                if (! $sansClasse) {
                    Log::warning('Aucune année universitaire courante définie');
                }

                return [
                    'available' => false,
                    'message' => $sansClasse ? 'Classe non trouvée.' : 'Aucune année universitaire courante définie.',
                    'alternatives' => []
                ];
            }
            $classe = $etat['classe'];
            $inscriptionsActives = $etat['inscrits'];

// Vérifier si la classe a une limite définie
            if ($etat['pleine']) {
                $user = auth()->user();
                $canBypass = $etat['derogation'];
                
                // Log du dépassement de capacité
                \Log::warning('Classe en surcapacité détectée', [
                    'classe_id' => $classeId,
                    'classe_nom' => $classe->name,
                    'places_totales' => $classe->places_totales,
                    'inscriptions_actives' => $inscriptionsActives,
                    'taux_occupation' => round(($inscriptionsActives / $classe->places_totales) * 100, 1) . '%',
                    'user_id' => $user->id ?? null,
                    'can_bypass' => $canBypass
                ]);

                if ($canBypass) {
                    // Permission inscriptions.override_capacity : avertissement, mais autorisation
                    return [
                        'available' => true,
                        'warning' => true,
                        'message' => '⚠️ Classe en surcapacité (' . $inscriptionsActives . '/' . $classe->places_totales . ' - ' . round(($inscriptionsActives / $classe->places_totales) * 100, 1) . '%). Autorisation spéciale accordée.',
                        'places_restantes' => 0,
                        'taux_occupation' => round(($inscriptionsActives / $classe->places_totales) * 100, 1),
                        'alternatives' => []
                    ];
                } else {
                    // Utilisateur normal : Bloquer avec alternatives
                    // Une classe est universelle : on ne filtre jamais sur sa colonne
                    // héritée annee_universitaire_id (rule classes-universelles-pas-annee).
                    // Ses places se comptent sur les inscriptions de l'année visée.
                    $alternatives = ESBTPClasse::where('filiere_id', $classe->filiere_id)
                        ->where('niveau_etude_id', $classe->niveau_etude_id)
                        ->where('id', '!=', $classeId)
                        ->where('is_active', true)
                        ->where(function ($q) use ($etat) {
                            $q->whereNull('places_totales')
                                ->orWhereRaw('places_totales > (SELECT COUNT(*) FROM esbtp_inscriptions WHERE esbtp_inscriptions.classe_id = esbtp_classes.id AND esbtp_inscriptions.status = ? AND esbtp_inscriptions.workflow_step = ? AND esbtp_inscriptions.annee_universitaire_id = ? AND esbtp_inscriptions.deleted_at IS NULL)', ['active', 'etudiant_cree', $etat['annee_id']]);
                        })
                        ->get();

                    return [
                        'available' => false,
                        'message' => 'Classe pleine (' . $inscriptionsActives . '/' . $classe->places_totales . ')',
                        'alternatives' => $alternatives
                    ];
                }
            }

            return [
                'available' => true,
                'message' => 'Places disponibles',
                'places_restantes' => $classe->places_totales ? ($classe->places_totales - $inscriptionsActives) : null,
                'alternatives' => []
            ];

        } catch (\Exception $e) {
            \Log::error('Erreur lors de la vérification de la disponibilité: ' . $e->getMessage());
            return [
                'available' => false,
                'message' => 'Erreur lors de la vérification: ' . $e->getMessage(),
                'alternatives' => []
            ];
        }
    }

    /**
     * Convertir un prospect en étudiant (finaliser l'inscription).
     *
     * @param  ESBTPInscription  $inscription
     * @param  string|null  $observations
     * @return array
     */
    public function convertProspectToStudent(ESBTPInscription $inscription, $observations = null)
    {
        try {
            DB::beginTransaction();
            $inscription = ESBTPInscription::query()->lockForUpdate()->findOrFail($inscription->id);

            // Valider l'inscription d'abord
            $validation = $this->validateInscription($inscription);
            if (!$validation['success']) {
                DB::rollBack();
                return $validation;
            }

            // Mettre à jour le statut de l'inscription
            $oldWorkflowStep = $inscription->workflow_step;
            $inscription->update([
                'workflow_step' => 'etudiant_cree',
                'status' => 'active',
                'date_validation' => now(),
                'validated_by' => Auth::id(),
            ]);

            // Activer le compte utilisateur de l'étudiant s'il existe
            $etudiant = $inscription->etudiant;
            if ($etudiant && $etudiant->user) {
                $etudiant->user->update([
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]);
            }

            // Mettre à jour le statut de l'étudiant
            $etudiant->update([
                'statut' => 'actif',
            ]);

            // Enregistrer dans l'historique
            ESBTPInscriptionWorkflowHistory::createEntry(
                $inscription->id,
                $oldWorkflowStep,
                'etudiant_cree',
                'validation_finale',
                Auth::id(),
                'Conversion prospect → étudiant - ' . $observations,
                [
                    'validation_date' => now(),
                    'validated_by' => Auth::id(),
                    'paiement_id' => $inscription->paiement_validation_id,
                    'mode_validation' => $inscription->paiement_validation_id
                        ? 'paiement_valide'
                        : (app(\App\Domain\Inscriptions\ExonerationInscription::class)->examiner($inscription)['mode'] === 'configured_free'
                            ? 'gratuite_bareme'
                            : 'exoneration_sans_paiement'),
                ]
            );

            DB::commit();

            return [
                'success' => true,
                'message' => 'Prospect converti en étudiant avec succès.',
                'data' => [
                    'etudiant' => $etudiant,
                    'inscription' => $inscription->fresh()
                ]
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur lors de la conversion prospect → étudiant: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erreur lors de la conversion: ' . $e->getMessage()
            ];
        }
    }

    private function actualiserDossierApresVersement(ESBTPInscription $inscription, ESBTPPaiement $paiement): void
    {
        // Un versement complémentaire ne rouvre pas un dossier finalisé.
        // Le paiement reste lié par inscription_id, sans remplacer la référence initiale.
        $changes = ['comptabilite_activee' => true];
        if ($inscription->workflow_step !== 'etudiant_cree') {
            $changes['paiement_validation_id'] = $paiement->id;
            $changes['workflow_step'] = 'en_validation';
        }
        $inscription->fill($changes);
        if ($inscription->isDirty(array_keys($changes))) {
            $inscription->updated_by = Auth::id();
            $inscription->save();
        }
    }

    /**
     * Associer un paiement à une inscription.
     *
     * @param  ESBTPInscription  $inscription
     * @param  array  $paiementData
     * @return array
     */
    public function associerPaiement(ESBTPInscription $inscription, array $paiementData)
    {
        try {
            // LOG DÉTAILLÉ: Début de la requête d'association paiement
            $requestFingerprint = md5(json_encode([
                'user_id' => Auth::id(),
                'inscription_id' => $inscription->id,
                'timestamp' => microtime(true),
            ]));

            \Log::info('🔵 WORKFLOW associerPaiement - Début de requête', [
                'timestamp' => now()->toIso8601String(),
                'user_id' => Auth::id(),
                'inscription_id' => $inscription->id,
                'fingerprint' => $requestFingerprint,
                'paiement_data' => $paiementData,
            ]);

            // PROTECTION BACKEND: Détecter les doublons récents (dernières 10 secondes)
            $timeWindow = now()->subSeconds(10);
            $duplicateCheck = ESBTPPaiement::where('inscription_id', $inscription->id)
                ->where('montant', $paiementData['montant'])
                ->where('frais_category_id', $paiementData['fee_category_id'])
                ->where('created_by', Auth::id())
                ->where('created_at', '>=', $timeWindow)
                ->where('status', '!=', 'rejeté')
                ->when($paiementData['organisme_financeur_id'] ?? null, fn ($q, $id) => $q->where('organisme_financeur_id', $id))
                ->orderByDesc('created_at')
                ->first();

            if ($duplicateCheck) {
                $timeDiff = now()->diffInSeconds($duplicateCheck->created_at);

                \Log::warning('⚠️ WORKFLOW associerPaiement - DOUBLON DÉTECTÉ ET BLOQUÉ', [
                    'duplicate_paiement_id' => $duplicateCheck->id,
                    'duplicate_numero_recu' => $duplicateCheck->numero_recu,
                    'time_diff_seconds' => $timeDiff,
                    'inscription_id' => $inscription->id,
                    'montant' => $paiementData['montant'],
                    'frais_category_id' => $paiementData['fee_category_id'],
                    'user_id' => Auth::id(),
                    'fingerprint' => $requestFingerprint,
                ]);

                return [
                    'success' => true, // ✅ Changé à true pour ne pas alarmer l'utilisateur
                    'message' => 'Paiement enregistré avec succès. Numéro de reçu : ' . $duplicateCheck->numero_recu,
                    'duplicate' => true,
                    'duplicate_id' => $duplicateCheck->id,
                    'data' => ['paiement' => $duplicateCheck],
                ];
            }

            \Log::info('✅ WORKFLOW associerPaiement - Pas de doublon détecté, création du paiement', [
                'inscription_id' => $inscription->id,
                'montant' => $paiementData['montant'],
                'frais_category_id' => $paiementData['fee_category_id'],
            ]);

            DB::beginTransaction();

            // La fiche d'inscription suit les mêmes contrôles que le guichet.
            $traceDate = app(\App\Domain\Comptabilite\Paiements\Services\DateOperationCaisse::class)
                ->verifier(Auth::user(), \Carbon\Carbon::parse($paiementData['date_paiement'])->toDateString(),
                    $paiementData['mode_paiement'], $paiementData['motif_date'] ?? null);

            // Récupérer la catégorie de frais pour le motif
            $fraisCategory = \App\Models\ESBTPFraisCategory::find($paiementData['fee_category_id']);
            $motif = $fraisCategory ? $fraisCategory->name : 'Frais d\'inscription';

            // Créer le paiement
            $paiement = app(\App\Services\Finances\RattachementPriseEnCharge::class)->creer([
                'inscription_id' => $inscription->id,
                'etudiant_id' => $inscription->etudiant_id,
                'annee_universitaire_id' => $inscription->annee_universitaire_id,
                'type_paiement' => 'inscription', // Type de paiement pour validation d'inscription
                'frais_category_id' => $paiementData['fee_category_id'],
                'montant' => $paiementData['montant'],
                'mode_paiement' => $paiementData['mode_paiement'],
                'reference_paiement' => $paiementData['reference_paiement'] ?? null,
                'date_paiement' => $paiementData['date_paiement'],
                'metadata' => $traceDate ? ['regularisations' => [$traceDate]] : null,
                'commentaire' => $paiementData['observations'] ?? null,
                'motif' => $motif,
                'status' => 'en_attente',
                'numero_recu' => ESBTPPaiement::genererNumeroRecu(),
                'created_by' => Auth::id(),
            ], $paiementData['organisme_financeur_id'] ?? null);

            $oldWorkflowStep = $inscription->workflow_step;
            $this->actualiserDossierApresVersement($inscription, $paiement);

            // Enregistrer dans l'historique
            ESBTPInscriptionWorkflowHistory::createEntry(
                $inscription->id,
                $oldWorkflowStep,
                $inscription->workflow_step,
                'paiement_associe',
                Auth::id(),
                'Paiement associé - ' . ($paiementData['observations'] ?? ''),
                [
                    'paiement_id' => $paiement->id,
                    'montant' => $paiementData['montant'],
                    'mode_paiement' => $paiementData['mode_paiement'],
                ]
            );

            DB::commit();

            \Log::info('✅ WORKFLOW associerPaiement - Paiement créé avec succès', [
                'paiement_id' => $paiement->id,
                'numero_recu' => $paiement->numero_recu,
                'inscription_id' => $inscription->id,
                'montant' => $paiementData['montant'],
                'frais_category_id' => $paiementData['fee_category_id'],
                'user_id' => Auth::id(),
                'fingerprint' => $requestFingerprint,
            ]);

            return [
                'success' => true,
                'message' => 'Paiement associé avec succès.',
                'data' => [
                    'paiement' => $paiement,
                    'inscription' => $inscription->fresh()
                ]
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur lors de l\'association du paiement: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erreur lors de l\'association du paiement: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Changer la classe d'une inscription.
     *
     * @param  ESBTPInscription  $inscription
     * @param  int  $nouvelleClasseId
     * @param  string|null  $motif
     * @return array
     */
    public function changerClasse(ESBTPInscription $inscription, $nouvelleClasseId, $motif = null)
    {
        try {
            DB::beginTransaction();

            // Vérifier la disponibilité de la nouvelle classe
            $availability = $this->checkClassAvailability($nouvelleClasseId);
            if (!$availability['available']) {
                return [
                    'success' => false,
                    'message' => $availability['message'],
                    'alternatives' => $availability['alternatives']
                ];
            }

            $ancienneClasse = $inscription->classe;
            $nouvelleClasse = ESBTPClasse::find($nouvelleClasseId);

            // Mettre à jour l'inscription
            $inscription->update([
                'classe_id' => $nouvelleClasseId,
                'updated_by' => Auth::id(),
            ]);

            // Enregistrer dans l'historique
            ESBTPInscriptionWorkflowHistory::createEntry(
                $inscription->id,
                $inscription->workflow_step,
                $inscription->workflow_step,
                'changement_classe',
                Auth::id(),
                'Changement de classe - ' . $motif,
                [
                    'ancienne_classe_id' => $ancienneClasse->id,
                    'ancienne_classe_nom' => $ancienneClasse->nom,
                    'nouvelle_classe_id' => $nouvelleClasse->id,
                    'nouvelle_classe_nom' => $nouvelleClasse->nom,
                ]
            );

            DB::commit();

            return [
                'success' => true,
                'message' => 'Classe changée avec succès.',
                'data' => [
                    'ancienne_classe' => $ancienneClasse,
                    'nouvelle_classe' => $nouvelleClasse,
                    'inscription' => $inscription->fresh()
                ]
            ];

        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Erreur lors du changement de classe: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erreur lors du changement de classe: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Obtenir l'historique du workflow d'une inscription.
     *
     * @param  int  $inscriptionId
     * @return array
     */
    public function getWorkflowHistory($inscriptionId)
    {
        try {
            $history = ESBTPInscriptionWorkflowHistory::where('inscription_id', $inscriptionId)
                ->with('user')
                ->orderBy('action_timestamp', 'desc')
                ->get();

            return [
                'success' => true,
                'data' => $history
            ];

        } catch (\Exception $e) {
            \Log::error('Erreur lors de la récupération de l\'historique: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Erreur lors de la récupération de l\'historique: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Générer un numéro de reçu unique.
     *
     * @return string
     */
    private function genererNumeroRecu()
    {
        $year = date('Y');
        $month = date('m');
        $prefix = "REC-{$year}{$month}-";
        
        $lastPayment = ESBTPPaiement::where('numero_recu', 'like', $prefix . '%')
            ->orderBy('numero_recu', 'desc')
            ->first();
        
        if ($lastPayment) {
            $lastNumber = intval(substr($lastPayment->numero_recu, -4));
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }
        
        return $prefix . str_pad($newNumber, 4, '0', STR_PAD_LEFT);
    }
} 
