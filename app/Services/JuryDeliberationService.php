<?php

namespace App\Services;

use App\Domain\AcademicPilotage\Models\GradeSheet;
use App\Domain\OfficialDocuments\Services\JuryPvIssuanceGuard;
use App\Domain\OfficialDocuments\Services\OfficialDocumentIntegrityService;
use App\Domain\OfficialDocuments\Services\OfficialDocumentService;
use App\Domain\OfficialDocuments\Services\PvNumberSequenceService;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDBulletin;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use App\Models\ESBTPLMDJuryMembre;
use App\Models\ESBTPLMDResultatECUE;
use App\Models\User;
use App\Services\LMD\AgregatDeLaPeriode;
use App\Services\LMD\ApprovedJuryEvidence;
use App\Services\LMD\ApprovedAnnualJuryEvidence;
use App\Services\LMD\JuryReviewToken;
use App\Services\LMD\LmdRetainedAggregateVerifier;
use App\Services\LMD\LmdGenerationTraceCheck;
use App\Services\LMD\LmdGenerationSourceFreshness;
use App\Services\LMD\LmdAcademicRuleProfile;
use App\Services\LMD\LmdJuryDecisionPolicy;
use App\Services\LMD\LmdDecisionProjectionService;
use App\Services\LMDBulletinService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Jury de deliberation UEMOA, workflow complet.
 *
 * Composition (president, assesseurs, secretaire) + quorum settings tenant.
 * Calcul automatique de decisions selon moyenne + credits + compensation + seuil.
 * Override jury individuel avec motif obligatoire (DB constraint NOT NULL).
 * PV PDF avec numerotation sequentielle thread-safe (DB lockForUpdate).
 * Archivage legal 5 ans (setting lmd_pv_retention_years).
 */
class JuryDeliberationService
{
    private readonly LmdAcademicRuleProfile $rules;

    public function __construct(
        private readonly OfficialDocumentService $officialDocuments,
        private readonly OfficialDocumentIntegrityService $integrity,
        private readonly JuryPvIssuanceGuard $issuanceGuard,
        private readonly PvNumberSequenceService $pvSequences,
        private readonly LmdDecisionProjectionService $projection,
        ?LmdAcademicRuleProfile $rules = null,
        ?LMDBulletinService $bulletins = null,
    ) {
        $this->rules = $rules ?? new LmdAcademicRuleProfile();
        $this->bulletins = $bulletins;
    }

    /** @var LMDBulletinService|null resolu au premier besoin */
    private ?LMDBulletinService $bulletins = null;

    private function bulletins(): LMDBulletinService
    {
        return $this->bulletins ??= app(LMDBulletinService::class);
    }

    /**
     * Calcule la decision automatique pour un etudiant donnee.
     *
     * @return array{decision_auto:string, mention:?string, moyenne:?float, credits_obtenus:int, credits_attendus:int, raisons:array}
     */
    public function calculerDecisionAuto(ESBTPEtudiant $etudiant, ESBTPLMDJury $jury, bool $tracer = false): array
    {
        // Un jury peut être semestriel OU annuel : `esbtp_lmd_jurys.semestre` est
        // nullable, et `scopeForJury` ne filtre par semestre que s'il est
        // renseigné. Sur un jury annuel, plusieurs bulletins remontent donc — et
        // ce code n'en retenait qu'un, le dernier créé. La moyenne, les crédits
        // et la mention gravés au procès-verbal venaient d'un semestre sur deux,
        // sans qu'aucune erreur ne soit levée, sur un document ensuite scellé,
        // empreinté et conservé cinq ans.
        return $this->proposerPour($this->resolveBulletins($etudiant, $jury), null, null, $tracer);
    }

    /**
     * La proposition de décision pour les bulletins d'un étudiant. Lecture
     * seule : elle sert à la délibération et au tableau de préparation, qui se
     * tire avant qu'un jury existe.
     *
     * @param Collection<int, ESBTPLMDBulletin> $bulletins
     */
    public function proposerPour(Collection $bulletins, ?Collection $ecuesPrecharges = null, ?array $seuils = null, bool $tracer = false): array
    {
        // Le bulletin de référence — le dernier semestre de la période — porte
        // l'identifiant gravé sur la décision. Les NOMBRES, eux, agrègent toute
        // la période délibérée.
        $bulletin = $bulletins->last();
        // Passer par le profil : il lit la cle de l'ecran de reglages
        // (`lmd_validation_threshold`) puis retombe sur l'ancienne (`lmd_seuil_validation_ecue`).
        $seuilValidation = $seuils['validation'] ?? $this->rules->validationThreshold();
        $noteEliminatoire = $seuils['eliminatoire'] ?? $this->rules->eliminatoryGrade();

        // L'arithmétique de la période vit dans `AgregatDeLaPeriode`, parce que
        // le garde d'émission du PV doit trouver EXACTEMENT le même résultat :
        // deux formules qui divergent d'un millième refuseraient des
        // procès-verbaux justes.
        $moyenne = AgregatDeLaPeriode::moyenne($bulletins);
        $creditsDisponibles = AgregatDeLaPeriode::creditsDisponibles($bulletins);
        $creditsObtenus = $creditsDisponibles ? AgregatDeLaPeriode::creditsObtenus($bulletins) : null;
        $creditsAttendus = $creditsDisponibles ? AgregatDeLaPeriode::creditsAttendus($bulletins) : null;

        $raisons = [];
        $decision = 'ajourne';

        // Dire la période délibérée : sur un jury annuel, la moyenne n'est pas
        // celle d'un bulletin mais l'agrégat pondéré par les crédits de chaque
        // semestre. Le jury doit pouvoir le lire, pas le supposer.
        if ($bulletins->count() > 1) {
            $raisons[] = sprintf(
                'Periode annuelle : %d bulletins agreges (semestres %s), moyenne ponderee par les credits',
                $bulletins->count(),
                $bulletins->pluck('semestre')->filter()->implode(' et ')
            );
        }

        [$hasEliminatoire, $raisonEliminatoire] = $this->chercherNoteEliminatoire($bulletins, $noteEliminatoire, $ecuesPrecharges);
        if ($raisonEliminatoire !== null) {
            $raisons[] = $raisonEliminatoire;
        }

        [$decision, $raisonsDeLaDecision] = LmdJuryDecisionPolicy::trancher(
            $moyenne,
            $creditsDisponibles,
            $creditsObtenus,
            $creditsAttendus,
            $hasEliminatoire,
            $seuilValidation,
        );
        $raisons = array_merge($raisons, $raisonsDeLaDecision);
        $classification = $decision === 'admis' && $moyenne !== null
            ? AppreciationScaleService::classificationDansBareme(
                $moyenne, $seuils['bareme'] ?? app(AppreciationScaleService::class)->scale('lmd'), ''
            ) : null;
        $mention = $classification === null ? null : LmdJuryDecisionPolicy::mentionCanonique($classification['slug']);

        $calcul = [
            'decision_auto' => $decision,
            'mention' => $mention,
            'moyenne' => $moyenne,
            'credits_obtenus' => $creditsObtenus,
            'credits_attendus' => $creditsAttendus,
            'raisons' => $raisons,
            'bulletin_id' => $bulletin?->id,
        ];
        if ($tracer) {
            // Trace du calcul de JURY, pas de la fabrication des bulletins.
            // Pas de lecture additionnelle, pas de barème entier dupliqué.
            $calcul['academic_calculation_proof'] = [
                'schema' => 1, 'source' => 'current_jury_policy',
                'reference_id' => null, 'approval_id' => null,
                'validation_threshold' => $seuilValidation,
                'eliminatory_grade' => $noteEliminatoire,
                'eliminatory_detected' => $hasEliminatoire,
                'mention_range' => $classification,
                'source_bulletins' => $bulletins->map(fn ($b) => [
                    'id' => (int) $b->id, 'classe_id' => (int) $b->classe_id,
                    'semestre' => (int) $b->semestre,
                    'moyenne' => $b->moyenne_generale === null ? null : (float) $b->moyenne_generale,
                    'credits_obtenus' => $b->credits_capitalises,
                    'credits_attendus' => $b->credits_totaux,
                ])->values()->all(),
                'bulletin_generation_verified' => false,
            ];
        }

        return $calcul;
    }

    /**
     * Applique en bulk les decisions auto pour tous les etudiants concernes par ce jury.
     * Idempotent : ne recree pas une decision deja presente sauf si override=false.
     *
     * @return int le nombre de décisions écrites
     */
    public function appliquerDecisionsAuto(ESBTPLMDJury $jury): int
    {
        return $this->appliquerDecisionsAutoDetaillees($jury)['ecrites'];
    }

    /**
     * Le calcul automatique, avec ce qu'il a volontairement laissé de côté.
     *
     * Deux gardes, ajoutées après l'audit du 25 septembre 2026 :
     *  - le QUORUM avant toute écriture. Quatre décisions avaient été écrites
     *    sur un jury sans président, et le jury était passé « en cours » ;
     *  - un dossier sans moyenne ou sans crédits n'a PAS de décision
     *    automatique. Il recevait « déféré au rectorat », une décision réelle et
     *    lourde, là où il n'y avait qu'une donnée manquante. Il est désormais
     *    rendu comme « dossier incomplet », et le jury tranche à la main s'il le
     *    faut (avec motif).
     *
     * @return array{ecrites:int, incompletes: list<array{etudiant_id:int, nom:string, raison:string}>}
     */
    public function appliquerDecisionsAutoDetaillees(ESBTPLMDJury $jury): array
    {
        return $this->appliquerAvecPolitique($jury, null);
    }

    /**
     * Raccordement interne explicite pour un jury de classe semestriel.
     * Pas de choix automatique de version ni de repli sur les réglages.
     * L'interface de revue doit sélectionner cette même référence avant exposition HTTP.
     */
    public function appliquerDecisionsAvecReference(ESBTPLMDJury $jury, int $referenceId, int $approvalId, string $empreinte): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);

        return $this->appliquerAvecPolitique($jury, [
            'reference_id' => $referenceId, 'approval_id' => $approvalId, 'empreinte' => $empreinte,
        ]);
    }

    /** Revue sans écriture, soumise aux mêmes contrôles que l'application. */
    public function revoirDecisionsAvecReference(ESBTPLMDJury $jury, int $referenceId, int $approvalId, string $empreinte, bool $projectionComplete = false): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);

        return $this->appliquerAvecPolitique($jury, [
            'reference_id' => $referenceId, 'approval_id' => $approvalId, 'empreinte' => $empreinte,
        ], true, null, $projectionComplete);
    }

    /** Le contrôleur doit authentifier le jeton de revue avant cet appel. */
    public function confirmerDecisionsAvecReference(ESBTPLMDJury $jury, int $referenceId, int $approvalId, string $empreinte, string $empreinteRevue, array $votes = []): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $empreinteRevue), 422, 'Revue de décisions invalide.');

        return $this->appliquerAvecPolitique($jury, [
            'reference_id' => $referenceId, 'approval_id' => $approvalId, 'empreinte' => $empreinte,
        ], false, $empreinteRevue, false, $votes);
    }

    /** Revue annuelle interne, sans écriture. Le jeton est distinct du calcul semestriel. */
    public function revoirDecisionsAnnuellesAvecReferences(ESBTPLMDJury $jury, array $selections, bool $projectionComplete = false): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        $revue = $this->traiterRevueAnnuelle($jury, $selections, null, $projectionComplete);
        $revue['jeton'] = JuryReviewToken::creer($jury->id, (int) auth()->id(), [
            'selection' => $revue['references'], 'empreinte_revue' => $revue['empreinte_revue'],
        ], 'calcul_annuel');
        return $revue;
    }

    /** Consommateur interne : aucun choix de références provenant d'un second formulaire. */
    public function confirmerDecisionsAnnuellesAvecReferences(ESBTPLMDJury $jury, string $jeton, array $votes = []): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        $revue = JuryReviewToken::lire($jeton, $jury->id, (int) auth()->id(), 'calcul_annuel');
        return $this->traiterRevueAnnuelle($jury, $revue['selection'], $revue['empreinte_revue'], false, $votes);
    }

    private function traiterRevueAnnuelle(ESBTPLMDJury $jury, array $selections, ?string $empreinte = null, bool $projectionComplete = false, array $votes = []): array
    {
        return DB::transaction(function () use ($jury, $selections, $empreinte, $projectionComplete, $votes): array {
            $locked = $this->lockMutableJury($jury->id, $empreinte !== null);
            $quorum = $this->verifierQuorum($locked);
            if (! $quorum['ok']) {
                throw new \LogicException('Quorum non atteint : '.implode(', ', $quorum['reasons']));
            }
            // Même ordre jury/décisions/références que le calcul semestriel.
            $lignes = ESBTPLMDJuryDecision::where('jury_id', $locked->id)->orderBy('id')->lockForUpdate()->get();
            $existantes = $lignes->keyBy('etudiant_id');
            if ($existantes->count() !== $lignes->count()) {
                throw new \LogicException('Décisions annuelles en double : corrigez le périmètre avant la revue.');
            }
            $annuel = ApprovedAnnualJuryEvidence::charger($locked, $selections);
            $students = $this->getEtudiantsForJury($locked)->sortBy('id')->values();
            if ($students->isEmpty() || $existantes->pluck('etudiant_id')->diff($students->pluck('id'))->isNotEmpty()) {
                throw new \LogicException('Cohorte annuelle vide ou décisions hors périmètre.');
            }
            $synthese = [];
            $exemples = [];
            $hash = hash_init('sha256');
            $references = [];
            foreach ($annuel['preuves'] as $semestre => $preuve) {
                $references[] = ['semestre' => $semestre, 'reference_id' => $preuve['reference']['id'],
                    'approval_id' => $preuve['approval_id'], 'empreinte' => $preuve['empreinte']];
            }
            $ecrites = 0;
            $preservees = 0;
            $dossiers = [];
            $votesParId = $this->indexerNouveauxVotes($votes);
            foreach ($existantes as $decision) {
                $trace = $decision->academic_calculation_proof;
                if ($decision->locked) {
                    throw new \LogicException('Une décision verrouillée exige une rectification dédiée.');
                }
                if ($decision->override_par_jury && ($trace['source'] ?? null) !== ApprovedAnnualJuryEvidence::SOURCE) {
                    throw new \LogicException('Une dérogation existante ne peut pas recevoir rétroactivement une référence annuelle approuvée.');
                }
                if (($trace['source'] ?? null) === ApprovedAnnualJuryEvidence::SOURCE) {
                    if (($trace['references'] ?? null) != $references) {
                        throw new \LogicException('Une décision annuelle tracée exige les mêmes références approuvées.');
                    }
                } elseif (($trace['source'] ?? null) === 'approved_jury_policy') {
                    throw new \LogicException('Une décision semestrielle approuvée ne peut pas être réattribuée à un jury annuel.');
                }
            }
            $this->ajouterRevue($hash, ['schema' => 'annual-review-v1', 'jury' => (int) $locked->id,
                'acteur' => (int) auth()->id(), 'classe' => (int) $locked->classe_id,
                'annee' => (int) $locked->annee_universitaire_id, 'parcours' => $locked->parcours_id,
                'references' => $references, 'parametres' => $annuel['politique']->parametres(),
                'cohorte' => $students->pluck('id')->map(fn ($id) => (int) $id)->all()]);
            foreach ($existantes as $decision) {
                $this->ajouterRevue($hash, ['existante' => $decision->getAttributes()]);
            }
            $generationsVerifiees = 0;
            $parEtudiant = $students->keyBy('id');
            $inclureDetails = $existantes->contains(fn ($d) => $d->override_par_jury);
            foreach ($this->proposerPourCohorteAnnuelle($locked, $students->pluck('id'), $annuel, null, $inclureDetails) as $id => $calcul) {
                $this->ajouterRevue($hash, ['etudiant' => (int) $id, 'calcul' => $calcul]);
                $calcul = ApprovedAnnualJuryEvidence::pourPersistance($calcul, $references, $annuel['politique']);
                $generationsVerifiees += (int) $calcul['academic_calculation_proof']['bulletin_generation_verified'];
                $decision = $existantes->get($id);
                $obsolete = false;
                $finale = $calcul['decision_auto'];
                if ($decision?->override_par_jury) {
                    $obsolete = ! $this->preuveConcordante($decision, $calcul)
                        || mb_strlen(trim((string) $decision->motif_override)) < 5
                        || ! in_array($decision->vote_resultat, ESBTPLMDJuryDecision::VOTE_RESULTATS, true);
                    if (! $obsolete) {
                        $preservees++;
                        $finale = $decision->decision;
                    } elseif ($empreinte === null) {
                        $dossiers[] = $this->dossierVoteObsolete($decision, $calcul, $parEtudiant->get($id), collect());
                        $finale = null;
                    } elseif (! isset($votesParId[$id])) {
                        throw new \LogicException('Le dossier '.$id.' nécessite un nouveau vote annuel motivé.');
                    }
                }
                $code = $finale ?? 'a_revoir';
                $synthese[$code] = ($synthese[$code] ?? 0) + 1;
                if ($empreinte === null && ($projectionComplete || count($exemples) < 25)) {
                    $student = $parEtudiant->get($id);
                    $ligne = ['etudiant_id' => (int) $id, 'nom' => trim($student->nom.' '.$student->prenoms),
                        'decision' => $finale, 'decision_auto' => $calcul['decision_auto'],
                        'override' => (bool) $decision?->override_par_jury, 'vote_obsolete' => $obsolete];
                    $exemples[] = $ligne + ($projectionComplete ? array_intersect_key($calcul, array_flip([
                        'moyenne', 'credits_obtenus', 'credits_attendus', 'mention',
                    ])) : $calcul);
                }
                if ($decision?->override_par_jury && ! $obsolete) {
                    continue;
                }
                if ($empreinte !== null) {
                    $attributes = $this->attributsDeDecision($calcul);
                    if ($obsolete) {
                        $vote = $votesParId[$id];
                        unset($votesParId[$id]);
                        $attributes = array_replace($attributes, [
                            'decision' => $vote['decision'], 'override_par_jury' => true,
                            'motif_override' => trim($vote['motif']), 'vote_resultat' => $vote['vote_resultat'],
                        ]);
                    }
                    if ($decision) {
                        $decision->forceFill($attributes)->save();
                    } else {
                        ESBTPLMDJuryDecision::create($attributes + ['jury_id' => $locked->id,
                            'etudiant_id' => $id, 'created_by' => auth()->id()]);
                    }
                }
                $ecrites++;
            }
            $empreinteCalculee = hash_final($hash);
            if ($empreinte !== null) {
                if (! hash_equals($empreinte, $empreinteCalculee) || $votesParId !== []) {
                    throw new \LogicException('Les données ont changé depuis la revue annuelle : recommencez la revue.');
                }
                return ['ecrites' => $ecrites, 'incompletes' => []];
            }
            return ['source' => 'annual_approved_reference_preview', 'semestres' => $annuel['semestres'],
                'references' => $references, 'empreinte_revue' => $empreinteCalculee,
                'effectif' => $students->count(), 'synthese' => $synthese, 'exemples' => $exemples,
                'a_calculer' => $ecrites, 'derogations_preservees' => $preservees, 'derogations_a_revoir' => $dossiers,
                'parametres' => $annuel['politique']->parametres(), 'generation_verified_count' => $generationsVerifiees,
                'bulletin_generation_verified' => $generationsVerifiees === $students->count()];
        });
    }

    private function appliquerAvecPolitique(ESBTPLMDJury $jury, ?array $selection, bool $revue = false, ?string $empreinteRevue = null, bool $projectionComplete = false, array $votes = []): array
    {
        return DB::transaction(function () use ($jury, $selection, $revue, $empreinteRevue, $projectionComplete, $votes): array {
            $lockedJury = $this->lockMutableJury($jury->id, ! $revue);
            $quorum = $this->verifierQuorum($lockedJury);
            if (! $quorum['ok']) {
                throw new \LogicException('Quorum non atteint : '.implode(', ', $quorum['reasons']).'. Complétez la composition du jury avant de calculer les décisions.');
            }
            $students = $this->getEtudiantsForJury($lockedJury)->sortBy('id')->values();
            $existing = ESBTPLMDJuryDecision::query()
                ->where('jury_id', $lockedJury->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('etudiant_id');
            $preuve = null;
            if ($selection !== null) {
                $preuve = ApprovedJuryEvidence::politique($lockedJury, $selection);
                if ($students->isEmpty()) {
                    throw new \LogicException('Aucun étudiant dans le périmètre du jury.');
                }
            }
            foreach ($existing as $decision) {
                $trace = $decision->academic_calculation_proof;
                if (($trace['source'] ?? null) === ApprovedAnnualJuryEvidence::SOURCE) {
                    throw new \LogicException('Ce jury exige le calcul annuel avec ses références approuvées, sans repli.');
                }
                if (($trace['source'] ?? null) === 'approved_jury_policy') {
                    if ($selection === null || (int) $trace['reference_id'] !== $selection['reference_id']
                        || (int) $trace['approval_id'] !== $selection['approval_id']
                        || ! hash_equals($trace['empreinte'], $selection['empreinte'])) {
                        throw new \LogicException('Une décision tracée exige la même référence approuvée, sans repli.');
                    }
                } elseif ($selection !== null && $decision->override_par_jury) {
                    throw new \LogicException('Une dérogation existante ne peut pas recevoir rétroactivement une référence approuvée.');
                }
            }
            $count = 0;
            $generationsVerifiees = 0;
            $incompletes = [];
            $synthese = [];
            $exemples = [];
            $calculerEmpreinte = $revue || $empreinteRevue !== null;
            $hash = $calculerEmpreinte ? hash_init('sha256') : null;
            $votesParId = $this->indexerNouveauxVotes($votes);
            if ($votesParId !== [] && $empreinteRevue === null) {
                throw new \LogicException('Les nouveaux votes exigent une revue approuvée.');
            }
            $dossiers = [];
            $preservees = 0;
            $matieres = collect();
            if ($hash !== null) {
                $preuve['inclure_ecues_revue'] = true;
                $matieres = collect($preuve['reference']['contenu']->subjects)->keyBy('id');
                $this->ajouterRevue($hash, [
                    'jury' => (int) $lockedJury->id, 'acteur' => (int) auth()->id(),
                    'classe' => (int) $lockedJury->classe_id, 'annee' => (int) $lockedJury->annee_universitaire_id,
                    'semestre' => (int) $lockedJury->semestre, 'selection' => $selection,
                    'cohorte' => $students->pluck('id')->map(fn ($id) => (int) $id)->all(),
                ]);
                foreach ($existing as $decision) {
                    $this->ajouterRevue($hash, ['existante' => $decision->getAttributes()]);
                }
            }
            if ($preuve !== null && $existing->keys()->diff($students->pluck('id'))->isNotEmpty()) {
                throw new \LogicException('Des décisions existantes sont hors de la cohorte : vérifiez le périmètre avant application.');
            }

            $eligibles = $students->filter(function ($student) use ($existing, $preuve): bool {
                $decision = $existing->get($student->id);
                if ($decision?->locked) {
                    throw new \LogicException('Une decision verrouillee ne peut pas etre modifiee.');
                }

                // Une dérogation approuvée est elle aussi vérifiée, sans réécriture.
                return $preuve !== null || ! $decision?->override_par_jury;
            })->keyBy('id');
            foreach ($this->proposerPourCohorte($lockedJury, $eligibles->keys(), true, $preuve) as $id => $calculation) {
                $student = $eligibles->get($id);
                $decision = $existing->get($id);

                if ($raison = $this->raisonDIncompletude($calculation)) {
                    if ($preuve !== null) {
                        throw new \LogicException('Référence approuvée : dossier '.$id.' incomplet. '.$raison);
                    }
                    // Une décision automatique antérieure, calculée quand les
                    // données existaient, ne doit pas survivre à leur retrait.
                    $decision?->delete();
                    $incompletes[] = [
                        'etudiant_id' => (int) $student->id,
                        'nom' => trim(($student->nom ?? '').' '.($student->prenoms ?? '')),
                        'raison' => $raison,
                    ];
                    continue;
                }

                $generationsVerifiees += (int) (($calculation['academic_calculation_proof']['bulletin_generation_verified'] ?? false) === true);
                if ($hash !== null) {
                    $this->ajouterRevue($hash, ['etudiant' => (int) $id, 'calcul' => $calculation]);
                }
                $obsolete = false;
                if ($decision?->override_par_jury) {
                    $obsolete = ! $this->preuveConcordante($decision, $calculation);
                    if ($obsolete && $revue) {
                        $dossiers[] = $this->dossierVoteObsolete($decision, $calculation, $student, $matieres);
                        // Pas de décision finale présumée : le nouveau vote reste à saisir.
                        $finale = null;
                    } elseif ($obsolete) {
                        if ($empreinteRevue === null || ! isset($votesParId[$id])) {
                            throw new \LogicException('Le dossier '.$id.' nécessite une nouvelle revue de la dérogation humaine.');
                        }
                        $vote = $votesParId[$id];
                        unset($votesParId[$id]);
                        $decision->forceFill(array_replace($this->attributsDeDecision($calculation), [
                            'decision' => $vote['decision'], 'override_par_jury' => true,
                            'motif_override' => trim($vote['motif']), 'vote_resultat' => $vote['vote_resultat'],
                        ]))->save();
                        $count++;
                        continue;
                    } else {
                        $finale = $decision->decision;
                        $preservees++;
                    }
                } else {
                    $finale = $calculation['decision_auto'];
                }
                if ($revue) {
                    $code = $finale ?? 'a_revoir';
                    $synthese[$code] = ($synthese[$code] ?? 0) + 1;
                    if ($projectionComplete || count($exemples) < 25) {
                        $exemples[] = [
                            'etudiant_id' => (int) $id,
                            'nom' => trim(($student->nom ?? '').' '.($student->prenoms ?? '')),
                            'moyenne' => $calculation['moyenne'],
                            'credits_obtenus' => $calculation['credits_obtenus'],
                            'credits_attendus' => $calculation['credits_attendus'],
                            'decision_auto' => $calculation['decision_auto'],
                            'decision' => $finale,
                            'mention' => $calculation['mention'],
                            'override' => (bool) $decision?->override_par_jury,
                            'vote_obsolete' => $obsolete,
                        ];
                    }
                }
                if ($decision?->override_par_jury) {
                    if ($obsolete && $revue) {
                        $count++;
                    }
                    continue;
                }
                if ($revue) {
                    $count++;
                    continue;
                }

                $attributes = $this->attributsDeDecision($calculation);
                if ($decision) {
                    $decision->forceFill($attributes)->save();
                } else {
                    $attributes['jury_id'] = $lockedJury->id;
                    $attributes['etudiant_id'] = $student->id;
                    $attributes['created_by'] = auth()->id();
                    ESBTPLMDJuryDecision::query()->create($attributes);
                }
                $count++;
            }

            $empreinteCalculee = $hash === null ? null : hash_final($hash);
            if ($empreinteRevue !== null && (! hash_equals($empreinteRevue, $empreinteCalculee) || $votesParId !== [])) {
                // Même si des écritures ont été tentées, aucune ne doit survivre.
                throw new \LogicException('Les données ont changé depuis la revue : vérifiez les décisions de nouveau.');
            }
            if ($revue) {
                return [
                    'selection' => $selection,
                    'empreinte_revue' => $empreinteCalculee,
                    'effectif' => $students->count(),
                    'a_calculer' => $count,
                    'derogations_preservees' => $preservees,
                    'derogations_a_revoir' => $dossiers,
                    'synthese' => $synthese,
                    'exemples' => $exemples,
                    'parametres' => $preuve['politique']->parametres(),
                    'version' => (int) $preuve['reference']['version'],
                    'generation_verified_count' => $generationsVerifiees,
                    'bulletin_generation_verified' => $students->isNotEmpty() && $generationsVerifiees === $students->count(),
                    'aggregate_verification_available' => $preuve !== null
                        && LmdRetainedAggregateVerifier::depuisReference($preuve['reference']['contenu']) !== null,
                ];
            }

            return ['ecrites' => $count, 'incompletes' => $incompletes];
        });
    }

    /** Validation commune aux nouveaux votes avant et après émission du PV. */
    private function indexerNouveauxVotes(array $votes): array
    {
        $votesParId = [];
        foreach ($votes as $vote) {
            $id = (int) ($vote['etudiant_id'] ?? 0);
            if ($id <= 0 || isset($votesParId[$id])
                || ! in_array($vote['decision'] ?? null, ESBTPLMDJuryDecision::DECISIONS, true)
                || ! is_string($vote['motif'] ?? null) || mb_strlen(trim($vote['motif'])) < 5 || mb_strlen($vote['motif']) > 1000
                || ! in_array($vote['vote_resultat'] ?? null, ESBTPLMDJuryDecision::VOTE_RESULTATS, true)) {
                throw new \LogicException('Chaque nouvelle dérogation exige une décision, un motif et un résultat de vote valides.');
            }
            $votesParId[$id] = $vote;
        }

        return $votesParId;
    }

    private function dossierVoteObsolete(ESBTPLMDJuryDecision $decision, array $calcul, ESBTPEtudiant $student, Collection $matieres): array
    {
        $ecues = $calcul['ecues_revue'];
        foreach ($ecues as &$ecue) {
            $ecue['nom'] = $ecue['nom'] ?? $matieres->get($ecue['matiere_id'])->name ?? ('ECUE #'.$ecue['matiere_id']);
        }
        unset($ecue);

        return [
            'etudiant_id' => (int) $student->id,
            'nom' => trim(($student->nom ?? '').' '.($student->prenoms ?? '')),
            'ancienne_decision' => $decision->decision,
            'ancien_vote' => $decision->vote_resultat,
            'ancien_motif' => $decision->motif_override,
            'ancienne_moyenne' => $decision->moyenne_generale,
            'anciens_credits' => $decision->credits_obtenus,
            'ancienne_proposition' => $decision->decision_auto,
            'nouvelle_proposition' => $calcul['decision_auto'],
            'nouvelle_moyenne' => $calcul['moyenne'],
            'nouveaux_credits' => $calcul['credits_obtenus'],
            'credits_attendus' => $calcul['credits_attendus'],
            'ancien_minimum_ecue' => $decision->academic_calculation_proof['minimum_ecue'] ?? null,
            'nouveau_minimum_ecue' => $calcul['academic_calculation_proof']['minimum_ecue'] ?? null,
            'ecues_actuelles' => $ecues,
        ];
    }

    /** Hachage progressif, sans conserver en mémoire les calculs de toute la cohorte. */
    private function ajouterRevue(\HashContext $hash, array $element): void
    {
        $json = json_encode($element, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        hash_update($hash, strlen($json).':'.$json);
    }

    /** Pourquoi un dossier ne peut pas recevoir de décision automatique, ou null. */
    public function raisonDIncompletude(array $calculation): ?string
    {
        if (($calculation['bulletin_id'] ?? null) === null) {
            return 'Aucun bulletin généré pour la période délibérée.';
        }
        if ($calculation['moyenne'] === null) {
            return 'Moyenne non calculée : aucune note retenue.';
        }
        if ($calculation['credits_obtenus'] === null || $calculation['credits_attendus'] === null) {
            return 'Crédits absents du bulletin.';
        }

        return null;
    }

    /**
     * Une note éliminatoire sur la période, et la phrase qui la nomme.
     *
     * Sur TOUTE la période : une note éliminatoire au premier semestre ne
     * disparaît pas parce que le jury est annuel.
     *
     * @param Collection<int, ESBTPLMDBulletin> $bulletins
     * @return array{0: bool, 1: ?string}
     */
    private function chercherNoteEliminatoire(Collection $bulletins, float $noteEliminatoire, ?Collection $ecuesPrecharges = null): array
    {
        if ($bulletins->isEmpty() || $noteEliminatoire <= 0) {
            return [false, null];
        }

        // Une classe entière arrive avec ses résultats déjà chargés : pas de lecture par étudiant.
        $resultats = $ecuesPrecharges ?? ($bulletins->every(fn ($b) => $b->relationLoaded('resultatsUEs') && $b->resultatsUEs->every->relationLoaded('resultatsECUEs'))
            ? $bulletins->flatMap(fn ($b) => $b->resultatsUEs->flatMap->resultatsECUEs)
            : ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletins->pluck('id'))->orderBy('id')->get());

        foreach ($resultats as $r) {
            // La note retenue, pas celle de premiere session : un etudiant
            // passe de 7 a 14 en seconde session verrait sinon sa moyenne
            // generale monter tout en restant marque eliminatoire, et la
            // branche eliminatoire, evaluee AVANT le test de la moyenne, le
            // laisserait ajourne. Le rattrapage n'aurait servi a rien.
            $note = $this->bulletins()->noteEffectiveECUE($r);
            if ($note !== null && $note < $noteEliminatoire) {
                return [true, sprintf('ECUE %d note %s < eliminatoire %s', $r->matiere_id, $note, $noteEliminatoire)];
            }
        }

        return [false, null];
    }

    /**
     * Les attributs d'une décision issue du calcul automatique.
     *
     * Partagés entre la délibération initiale et la réouverture pour
     * rectification : deux copies divergeraient, et l'une des deux graverait un
     * jeu de colonnes incomplet sur un document officiel.
     */
    private function attributsDeDecision(array $calculation): array
    {
        return [
            'bulletin_id' => $this->requireBulletinId($calculation),
            'decision_auto' => $calculation['decision_auto'],
            'decision' => $calculation['decision_auto'],
            'mention' => $calculation['mention'],
            'moyenne_generale' => $calculation['moyenne'],
            'credits_obtenus' => $calculation['credits_obtenus'],
            'credits_attendus' => $calculation['credits_attendus'],
            // La motivation, désormais conservée. Elle était rédigée à chaque
            // branche du calcul puis perdue au retour : le jury lisait une
            // décision sans jamais lire ce qui l'avait produite.
            'raisons' => $calculation['raisons'] ?? [],
            'academic_calculation_proof' => $calculation['academic_calculation_proof'],
            'override_par_jury' => false,
            'updated_by' => auth()->id(),
        ];
    }

    /**
     * Rouvre la délibération d'un jury dont le PV est déjà émis, pour qu'une
     * rectification porte sur des chiffres à jour.
     *
     * Le verrou posé sur les décisions à l'émission du PV n'était levé nulle
     * part : `grep "'locked' => false"` ne rendait aucun résultat. Une
     * réclamation aboutie — note corrigée, bulletin recalculé — laissait donc
     * la décision figée sur l'ancienne valeur, et le PV rectificatif
     * re-certifiait ce que le relevé réémis contredisait.
     *
     * Ce que cette méthode NE fait pas : toucher aux décisions que le jury a
     * reprises à son compte. Un `override_par_jury` est une décision humaine,
     * motivée et signée ; la recalculer l'effacerait. Le jury reste souverain,
     * et c'est le calcul automatique — lui seul — qui se remet à jour.
     *
     * @return int le nombre de décisions recalculées
     */
    public function rouvrirLaDeliberation(ESBTPLMDJury $jury, string $motif): int
    {
        return $this->rectificationSousVerrou($jury, $motif)['recalculees'];
    }

    /** Revue des dossiers modifiés, sans déverrouiller ni écrire les décisions. */
    public function revoirRectificationApprouvee(ESBTPLMDJury $jury): array
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish') && auth()->user()?->can('lmd.jury.deliberate'), 403);

        return $this->rectificationSousVerrou($jury, '', true);
    }

    /**
     * Consommateur interne : le contrôleur doit authentifier la revue et
     * effectuer la réouverture et l'émission du nouveau PV dans UNE transaction.
     */
    public function confirmerRectificationApprouvee(ESBTPLMDJury $jury, string $motif, string $empreinte, array $votes): int
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish') && auth()->user()?->can('lmd.jury.deliberate'), 403);
        abort_unless(DB::transactionLevel() > 0, 409, 'La rectification exige une transaction englobante.');
        abort_unless(preg_match('/^[a-f0-9]{64}$/D', $empreinte), 422, 'Empreinte de revue invalide.');

        return $this->rectificationSousVerrou($jury, $motif, false, $empreinte, $votes)['recalculees'];
    }

    private function rectificationSousVerrou(ESBTPLMDJury $jury, string $motif, bool $revue = false, ?string $empreinte = null, array $votes = []): array
    {
        if (! $revue && trim($motif) === '') {
            throw new \InvalidArgumentException('Le motif de réouverture est obligatoire.');
        }

        return DB::transaction(function () use ($jury, $motif, $revue, $empreinte, $votes): array {
            $lockedJury = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);

            $lignes = ESBTPLMDJuryDecision::query()
                ->where('jury_id', $lockedJury->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $decisions = $lignes->keyBy('etudiant_id');
            $selectionAnnuelle = ApprovedAnnualJuryEvidence::selection($lignes);
            $annuel = null;
            if ($selectionAnnuelle !== null) {
                if ((! $revue && $empreinte === null) || $lockedJury->pv_genere_at === null
                    || ! in_array($lockedJury->status, ['clos', 'publie', 'archive'], true)
                    || $lignes->count() !== $decisions->count()
                    || $lignes->contains(fn ($d) => ! $d->locked)) {
                    throw new \LogicException('La rectification annuelle exige un PV scellé, une revue et des décisions verrouillées distinctes.');
                }
                $annuel = ApprovedAnnualJuryEvidence::charger($lockedJury, $selectionAnnuelle);
            }
            $selection = $selectionAnnuelle ?? ApprovedJuryEvidence::selection($decisions);
            $preuve = $annuel !== null || $selection === null ? null : ApprovedJuryEvidence::politique($lockedJury, $selection);
            $approuvee = $preuve !== null || $annuel !== null;

            $hash = null;
            $dossiers = [];
            $votesParId = [];
            if ($revue || $empreinte !== null) {
                if (! $approuvee) {
                    throw new \LogicException('Ce jury ne possède pas de référence approuvée à rectifier.');
                }
                $quorum = $this->verifierQuorum($lockedJury);
                if (! $quorum['ok']) {
                    throw new \LogicException('Quorum non atteint : '.implode(', ', $quorum['reasons']));
                }
                if ($preuve !== null) {
                    $preuve['inclure_ecues_revue'] = true;
                }
                $hash = hash_init('sha256');
                $this->ajouterRevue($hash, [
                    'usage' => $annuel !== null ? 'rectification_annuelle_approuvee' : 'rectification_approuvee', 'jury' => (int) $lockedJury->id,
                    'acteur' => (int) auth()->id(), 'selection' => $selection,
                    'statut' => $lockedJury->status, 'pv_genere_at' => $lockedJury->pv_genere_at?->toIso8601String(),
                ]);
                foreach ($decisions as $decision) {
                    $this->ajouterRevue($hash, ['existante' => $decision->getAttributes()]);
                }
                $votesParId = $this->indexerNouveauxVotes($votes);
            }

            // La revue ne déverrouille aucune ligne.
            if (! $revue) {
                ESBTPLMDJuryDecision::query()
                    ->where('jury_id', $lockedJury->id)
                    ->update(['locked' => false, 'locked_at' => null, 'updated_by' => auth()->id()]);
            }

            $recalculees = 0;
            $preservees = 0;
            $cohorte = $this->getEtudiantsForJury($lockedJury)->sortBy('id');
            if ($approuvee && ($cohorte->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
                !== $decisions->keys()->map(fn ($id) => (int) $id)->sort()->values()->all())) {
                throw new \LogicException('Rectification impossible : le périmètre des décisions approuvées a changé.');
            }
            $eligibles = $cohorte->filter(function ($student) use ($decisions, $approuvee, &$preservees): bool {
                $decision = $decisions->get($student->id);
                if ($decision === null) {
                    return false;
                }
                if ($decision->override_par_jury) {
                    $preservees++;

                    // Vérifier aussi la preuve d'une décision humaine approuvée,
                    // sans réécrire le vote ni les agrégats sous-jacents.
                    return $approuvee;
                }

                return true;
            });
            if ($approuvee && $eligibles->count() !== $decisions->count()) {
                throw new \LogicException('Rectification impossible : le périmètre des décisions approuvées a changé.');
            }
            $calculs = $annuel !== null
                ? $this->proposerPourCohorteAnnuelle($lockedJury, $eligibles->pluck('id')->values(), $annuel, null, $eligibles->contains(fn ($student) => $decisions->get($student->id)->override_par_jury))
                : $this->proposerPourCohorte($lockedJury, $eligibles->pluck('id'), true, $preuve);
            foreach ($calculs as $id => $calculation) {
                if ($annuel !== null) {
                    $calculation = ApprovedAnnualJuryEvidence::pourPersistance($calculation, $selection, $annuel['politique']);
                }
                $decision = $decisions->get($id);
                if ($raison = $this->raisonDIncompletude($calculation)) {
                    // Ne pas transformer un dossier incomplet en décision de
                    // déféré ni déverrouiller partiellement un jury scellé.
                    throw new \LogicException('Rectification impossible : dossier '.$id.' incomplet. '.$raison);
                }
                if ($hash !== null) {
                    $this->ajouterRevue($hash, ['etudiant' => (int) $id, 'calcul' => $calculation]);
                }
                if ($decision->override_par_jury) {
                    if (! $this->preuveConcordante($decision, $calculation)
                        || ($annuel !== null && (mb_strlen(trim((string) $decision->motif_override)) < 5
                            || ! in_array($decision->vote_resultat, ESBTPLMDJuryDecision::VOTE_RESULTATS, true)))) {
                        if ($revue) {
                            $dossiers[] = [
                                'etudiant_id' => (int) $id,
                                'ancienne_decision' => $decision->decision,
                                'ancien_vote' => $decision->vote_resultat,
                                'ancien_motif' => $decision->motif_override,
                                'ancienne_moyenne' => $decision->moyenne_generale,
                                'anciens_credits' => $decision->credits_obtenus,
                                'ancienne_proposition' => $decision->decision_auto,
                                'nouvelle_proposition' => $calculation['decision_auto'],
                                'nouvelle_moyenne' => $calculation['moyenne'],
                                'nouveaux_credits' => $calculation['credits_obtenus'],
                                'credits_attendus' => $calculation['credits_attendus'],
                                'ancien_minimum_ecue' => $decision->academic_calculation_proof['minimum_ecue'] ?? null,
                                'nouveau_minimum_ecue' => $calculation['academic_calculation_proof']['minimum_ecue'] ?? null,
                                'ecues_actuelles' => $calculation['ecues_revue'],
                            ];
                            continue;
                        }
                        if ($empreinte === null || ! isset($votesParId[$id])) {
                            throw new \LogicException('Rectification impossible : le dossier '.$id.' nécessite une nouvelle revue de la dérogation humaine.');
                        }
                        $vote = $votesParId[$id];
                        unset($votesParId[$id]);
                        // Seule une nouvelle décision explicitement motivée et votée
                        // peut remplacer la dérogation sur des sources modifiées.
                        $decision->forceFill(array_replace($this->attributsDeDecision($calculation), [
                            'decision' => $vote['decision'], 'override_par_jury' => true,
                            'motif_override' => trim($vote['motif']), 'vote_resultat' => $vote['vote_resultat'],
                        ]))->save();
                        $preservees--;
                        $recalculees++;
                    }

                    continue;
                }
                if (! $revue) {
                    $decision->forceFill($this->attributsDeDecision($calculation))->save();
                }
                $recalculees++;
            }

            $calculee = $hash === null ? null : hash_final($hash);
            if ($revue) {
                $noms = $eligibles->keyBy('id');
                $matieres = $annuel !== null ? collect() : collect($preuve['reference']['contenu']->subjects)->keyBy('id');
                foreach ($dossiers as &$dossier) {
                    $student = $noms->get($dossier['etudiant_id']);
                    $dossier['nom'] = trim(($student->nom ?? '').' '.($student->prenoms ?? ''));
                    foreach ($dossier['ecues_actuelles'] as &$ecue) {
                        $ecue['nom'] = $ecue['nom'] ?? $matieres->get($ecue['matiere_id'])->name ?? ('ECUE #'.$ecue['matiere_id']);
                    }
                    unset($ecue);
                }
                unset($dossier);

                return ['selection' => $selection, 'empreinte_revue' => $calculee,
                    'effectif' => $eligibles->count(), 'recalculees' => $recalculees,
                    'derogations_a_revoir' => $dossiers];
            }
            if ($empreinte !== null && (! hash_equals($empreinte, $calculee) || $votesParId !== [])) {
                throw new \LogicException('Les données ou le périmètre des votes ont changé depuis la revue. Recommencez la revue.');
            }

            // En `warning` et non `info` : rouvrir une délibération scellée est
            // un acte rare, et la production filtre `info`. Le jour où l'on
            // cherche pourquoi une décision a changé après le PV, cette ligne
            // est la seule trace hors journal d'audit.
            Log::warning('Deliberation rouverte pour rectification du PV.', [
                'jury_id' => $lockedJury->id,
                'motif' => $motif,
                'decisions_recalculees' => $recalculees,
                'decisions_preservees_override' => $preservees,
                'par' => auth()->id(),
            ]);

            return ['recalculees' => $recalculees];
        });
    }

    /**
     * Override jury individuel d'une decision (motif obligatoire).
     */    public function overrideDecision(
        ESBTPLMDJury $jury,
        ESBTPEtudiant $etudiant,
        string $nouvelleDecision,
        string $motif,
        ?string $voteResultat = null
    ): ESBTPLMDJuryDecision {
        abort_unless(in_array($nouvelleDecision, ESBTPLMDJuryDecision::DECISIONS, true), 422, 'Decision invalide');
        abort_if(trim($motif) === '', 422, 'Motif override obligatoire');

        return DB::transaction(function () use ($jury, $etudiant, $nouvelleDecision, $motif, $voteResultat): ESBTPLMDJuryDecision {
            $lockedJury = $this->lockMutableJury($jury->id, true);
            $decision = ESBTPLMDJuryDecision::query()
                ->where('jury_id', $lockedJury->id)
                ->where('etudiant_id', $etudiant->id)
                ->lockForUpdate()
                ->first();
            if ($decision?->locked) {
                throw new \LogicException('Une decision verrouillee ne peut pas etre modifiee.');
            }
            if (($decision?->academic_calculation_proof['source'] ?? null) === ApprovedAnnualJuryEvidence::SOURCE
                || $lockedJury->decisions()->where('academic_calculation_proof->source', ApprovedAnnualJuryEvidence::SOURCE)->exists()) {
                abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
                if (! $decision || ($decision->academic_calculation_proof['source'] ?? null) !== ApprovedAnnualJuryEvidence::SOURCE) {
                    throw new \LogicException('Calculez d’abord la décision annuelle de cet étudiant sous les deux références approuvées.');
                }
                $this->indexerNouveauxVotes([['etudiant_id' => $etudiant->id, 'decision' => $nouvelleDecision,
                    'motif' => $motif, 'vote_resultat' => $voteResultat]]);
                if (! $this->verifierQuorum($lockedJury)['ok']) {
                    throw new \LogicException('Quorum non atteint : le vote annuel est interdit.');
                }
                $decisions = $lockedJury->decisions()->orderBy('id')->lockForUpdate()->get();
                if ($decisions->pluck('etudiant_id')->unique()->count() !== $decisions->count()) {
                    throw new \LogicException('Décisions annuelles en double.');
                }
                $selection = ApprovedAnnualJuryEvidence::selection($decisions);
                $annuel = ApprovedAnnualJuryEvidence::charger($lockedJury, $selection);
                $calculs = iterator_to_array($this->proposerPourCohorteAnnuelle($lockedJury, collect([$etudiant->id]), $annuel));
                $calcul = ApprovedAnnualJuryEvidence::pourPersistance($calculs[$etudiant->id], $selection, $annuel['politique']);
                if (! $this->preuveConcordante($decision, $calcul)) {
                    throw new \LogicException('Les données de la décision annuelle ont changé : une nouvelle revue est obligatoire avant dérogation.');
                }
                $decision->forceFill([
                    'decision' => $nouvelleDecision, 'override_par_jury' => true,
                    'motif_override' => trim($motif), 'vote_resultat' => $voteResultat,
                    'updated_by' => auth()->id(),
                ])->save();

                return $decision;
            }
            $approuvee = ($decision?->academic_calculation_proof['source'] ?? null) === 'approved_jury_policy';
            if ($approuvee || $lockedJury->decisions()->where('academic_calculation_proof->source', 'approved_jury_policy')->exists()) {
                abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
                if (! $approuvee) {
                    throw new \LogicException('Calculez d’abord la décision de cet étudiant avec la référence approuvée du jury.');
                }
                $selection = ApprovedJuryEvidence::selection($lockedJury->decisions()->orderBy('id')->lockForUpdate()->get());
                $preuve = ApprovedJuryEvidence::politique($lockedJury, $selection);
                $calculs = iterator_to_array($this->proposerPourCohorte($lockedJury, collect([$etudiant->id]), true, $preuve));
                $calculation = $calculs[$etudiant->id];
                if (! $this->preuveConcordante($decision, $calculation)) {
                    throw new \LogicException('Les données de la décision approuvée ont changé : une nouvelle revue est obligatoire avant dérogation.');
                }
                // Le vote porte sur la décision effectivement présentée au jury.
                // Garder la preuve et la proposition automatique intactes.
                $decision->forceFill([
                    'decision' => $nouvelleDecision, 'override_par_jury' => true,
                    'motif_override' => trim($motif), 'vote_resultat' => $voteResultat,
                    'updated_by' => auth()->id(),
                ])->save();

                return $decision;
            }
            if (! $decision) {
                $calculation = $this->calculerDecisionAuto($etudiant, $lockedJury, true);
                $decision = new ESBTPLMDJuryDecision([
                    'jury_id' => $lockedJury->id,
                    'etudiant_id' => $etudiant->id,
                    'bulletin_id' => $this->requireBulletinId($calculation),
                    'decision_auto' => $calculation['decision_auto'],
                    'moyenne_generale' => $calculation['moyenne'],
                    'credits_obtenus' => $calculation['credits_obtenus'],
                    'credits_attendus' => $calculation['credits_attendus'],
                    // La motivation du calcul est conservée MÊME quand le jury
                    // reprend la décision à son compte : le procès-verbal
                    // montrera alors les deux — ce que le calcul disait, et le
                    // motif par lequel le jury s'en est écarté. C'est
                    // précisément ce qui rend une dérogation lisible.
                    'raisons' => $calculation['raisons'] ?? [],
                    'created_by' => auth()->id(),
                ]);
            } else {
                $calculation = $this->calculerDecisionAuto($etudiant, $lockedJury, true);
                $decision->bulletin_id = $this->requireBulletinId($calculation);
            }
            $decision->forceFill([
                'bulletin_id' => $decision->bulletin_id,
                // Ici, et non dans la seule branche de création : le cas courant
                // est que la décision existe déjà (le calcul automatique passe
                // avant toute dérogation). Écrite d'un seul côté, la motivation
                // aurait décrit une période sans rapport avec le `bulletin_id`
                // rafraîchi juste au-dessus, sur un jury annuel.
                'raisons' => $calculation['raisons'] ?? [],
                'academic_calculation_proof' => $calculation['academic_calculation_proof'],
                'decision_auto' => $calculation['decision_auto'],
                'moyenne_generale' => $calculation['moyenne'],
                'credits_obtenus' => $calculation['credits_obtenus'],
                'credits_attendus' => $calculation['credits_attendus'],
                'mention' => $calculation['mention'],
                'decision' => $nouvelleDecision,
                'override_par_jury' => true,
                'motif_override' => trim($motif),
                'vote_resultat' => $voteResultat,
                'updated_by' => auth()->id(),
            ])->save();
            return $decision;
        });
    }

    /**
     * Reserve un numero PV sequentiel thread-safe.
     * Format : PV-{ANNEE}-{TENANT}-{SEQ4}
     */
    public function reserverNumeroPv(int $anneeUniversitaireId): string
    {
        return $this->pvSequences->next($anneeUniversitaireId);
    }

    /**
     * Genere le PV PDF, le stocke en storage/pv/{tenant}/{annee}/{numero}.pdf,
     * persiste le path + numero + datetime + auteur.
     */
    public function genererPvDeliberation(ESBTPLMDJury $jury): string
    {
        $actor = auth()->user();
        if (! $actor instanceof User) throw new \LogicException('Un acteur authentifie est requis.');
        $document = $this->officialDocuments->issueJuryPv($jury, $actor);
        Log::info('[JuryDeliberationService] PV officiel emis', ['jury_id' => $jury->id, 'reference' => $document->reference]);
        return $document->path;
    }

    /**
     * Publie le jury : verrouille decisions + change statut + horodate.
     */
    public function publierDecisions(ESBTPLMDJury $jury): void
    {
        DB::transaction(function () use ($jury): void {
            $locked = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);
            $document = $this->officialDocuments->existingJuryPv($locked);
            if (! $document) throw new \LogicException('Le PV officiel est requis avant publication.');
            $document = $this->integrity->assertValidAndIntact($document, true, auth()->id());
            if (collect($document->snapshot['decisions'] ?? [])->contains(fn ($d) => in_array($d['calculation_proof']['source'] ?? null, ['approved_jury_policy', ApprovedAnnualJuryEvidence::SOURCE], true))) {
                $this->issuanceGuard->assertApprovedPublication($locked, $document);
            }
            $this->projection->publish($locked, auth()->id());
            $locked->forceFill(['status' => 'publie', 'publie_at' => now(), 'publie_par' => auth()->id(), 'updated_by' => auth()->id()])->save();
        });
        Log::info('[JuryDeliberationService] Jury publie', ['jury_id' => $jury->id]);
    }

    /**
     * Verifie le quorum selon settings tenant.
     *
     * @return array{ok:bool, present:int, min:int, has_president:bool, has_secretaire:bool, reasons:array}
     */
    public function verifierQuorum(ESBTPLMDJury $jury): array
    {
        $min = (int) SettingsHelper::get('lmd_jury_quorum_min', 2);
        $minAssesseurs = (int) SettingsHelper::get('lmd_jury_quorum_assesseurs_min', 1);
        $membres = $jury->membres()->where('present', true)->get();

        $present = $membres->count();
        $hasPresident = $membres->contains('role', 'president');
        $hasSecretaire = $membres->contains('role', 'secretaire');
        $assesseurs = $membres->where('role', 'assesseur')->count();

        $reasons = [];
        $ok = true;

        if ($present < $min) {
            $ok = false;
            $reasons[] = sprintf('%d membres presents < quorum %d', $present, $min);
        }
        if (! $hasPresident) {
            $ok = false;
            $reasons[] = 'President absent';
        }
        if (! $hasSecretaire) {
            $reasons[] = 'Secretaire absent (recommande)';
        }
        if ($assesseurs < $minAssesseurs) {
            $reasons[] = sprintf('%d assesseur(s) < min %d', $assesseurs, $minAssesseurs);
        }

        return [
            'ok' => $ok,
            'present' => $present,
            'min' => $min,
            'has_president' => $hasPresident,
            'has_secretaire' => $hasSecretaire,
            'assesseurs_count' => $assesseurs,
            'assesseurs_min' => $minAssesseurs,
            'reasons' => $reasons,
        ];
    }

    /**
     * Verifie que le jury dispose de feuilles de notes applicables a son scope.
     *
     * @return array{ok:bool, grade_sheets_count:int, reasons:array}
     */
    public function verifierReadiness(ESBTPLMDJury $jury): array
    {
        return $this->issuanceGuard->readiness($jury);
    }

    /**
     * Enregistre la signature digital d'un membre (canvas base64 ou checkbox).
     */
    public function enregistrerSignature(
        ESBTPLMDJuryMembre $membre,
        string $signatureData,
        int $userId,
        ?string $ip = null,
        ?string $userAgent = null
    ): ESBTPLMDJuryMembre {
        return DB::transaction(function () use ($membre, $signatureData, $userId, $ip, $userAgent): ESBTPLMDJuryMembre {
            $jury = $this->lockMutableJury($membre->jury_id);
            $locked = ESBTPLMDJuryMembre::query()
                ->where('jury_id', $jury->id)
                ->lockForUpdate()
                ->findOrFail($membre->id);
            if (! $locked->canBeSignedBy($userId)) {
                throw new \LogicException('Cette signature ne peut pas etre enregistree par cet utilisateur.');
            }
            if ($locked->hasSigned() || $locked->signature_data !== null) {
                throw new \LogicException('Une signature existante ne peut pas etre remplacee.');
            }
            $locked->forceFill([
                'signature_data' => $signatureData,
                'signature_at' => now(),
                'signature_ip' => $ip,
                'signature_user_agent' => $userAgent,
            ])->save();
            return $locked;
        });
    }

    /**
     * Un jury se compose presque toujours des mêmes personnes d'une session à
     * l'autre : on reprend celles du dernier jury du même parcours (ou de la
     * même classe), à défaut du dernier jury de l'établissement. Les membres
     * repris restent modifiables et retirables tant que le PV n'est pas généré.
     */
    public function reprendreLaDerniereComposition(ESBTPLMDJury $jury): int
    {
        $precedents = ESBTPLMDJury::query()
            ->where('id', '!=', $jury->id)
            ->whereHas('membres');

        $source = null;
        if ($jury->parcours_id || $jury->classe_id) {
            $source = (clone $precedents)
                ->where(fn ($q) => $q
                    ->when($jury->parcours_id, fn ($w) => $w->orWhere('parcours_id', $jury->parcours_id))
                    ->when($jury->classe_id, fn ($w) => $w->orWhere('classe_id', $jury->classe_id)))
                ->latest('id')
                ->first();
        }
        $source ??= $precedents->latest('id')->first();
        if (! $source) {
            return 0;
        }

        $repris = 0;
        foreach ($source->membres()->whereHas('user', fn ($u) => $u->where('is_active', true))->get() as $membre) {
            $this->addOrUpdateMembre($jury, ['user_id' => $membre->user_id, 'role' => $membre->role]);
            $repris++;
        }

        return $repris;
    }

    public function addOrUpdateMembre(ESBTPLMDJury $jury, array $attributes): ESBTPLMDJuryMembre
    {
        return DB::transaction(function () use ($jury, $attributes): ESBTPLMDJuryMembre {
            $lockedJury = $this->lockMutableJury($jury->id);
            $member = ESBTPLMDJuryMembre::query()
                ->where('jury_id', $lockedJury->id)
                ->where('user_id', $attributes['user_id'])
                ->lockForUpdate()
                ->first();
            if (! $member) {
                return ESBTPLMDJuryMembre::query()->create([
                    'jury_id' => $lockedJury->id,
                    'user_id' => $attributes['user_id'],
                    'role' => $attributes['role'],
                    'present' => $attributes['present'] ?? true,
                ]);
            }
            if ($member->hasSigned()) {
                throw new \LogicException('Un membre ayant signe ne peut plus etre modifie.');
            }
            $member->forceFill([
                'role' => $attributes['role'],
                'present' => $attributes['present'] ?? $member->present,
            ])->save();
            return $member;
        });
    }

    public function removeMembre(ESBTPLMDJury $jury, ESBTPLMDJuryMembre $membre): void
    {
        DB::transaction(function () use ($jury, $membre): void {
            $lockedJury = $this->lockMutableJury($jury->id);
            $locked = ESBTPLMDJuryMembre::query()
                ->where('jury_id', $lockedJury->id)
                ->lockForUpdate()
                ->findOrFail($membre->id);
            if ($locked->hasSigned()) {
                throw new \LogicException('Un membre ayant signe ne peut pas etre supprime.');
            }
            $locked->delete();
        });
    }

    private function lockMutableJury(int $juryId, bool $startDeliberation = false): ESBTPLMDJury
    {
        $jury = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($juryId);
        if ($jury->pv_genere_at !== null || in_array($jury->status, ['clos', 'publie', 'archive'], true)) {
            throw new \LogicException('Le PV est deja emis, le jury est verrouille.');
        }
        if ($startDeliberation && $jury->status === 'preparation') {
            app(\App\Services\LMD\Departements::class)->figer($jury);
            $jury->forceFill(['status' => 'en_cours', 'updated_by' => auth()->id()])->save();
        }
        return $jury;
    }

    /**
     * Statistiques jury pour le PV.
     */
    public function buildStatistiques(ESBTPLMDJury $jury): array
    {
        $decisions = $jury->decisions ?? collect();

        return [
            'total' => $decisions->count(),
            'admis' => $decisions->where('decision', 'admis')->count(),
            'admission_rattrapage' => $decisions->where('decision', 'admission_rattrapage')->count(),
            'ajourne' => $decisions->where('decision', 'ajourne')->count(),
            'exclu' => $decisions->where('decision', 'exclu')->count(),
            'admis_sous_condition' => $decisions->where('decision', 'admis_sous_condition')->count(),
            'defere' => $decisions->where('decision', 'defere')->count(),
            'overrides' => $decisions->where('override_par_jury', true)->count(),
            'mentions' => [
                'excellent' => $decisions->where('mention', 'excellent')->count(),
                'tres_bien' => $decisions->where('mention', 'tres_bien')->count(),
                'bien' => $decisions->where('mention', 'bien')->count(),
                'assez_bien' => $decisions->where('mention', 'assez_bien')->count(),
                'passable' => $decisions->where('mention', 'passable')->count(),
            ],
            'moyenne_promo' => $decisions->whereNotNull('moyenne_generale')->avg('moyenne_generale'),
        ];
    }

    /**
     * Les bulletins de la période délibérée, un par semestre, du plus ancien au
     * plus récent.
     *
     * Un jury semestriel en rend un — le comportement d'avant, à l'identique.
     * Un jury annuel en rend autant que la période compte de semestres.
     *
     * La déduplication par semestre n'est pas décorative : si un bulletin a été
     * régénéré, deux lignes portent le même semestre, et les sommer compterait
     * ses crédits deux fois. On garde le dernier écrit, ce que faisait déjà
     * l'ancien `orderByDesc('id')->first()` pour le cas à un seul bulletin.
     *
     * @return Collection<int, ESBTPLMDBulletin>
     */
    /**
     * Deux lectures au plus par lot de 100 étudiants (une si éliminatoire
     * désactivé), même périmètre et déduplication que le calcul individuel.
     * Générateur : ne conserve pas tous les bulletins/ECUE de la cohorte.
     * Ne réalise aucune écriture ; le caller conserve ses verrous et audits.
     */
    public function proposerPourCohorte(ESBTPLMDJury $jury, Collection $ids, bool $tracer = false, ?array $preuve = null, ?Collection $bulletinsVerrouilles = null): \Generator
    {
        if ($ids->isEmpty()) {
            return;
        }
        $seuils = $preuve !== null ? $preuve['politique']->parametres() : [
            'validation' => $this->rules->validationThreshold(),
            'eliminatoire' => $this->rules->eliminatoryGrade(),
            'bareme' => app(AppreciationScaleService::class)->scale('lmd'),
        ];
        $attendues = $preuve === null ? [] : collect($preuve['reference']['contenu']->subjects)
            ->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $verificateurAgregats = $preuve === null ? null : LmdRetainedAggregateVerifier::depuisReference($preuve['reference']['contenu']);
        $precharges = $bulletinsVerrouilles === null ? null : collect($bulletinsVerrouilles->all())->groupBy('etudiant_id');
        if ($precharges !== null && DB::transactionLevel() === 0) {
            throw new \LogicException('Les bulletins préchargés exigent une transaction.');
        }
        foreach ($ids->map(fn ($id) => (int) $id)->unique()->values()->chunk(100) as $lot) {
            $bulletins = $precharges !== null ? $precharges->only($lot->all()) : ESBTPLMDBulletin::query()->forJury($jury)
                ->whereIn('etudiant_id', $lot)->orderBy('id')
                ->when($preuve !== null, fn ($q) => $q->lockForUpdate())->get()->groupBy('etudiant_id');
            $retenus = $bulletins->map(fn ($liste) => collect(AgregatDeLaPeriode::parSemestre($liste)));
            $ecues = collect();
            if (($preuve !== null || $seuils['eliminatoire'] > 0) && $retenus->isNotEmpty()) {
                $bulletinIds = $retenus->flatMap(fn ($liste) => $liste->pluck('id'))->values();
                $ecues = ESBTPLMDResultatECUE::whereIn('bulletin_id', $bulletinIds)->orderBy('id')
                    ->when($preuve !== null, fn ($q) => $q->lockForUpdate())
                    ->get($preuve === null ? ['id', 'bulletin_id', 'matiere_id', 'note_finale', 'moyenne']
                        : ['id', 'bulletin_id', 'matiere_id', 'note_finale', 'moyenne', 'note_rattrapage', 'note_session_normale'])->groupBy('bulletin_id');
            }
            $sourcesActuelles = $preuve === null ? [] : LmdGenerationSourceFreshness::charger(
                $retenus->flatMap(fn ($liste) => $liste)->values(), $attendues, $this->bulletins()
            );
            foreach ($lot as $id) {
                $liste = $retenus->get($id, collect());
                $notes = $liste->flatMap(fn ($b) => $ecues->get($b->id, collect()))->sortBy('id')->values();
                $calcul = $this->proposerPour($liste, $notes, $seuils, $tracer || $preuve !== null);
                if ($preuve !== null) {
                    $calcul = $this->completerPreuveApprouvee($calcul, $liste, $notes, $preuve, $attendues, $id, $verificateurAgregats,
                        $sourcesActuelles[$liste->first()?->id] ?? null);
                }
                yield $id => $calcul;
            }
        }
    }

    /** Rejeu annuel commun au calcul et à la garde ; les bulletins fournis sont déjà verrouillés. */
    public function proposerPourCohorteAnnuelle(ESBTPLMDJury $jury, Collection $ids, array $annuel, ?Collection $bulletinsVerrouilles = null, bool $inclureDetails = false): \Generator
    {
        $parPeriode = $bulletinsVerrouilles === null ? null : collect($bulletinsVerrouilles->all())->groupBy('semestre')
            ->map(fn ($liste) => $liste->groupBy('etudiant_id'));
        $matieresParSemestre = [];
        if ($inclureDetails) {
            foreach ($annuel['preuves'] as $semestre => $preuve) {
                $matieresParSemestre[$semestre] = collect($preuve['reference']['contenu']->subjects)->keyBy('id');
            }
        }
        foreach ($ids->chunk(100) as $lot) {
            $parSemestre = [];
            foreach ($annuel['preuves'] as $semestre => $preuve) {
                $sem = clone $jury;
                $sem->semestre = $semestre;
                $precharges = $parPeriode === null ? null : $parPeriode->get($semestre, collect())
                    ->only($lot->all())->flatMap(fn ($liste) => $liste)->values();
                $preuve['inclure_ecues_revue'] = $inclureDetails;
                $parSemestre[$semestre] = iterator_to_array($this->proposerPourCohorte($sem, $lot, true, $preuve, $precharges));
            }
            foreach ($lot as $id) {
                $calculs = [];
                foreach ($annuel['semestres'] as $semestre) {
                    $calculs[$semestre] = $parSemestre[$semestre][$id];
                }
                $calcul = ApprovedAnnualJuryEvidence::composer($calculs, $annuel['semestres'], $annuel['politique']);
                if ($inclureDetails) {
                    $calcul['ecues_revue'] = [];
                    foreach ($calculs as $semestre => $sem) {
                        foreach ($sem['ecues_revue'] as $ecue) {
                            $ecue['semestre'] = $semestre;
                            $ecue['nom'] = $matieresParSemestre[$semestre]->get($ecue['matiere_id'])->name ?? ('ECUE #'.$ecue['matiere_id']);
                            $calcul['ecues_revue'][] = $ecue;
                        }
                    }
                }
                yield $id => $calcul;
            }
        }
    }

    private function completerPreuveApprouvee(array $calcul, Collection $bulletins, Collection $notes, array $preuve, array $attendues, int $etudiantId, ?LmdRetainedAggregateVerifier $verificateurAgregats, ?array $sourcesActuelles): array
    {
        // Une maquette approuvée n'atteste pas la génération des bulletins.
        // Vérifier au minimum la couverture exacte et les valeurs consommées.
        $ecues = ApprovedJuryEvidence::ecues($notes, $this->bulletins());
        $presentes = array_column($ecues, 'matiere_id');
        $effectives = collect(array_column($ecues, 'note'));
        if ($bulletins->count() !== 1 || $attendues === [] || $attendues !== $presentes
            || $effectives->contains(fn ($note) => $note === null || ! is_finite($note) || $note < 0 || $note > 20)
            || $calcul['moyenne'] === null || ! is_finite($calcul['moyenne']) || $calcul['moyenne'] < 0 || $calcul['moyenne'] > 20
            || $calcul['credits_attendus'] === null || $calcul['credits_attendus'] <= 0
            || $calcul['credits_obtenus'] === null || $calcul['credits_obtenus'] < 0
            || $calcul['credits_obtenus'] > $calcul['credits_attendus']) {
            throw new \LogicException('Référence approuvée : dossier '.$etudiantId.' incomplet ou incohérent (bulletin, crédits ou couverture ECUE).');
        }
        $calcul['academic_calculation_proof'] = array_replace($calcul['academic_calculation_proof'], [
            'source' => 'approved_jury_policy',
            'reference_id' => $preuve['reference']['id'],
            'approval_id' => $preuve['approval_id'],
            'empreinte' => $preuve['empreinte'],
            'minimum_ecue' => $effectives->min(),
            'ecue_count' => count($attendues),
            'ecue_digest' => ApprovedJuryEvidence::empreinte($ecues),
        ]);
        if ($verificateurAgregats !== null) {
            try {
                $calcul['academic_calculation_proof']['aggregate_verification'] = $verificateurAgregats->verifier($ecues, $bulletins->first());
            } catch (\LogicException $e) {
                throw new \LogicException('Référence approuvée : dossier '.$etudiantId.' — '.$e->getMessage(), 0, $e);
            }
        }
        try {
            $trace = LmdGenerationTraceCheck::verifier($bulletins->first(), $ecues, $verificateurAgregats, $sourcesActuelles, $notes);
            if ($trace !== null) {
                $calcul['academic_calculation_proof']['generation_trace_check'] = $trace;
            }
            $calcul['academic_calculation_proof']['bulletin_generation_verified'] =
                LmdGenerationTraceCheck::referenceGenerationVerifiee($bulletins->first(), $trace,
                    $calcul['academic_calculation_proof']['aggregate_verification'] ?? null, $preuve, count($attendues));
        } catch (\LogicException $e) {
            throw new \LogicException('Référence approuvée : dossier '.$etudiantId.' — '.$e->getMessage(), 0, $e);
        }
        if ($preuve['inclure_ecues_revue'] ?? false) {
            $calcul['ecues_revue'] = $ecues;
        }

        return $calcul;
    }

    /** Comparaison sémantique : JSON SQL peut modifier l'ordre des clés et les types numériques. */
    private function preuveConcordante(ESBTPLMDJuryDecision $decision, array $calcul): bool
    {
        return $decision->academic_calculation_proof == $calcul['academic_calculation_proof']
            && $decision->decision_auto === $calcul['decision_auto']
            && $decision->mention === $calcul['mention']
            && (int) $decision->bulletin_id === (int) $calcul['bulletin_id']
            && AgregatDeLaPeriode::moyennesConcordent(
                $decision->moyenne_generale === null ? null : (float) $decision->moyenne_generale,
                $calcul['moyenne']
            )
            && (int) $decision->credits_obtenus === $calcul['credits_obtenus']
            && (int) $decision->credits_attendus === $calcul['credits_attendus'];
    }

    private function resolveBulletins(ESBTPEtudiant $etudiant, ESBTPLMDJury $jury): Collection
    {
        $bulletins = ESBTPLMDBulletin::query()
            ->forJury($jury)
            ->where('etudiant_id', $etudiant->id)
            ->orderBy('id')
            ->get();

        return collect(AgregatDeLaPeriode::parSemestre($bulletins));
    }


    private function requireBulletinId(array $calculation): int
    {
        $bulletinId = $calculation['bulletin_id'] ?? null;
        if ($bulletinId === null) {
            throw new \LogicException('Une decision de jury exige un bulletin du perimetre.');
        }

        return (int) $bulletinId;
    }

    /**
     * Liste les etudiants concernes par ce jury via bulletins LMD du scope.
     *
     * @return Collection<int, ESBTPEtudiant>
     */
    private function getEtudiantsForJury(ESBTPLMDJury $jury): Collection
    {
        $etudiantIds = ESBTPLMDBulletin::query()
            ->forJury($jury)
            ->pluck('etudiant_id');

        // Un jury de classe délibère sur les INSCRITS de la classe, pas sur ceux
        // qui ont déjà un bulletin : un inscrit sans bulletin était absent de la
        // délibération sans que personne le voie. Il y entre désormais, et
        // ressort « dossier incomplet ».
        if ($jury->classe_id) {
            $etudiantIds = $etudiantIds->merge(
                \App\Models\ESBTPInscription::query()
                    ->where('classe_id', $jury->classe_id)
                    ->where('annee_universitaire_id', $jury->annee_universitaire_id)
                    ->where('status', 'active')
                    ->pluck('etudiant_id')
            );
        }

        $etudiantIds = $etudiantIds->filter()->unique()->values();
        if ($etudiantIds->isEmpty()) {
            return collect();
        }

        return ESBTPEtudiant::whereIn('id', $etudiantIds)->get();
    }
}
