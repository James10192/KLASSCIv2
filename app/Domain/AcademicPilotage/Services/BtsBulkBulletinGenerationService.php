<?php

declare(strict_types=1);

namespace App\Domain\AcademicPilotage\Services;

use App\Domain\BtsTroncCommun\BtsClassCohortCounter;
use App\Domain\AcademicPilotage\DTO\BulkBulletinGenerationResult;
use App\Domain\AcademicPilotage\DTO\BulletinPreparationResult;
use App\Domain\AcademicPilotage\Exceptions\AcademicPilotageException;
use App\Exceptions\BulletinConfigurationException;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPConfigMatiere;
use App\Models\ESBTPInscription;
use App\Models\ESBTPMatiere;
use App\Models\User;
use App\Services\BulletinService;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BtsBulkBulletinGenerationService
{
    /**
     * Blocages qu'aucun motif de bulletin incomplet ne peut lever : la génération
     * échouerait quand même (config/coefficients/professeurs manquants, bulletin
     * verrouillé). Seul un blocage `soft` (aucune note exploitable) est overridable.
     */
    public const HARD_BLOCK_CODES = [
        'missing_subject_configuration',
        'professeurs_missing',
        'coefficients_missing',
        'bulletin_locked',
    ];

    /** Un bulletin porte deja une moyenne : il n'y a rien a refaire. */
    public const ECART_DEJA_GENERE = 'bulletin_exists';

    /** Bulletin sans moyenne, mais publie ou signe : le verrou interdit de le reprendre. */
    public const ECART_VIDE_VERROUILLE = 'bulletin_exists_empty_locked';

    public function __construct(
        private readonly BulletinService $bulletinService,
        private readonly BulletinGenerationReadinessService $readiness,
        private readonly BtsClassCohortCounter $cohortCounter,
    ) {}

    public function preflight(
        ESBTPClasse $classe,
        int $academicYearId,
        string $period,
        ?User $actor,
        bool $recalculate = false,
        ?array $studentIds = null,
    ): array {
        $period = $this->bulletinService->normalizePeriode($period);
        $students = $this->activeStudentsForClass($classe->id, $academicYearId, $period);

        // Quand la generation traite une tranche, inspecter toute la classe
        // reviendrait a payer le pre-controle complet a chaque requete : c'est
        // le cout fixe qui dominait le temps d'execution. Les controles de
        // configuration de classe (professeurs, matieres) restent evalues, ils
        // ne dependent pas de la liste d'etudiants.
        if ($studentIds !== null) {
            $wanted = array_map('intval', $studentIds);
            $students = $students->filter(
                static fn ($student) => in_array((int) $student->id, $wanted, true)
            )->values();
        }
        $skipped = [];
        $blockingErrors = [];
        $missingCoefficientBuckets = [];
        $existingEmptyCount = 0;
        $generatableCount = 0;
        $configurationUrl = $this->configurationUrl($classe->id, $academicYearId, $period);
        $hasSubjectConfiguration = $this->hasSubjectConfiguration($classe->id, $academicYearId, $period);
        $missingProfesseurs = $this->missingProfesseurRows($classe->id, $academicYearId, $period);

        if ($missingProfesseurs !== []) {
            $blockingErrors[] = [
                'code' => 'professeurs_missing',
                'message' => 'Les professeurs du bulletin sont a completer.',
                'missing_professeurs' => $missingProfesseurs,
                'configuration_url' => $configurationUrl,
            ];
        }

        $bulletins = $this->bulletinsPourPrecontrole($students->pluck('id')->all(), $classe->id, $academicYearId, $period);

        foreach ($students as $student) {
            $existing = $bulletins->get((int) $student->id);

            if ($ecart = $this->ecartPourBulletinExistant($existing, $recalculate)) {
                $skipped[] = $this->studentPayload($student) + $ecart + ['bulletin_id' => $existing->id];

                continue;
            }

            // Un bulletin vide est a refaire, mais il ne sera repris que s'il
            // franchit tous les controles qui suivent. Le compter ici, avant
            // eux, ferait promettre a l'ecran des bulletins que la generation
            // laissera dans les blocages : le comptage attend la fin de boucle.
            $videAReprendre = $existing && ! $recalculate && $existing->moyenne_generale === null;

            if ($existing && $this->isProtected($existing)) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => 'bulletin_locked',
                    'message' => 'Bulletin publie ou signe : le recalcul est bloque.',
                    'bulletin_id' => $existing->id,
                ];
                continue;
            }

            if (! $hasSubjectConfiguration) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => 'missing_subject_configuration',
                    'message' => 'La configuration des matières du bulletin est manquante.',
                    'configuration_url' => $configurationUrl,
                ];
                continue;
            }

            $preparation = $this->readiness->inspect('BTS', (int) $student->id, $classe->id, $academicYearId, $period);
            $missingCoefficients = $this->missingCoefficientRows($preparation);

            foreach ($missingCoefficients as $missing) {
                $key = (string) $missing['matiere_id'];
                $missingCoefficientBuckets[$key] ??= [
                    'matiere_id' => $missing['matiere_id'],
                    'matiere' => $missing['matiere'],
                    'students_count' => 0,
                    'students' => [],
                ];
                $missingCoefficientBuckets[$key]['students_count']++;
                $missingCoefficientBuckets[$key]['students'][] = $this->studentPayload($student);
            }

            if (! $preparation->ready) {
                // Le code encode la sévérité : `coefficients_missing` est hard (la
                // génération lèverait une RuntimeException) et figure dans HARD_BLOCK_CODES ;
                // `incomplete_academic_data` (aucune note) est soft, donc overridable par motif.
                $isHard = $missingCoefficients !== [];
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => $isHard ? 'coefficients_missing' : 'incomplete_academic_data',
                    'message' => $isHard
                        ? 'Coefficients manquants : complétez la configuration du bulletin.'
                        : 'Aucune note exploitable pour cette période.',
                    'preparation' => $preparation->toArray(),
                    'missing_coefficients' => $missingCoefficients,
                    'configuration_url' => $configurationUrl,
                ];
                continue;
            }

            $generatableCount++;
            $existingEmptyCount += $videAReprendre ? 1 : 0;
        }

        // Un seul compteur est tenu a la main, celui des bulletins vides qui
        // seront effectivement repris. Les verrouilles se lisent dans `skipped`,
        // qui les porte deja : deux comptabilites de la meme verite derivent.
        $verrouillesVides = collect($skipped)->where('code', self::ECART_VIDE_VERROUILLE)->count();

        $blockingErrors = $this->deduplicateStudentBlocks($blockingErrors);

        // Les etudiants qu'aucun blocage individuel n'ecarte. Le front decoupe
        // la classe sur cette liste : lui donner la cohorte entiere faisait
        // partir des tranches composees uniquement d'etudiants que le serveur
        // refuse, qui repondaient 422 et arretaient la boucle.
        //
        // Derive de ce que la boucle a deja produit, sans accumulateur : tout
        // etudiant non traite est pousse soit dans `skipped`, soit dans
        // `blockingErrors`. Un compteur a la main aurait redit la regle une
        // troisieme fois, en creux, dans les branches qui n'ajoutent rien.
        // La severite vient de HARD_BLOCK_CODES, seule table qui la definit :
        // un blocage souple reste envoyable, puisque le motif le leve.
        $horsJeu = collect($skipped)
            ->concat(collect($blockingErrors)->whereIn('code', self::HARD_BLOCK_CODES))
            ->pluck('student_id')
            ->filter() // le blocage « professeurs » vise la classe, pas un etudiant
            ->map(static fn ($id) => (int) $id)
            ->all();

        $aTraiter = $students->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->diff($horsJeu)
            ->values()
            ->all();

        $canOverrideIncomplete = (bool) ($actor?->can('bulletins.generate_incomplete') ?? false);
        $hasHardBlocks = collect($blockingErrors)->contains(fn ($b) => in_array($b['code'] ?? '', self::HARD_BLOCK_CODES, true));
        $status = $this->resolveStatus($students->count(), $blockingErrors, $hasHardBlocks, $generatableCount, $canOverrideIncomplete);

        return [
            'status' => $status,
            'ok' => $status === 'ready',
            'can_generate' => $status === 'ready',
            'can_generate_incomplete' => $canOverrideIncomplete,
            'requires_incomplete_reason' => $status === 'needs_reason',
            'has_hard_blocks' => $hasHardBlocks,
            'nothing_to_generate' => $status === 'nothing_to_generate',
            'classe' => [
                'id' => $classe->id,
                'name' => $classe->name,
            ],
            'annee_universitaire_id' => $academicYearId,
            'periode' => $period,
            'students_count' => $students->count(),
            'generatable_count' => $generatableCount,
            'student_ids' => $aTraiter,
            'existing_count' => collect($skipped)
                ->whereIn('code', [self::ECART_DEJA_GENERE, self::ECART_VIDE_VERROUILLE])
                ->count(),
            'existing_empty_count' => $existingEmptyCount,
            'existing_empty_locked_count' => $verrouillesVides,
            'recalculer' => $recalculate,
            'skipped' => $skipped,
            'blocking_errors' => $blockingErrors,
            'missing_coefficients' => array_values($missingCoefficientBuckets),
            'missing_professeurs' => $missingProfesseurs,
            'moyennes_sans_note' => $this->moyennesSansNote($classe->id, $academicYearId, $period),
            'configuration_url' => $configurationUrl,
            'message' => $this->preflightMessage($status, $verrouillesVides, $hasHardBlocks, $classe),
        ];
    }

    /**
     * Statut unique et faisant autorité du pré-contrôle. L'UI et les messages
     * dérivent de cette valeur plutôt que de recombiner plusieurs booléens.
     */
    private function resolveStatus(
        int $studentsCount,
        array $blockingErrors,
        bool $hasHardBlocks,
        int $generatableCount,
        bool $canOverrideIncomplete,
    ): string {
        if ($studentsCount === 0) {
            return 'no_students';
        }

        if ($blockingErrors !== []) {
            // Blocages uniquement `soft` + droit d'override → un motif débloque.
            // Sinon 'blocked' : soit des blocages hard, soit soft mais sans le droit d'override.
            return (! $hasHardBlocks && $canOverrideIncomplete) ? 'needs_reason' : 'blocked';
        }

        if ($generatableCount === 0) {
            return 'nothing_to_generate';
        }

        return 'ready';
    }

    /** Genere puis reclasse la classe une fois, si un bulletin a ete ecrit. */
    public function generate(
        ESBTPClasse $classe,
        int $academicYearId,
        string $period,
        ?User $actor,
        bool $recalculate = false,
        ?string $incompleteReason = null,
        ?array $studentIds = null,
    ): BulkBulletinGenerationResult {
        $resultat = $this->genererSansClasser($classe, $academicYearId, $period, $actor, $recalculate, $incompleteReason, $studentIds);

        if ($resultat->hasWrites()) {
            $this->reclasserLaClasse($classe->id, $academicYearId, $this->bulletinService->normalizePeriode($period));
        }

        return $resultat;
    }

    /**
     * Genere sans reclasser la classe. Pour une generation par tranches : le
     * moteur des taches reclasse une seule fois, a la conclusion
     * (reclasserLaClasse()).
     */
    public function genererSansClasser(
        ESBTPClasse $classe,
        int $academicYearId,
        string $period,
        ?User $actor,
        bool $recalculate = false,
        ?string $incompleteReason = null,
        ?array $studentIds = null,
    ): BulkBulletinGenerationResult {
        $period = $this->bulletinService->normalizePeriode($period);
        $preflight = $this->preflight($classe, $academicYearId, $period, $actor, $recalculate, $studentIds);
        $classConfigurationBlocks = collect($preflight['blocking_errors'] ?? [])
            ->whereIn('code', ['professeurs_missing'])
            ->values()
            ->all();

        if ($classConfigurationBlocks !== []) {
            return new BulkBulletinGenerationResult(
                created: 0,
                regenerated: 0,
                skipped: $preflight['skipped'] ?? [],
                blockingErrors: $classConfigurationBlocks,
                errors: [],
                preflight: $preflight,
            );
        }

        $students = $this->activeStudentsForClass($classe->id, $academicYearId, $period);

        // Traitement par lots : l'hebergement coupe a 30 secondes. Restreindre
        // le lot permet de tenir dans le budget et de reprendre la ou on s'est
        // arrete. Le reclassement porte toujours sur la cohorte entiere ; par
        // tranches, le moteur des taches le fait une fois, a la conclusion.
        $totalStudents = $students->count();
        if ($studentIds !== null) {
            $wanted = array_map('intval', $studentIds);
            $students = $students->filter(
                static fn ($student) => in_array((int) $student->id, $wanted, true)
            )->values();
        }

        // Chaque bulletin genere ne reclasse plus la classe : sinon la classe
        // entiere etait reecrite a chaque eleve (≈ N²/2 sauvegardes et autant
        // de lignes d'audit). On reclasse une fois, dans generate(), ou a la fin
        // de la tache quand la generation avance par tranches.
        [$created, $regenerated, $skipped, $blockingErrors, $errors] = $this->bulletinService->sansReclasserLaClasse(
            fn (): array => $this->genererChaqueEleve($students, $classe, $academicYearId, $period, $actor, $recalculate, $incompleteReason)
        );

        return new BulkBulletinGenerationResult(
            created: $created,
            regenerated: $regenerated,
            skipped: $skipped,
            blockingErrors: $this->deduplicateStudentBlocks($blockingErrors),
            errors: $errors,
            preflight: $preflight,
        );
    }

    /**
     * La boucle de generation, eleve par eleve, sans reclassement.
     *
     * @return array{0: int, 1: int, 2: array, 3: array, 4: array} crees, regeneres, ecartes, blocages, erreurs
     */
    private function genererChaqueEleve(
        Collection $students,
        ESBTPClasse $classe,
        int $academicYearId,
        string $period,
        ?User $actor,
        bool $recalculate,
        ?string $incompleteReason,
    ): array {
        $created = 0;
        $regenerated = 0;
        $skipped = [];
        $blockingErrors = [];
        $errors = [];

        foreach ($students as $student) {
            $existing = $this->findBulletin((int) $student->id, $classe->id, $academicYearId, $period);

            if ($ecart = $this->ecartPourBulletinExistant($existing, $recalculate)) {
                $skipped[] = $this->studentPayload($student) + $ecart + ['bulletin_id' => $existing->id];
                continue;
            }

            if ($existing && $this->isProtected($existing)) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => 'bulletin_locked',
                    'message' => 'Bulletin publie ou signe : le recalcul est bloque.',
                    'bulletin_id' => $existing->id,
                ];
                continue;
            }

            try {
                $this->readiness->assertReady(
                    'BTS',
                    (int) $student->id,
                    $classe->id,
                    $academicYearId,
                    $period,
                    $actor,
                    $incompleteReason
                );

                $wasCreated = false;

                DB::transaction(function () use ($student, $classe, $academicYearId, $period, $actor, &$wasCreated): void {
                    ESBTPEtudiant::whereKey($student->id)->lockForUpdate()->firstOrFail(['id']);
                    $bulletin = $this->findBulletin((int) $student->id, $classe->id, $academicYearId, $period);

                    if (! $bulletin) {
                        $bulletin = new ESBTPBulletin;
                        $bulletin->etudiant_id = (int) $student->id;
                        $bulletin->classe_id = $classe->id;
                        $bulletin->annee_universitaire_id = $academicYearId;
                        $bulletin->periode = $period;
                        $bulletin->appreciation_generale = null;
                        $bulletin->decision_conseil = null;
                        $bulletin->user_id = $actor?->id;
                        $wasCreated = true;
                    }

                    $this->syncBulletinConfiguration($bulletin, $classe->id, $academicYearId, $period);
                    $bulletin->save();

                    $this->bulletinService->genererDonneesBulletin(
                        (int) $student->id,
                        $classe->id,
                        $academicYearId,
                        $period
                    );
                });

                if ($wasCreated) {
                    $created++;
                } else {
                    $regenerated++;
                }
            } catch (AcademicPilotageException $e) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => $e->errorCode,
                    'message' => $e->getMessage(),
                    'details' => $e->details,
                ];
                Log::warning('Generation bulletin BTS bloquee.', [
                    'student_id' => (int) $student->id,
                    'class_id' => $classe->id,
                    'academic_year_id' => $academicYearId,
                    'period' => $period,
                    'error' => $e->errorCode,
                    'details' => $e->details,
                ]);
            } catch (BulletinConfigurationException $e) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => 'missing_subject_configuration',
                    'message' => $e->getMessage(),
                    'details' => $e->getContext(),
                ];
            } catch (\RuntimeException $e) {
                $blockingErrors[] = $this->studentPayload($student) + [
                    'code' => str_contains($e->getMessage(), 'Coefficient manquant') ? 'coefficients_missing' : 'generation_blocked',
                    'message' => $e->getMessage(),
                ];
            } catch (\Throwable $e) {
                $errors[] = $this->studentPayload($student) + [
                    'code' => 'generation_failed',
                    'message' => $e->getMessage(),
                ];
                Log::error('Erreur generation bulletin BTS.', [
                    'student_id' => (int) $student->id,
                    'class_id' => $classe->id,
                    'academic_year_id' => $academicYearId,
                    'period' => $period,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
            }
        }

        return [$created, $regenerated, $skipped, $blockingErrors, $errors];
    }

    /**
     * Le classement de la classe, une fois toutes les moyennes posees.
     *
     * Appele par {@see generate()} en fin de lot, ou par le moteur des taches
     * quand la generation avance par tranches (genererSansClasser()).
     */
    public function reclasserLaClasse(int $classeId, int $academicYearId, string $period): void
    {
        $this->bulletinService->calculerRangsPourClasse($classeId, $academicYearId, $period);
    }

    /**
     * Etudiants dont le bulletin de CE semestre appartient a CETTE classe.
     *
     * La selection passe par la cohorte de phases et non par l'inscription
     * courante. Un etudiant de BTS suit le tronc commun au semestre 1 puis sa
     * specialite au semestre 2, avec une seule inscription, deplacee vers la
     * nouvelle classe. Chercher par `inscriptions.classe_id` revenait donc a
     * chercher les eleves du semestre 1 dans une classe qu'ils ont quittee :
     * la generation repondait « rien a generer » et les bulletins de tronc
     * commun restaient sans valeurs figees.
     *
     * Constate sur esbtp-yakro : TRONC COMMUN K comptait 3 inscrits courants
     * pour une cohorte de 70 au semestre 1.
     */
    private function activeStudentsForClass(int $classeId, int $academicYearId, string $period): Collection
    {
        $etudiantIds = $this->cohortCounter->etudiantIdsPourPeriode($classeId, $academicYearId, $period);

        if ($etudiantIds === []) {
            return collect();
        }

        return ESBTPInscription::query()
            ->with(['etudiant:id,nom,prenoms,matricule'])
            ->whereIn('etudiant_id', $etudiantIds)
            ->where('annee_universitaire_id', $academicYearId)
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->get()
            ->pluck('etudiant')
            ->filter()
            ->unique('id')
            ->sortBy([
                ['nom', 'asc'],
                ['prenoms', 'asc'],
            ])
            ->values();
    }

    /**
     * Le sort d'un bulletin qui existe deja, decide en un seul endroit.
     *
     * Un bulletin SANS MOYENNE n'est pas un travail fait : il est a refaire,
     * que le recalcul soit demande ou non. Le traiter comme « deja genere »
     * laissait des classes entieres avec soixante-dix bulletins vides et un
     * ecran qui annoncait « rien a generer ».
     *
     * Un bulletin publie ou signe reste intouchable, meme vide : on l'ecarte
     * sans bloquer le reste de la classe. Le pre-controle et la generation
     * lisent cette meme methode : quand ils portaient chacun leur version de
     * la regle, une tranche composee uniquement de vides-verrouilles renvoyait
     * 422, la boucle du front s'arretait, et les tranches suivantes ne
     * partaient jamais, a chaque relance.
     *
     * @return array{code: string, message: string}|null null = a (re)faire
     */
    private function ecartPourBulletinExistant(?ESBTPBulletin $bulletin, bool $recalculate): ?array
    {
        if (! $bulletin || $recalculate) {
            return null;
        }

        if ($bulletin->moyenne_generale !== null) {
            return [
                'code' => self::ECART_DEJA_GENERE,
                'message' => 'Bulletin déjà généré pour cette période.',
            ];
        }

        if (! $this->isProtected($bulletin)) {
            return null;
        }

        return [
            'code' => self::ECART_VIDE_VERROUILLE,
            'message' => 'Bulletin publié ou signé mais sans moyenne : déverrouillez-le pour le régénérer.',
        ];
    }

    /**
     * Moyennes enregistrees pour cette periode alors que la matiere n'y a plus
     * aucune note, regroupees par matiere.
     *
     * Une evaluation deplacee d'un semestre a l'autre laisse sa ligne derriere
     * elle : la generation la reecrit sans jamais l'effacer, et la moyenne
     * continue de s'afficher sur le bulletin. On ne supprime rien ici -- une
     * moyenne saisie a la main pour une matiere jamais evaluee ressemble
     * exactement a une ligne perimee. C'est a l'ecole de reconnaitre la
     * sienne, matiere par matiere, d'ou le regroupement.
     *
     * @return array<int, array{matiere_id: int, matiere: string, etudiants: int}>
     */
    private function moyennesSansNote(int $classeId, int $academicYearId, string $period): array
    {
        // Par le scope du modele, jamais en SQL brut : le brut ignorait
        // `deleted_at` et `archived_at`, et une ligne deja supprimee restait
        // comptee -- l'ecran redemandait sans fin la meme suppression.
        $lignes = \App\Models\ESBTPResultat::query()
            ->sansNoteSurLaPeriode($classeId, $academicYearId, $this->bulletinService->periodeAliases($period))
            ->groupBy('matiere_id')
            ->selectRaw('matiere_id, COUNT(*) as etudiants')
            ->get();

        if ($lignes->isEmpty()) {
            return [];
        }

        $noms = ESBTPMatiere::withTrashed()
            ->whereIn('id', $lignes->pluck('matiere_id'))
            ->pluck('name', 'id');

        return $lignes
            ->map(fn ($l) => [
                'matiere_id' => (int) $l->matiere_id,
                'matiere' => $noms[$l->matiere_id] ?? 'Matiere #'.$l->matiere_id,
                'etudiants' => (int) $l->etudiants,
            ])
            ->sortByDesc('etudiants')
            ->values()
            ->all();
    }

    private function bulletinsDeLaPeriode(int $classeId, int $academicYearId, string $period): Builder
    {
        return ESBTPBulletin::query()
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $academicYearId)
            ->whereIn('periode', $this->bulletinService->periodeAliases($period));
    }

    private function findBulletin(int $studentId, int $classeId, int $academicYearId, string $period): ?ESBTPBulletin
    {
        return $this->bulletinsDeLaPeriode($classeId, $academicYearId, $period)
            ->where('etudiant_id', $studentId)
            ->latest('updated_at')
            ->first();
    }

    /**
     * Lecture groupée réservée au pré-contrôle : seules les colonnes de
     * décision sont nécessaires. La génération garde ses lectures fraîches.
     * Si deux variantes de période ont exactement la même date,
     * on conserve la lecture unitaire historique pour ce cas ambigu.
     */
    private function bulletinsPourPrecontrole(array $ids, int $classeId, int $academicYearId, string $period): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return $this->bulletinsDeLaPeriode($classeId, $academicYearId, $period)
            ->whereIn('etudiant_id', $ids)
            ->latest('updated_at')
            ->get(['id', 'etudiant_id', 'updated_at', 'moyenne_generale', 'is_published',
                'signature_responsable', 'signature_directeur', 'signature_parent'])
            ->groupBy('etudiant_id')
            ->map(function (Collection $groupe, $id) use ($classeId, $academicYearId, $period) {
                $premier = $groupe->first();
                $second = $groupe->get(1);
                if ($second !== null && $premier->getRawOriginal('updated_at') === $second->getRawOriginal('updated_at')) {
                    return $this->findBulletin((int) $id, $classeId, $academicYearId, $period);
                }

                return $premier;
            });
    }

    private function isProtected(ESBTPBulletin $bulletin): bool
    {
        return (bool) $bulletin->is_published
            || (bool) $bulletin->signature_responsable
            || (bool) $bulletin->signature_directeur
            || (bool) $bulletin->signature_parent;
    }

    private function syncBulletinConfiguration(ESBTPBulletin $bulletin, int $classeId, int $academicYearId, string $period): void
    {
        $config = $this->configMatieresPayload($classeId, $academicYearId, $period);

        if ($config === ['generales' => [], 'techniques' => []]) {
            throw new BulletinConfigurationException(
                'La configuration des matières du bulletin est manquante.',
                [
                    'classe_id' => $classeId,
                    'annee_universitaire_id' => $academicYearId,
                    'periode' => $period,
                    'configuration_url' => $this->configurationUrl($classeId, $academicYearId, $period),
                ]
            );
        }

        $currentConfig = $this->decodeJsonToArray($bulletin->config_matieres);
        if (empty($currentConfig['generales']) && empty($currentConfig['techniques'])) {
            $bulletin->config_matieres = $config;
        }

        if (trim((string) $bulletin->professeurs) === '') {
            $bulletin->professeurs = json_encode($this->professeursTemplate($classeId, $academicYearId, $period));
        }
    }

    private function hasSubjectConfiguration(int $classeId, int $academicYearId, string $period): bool
    {
        return $this->configMatieresPayload($classeId, $academicYearId, $period) !== ['generales' => [], 'techniques' => []];
    }

    private function configMatieresPayload(int $classeId, int $academicYearId, string $period): array
    {
        return $this->bulletinService->configMatieresPayloadForBulletin($classeId, $academicYearId, $period);
    }

    private function configPeriods(string $period): array
    {
        $period = $this->bulletinService->normalizePeriode($period);

        return $period === 'annuel' ? ['semestre1', 'semestre2'] : [$period];
    }

    private function professeursTemplate(int $classeId, int $academicYearId, string $period): array
    {
        foreach ($this->configPeriods($period) as $targetPeriod) {
            $raw = SettingsHelper::get($this->professeursTemplateKey($classeId, $academicYearId, $targetPeriod), null);
            $template = is_string($raw) ? $this->decodeJsonToArray($raw) : (array) $raw;
            $template = array_filter($template, fn ($value) => trim((string) $value) !== '');

            if ($template !== []) {
                return $template;
            }
        }

        $template = ESBTPBulletin::where('classe_id', $classeId)
            ->where('annee_universitaire_id', $academicYearId)
            ->whereIn('periode', $this->bulletinService->periodeAliases($period))
            ->whereNotNull('professeurs')
            ->where('professeurs', '!=', '')
            ->where('professeurs', '!=', '{}')
            ->latest('updated_at')
            ->value('professeurs');

        return $this->decodeJsonToArray($template);
    }

    private function professeursTemplateKey(int $classeId, int $academicYearId, string $period): string
    {
        return "bulletin_professeurs_template.{$classeId}.{$academicYearId}.{$period}";
    }

    private function missingProfesseurRows(int $classeId, int $academicYearId, string $period): array
    {
        // Seules les matières réellement retenues au bulletin (générales/techniques)
        // exigent un professeur ; celles marquées « Ignorer » (type none) sont exclues.
        $payload = $this->configMatieresPayload($classeId, $academicYearId, $period);
        $subjectIds = collect(array_merge($payload['generales'], $payload['techniques']))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($subjectIds->isEmpty()) {
            return [];
        }

        // On n'exige un professeur que pour les matieres reellement notees sur
        // ce semestre dans cette classe. Le bulletin construit sa liste a partir
        // des notes : une matiere configuree mais jamais evaluee n'y figurera
        // pas, et bloquer la generation pour elle n'a aucun sens. C'est ce qui
        // faisait echouer le pre-controle sur des matieres de l'autre semestre,
        // et jusqu'a des identifiants sans matiere correspondante.
        $noteesIds = $this->matieresNoteesIds($classeId, $academicYearId, $period);
        $subjectIds = $subjectIds->intersect($noteesIds)->values();

        if ($subjectIds->isEmpty()) {
            return [];
        }

        $professeurs = $this->professeursTemplate($classeId, $academicYearId, $period);
        $missingIds = $subjectIds
            ->filter(fn (int $id) => trim((string) ($professeurs[$id] ?? $professeurs[(string) $id] ?? '')) === '')
            ->values();

        if ($missingIds->isEmpty()) {
            return [];
        }

        // withTrashed : une matiere en corbeille garde ses notes et ses resultats
        // manuels. Sans elle, le libelle retombait sur « Matiere #56 », introuvable
        // pour qui doit corriger. Un identifiant nu ne doit jamais atteindre un ecran.
        $names = ESBTPMatiere::withTrashed()->whereIn('id', $missingIds)->pluck('name', 'id');

        return $missingIds
            ->map(fn (int $id) => [
                'matiere_id' => $id,
                'matiere' => $names[$id] ?? "Matiere #{$id}",
            ])
            ->all();
    }

    /**
     * Matieres qui portent au moins une note sur ce semestre dans cette classe.
     *
     * Meme source que le bulletin lui-meme, qui construit sa liste de matieres
     * a partir des notes et non de la configuration. Les evaluations annulees
     * sont exclues, et les alias de periode heritees prises en compte.
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function matieresNoteesIds(int $classeId, int $academicYearId, string $period): Collection
    {
        return ESBTPEvaluation::query()
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $academicYearId)
            ->where('status', '!=', 'cancelled')
            ->whereIn('periode', ESBTPEvaluation::aliasDePeriode($period))
            ->whereHas('notes')
            // Une matiere supprimee garde ses evaluations et ses notes, mais le
            // bulletin l'ignore : il construit sa liste depuis la relation, qui
            // ne rend rien pour une matiere en corbeille. Exiger un professeur
            // pour elle bloquait la classe sur « Matiere #56 », un libelle que
            // personne ne peut retrouver et une case que rien ne permet de
            // remplir. La relation exclut la corbeille : le blocage disparait.
            ->whereHas('matiere')
            ->distinct()
            ->pluck('matiere_id')
            ->map(static fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();
    }

    private function missingCoefficientRows(BulletinPreparationResult $preparation): array
    {
        $missingItems = $preparation->evidence['missing_configuration'] ?? [];
        $ids = collect($missingItems)
            ->map(fn ($item) => preg_match('/coefficient:matiere:(\d+)/', (string) $item, $matches) ? (int) $matches[1] : null)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return [];
        }

        // withTrashed : une matiere en corbeille garde ses notes et ses resultats
        // manuels. Sans elle, le libelle retombait sur « Matiere #56 », introuvable
        // pour qui doit corriger. Un identifiant nu ne doit jamais atteindre un ecran.
        $names = ESBTPMatiere::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');

        return $ids
            ->map(fn (int $id) => [
                'matiere_id' => $id,
                'matiere' => $names[$id] ?? "Matiere #{$id}",
            ])
            ->values()
            ->all();
    }

    private function deduplicateStudentBlocks(array $blocks): array
    {
        $seen = [];
        $deduped = [];

        foreach ($blocks as $block) {
            $key = ($block['student_id'] ?? 'na').'|'.($block['code'] ?? 'na');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $deduped[] = $block;
        }

        return $deduped;
    }

    private function preflightMessage(string $status, int $verrouillesVides, bool $hasHardBlocks, ?ESBTPClasse $classe = null): string
    {
        return match ($status) {
            'no_students' => $this->noStudentsMessage($classe),
            // Conseiller « Recalculer » a une classe entierement verrouillee
            // enverrait l'utilisateur dans le mur : le recalcul y produit des
            // blocages durs. Le seul geste utile est de deverrouiller.
            'nothing_to_generate' => $verrouillesVides > 0
                ? 'Aucun bulletin ne peut être repris : '.$verrouillesVides.' bulletin(s) sans moyenne sont publiés ou signés. Déverrouillez-les avant de relancer.'
                : 'Tous les bulletins existent déjà pour cette période : cochez « Recalculer » pour les mettre à jour.',
            'needs_reason' => 'Données académiques incomplètes : renseignez un motif (8 caractères minimum) pour générer des bulletins incomplets.',
            'blocked' => $hasHardBlocks
                ? 'Pré-contrôle bloqué : complétez les matières, coefficients et professeurs requis avant de générer.'
                : 'Pré-contrôle bloqué : données académiques incomplètes, et vous n\'avez pas le droit de générer un bulletin incomplet.',
            'ready' => 'Pré-contrôle validé : la génération peut être lancée.',
            default => 'Pré-contrôle indisponible.',
        };
    }

    private function noStudentsMessage(?ESBTPClasse $classe): string
    {
        // Une classe de tronc commun vide n'est pas une anomalie : ses etudiants ont ete
        // orientes en specialite. La generation annuelle (S1 TC + S2 specialite) se lance
        // depuis la classe de specialite, ou le S1 du tronc commun est agrege automatiquement.
        if ($classe?->filiere?->isTroncCommun()) {
            return 'Aucun étudiant actif dans cette classe de tronc commun : ils ont été orientés en spécialité. '
                .'Générez les bulletins depuis chaque classe de spécialité (le semestre 1 du tronc commun y est agrégé automatiquement).';
        }

        return 'Aucun étudiant actif et validé dans cette classe pour cette année.';
    }

    private function configurationUrl(int $classeId, int $academicYearId, string $period): string
    {
        $params = [
            'classe_id' => $classeId,
            'periode' => $period,
            'annee_universitaire_id' => $academicYearId,
        ];

        $sampleStudentId = ESBTPInscription::query()
            ->where('classe_id', $classeId)
            ->where('annee_universitaire_id', $academicYearId)
            ->where('status', 'active')
            ->where('workflow_step', 'etudiant_cree')
            ->orderBy('date_inscription')
            ->orderBy('id')
            ->value('etudiant_id');

        if ($sampleStudentId) {
            $params['bulletin'] = (int) $sampleStudentId;
            $params['etudiant_id'] = (int) $sampleStudentId;
        }

        return route('esbtp.bulletins.config-matieres', $params);
    }

    private function studentPayload(object $student): array
    {
        return [
            'student_id' => (int) $student->id,
            'student' => trim(($student->nom ?? '').' '.($student->prenoms ?? '')),
            'matricule' => $student->matricule,
        ];
    }

    private function decodeJsonToArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if ($value === null || $value === '') {
            return [];
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
