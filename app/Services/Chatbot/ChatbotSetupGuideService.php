<?php

namespace App\Services\Chatbot;

use App\Models;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

class ChatbotSetupGuideService
{
    public function buildGuide(User $user, ?string $scope = null): array
    {
        $scope = $scope ?: 'global';

        // Les modèles appliquent leurs filtres de suppression logique.
        // Seule l'ancienne table des disponibilités peut encore manquer.
        $currentYearId = Models\ESBTPAnneeUniversitaire::current()->where('is_active', true)->value('id');
        $annee = fn ($query) => $query->where('annee_universitaire_id', $currentYearId);
        $stats = [
            'annee_universitaire' => $currentYearId !== null,
            'filieres' => Models\ESBTPFiliere::where('is_active', true)->exists(),
            'niveaux' => Models\ESBTPNiveauEtude::where('is_active', true)->exists(),
            'classes' => $this->hasClasses(),
            'matieres' => Models\ESBTPMatiere::query()->exists(),
            'enseignants' => DB::table('esbtp_teachers')->whereNull('deleted_at')->exists(),
            'disponibilites' => $this->hasAvailabilities(),
            'planning_general' => $currentYearId && $annee(Models\ESBTPPlanificationAcademique::query())->exists(),
            'emploi_temps' => $currentYearId && $annee(Models\ESBTPEmploiTemps::query())->exists(),
            'frais_categories' => Models\ESBTPFraisCategory::where('is_mandatory', true)->exists(),
            'frais_mandatory_configs' => Models\ESBTPFraisConfiguration::whereHas('fraisCategory', fn ($q) => $q->where('is_mandatory', true))->exists(),
            'frais_optional_options' => Models\ESBTPFraisOption::whereHas('fraisCategory', fn ($q) => $q->where('is_mandatory', false))->exists(),
            'inscriptions' => $currentYearId && $annee(Models\ESBTPInscription::query())
                ->whereNotIn('status', Models\ESBTPInscription::STATUTS_ANNULES)->exists(),
            'paiements' => $currentYearId && Models\ESBTPPaiement::whereHas('inscription', $annee)->exists(),
            'evaluations' => $currentYearId && $annee(Models\ESBTPEvaluation::query())->exists(),
            'notes' => Models\ESBTPNote::query()->exists(),
            'absences' => Models\ESBTPAttendance::query()->exists(),
            'bulletins' => Models\ESBTPBulletin::query()->exists(),
        ];

        $sections = [];

        if (in_array($scope, ['global', 'academique'], true)) {
            $sections[] = $this->buildAcademicSection($stats);
        }

        if (in_array($scope, ['global', 'financier'], true)) {
            $sections[] = $this->buildFinanceSection($stats);
        }

        if (in_array($scope, ['global', 'pedagogie'], true)) {
            $sections[] = $this->buildPedagogySection($stats);
        }

        $summary = $this->buildSummary($sections);

        return [
            'title' => 'Guide de mise en route KLASSCI',
            'summary' => $summary,
            'sections' => $sections,
        ];
    }

    public function buildGuidePreview(User $user, ?string $scope = null, int $stepLimit = 3): array
    {
        $guide = $this->buildGuide($user, $scope);

        $sections = $this->filterSectionsByScope($guide['sections'], $scope);
        $section = $this->selectActiveSection($sections);

        if (!$section) {
            return $guide;
        }

        $section['steps'] = $this->limitSteps($section['steps'], $stepLimit);

        return [
            'title' => $guide['title'],
            'summary' => $guide['summary'],
            'sections' => [$section],
            'is_preview' => true,
            'full_available' => true,
        ];
    }

    public function getStepContext(User $user, string $scope, string $stepId): array
    {
        $guide = $this->buildGuide($user);
        $sections = $this->filterSectionsByScope($guide['sections'], $scope);

        foreach ($sections as $section) {
            foreach ($section['steps'] as $step) {
                if ($step['id'] === $stepId) {
                    $missing = $this->missingPrerequisites(array_merge(...array_column($guide['sections'], 'steps')), $step);

                    return [
                        'step' => $step,
                        'missing_prerequisites' => $missing,
                        'missing_prerequisite_ids' => array_values(array_map(fn ($item) => $item['id'], $missing)),
                        'missing_prerequisite_titles' => array_values(array_map(fn ($item) => $item['title'], $missing)),
                        'section' => $section['title'] ?? null,
                        'deep_link' => $step['deep_link'] ?? null,
                    ];
                }
            }
        }

        return [
            'step' => null,
            'missing_prerequisites' => [],
            'missing_prerequisite_ids' => [],
            'missing_prerequisite_titles' => [],
            'section' => null,
            'deep_link' => null,
        ];
    }

    public function buildMissingStepsPreview(User $user, string $scope, array $missingIds, int $limit = 3): ?array
    {
        if (empty($missingIds)) {
            return null;
        }

        // Les prérequis peuvent appartenir à une autre phase (classe avant inscription).
        $guide = $this->buildGuide($user);
        $steps = array_merge(...array_column($guide['sections'], 'steps'));
        $filtered = array_values(array_filter($steps, fn ($step) => ! $step['done'] && in_array($step['id'], $missingIds, true)));

        return $filtered === [] ? null : [
            'title' => 'Étapes à faire avant',
            'summary' => sprintf('%d étape(s) à compléter', count($filtered)),
            'sections' => [['title' => 'Prérequis', 'steps' => array_slice($filtered, 0, $limit)]],
            'is_preview' => true,
            'full_available' => true,
        ];
    }

    protected function buildAcademicSection(array $stats): array
    {
        $emploiTempsDescription = 'Créer les emplois du temps à partir du planning.';
        if (empty($stats['inscriptions'])) {
            $emploiTempsDescription .= ' Tu peux le faire meme sans inscriptions; si une classe n\'a pas d\'etudiants inscrits (annee courante), c\'est normal.';
        }

        $steps = [
            $this->step('annee_universitaire', 'Définir l\'année universitaire',
                'Créer ou choisir l’année universitaire active et la définir comme année courante.',
                $stats['annee_universitaire'], $this->routeUrl('esbtp.annees-universitaires.index')),
            $this->step('filieres', 'Créer les filières',
                'Préparer une filière BTS ou la structure LMD de la mention.',
                $stats['filieres'], $this->routeUrl('esbtp.filieres.index'), ['annee_universitaire']),
            $this->step('niveaux', 'Créer les niveaux',
                'Définir Première/Deuxième Année, L3, etc.',
                $stats['niveaux'], $this->routeUrl('esbtp.niveaux-etudes.index'), ['filieres']),
            $this->step('classes', 'Créer les classes',
                'Choisir le niveau, la filière BTS ou la mention LMD et la capacité.',
                $stats['classes'], $this->routeUrl('esbtp.classes.index'), ['annee_universitaire', 'filieres', 'niveaux']),
            $this->step('matieres', 'Créer les matières',
                'Définir les matières par combinaison filière + niveau.',
                $stats['matieres'], $this->routeUrl('esbtp.matieres.index'), ['classes']),
            $this->step('enseignants', 'Créer les enseignants',
                'Ajouter les enseignants et leurs spécialités.',
                $stats['enseignants'], $this->routeUrl('esbtp.enseignants.index'), ['matieres']),
            $this->step('disponibilites', 'Renseigner les disponibilités',
                'Définir les créneaux disponibles pour chaque enseignant.',
                $stats['disponibilites'], $this->routeUrl('esbtp.enseignants.index'), ['enseignants']),
            $this->step('planning_general', 'Configurer le planning général',
                'Configurer volumes horaires et assigner les enseignants.',
                $stats['planning_general'], $this->routeUrl('esbtp.planning-general.index'), ['disponibilites']),
            $this->step('emploi_temps', 'Générer l\'emploi du temps',
                $emploiTempsDescription,
                $stats['emploi_temps'], $this->routeUrl('esbtp.emploi-temps.index'), ['planning_general']),
        ];

        return $this->finalizeSection(
            'Phase 1 - Configuration académique',
            'Objectif : structurer l\'établissement jusqu\'à l\'emploi du temps.',
            $steps,
            $stats
        );
    }

    protected function buildFinanceSection(array $stats): array
    {
        $steps = [
            $this->step('inscriptions', 'Enregistrer une inscription',
                'Vérifier la classe, les places et les frais. Le dossier enregistré reste à valider.',
                $stats['inscriptions'], $this->routeUrl('esbtp.inscriptions.create'), ['annee_universitaire', 'classes']),
            $this->step('frais_categories', 'Créer les catégories de frais obligatoires',
                'Menu Comptabilité > Gestion des frais : créer au moins une catégorie obligatoire.',
                $stats['frais_categories'], $this->routeUrl('esbtp.frais.index'), ['annee_universitaire']),
            $this->step('frais_mandatory_configs', 'Configurer les frais obligatoires',
                'Dans Gestion des frais, cliquer sur Configuration par classe pour définir les montants.',
                $stats['frais_mandatory_configs'], $this->routeUrl('esbtp.frais.configure'), ['frais_categories', 'classes']),
            $this->step('frais_optional_options', 'Créer les options de frais',
                'Options/variants pour les catégories optionnelles.',
                $stats['frais_optional_options'], $this->routeUrl('esbtp.frais.optional-config'), ['frais_categories']),
            $this->step('paiements', 'Enregistrer les paiements',
                'Enregistrer les paiements après inscription.',
                $stats['paiements'], $this->routeUrl('esbtp.paiements.index'), ['inscriptions']),
        ];

        return $this->finalizeSection(
            'Phase 2 - Frais & inscriptions',
            'Objectif : préparer les frais puis inscrire les étudiants de l\'année en cours.',
            $steps,
            $stats
        );
    }

    protected function buildPedagogySection(array $stats): array
    {
        $steps = [
            $this->step('evaluations', 'Programmer les évaluations',
                'Créer les évaluations pour les classes inscrites.',
                $stats['evaluations'], $this->routeUrl('esbtp.evaluations.index'), ['inscriptions']),
            $this->step('notes', 'Saisir les notes',
                'Ajouter les notes après les évaluations.',
                $stats['notes'], $this->routeUrl('esbtp.notes.index'), ['evaluations']),
            $this->step('absences', 'Enregistrer les absences',
                'Noter les absences une fois les cours planifiés.',
                $stats['absences'], $this->routeUrl('esbtp.attendances.index'), ['emploi_temps', 'inscriptions']),
            $this->step('bulletins', 'Générer les bulletins',
                'Générer après notes et absences.',
                $stats['bulletins'], $this->routeUrl('esbtp.bulletins.index'), ['notes', 'absences']),
        ];

        return $this->finalizeSection(
            'Phase 3 - Évaluations & suivi',
            'Objectif : suivre les notes/absences une fois les inscriptions actives.',
            $steps,
            $stats
        );
    }

    protected function finalizeSection(string $title, string $description, array $steps, array $stats): array
    {
        $steps = $this->resolveStatuses($steps, $stats);

        $doneCount = count(array_filter($steps, fn ($step) => $step['status'] === 'done'));
        $totalCount = count($steps);

        return [
            'title' => $title,
            'description' => $description,
            'progress' => sprintf('%d/%d complétées', $doneCount, $totalCount),
            'steps' => $steps,
        ];
    }

    protected function resolveStatuses(array $steps, array $doneMap): array
    {
        $nextAssigned = false;

        return array_map(function ($step) use ($doneMap, &$nextAssigned) {
            if ($step['done']) {
                $step['status'] = 'done';
                return $step;
            }

            $requires = $step['requires'] ?? [];
            $canStart = true;
            foreach ($requires as $requiredId) {
                if (!($doneMap[$requiredId] ?? false)) {
                    $canStart = false;
                    break;
                }
            }

            if (!$canStart) {
                $step['status'] = 'blocked';
                return $step;
            }

            if (!$nextAssigned) {
                $step['status'] = 'next';
                $nextAssigned = true;
                return $step;
            }

            $step['status'] = 'todo';
            return $step;
        }, $steps);
    }

    protected function step(
        string $id,
        string $title,
        string $description,
        bool $done,
        ?string $deepLink,
        array $requires = []
    ): array {
        return [
            'id' => $id,
            'title' => $title,
            'description' => $description,
            'done' => $done,
            'status' => 'todo',
            'deep_link' => $deepLink,
            'action_label' => $deepLink ? 'Ouvrir' : null,
            'requires' => $requires,
        ];
    }

    protected function buildSummary(array $sections): string
    {
        $total = 0;
        $done = 0;

        foreach ($sections as $section) {
            foreach ($section['steps'] as $step) {
                $total += 1;
                if ($step['status'] === 'done') {
                    $done += 1;
                }
            }
        }

        if ($total === 0) {
            return 'Aucune étape disponible pour ce guide.';
        }

        return sprintf('%d/%d étapes complétées', $done, $total);
    }

    protected function filterSectionsByScope(array $sections, ?string $scope): array
    {
        if (!$scope || $scope === 'global') {
            return $sections;
        }

        $map = [
            'academique' => 'Phase 1',
            'financier' => 'Phase 2',
            'pedagogie' => 'Phase 3',
        ];

        $needle = $map[$scope] ?? null;
        if (!$needle) {
            return $sections;
        }

        return array_values(array_filter($sections, function ($section) use ($needle) {
            return isset($section['title']) && str_contains($section['title'], $needle);
        }));
    }

    protected function selectActiveSection(array $sections): ?array
    {
        foreach ($sections as $section) {
            foreach ($section['steps'] as $step) {
                if (in_array($step['status'], ['next', 'todo', 'blocked'], true)) {
                    return $section;
                }
            }
        }

        return $sections[0] ?? null;
    }

    protected function limitSteps(array $steps, int $limit): array
    {
        $priority = array_values(array_filter($steps, function ($step) {
            return in_array($step['status'], ['next', 'todo', 'blocked'], true);
        }));

        if (count($priority) === 0) {
            return array_slice($steps, 0, $limit);
        }

        return array_slice($priority, 0, $limit);
    }

    protected function missingPrerequisites(array $steps, array $targetStep): array
    {
        $stepMap = collect($steps)->keyBy('id');
        $missingIds = [];
        $visited = [];

        $collectMissing = function (string $stepId) use (&$collectMissing, $stepMap, &$missingIds, &$visited): void {
            if (isset($visited[$stepId])) {
                return;
            }
            $visited[$stepId] = true;

            $step = $stepMap->get($stepId);
            if (!$step || ($step['done'] ?? false)) {
                return;
            }

            $missingIds[$stepId] = true;

            foreach ($step['requires'] ?? [] as $requiredId) {
                $collectMissing($requiredId);
            }
        };

        foreach ($targetStep['requires'] ?? [] as $requiredId) {
            $collectMissing($requiredId);
        }

        $missing = [];
        foreach ($steps as $step) {
            if (!empty($missingIds[$step['id']])) {
                $missing[] = [
                    'id' => $step['id'],
                    'title' => $step['title'] ?? $step['id'],
                    'deep_link' => $step['deep_link'] ?? null,
                ];
            }
        }

        return $missing;
    }

    protected function routeUrl(string $routeName, array $parameters = []): ?string
    {
        if (! Route::has($routeName)) {
            return null;
        }

        return route($routeName, $parameters);
    }

    protected function hasClasses(): bool
    {
        // Une classe active est réutilisable d'une année à l'autre.
        return Models\ESBTPClasse::query()->where('is_active', true)
            ->where('places_totales', '>', 0)
            ->whereHas('filiere', fn ($q) => $q->where('is_active', true))
            ->whereHas('niveau', fn ($q) => $q->where('is_active', true))->exists();
    }

    protected function hasAvailabilities(): bool
    {
        if (Models\ESBTPTeacherAvailability::query()->exists()) {
            return true;
        }

        $legacy = 'esbtp_enseignant_disponibilites';
        if (! Schema::hasTable($legacy)) {
            return false;
        }

        return DB::table($legacy)->when(Schema::hasColumn($legacy, 'deleted_at'),
            fn ($query) => $query->whereNull('deleted_at'))->exists();
    }
}
