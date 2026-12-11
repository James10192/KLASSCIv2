<?php

namespace App\Http\Controllers;

use App\Domain\AcademicPilotage\Exceptions\AcademicPilotageException;
use App\Domain\AcademicPilotage\Services\BulletinGenerationReadinessService;
use App\Domain\AcademicPilotage\Services\LmdBulletinPreparationService;
use App\Domain\AcademicPilotage\Support\ConstatsRegroupes;
use App\Helpers\SettingsHelper;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDBulletin;
use App\Services\DocumentPrintGuard;
use App\Services\LMD\Exceptions\MaquetteSansCompositionException;
use App\Services\LMD\LmdCreditWalletService;
use App\Services\LMDBulletinService;
use App\Support\ListeInfinie;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdfDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Domain\AcademicPilotage\Services\AcademicReferenceApprovals;

class ESBTPLMDBulletinController extends Controller
{
    protected LMDBulletinService $service;

    public function __construct(
        LMDBulletinService $service,
        private readonly BulletinGenerationReadinessService $bulletinReadiness,
        private readonly LmdCreditWalletService $creditWallet,
    ) {
        $this->middleware(['auth']);
        $this->middleware('permission:module.lmd.access');
        $this->service = $service;
    }

    /**
     * Liste des bulletins LMD avec filtres.
     */
    public function index(Request $request)
    {
        $query = self::bulletinsFiltres($request)->with(['etudiant', 'classe', 'anneeUniversitaire']);

        // Base des indicateurs, prise AVANT la pagination : paginate() pose sa
        // limite et son decalage sur la requete elle-meme.
        $base = clone $query;

        $bulletins = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20)->withQueryString();

        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse($bulletins, fn ($b) => view('esbtp.lmd.bulletins._ligne', compact('b'))->render());
        }

        $classes = ESBTPClasse::where('systeme_academique', 'LMD')
            ->orderBy('name')
            ->get();

        $annees = ESBTPAnneeUniversitaire::orderByDesc('annee_debut')->get();

        $kpis = [
            'publies' => (clone $base)->where('is_published', true)->count(),
            'moyenne' => (clone $base)->avg('moyenne_generale'),
        ];

        return view('esbtp.lmd.bulletins.index', compact('bulletins', 'classes', 'annees', 'kpis'));
    }

    /** Requête canonique commune à la liste AJAX et à l'export groupé LMD. */
    public static function bulletinsFiltres(Request $request): Builder
    {
        $query = ESBTPLMDBulletin::query()
            ->whereHas('classe', fn ($q) => $q->where('systeme_academique', 'LMD'));

        if ($request->filled('classe_id')) {
            $query->where('classe_id', $request->classe_id);
        }

        if ($request->filled('annee_universitaire_id')) {
            $query->where('annee_universitaire_id', $request->annee_universitaire_id);
        }

        if ($request->filled('semestre')) {
            $query->where('semestre', $request->semestre);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('etudiant', function ($q) use ($search) {
                $q->where('matricule', 'like', "%{$search}%")
                    ->orWhere('nom', 'like', "%{$search}%")
                    ->orWhere('prenoms', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    /**
     * Formulaire de selection classe + semestre pour generation.
     */
    public function select(Request $request)
    {
        if ($request->boolean('references')) {
            return $this->referencesGeneration($request);
        }

        $classes = ESBTPClasse::where('systeme_academique', 'LMD')
            ->orderBy('name')
            ->get();

        $annees = ESBTPAnneeUniversitaire::orderByDesc('annee_debut')->get();

        return view('esbtp.lmd.bulletins.select', compact('classes', 'annees'));
    }

    /** Catalogue paginé, strictement borné à la classe/année/semestre sélectionnés. */
    private function referencesGeneration(Request $request)
    {
        $data = $request->validate([
            'classe_id' => 'required|integer|exists:esbtp_classes,id',
            'annee_universitaire_id' => 'required|integer|exists:esbtp_annee_universitaires,id',
            'semestre' => 'required|integer|min:1|max:10',
            'avant' => 'nullable|integer|min:1',
        ]);
        $classe = ESBTPClasse::findOrFail($data['classe_id']);
        abort_unless($classe->isLMD() && in_array((int) $data['semestre'], $classe->getSemestresLMD(), true), 422);
        $lignes = DB::table('esbtp_academic_reference_versions as r')
            ->join('esbtp_academic_reference_approvals as a', 'a.reference_id', '=', 'r.id')
            ->where('r.classe_id', $classe->id)->where('r.annee_universitaire_id', $data['annee_universitaire_id'])
            ->where('r.periode', 'semestre'.$data['semestre'])->where('r.systeme', 'LMD')
            ->where('a.status', 'approved')->whereNotNull('a.decided_at')->whereNotNull('a.decided_by')
            ->whereColumn('a.requested_by', '<>', 'a.decided_by')
            ->whereRaw('a.id = (SELECT MAX(h.id) FROM esbtp_academic_reference_approvals h WHERE h.reference_id = r.id)')
            ->when(isset($data['avant']), fn ($q) => $q->where('r.version', '<', (int) $data['avant']))
            ->orderByDesc('r.version')->limit(26)
            ->get(['r.id as reference_id', 'r.version', 'r.capturee_le', 'a.id as approval_id', 'a.empreinte']);
        $page = $lignes->take(25)->values();

        return response()->json(['references' => $page,
            'suivant' => $lignes->count() > 25 ? (int) $page->last()->version : null])->header('Cache-Control', 'no-store');
    }

    private function reglesReferenceGeneration(): array
    {
        return [
            'reference' => ['sometimes', 'required', 'array:reference_id,approval_id,empreinte'],
            'reference.reference_id' => ['required_with:reference', 'integer', 'min:1'],
            'reference.approval_id' => ['required_with:reference', 'integer', 'min:1'],
            'reference.empreinte' => ['required_with:reference', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ];
    }

    /** Le précontrôle est informatif ; la génération revérifie sous transaction. */
    private function verifierReferenceGeneration(array $data): void
    {
        $reference = $data['reference'];
        app(AcademicReferenceApprovals::class)->politiquePourCalcul(
            (int) $reference['reference_id'], (int) $reference['approval_id'], $reference['empreinte'],
            (int) $data['classe_id'], (int) $data['annee_universitaire_id'], 'semestre'.$data['semestre'], 'acquisition_lmd');
    }

    /**
     * Generer le bulletin pour un etudiant individuel.
     */
    public function generer(Request $request)
    {
        $data = $request->validate([
            ...$this->reglesReferenceGeneration(),
            'etudiant_id' => 'required|exists:esbtp_etudiants,id',
            'classe_id' => 'required|exists:esbtp_classes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'semestre' => 'required|integer|min:1|max:10',
            'incomplete_reason' => 'nullable|string|max:1000',
        ]);

        // Vérifier que le semestre correspond au niveau de la classe
        $classe = ESBTPClasse::findOrFail($request->classe_id);
        abort_unless($classe->isLMD(), 422, 'Cette classe ne relève pas du LMD.');
        $semestresAutorises = $classe->getSemestresLMD();
        if (! in_array((int) $request->semestre, $semestresAutorises)) {
            return redirect()->back()->with('error',
                "Le semestre S{$request->semestre} ne correspond pas au niveau {$classe->niveau->name}. Semestres autorisés : S".implode(', S', $semestresAutorises).'.'
            );
        }

        if (! $this->isStudentInGenerationCohort(
            (int) $request->etudiant_id,
            (int) $request->classe_id,
            (int) $request->annee_universitaire_id
        )) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Cet étudiant ne possède pas une inscription active valide pour cette classe et cette année universitaire.');
        }

        if (isset($data['reference'])) {
            // Une preuve de génération ne peut pas être obtenue par dérogation provisoire.
            abort_if($request->filled('incomplete_reason'), 422, 'La génération sous référence exclut le bulletin provisoire.');
            try {
                $bulletin = DB::transaction(function () use ($data, $request) {
                    $id = (int) $data['etudiant_id'];
                    $classe = (int) $data['classe_id'];
                    $annee = (int) $data['annee_universitaire_id'];
                    $semestre = (int) $data['semestre'];
                    $this->service->verifierInscritSousVerrou($id, $classe, $annee);
                    $inspection = $this->bulletinReadiness->inspect('LMD', $id, $classe, $annee, 'semestre'.$semestre);
                    abort_unless($inspection->ready, 422, 'Le dossier doit être complet avant la génération sous référence.');
                    $r = $data['reference'];
                    $bulletin = $this->service->genererSousReferenceApprouvee(
                        $id, $classe, $annee, $semestre, (int) $r['reference_id'], (int) $r['approval_id'], $r['empreinte']);
                    // Même contrat de classement que la génération ordinaire, sans le certifier.
                    $this->service->calculerRangsClasse($classe, $annee, $semestre);
                    $this->service->calculerStatsPromo($classe, $annee, $semestre);
                    return $bulletin;
                });
            } catch (MaquetteSansCompositionException|\LogicException $e) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => $e->getMessage()], 422)->header('Cache-Control', 'no-store');
                }
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }

            return redirect()->route('esbtp.lmd.bulletins.show', $bulletin)
                ->with('success', 'Bulletin LMD généré sous référence approuvée (notes et crédits vérifiés).');
        }

        try {
            $this->assertLmdBulletinReady(
                (int) $request->etudiant_id,
                (int) $request->classe_id,
                (int) $request->annee_universitaire_id,
                (int) $request->semestre,
                $request
            );
        } catch (AcademicPilotageException $exception) {
            return $this->academicPilotageFailure($request, $exception);
        }

        try {
            $bulletin = $this->service->genererBulletinLMD(
                $request->etudiant_id,
                $request->classe_id,
                $request->annee_universitaire_id,
                $request->semestre
            );
        } catch (MaquetteSansCompositionException $exception) {
            // Le refus doit se voir. Rendre le bulletin tel quel afficherait
            // « généré avec succès » sur un calcul qui n'a rien recalculé.
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('esbtp.lmd.bulletins.show', $bulletin)
            ->with('success', 'Bulletin LMD généré avec succès.');
    }

    /**
     * Le premier etudiant de la cohorte dont le bulletin n'est pas pret, s'il y en a un.
     *
     * On s'arrete au premier : les donnees academiques manquantes sont presque
     * toujours les memes pour toute la classe, et enumerer vingt-cinq fois le
     * meme motif noierait celui qui compte.
     *
     * @param  \Illuminate\Support\Collection<int, int>  $studentIds
     */
    private function premierBlocageDeLaCohorte(\Illuminate\Support\Collection $studentIds, Request $request)
    {
        foreach ($studentIds as $studentId) {
            try {
                $this->assertLmdBulletinReady(
                    (int) $studentId,
                    (int) $request->classe_id,
                    (int) $request->annee_universitaire_id,
                    (int) $request->semestre,
                    $request
                );
            } catch (AcademicPilotageException $exception) {
                return $this->academicPilotageFailure(
                    $request,
                    $exception,
                    "Bulletin LMD bloqué pour l'étudiant {$studentId} : {$exception->getMessage()}",
                );
            }
        }

        return null;
    }

    /**
     * Generer les bulletins pour toute une classe.
     */
    public function genererClasse(Request $request)
    {
        $request->validate([
            'reference' => ['prohibited'],
            'classe_id' => 'required|exists:esbtp_classes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'semestre' => 'required|integer|min:1|max:10',
            'incomplete_reason' => 'nullable|string|max:1000',
        ]);

        // Vérifier que le semestre correspond au niveau de la classe
        $classe = ESBTPClasse::findOrFail($request->classe_id);
        $semestresAutorises = $classe->getSemestresLMD();
        if (! in_array((int) $request->semestre, $semestresAutorises)) {
            return redirect()->back()->with('error',
                "Le semestre S{$request->semestre} ne correspond pas au niveau {$classe->niveau->name}. Semestres autorisés : S".implode(', S', $semestresAutorises).'.'
            );
        }

        $studentIds = $this->service->studentIdsForGenerationCohort(
            (int) $request->classe_id,
            (int) $request->annee_universitaire_id
        );

        if ($studentIds->isEmpty()) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Aucun étudiant actif trouvé pour cette classe et cette année universitaire.');
        }

        if ($refus = $this->premierBlocageDeLaCohorte($studentIds, $request)) {
            return $refus;
        }

        try {
            $bulletins = $this->service->genererBulletinsClasse(
                $request->classe_id,
                $request->annee_universitaire_id,
                $request->semestre
            );
        } catch (MaquetteSansCompositionException $exception) {
            // La maquette est une propriété de la classe, pas de l'étudiant :
            // le refus vaut pour les vingt-cinq d'un coup. L'annoncer une fois
            // vaut mieux que vingt-cinq échecs comptés sans leur raison.
            return redirect()->back()->withInput()->with('error', $exception->getMessage());
        }

        $count = count($bulletins);
        $expectedCount = $studentIds->count();

        if ($count < $expectedCount) {
            return redirect()
                ->route('esbtp.lmd.bulletins.index', [
                    'classe_id' => $request->classe_id,
                    'annee_universitaire_id' => $request->annee_universitaire_id,
                    'semestre' => $request->semestre,
                ])
                ->with('error', "{$count}/{$expectedCount} bulletin(s) LMD généré(s). Certains étudiants ont été bloqués pendant la génération.");
        }

        return redirect()
            ->route('esbtp.lmd.bulletins.index', [
                'classe_id' => $request->classe_id,
                'annee_universitaire_id' => $request->annee_universitaire_id,
                'semestre' => $request->semestre,
            ])
            ->with('success', "{$count} bulletin(s) LMD généré(s) avec succès.");
    }

    public function preflight(Request $request)
    {
        $validated = $request->validate([
            ...$this->reglesReferenceGeneration(),
            'mode' => 'required|in:classe,etudiant',
            'classe_id' => 'required|exists:esbtp_classes,id',
            'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
            'semestre' => 'required|integer|min:1|max:10',
            'etudiant_id' => 'nullable|required_if:mode,etudiant|exists:esbtp_etudiants,id',
        ]);

        $classe = ESBTPClasse::findOrFail($validated['classe_id']);
        $semestre = (int) $validated['semestre'];
        $semestresAutorises = $classe->getSemestresLMD();
        if (! in_array($semestre, $semestresAutorises, true)) {
            $niveauName = $classe->niveau?->name ?? 'selectionne';

            return response()->json([
                'ok' => false,
                'ready' => false,
                'can_generate' => false,
                'message' => "Le semestre S{$semestre} ne correspond pas au niveau {$niveauName}.",
                'blocking_errors' => [[
                    'student_id' => null,
                    'message' => 'Semestre non autorisé pour cette classe.',
                    'issues' => [[
                        'code' => 'invalid_semester',
                        'message' => 'Semestre non autorisé pour cette classe.',
                        'severity' => 'blocking',
                    ]],
                ]],
            ], 422);
        }

        $studentIds = $validated['mode'] === 'classe'
            ? $this->service->studentIdsForGenerationCohort((int) $validated['classe_id'], (int) $validated['annee_universitaire_id'])
            : collect();

        if ($validated['mode'] === 'etudiant') {
            $etudiantId = (int) $validated['etudiant_id'];
            if (! $this->isStudentInGenerationCohort(
                $etudiantId,
                (int) $validated['classe_id'],
                (int) $validated['annee_universitaire_id']
            )) {
                $student = ESBTPEtudiant::withTrashed()->select('id', 'matricule', 'nom', 'prenoms', 'deleted_at')->find($etudiantId);

                return response()->json([
                    'ok' => false,
                    'ready' => false,
                    'can_generate' => false,
                    'students_count' => 1,
                    'ready_count' => 0,
                    'blocked_count' => 1,
                    'message' => 'Cet étudiant ne possède pas une inscription active valide pour cette classe et cette année universitaire.',
                    'blocking_errors' => [[
                        'student_id' => $etudiantId,
                        'student_name' => $this->studentDisplayName($student, $etudiantId),
                        'student_matricule' => $student?->matricule,
                        'message' => 'Inscription active introuvable pour cette cohorte.',
                        'issues' => [[
                            'code' => 'missing_active_registration',
                            'message' => 'Inscription active introuvable pour cette cohorte.',
                            'severity' => 'blocking',
                        ]],
                    ]],
                ], 422);
            }

            $studentIds = collect([$etudiantId]);
        }

        $sousReference = isset($validated['reference']);
        if ($sousReference) {
            abort_unless($validated['mode'] === 'etudiant' && $classe->isLMD(), 422, 'La génération sous référence est individuelle à cette étape.');
            DB::transaction(fn () => $this->verifierReferenceGeneration($validated));
        }
        $hasOverride = ! $sousReference && ($request->user()?->can('bulletins.generate_incomplete') ?? false);
        // withTrashed : un étudiant à la corbeille doit garder son nom à l'écran,
        // pas devenir « Étudiant #2870 », que personne ne sait retrouver.
        $students = ESBTPEtudiant::withTrashed()->select('id', 'matricule', 'nom', 'prenoms', 'deleted_at')
            ->whereIn('id', $studentIds)
            ->get()
            ->keyBy('id');
        $blocking = [];
        $avertis = [];
        $ready = 0;

        $inspections = $this->bulletinReadiness->inspectCohort(
            'LMD',
            $studentIds->all(),
            (int) $validated['classe_id'],
            (int) $validated['annee_universitaire_id'],
            'semestre'.$semestre
        );

        foreach ($inspections as $studentId => $inspection) {
            $student = $students->get((int) $studentId);

            if ($inspection->ready) {
                $ready++;
                if ($inspection->warnings !== []) {
                    $avertis[] = [
                        'student_id' => (int) $studentId,
                        'student_name' => $this->studentDisplayName($student, (int) $studentId),
                        'student_url' => $this->lienEtudiant($student, $request),
                        'warnings' => $inspection->warnings,
                    ];
                }
                continue;
            }

            $blocking[] = [
                'student_id' => (int) $studentId,
                'student_name' => $this->studentDisplayName($student, (int) $studentId),
                'student_url' => $this->lienEtudiant($student, $request),
                'student_matricule' => $student?->matricule,
                'message' => 'Dossier académique incomplet pour cet étudiant.',
                'requires_incomplete_reason' => $hasOverride,
                'issues' => $inspection->blockingIssues,
                'warnings' => $inspection->warnings,
                'coverage_pct' => $inspection->coveragePct,
                'evidence' => $inspection->evidence,
            ];
        }

        $total = $studentIds->count();
        $canGenerate = $total > 0 && ($blocking === [] || $hasOverride);

        return response()->json([
            'ok' => true,
            'ready' => $total > 0 && $blocking === [],
            'can_generate' => $canGenerate,
            'requires_incomplete_reason' => $blocking !== [] && $hasOverride,
            'students_count' => $total,
            'ready_count' => $ready,
            'blocked_count' => count($blocking),
            'blocking_errors' => $blocking,
            'warning_count' => count($avertis),
            // Une cause, une action : l'écran n'énumère plus 26 fois la même phrase.
            'groupes' => ConstatsRegroupes::depuis(array_merge($blocking, $avertis)),
            'exige_fiches_validees' => LmdBulletinPreparationService::exigeFichesValidees(),
            'message' => $this->preflightMessage($total, $ready, $blocking, $hasOverride, count($avertis))
                .($sousReference ? ' Calcul sous référence approuvée : notes et crédits uniquement.' : ''),
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Apercu du bulletin (preview HTML).
     */
    private function assertLmdBulletinReady(
        int $studentId,
        int $classId,
        int $academicYearId,
        int $semester,
        Request $request,
    ): void {
        $this->bulletinReadiness->assertReady(
            'LMD',
            $studentId,
            $classId,
            $academicYearId,
            'semestre'.$semester,
            $request->user(),
            $request->input('incomplete_reason'),
        );
    }

    private function academicPilotageFailure(
        Request $request,
        AcademicPilotageException $exception,
        ?string $message = null,
    ) {
        if ($request->expectsJson() || $request->ajax()) {
            return $exception->render($request);
        }

        return redirect()->back()
            ->withInput()
            ->with('error', $message ?: $exception->getMessage());
    }

    private function preflightMessage(int $total, int $ready, array $blocking, bool $hasOverride, int $avertis = 0): string
    {
        if ($total === 0) {
            return 'Aucun étudiant actif trouvé pour cette classe et cette année universitaire.';
        }

        if ($blocking === []) {
            $base = $ready > 1 ? "Les {$ready} bulletins sont prêts à être générés." : 'Le bulletin est prêt à être généré.';

            return $avertis > 0
                ? $base.' Les fiches de notes ne sont pas encore validées : les bulletins seront calculés sur les notes saisies.'
                : $base;
        }

        $bloques = count($blocking);
        $phrase = $bloques === $total
            ? ($total > 1 ? "Aucun des {$total} bulletins ne peut encore être généré." : 'Ce bulletin ne peut pas encore être généré.')
            : "{$bloques} étudiant(s) sur {$total} ne peuvent pas encore recevoir de bulletin.";

        if ($ready > 0) {
            $phrase .= $ready > 1
                ? " Les {$ready} autres sont prêts : vous pouvez les générer dès maintenant."
                : ' Le seul autre bulletin est prêt : vous pouvez le générer dès maintenant.';
        }

        return $hasOverride
            ? $phrase.' Pour les dossiers incomplets, corrigez la cause ci-dessous ou générez un bulletin provisoire en indiquant pourquoi.'
            : $phrase.' Pour les autres, corrigez la cause ci-dessous puis relancez.';
    }

    private function isStudentInGenerationCohort(int $studentId, int $classId, int $academicYearId): bool
    {
        return $this->service
            ->studentIdsForGenerationCohort($classId, $academicYearId)
            ->contains($studentId);
    }

    /**
     * Ce qu'une personne reconnaît : le nom et le matricule. Jamais un numéro
     * interne seul ; un étudiant à la corbeille le dit.
     */
    private function studentDisplayName(?ESBTPEtudiant $student, int $fallbackId): string
    {
        if (! $student) {
            return "Étudiant introuvable (fiche n° {$fallbackId} effacée)";
        }

        $name = trim((string) $student->nom_complet) ?: 'Étudiant sans nom';
        if ($student->matricule) {
            $name .= ' · '.$student->matricule;
        }

        return $student->trashed() ? $name.' (dans la corbeille)' : $name;
    }

    /** La fiche de l'étudiant, si elle existe encore et que la personne peut l'ouvrir. */
    private function lienEtudiant(?ESBTPEtudiant $student, Request $request): ?string
    {
        if (! $student || $student->trashed() || ! $request->user()?->can('students.view')) {
            return null;
        }

        return route('esbtp.etudiants.show', $student->id);
    }

    public function show(ESBTPLMDBulletin $bulletin)
    {
        $data = $this->service->preparerDonneesBulletin($bulletin);

        return view('esbtp.lmd.bulletins.preview', $data);
    }

    /**
     * Télécharge le bulletin en PDF (Content-Disposition: attachment).
     */
    public function pdf(ESBTPLMDBulletin $bulletin)
    {
        app(DocumentPrintGuard::class)->assertPrintable(
            auth()->user(),
            'bulletin',
            (int) $bulletin->etudiant_id,
            (int) $bulletin->id,
            true
        );

        [$pdf, $filename] = $this->buildBulletinPdf($bulletin);

        return $pdf->download($filename);
    }

    /**
     * Aperçu PDF inline (Content-Disposition: inline) — ouvre dans une
     * nouvelle tab pour vérifier avant téléchargement.
     */
    public function pdfPreview(ESBTPLMDBulletin $bulletin)
    {
        app(DocumentPrintGuard::class)->assertPrintable(
            auth()->user(),
            'bulletin',
            (int) $bulletin->etudiant_id,
            (int) $bulletin->id,
            true
        );

        [$pdf, $filename] = $this->buildBulletinPdf($bulletin);

        return $pdf->stream($filename);
    }

    /**
     * Construction unifiée du PDF bulletin LMD. Retourne [PDF, filename].
     */
    private function buildBulletinPdf(ESBTPLMDBulletin $bulletin): array
    {
        $data = $this->service->preparerDonneesBulletin($bulletin);

        // Etablissement depuis SettingsHelper (methode centralisee)
        $schoolInfo = SettingsHelper::getSchoolInfo();
        $data['etablissement'] = [
            'nom' => $schoolInfo['name'],
            'adresse' => $schoolInfo['address'],
            'telephone' => $schoolInfo['phone'],
            'email' => $schoolInfo['email'],
            'logo' => $schoolInfo['logo'],
            'ville' => $schoolInfo['city'] ?: 'Abidjan',
            'pays' => trim((string) ($schoolInfo['country'] ?? '')) ?: 'Côte d\'Ivoire',
            'directeur' => $schoolInfo['director_name'],
        ];

        // Couleurs PDF depuis SettingsHelper
        $data['pdfCfg'] = SettingsHelper::getPdfSettings();

        // Settings bulletin LMD (clés propres lmd_bulletin_*)
        $data['bulletinCfg'] = [
            'show_republic_info' => SettingsHelper::get('lmd_bulletin_show_republic_info', '1') == '1',
            'show_ministry_info' => SettingsHelper::get('lmd_bulletin_show_ministry_info', '1') == '1',
            'republic_text' => SettingsHelper::get('lmd_bulletin_republic_text', 'REPUBLIQUE DE COTE D\'IVOIRE'),
            'union_text' => SettingsHelper::get('lmd_bulletin_union_text', 'Union - Discipline - Travail'),
            'ministry_text' => SettingsHelper::get('lmd_bulletin_ministry_text', 'MINISTERE DE L\'ENSEIGNEMENT SUPERIEUR ET DE LA RECHERCHE SCIENTIFIQUE'),
            'show_etablissement_box' => SettingsHelper::get('lmd_bulletin_show_etablissement_box', '1') == '1',
            'show_establishment_status' => SettingsHelper::get('lmd_bulletin_show_establishment_status', '1') == '1',
            'show_effectif' => SettingsHelper::get('lmd_bulletin_show_effectif', '0') == '1',
            'show_redoublant' => SettingsHelper::get('lmd_bulletin_show_redoublant', '0') == '1',
            'show_affectation' => SettingsHelper::get('lmd_bulletin_show_affectation', '1') == '1',
            'label_affectation' => SettingsHelper::get('lmd_bulletin_label_affectation', 'AFFECTATION'),
            'redoublant' => (function () use ($bulletin) {
                $value = \App\Models\ESBTPInscription::query()->where('etudiant_id', $bulletin->etudiant_id)
                    ->where('classe_id', $bulletin->classe_id)
                    ->where('annee_universitaire_id', $bulletin->annee_universitaire_id)
                    ->orderByDesc('id')->value('is_redoublant');
                return $value === null ? null : (bool) $value;
            })(),
            'code_etablissement' => SettingsHelper::get('lmd_bulletin_code_etablissement', ''),
            'statut' => SettingsHelper::get('lmd_bulletin_statut', 'Privé'),
            'direction' => SettingsHelper::get('lmd_bulletin_direction', ''),
            'notice_text' => SettingsHelper::get('lmd_bulletin_notice_text', LMDBulletinService::NOTICE_DEFAUT),
            'bottom_text' => SettingsHelper::get('lmd_bulletin_bottom_text', 'Conservez soigneusement ce bulletin de notes. Aucun duplicata ne sera délivré.'),
        ];

        // Logo base64 pour DomPDF
        $data['logoBase64'] = $this->prepareLogoBase64($data['etablissement']['logo']);

        $pdf = Pdf::loadView('esbtp.lmd.bulletins.pdf', $data)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'dpi' => 150,
                'defaultFont' => 'DejaVu Sans',
                'isHtml5ParserEnabled' => true,
                'isFontSubsettingEnabled' => true,
            ]);

        $matricule = $bulletin->etudiant->matricule ?? 'unknown';
        $semestre = $bulletin->semestre;
        $filename = "bulletin_lmd_{$matricule}_S{$semestre}.pdf";

        return [$pdf, $filename];
    }

    /** Rendu officiel unitaire réutilisé par les tranches LMD, sans écriture métier. */
    public function rendrePdfPourExport(ESBTPLMDBulletin $bulletin): DomPdfDocument
    {
        return $this->buildBulletinPdf($bulletin)[0];
    }

    private function prepareLogoBase64(?string $logoPath): ?string
    {
        $paths = [
            $logoPath ? storage_path('app/public/'.$logoPath) : null,
            // Repli generique uniquement : jamais le logo d'un etablissement.
            public_path('images/LOGO-KLASSCI-PNG.png'),
        ];

        foreach (array_filter($paths) as $path) {
            if (file_exists($path)) {
                $mime = mime_content_type($path);
                $data = base64_encode(file_get_contents($path));

                return "data:{$mime};base64,{$data}";
            }
        }

        return null;
    }

    /**
     * Basculer la publication du bulletin.
     */
    public function togglePublication(ESBTPLMDBulletin $bulletin)
    {
        // Un bulletin sans aucune note retenue se publiait à 0,00 et 0 crédit,
        // en PDF officiel signé. Dépublier reste toujours possible.
        if (! $bulletin->is_published) {
            $aUneNote = $bulletin->resultatsECUEs()->get()
                ->contains(fn ($r) => $this->service->noteEffectiveECUE($r) !== null);

            if (! $aUneNote) {
                return redirect()->back()->with('error', 'Ce bulletin ne porte aucune note : il ne peut pas être publié. Faites saisir et valider les notes, puis régénérez-le.');
            }
        }

        $bulletin->update([
            'is_published' => ! $bulletin->is_published,
        ]);
        $this->creditWallet->syncBulletin($bulletin->fresh());

        $status = $bulletin->is_published ? 'publié' : 'dépublié';

        return redirect()->back()->with('success', "Bulletin {$status} avec succès.");
    }

    /**
     * Supprimer un bulletin (soft delete) avec ses resultats.
     */
    public function destroy(ESBTPLMDBulletin $bulletin)
    {
        // Supprimer les resultats ECUEs lies
        $bulletin->resultatsECUEs()->delete();

        // Supprimer les resultats UEs lies
        $bulletin->resultatsUEs()->delete();

        // Supprimer le bulletin
        $bulletin->delete();

        return redirect()
            ->route('esbtp.lmd.bulletins.index')
            ->with('success', 'Bulletin LMD supprimé avec succès.');
    }
}
