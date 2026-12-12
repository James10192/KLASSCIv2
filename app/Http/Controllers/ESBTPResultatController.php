<?php

namespace App\Http\Controllers;

use App\Domain\Academique\CoherenceSystemeAcademique;
use App\Domain\Bulletins\MoyennesDeLApercu;
use App\Domain\Bulletins\MoyennesDeLaListe;
use App\Domain\Notes\TraceSaisieMoyenne;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use App\Exceptions\CoefficientMissingException;
use App\Domain\BtsTroncCommun\BtsAnnualAggregationService;
use App\Domain\BtsTroncCommun\BtsUiPresenter;
use App\Helpers\SettingsHelper;
use App\Models\Classe;
use App\Models\ESBTPAbsence;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPBulletin;
use App\Models\ESBTPClasse;
use App\Models\ESBTPConfigMatiere;
use App\Models\ESBTPFiliere;
use App\Models\ESBTPNiveauEtude;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPEvaluation;
use App\Models\ESBTPMatiere;
use App\Models\ESBTPMatiereCoefficient;
use App\Models\ESBTPNote;
use App\Models\ESBTPResultat;
use App\Support\InscriptionWorkflowAlertPresenter;
use App\Services\AppreciationScaleService;
use App\Services\ESBTP\BtsCurrentResultSnapshotService;
use App\Services\ESBTP\BulletinConsistencyService;
use App\Services\ESBTP\ESBTPAbsenceService;
use Carbon\Carbon;
use App\Http\Requests\Bulletin\BulkUpdateMoyennesRequest;
use App\Http\Requests\Bulletin\GenerateClasseBulletinsRequest;
use App\Http\Requests\Bulletin\StoreBulletinRequest;
use App\Http\Requests\Bulletin\UpdateBulletinRequest;
use App\Http\Requests\Bulletin\UpdateMoyennesRequest;
use App\Http\Requests\Resultat\BulkUpdateAbsencesRequest;
use App\Http\Requests\Resultat\BulkUpdateCoefficientsRequest;
use App\Http\Requests\Resultat\BulkUpdateMatieresConfigRequest;
use App\Http\Requests\Resultat\BulkUpdateMatieresRequest;
use App\Http\Requests\Resultat\BulkUpdateProfesseursRequest;
use App\Http\Requests\Resultat\DeleteMoyenneRequest;
use App\Http\Requests\Resultat\GetAbsencesRequest;
use App\Http\Requests\Resultat\GetMoyennesRequest;
use App\Http\Requests\Resultat\ResultatsFilterRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use PDF;

class ESBTPResultatController extends Controller
{
    private $absenceService;
    private $bulletinService;
    private $bulletinConsistencyService;
    private $currentResultSnapshotService;
    private $btsAnnualAggregationService;
    private $btsUiPresenter;
    private MoyennesDeLApercu $moyennesDeLApercu;
    private MoyennesDeLaListe $moyennesDeLaListe;

    public function __construct(
        \App\Services\ESBTP\ESBTPAbsenceService $absenceService,
        \App\Services\BulletinService $bulletinService,
        BulletinConsistencyService $bulletinConsistencyService,
        BtsCurrentResultSnapshotService $currentResultSnapshotService,
        BtsAnnualAggregationService $btsAnnualAggregationService,
        BtsUiPresenter $btsUiPresenter,
        MoyennesDeLApercu $moyennesDeLApercu,
        MoyennesDeLaListe $moyennesDeLaListe
    )
    {
        $this->absenceService = $absenceService;
        $this->bulletinService = $bulletinService;
        $this->bulletinConsistencyService = $bulletinConsistencyService;
        $this->currentResultSnapshotService = $currentResultSnapshotService;
        $this->btsAnnualAggregationService = $btsAnnualAggregationService;
        $this->btsUiPresenter = $btsUiPresenter;
        $this->moyennesDeLApercu = $moyennesDeLApercu;
        $this->moyennesDeLaListe = $moyennesDeLaListe;
    }

    public function resultats(ResultatsFilterRequest $request)
    {
        $classe_id = $request->classe_id;
        $semestre = $request->semestre;
        $annee_universitaire_id = $request->annee_universitaire_id;
        $include_all_statuses = $request->has('include_all_statuses') ? $request->include_all_statuses : true; // Par défaut, inclure tous les statuts
        $periode = $semestre; // Map semestre to periode for view compatibility

        Log::info('Resultats method called with params', [
            'classe_id' => $classe_id,
            'semestre' => $semestre,
            'annee_universitaire_id' => $annee_universitaire_id,
            'include_all_statuses' => $include_all_statuses,
        ]);

        // Une classe choisie sans annee : l'annee courante. Une classe n'appartient
        // a aucune annee (`classes-universelles-pas-annee.md`) : la colonne
        // `esbtp_classes.annee_universitaire_id` lue ici jusqu'en octobre 2026
        // est un vestige, et renvoyait une classe ouverte depuis plusieurs
        // annees vers sa premiere.
        if ($classe_id && ! $annee_universitaire_id) {
            $annee_universitaire_id = ESBTPAnneeUniversitaire::anneeCourante()?->id;
        }

        // Get current academic year if not specified
        if (! $annee_universitaire_id) {
            // First try to find an academic year that has some notes/data
            $anneeWithData = ESBTPAnneeUniversitaire::whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('esbtp_evaluations')
                    ->whereColumn('esbtp_evaluations.annee_universitaire_id', 'esbtp_annee_universitaires.id')
                    ->whereExists(function ($subQuery) {
                        $subQuery->select(DB::raw(1))
                            ->from('esbtp_notes')
                            ->whereColumn('esbtp_notes.evaluation_id', 'esbtp_evaluations.id');
                    });
            })->orderBy('is_active', 'desc')->orderBy('annee_debut', 'desc')->first();

            if ($anneeWithData) {
                $annee_universitaire_id = $anneeWithData->id;
                Log::info('Année avec données trouvée: '.$anneeWithData->name.' (ID: '.$anneeWithData->id.')');
            } else {
                // Fallback to active academic year
                $annee_universitaire_id = ESBTPAnneeUniversitaire::anneeCourante()->id ?? null;
            }
        }

        // For view compatibility
        $annee_id = $annee_universitaire_id;

        // Get annee object for view display
        $anneeUniversitaire = ESBTPAnneeUniversitaire::find($annee_universitaire_id);

        // Always load all active classes with relationships, regardless of filters
        $classes = ESBTPClasse::with(['filiere', 'niveau'])
            ->where('is_active', true)
            ->where(fn($q) => $q->whereNull('systeme_academique')->orWhere('systeme_academique', '!=', 'LMD'))
            ->orderBy('name', 'asc')
            ->get();

        $periodes = ['' => 'Annuel', '1' => 'Semestre 1', '2' => 'Semestre 2'];
        // Récupérer toutes les années universitaires (on affiche name dans la vue)
        $annees_universitaires = ESBTPAnneeUniversitaire::orderBy('id', 'desc')->get();

        // Get selected classe information
        $classeObj = null;
        $classe = null;
        if ($classe_id) {
            $classeObj = ESBTPClasse::with('filiere')->find($classe_id);
            $classe = $classeObj; // Alias for view compatibility
        }

        // OPTIMISATION LAZY LOADING: Ne plus charger automatiquement tous les étudiants
        // Les étudiants seront chargés via AJAX par petits groupes pour optimiser les performances

        // Calculer seulement les KPIs généraux pour l'affichage initial
        $totalEtudiants = 0;
        $moyenneGenerale = null;
        $tauxReussite = null;
        $totalBulletins = 0;

        // Aucun comptage ici. Le bandeau affiche `$totalEtudiants` puis l'appel
        // AJAX qui suit immediatement l'ecrase avec `kpis.total_etudiants`,
        // calcule sur la meme liste que le tableau. Compter une premiere fois
        // ne servait qu'a peindre une valeur remplacee une seconde plus tard,
        // au prix d'un balayage complet des inscriptions de l'annee sur une
        // page deja lente.

        // Variables minimales pour la compatibilité de la vue
        $etudiants = collect(); // Collection vide pour la compatibilité
        $notes = collect([]); // Initialize as collection to work with isEmpty() in view
        $moyennes = []; // Empty for initial load
        $rangs = []; // Empty for initial load
        $bulletins = []; // Empty for initial load
        $attendanceNoteEnabled = $this->bulletinService->isAttendanceNoteEnabled();

        // Les moyennes et rangs sont maintenant calculés uniquement à partir de vraies données

        \Log::info('Résultats calculés - etudiants: '.count($etudiants).', moyennes: '.count($moyennes).', notes: '.count($notes));

        return view('esbtp.resultats.index', compact(
            'classes',
            'periodes',
            'annees_universitaires',
            'classe_id',
            'classeObj',
            'classe',
            'semestre',
            'periode',
            'annee_universitaire_id',
            'annee_id',
            'anneeUniversitaire',
            'etudiants',
            'notes',
            'moyennes',
            'rangs',
            'bulletins',
            'totalEtudiants',
            'include_all_statuses',
            'attendanceNoteEnabled'
        ));
    }

    /**
     * Affiche les résultats des étudiants
     *
     * @return \Illuminate\Http\Response
     */
    public function resultatsClasses(Request $request)
    {
        $annee_universitaire_id = $request->get('annee_universitaire_id');
        $filiere_id = $request->get('filiere_id');
        $niveau_id = $request->get('niveau_id');
        $statut = $request->get('statut');
        $search = $request->get('search');

        $annees_universitaires = ESBTPAnneeUniversitaire::orderBy('annee_debut', 'desc')->get();

        // Récupérer l'année courante (is_current = true) pour les inscriptions
        $currentAnnee = $annees_universitaires->firstWhere('is_current', true);

        // Si aucune année n'est spécifiée pour le filtre, utiliser l'année courante
        if (! $annee_universitaire_id && $currentAnnee) {
            $annee_universitaire_id = $currentAnnee->id;
        }

        $classesQuery = ESBTPClasse::with(['filiere', 'niveau'])
            ->where(fn($q) => $q->whereNull('systeme_academique')->orWhere('systeme_academique', '!=', 'LMD'))
            ->withCount(['inscriptions as actifs_count' => function ($query) use ($annee_universitaire_id) {
                $query->where('status', 'active')
                    ->where('annee_universitaire_id', $annee_universitaire_id);
            }]);

        // Filtre statut (actif par défaut)
        if ($statut === 'inactive') {
            $classesQuery->where('is_active', false);
        } else {
            $classesQuery->where('is_active', true);
        }

        if ($filiere_id) {
            $classesQuery->where('filiere_id', $filiere_id);
        }

        if ($niveau_id) {
            $classesQuery->where('niveau_etude_id', $niveau_id);
        }

        if ($search) {
            $classesQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('code', 'like', '%'.$search.'%');
            });
        }

        $classes = $classesQuery->orderBy('name')->get();

        $totalClasses = $classes->count();
        $totalFilieres = $classes->pluck('filiere.name')->filter()->unique()->count();
        $totalNiveaux = $classes->pluck('niveau.name')->filter()->unique()->count();

        // Total des étudiants actifs pour l'année sélectionnée (toutes classes confondues)
        $totalEtudiants = $classes->sum('actifs_count');

        // L'année sélectionnée pour le filtre des inscriptions
        $selectedAnnee = $annee_universitaire_id
            ? $annees_universitaires->firstWhere('id', $annee_universitaire_id)
            : $currentAnnee;

        // Si requête AJAX, retourner JSON
        if ($request->ajax()) {
            return response()->json([
                'html' => view('esbtp.resultats.partials.classes-grid', compact('classes', 'annee_universitaire_id'))->render(),
                'kpis' => [
                    'totalClasses' => $totalClasses,
                    'totalFilieres' => $totalFilieres,
                    'totalNiveaux' => $totalNiveaux,
                    'totalEtudiants' => $totalEtudiants,
                ],
                'selectedAnnee' => $selectedAnnee,
            ]);
        }

        // Les listes des filtres ne sont consommées que par la page complète.
        $filieres = ESBTPFiliere::where('is_active', true)->orderBy('name')->get();
        $niveaux = ESBTPNiveauEtude::where('is_active', true)->orderBy('name')->get();

        return view('esbtp.resultats.classes', [
            'classes' => $classes,
            'annees_universitaires' => $annees_universitaires,
            'filieres' => $filieres,
            'niveaux' => $niveaux,
            'annee_universitaire_id' => $annee_universitaire_id,
            'totalClasses' => $totalClasses,
            'totalFilieres' => $totalFilieres,
            'totalNiveaux' => $totalNiveaux,
            'totalEtudiants' => $totalEtudiants,
            'currentAnnee' => $currentAnnee,
            'selectedAnnee' => $selectedAnnee,
        ]);
    }

    /**
     * Affiche les résultats des étudiants d'une classe spécifique
     *
     * @param  ESBTPClasse  $classe
     * @return \Illuminate\Http\Response
     */
    public function resultatClasse(ResultatsFilterRequest $request, $id)
    {
        // Normaliser : le formulaire envoie 'semestre1'/'semestre2' ou '1'/'2' ou vide (annuel)
        $rawPeriode = $request->semestre ?? $request->periode;
        if ($rawPeriode === 'semestre1') {
            $semestre = '1';
            $periode = 'semestre1';
        } elseif ($rawPeriode === 'semestre2') {
            $semestre = '2';
            $periode = 'semestre2';
        } elseif ($rawPeriode === '1') {
            $semestre = '1';
            $periode = 'semestre1';
        } elseif ($rawPeriode === '2') {
            $semestre = '2';
            $periode = 'semestre2';
        } else {
            $semestre = null; // Annuel = pas de filtre semestre
            $periode = '';
        }
        $annee_universitaire_id = $request->annee_universitaire_id;
        $include_all_statuses = $request->boolean('include_all_statuses');

        // Get current academic year if not specified (utiliser is_current au lieu de is_active)
        if (! $annee_universitaire_id) {
            $annee_universitaire_id = ESBTPAnneeUniversitaire::where('is_current', true)->first()->id ?? null;
        }

        $classe_id = $id;
        $classe = ESBTPClasse::with(['matieres' => function ($query) {
            $query->withPivot('coefficient');
        }])->findOrFail($classe_id);

        // Même élection que resultats.index, les rangs et les bulletins :
        // S1 classe d'origine, S2 classe actuelle, annuel propriétaire unique.
        $studentsQuery = $this->bulletinService->buildEtudiantsQuery(
            $classe_id, $annee_universitaire_id, $include_all_statuses, $periode ?: 'annuel'
        );

        $students = $studentsQuery->get();
        $studentWorkflowAlerts = InscriptionWorkflowAlertPresenter::forStudents($students, $annee_universitaire_id, $classe_id);

        \Log::info('Classe Results Query', [
            'classe_id' => $classe_id,
            'semestre' => $semestre,
            'annee_universitaire_id' => $annee_universitaire_id,
            'include_all_statuses' => $include_all_statuses,
            'students_count' => $students->count(),
        ]);

        // Get all notes for these students
        $notes = [];
        if ($students->count() > 0) {
            $student_ids = $students->pluck('id')->toArray();

            // Modification pour inclure toutes les notes quand "Toutes les périodes" est sélectionné
            $notesQuery = ESBTPNote::whereIn('etudiant_id', $student_ids)
                ->with(['etudiant', 'etudiant.user', 'evaluation', 'evaluation.classe', 'evaluation.matiere']);

            // Si un semestre est spécifié, filtrer par ce semestre
            // Les données en base sont incohérentes : semestre peut être '1', '2', 'semestre1', 'semestre2'
            if ($semestre) {
                $periodeFormat = 'semestre' . $semestre; // ex: 'semestre1'
                $notesQuery->where(function ($q) use ($semestre, $periodeFormat) {
                    $q->where('semestre', $semestre)
                        ->orWhere('semestre', $periodeFormat)
                        ->orWhereHas('evaluation', function ($query) use ($semestre, $periodeFormat) {
                            $query->where('periode', $periodeFormat)
                                ->orWhere('periode', $semestre);
                        });
                });
            }

            $notes = $notesQuery->get();

            \Log::info('Notes récupérées pour la classe', [
                'classe_id' => $classe_id,
                'notes_count' => $notes->count(),
                'semestre' => $semestre ? $semestre : 'Toutes les périodes',
            ]);
        }

        // Périodes disponibles (format compatible avec la vue)
        $periodes = [
            '' => 'Annuel',
            'semestre1' => 'Semestre 1',
            'semestre2' => 'Semestre 2',
        ];

        // Récupérer toutes les années universitaires (on affiche libelle ou name dans la vue)
        $annees_universitaires = ESBTPAnneeUniversitaire::orderBy('id', 'desc')->get();

        // Group notes by student and then by matière
        $notesByStudentMatiere = [];

        foreach ($notes as $note) {
            if (! $note->evaluation || ! $note->evaluation->matiere) {
                continue; // Skip notes without evaluation or matière
            }

            $etudiantId = $note->etudiant_id;
            $matiereId = $note->evaluation->matiere_id;

            if (! isset($notesByStudentMatiere[$etudiantId])) {
                $notesByStudentMatiere[$etudiantId] = [];
            }

            if (! isset($notesByStudentMatiere[$etudiantId][$matiereId])) {
                $notesByStudentMatiere[$etudiantId][$matiereId] = [
                    'sum' => 0,
                    'coeffSum' => 0,
                    'matiere' => $note->evaluation->matiere,
                ];
            }

            // CORRECTION : Ajout du coefficient de l'évaluation
            $evaluationCoefficient = $note->evaluation->coefficient ?? 1;
            $normalized = ($note->valeur / $note->evaluation->bareme) * 20;

            $notesByStudentMatiere[$etudiantId][$matiereId]['sum'] += $normalized * $evaluationCoefficient;
            $notesByStudentMatiere[$etudiantId][$matiereId]['coeffSum'] += $evaluationCoefficient;
        }

        // Compter une fois toutes les notes chargées, y compris celles
        // écartées du calcul de moyenne (le compteur historique les inclut).
        $notesCountByStudent = collect($notes)->countBy('etudiant_id');

        // Calculate averages for each student and matière
        $resultats = [];

        foreach ($students as $student) {
            $moyenne = 0;
            $totalPoints = 0;
            $totalCoefficients = 0;

            if (isset($notesByStudentMatiere[$student->id])) {
                $studentMatieres = $notesByStudentMatiere[$student->id];

                foreach ($studentMatieres as $matiereId => $matiereData) {
                    if ($matiereData['coeffSum'] > 0) {
                        // Calcul de la moyenne de la matière
                        $matiereMoyenne = $matiereData['sum'] / $matiereData['coeffSum'];

                        // Récupération du coefficient de la matière dans la classe
                        // Fallback 1 si missing (évite RuntimeException 'Coefficient manquant'
                        // qui déclencherait un redirect vers evaluations.index)
                        try {
                            $matiereCoefficient = $this->bulletinService->getCoefficientForCombination(
                                $matiereId,
                                $classe->id,
                                $annee_universitaire_id
                            );
                        } catch (\RuntimeException $e) {
                            $matiereCoefficient = 1;
                        }

                        // Application du coefficient de la matière
                        $totalPoints += $matiereMoyenne * $matiereCoefficient;
                        $totalCoefficients += $matiereCoefficient;
                    }
                }

                if ($totalCoefficients > 0) {
                    $moyenne = $totalPoints / $totalCoefficients;
                }
            }

            $resultats[] = [
                'etudiant' => $student,
                'moyenne' => $moyenne,
                'total_coefficients' => $totalCoefficients,
                'notes_count' => $notesCountByStudent->get($student->id, 0),
                'has_average' => $totalCoefficients > 0,
            ];
        }

        // Le classement calcule déjà les snapshots canoniques en groupe.
        // Les valeurs d'assiduité des lignes classées (même rang null)
        // écrasaient systématiquement celles du calcul historique.
        $rankingPeriode = $periode ?: 'annuel';
        $rankingData = app(\App\Services\RankingService::class)->calculerRangsClasse(
            $classe->id,
            $annee_universitaire_id,
            $rankingPeriode
        );
        $rankingByEtudiantId = $rankingData['rows']->keyBy('etudiant_id');
        $idsHorsCohorte = $students->pluck('id')
            ->reject(fn ($id) => $rankingByEtudiantId->has($id))
            ->map(fn ($id) => (int) $id)->values()->all();

        $afficherNoteAssiduite = \App\Helpers\SettingsHelper::drapeau('bulletin_show_attendance_note', true);
        $anneeObj = $annees_universitaires->firstWhere('id', $annee_universitaire_id);

        if ($afficherNoteAssiduite && $anneeObj && $idsHorsCohorte !== []) {
            // Le chemin historique utilise les bornes de l'année et la classe
            // demandée, pas la classe résolue par le snapshot du semestre.
            // En annuel, la mutualisation conserve les deux classes porteuses.
            $absencesGroupees = $semestre ? $this->absenceService->calculerTotauxAbsencesPourCohorte(
                $idsHorsCohorte, $classe->id, $anneeObj->date_debut ?? null,
                $anneeObj->date_fin ?? null, $annee_universitaire_id, $rankingPeriode
            ) : $this->absenceService->calculerTotauxAnnuelsPourCohorte(
                $idsHorsCohorte, $classe->id, $anneeObj->date_debut ?? null,
                $anneeObj->date_fin ?? null, $annee_universitaire_id
            );

            foreach ($resultats as &$r) {
                $etudiantId = $r['etudiant']->id;
                if ($rankingByEtudiantId->has($etudiantId)) {
                    continue;
                }

                $absences = $absencesGroupees[$etudiantId] ?? $this->absenceService->calculerDetailAbsences(
                    $etudiantId,
                    $classe->id,
                    $anneeObj->date_debut ?? null,
                    $anneeObj->date_fin ?? null,
                    $annee_universitaire_id,
                    $rankingPeriode
                );
                $noteAssid = $this->bulletinService->resolveAttendanceNote($absences['justifiees'] ?? 0, $absences['non_justifiees'] ?? 0);
                $r['note_assiduite'] = $noteAssid;

                // L'assiduité ajuste une moyenne, elle n'en crée pas.
                $r['moyenne_avec_assiduite'] = $r['has_average']
                    ? $r['moyenne'] + $noteAssid
                    : null;
            }
            unset($r);
        }

        if (! $semestre) {
            $annualSnapshots = $rankingData['snapshots'];
            $idsManquants = $students->pluck('id')->reject(fn ($id) => isset($annualSnapshots[$id]))
                ->map(fn ($id) => (int) $id)->values()->all();
            if ($idsManquants !== []) {
                $annualSnapshots += $this->currentResultSnapshotService->getPeriodeSnapshotsPourCohorte(
                    $idsManquants, $classe->id, $annee_universitaire_id, 'annuel'
                );
            }

            foreach ($resultats as &$r) {
                $annualSnapshot = $annualSnapshots[$r['etudiant']->id];
                $displayAverage = $annualSnapshot['effective_total'] ?? null;

                $r['moyenne'] = $displayAverage;
                $r['moyenne_avec_assiduite'] = $displayAverage;
                $r['has_average'] = $displayAverage !== null;
                $r['annual_state'] = $annualSnapshot['state'] ?? 'no_data';
            }
            unset($r);
        }

        // Override la moyenne et le rang avec les valeurs canoniques. Le détail matières/notes
        // calculé ci-dessus reste affiché pour la transparence.
        foreach ($resultats as &$r) {
            $rk = $rankingByEtudiantId->get($r['etudiant']->id);
            if ($rk) {
                $r['rang_canonique'] = $rk['rang'];
                $r['moyenne'] = $rk['moyenne_avec_assiduite'] ?? $rk['moyenne_brute'];
                $r['moyenne_avec_assiduite'] = $rk['moyenne_avec_assiduite'];
                $r['note_assiduite'] = $rk['note_assiduite'];
            }
        }
        unset($r);

        // Tri final par rang canonique (les sans rang à la fin)
        usort($resultats, function ($a, $b) {
            $ra = $a['rang_canonique'] ?? PHP_INT_MAX;
            $rb = $b['rang_canonique'] ?? PHP_INT_MAX;
            return $ra <=> $rb;
        });

        // Define annee_id for view consistency
        $annee_id = $annee_universitaire_id;

        // Réutiliser l'année déjà lue pour l'assiduité et les filtres.
        $anneeUniversitaire = $anneeObj;

        // Utiliser le bon nom de variable pour compatibilité avec la vue
        $anneesUniversitaires = $annees_universitaires;
        $bulletinConsistencyByStudent = [];
        $bulletinConsistencySummary = [
            'official' => 0,
            'stale' => 0,
        ];

        if (in_array($periode, ['semestre1', 'semestre2'], true) && $students->isNotEmpty()) {
            $bulletinConsistencyByStudent = $this->bulletinConsistencyService->getSnapshotsForStudents(
                $students->pluck('id')->all(),
                $classe->id,
                $annee_universitaire_id,
                $periode
            );

            foreach ($bulletinConsistencyByStudent as $snapshot) {
                if (! ($snapshot['official_bulletin_exists'] ?? false)) {
                    continue;
                }

                if ($snapshot['has_divergence'] ?? false) {
                    $bulletinConsistencySummary['stale']++;
                    continue;
                }

                $bulletinConsistencySummary['official']++;
            }
        }

        return view('esbtp.resultats.classe', compact(
            'classe',
            'students',
            'notes',
            'semestre',
            'periode',
            'periodes',
            'annee_universitaire_id',
            'annee_id',
            'anneesUniversitaires',
            'anneeUniversitaire',
            'resultats',
            'include_all_statuses',
            'afficherNoteAssiduite',
            'studentWorkflowAlerts',
            'bulletinConsistencyByStudent',
            'bulletinConsistencySummary'
        ));
    }

    /**
     * Affiche les résultats détaillés d'un étudiant spécifique
     *
     * @param  ESBTPEtudiant  $etudiant
     * @return \Illuminate\Http\Response
     */
    public function resultatEtudiant(ResultatsFilterRequest $request, $id)
    {
        // Gérer les deux paramètres: semestre et periode (compatibilité)
        $requestedClasseId = $request->filled('classe_id') ? (int) $request->input('classe_id') : null;
        $annee_universitaire_id = $request->annee_universitaire_id;

        // CORRECTION: Conversion du format du semestre pour compatibilité avec le format attendu
        // Gérer les formats : 1, 2, semestre1, semestre2
        $normalizedPeriode = $this->normalizeBtsPeriode($request->input('periode', $request->input('semestre')));
        $periode = $normalizedPeriode['periode'];
        $semestre = $normalizedPeriode['semestre'];

        \Log::debug('Valeurs des variables pour la génération de PDF:', [
            'semestre' => $semestre,
            'periode' => $periode,
            'annee_universitaire_id' => $annee_universitaire_id,
        ]);

        $include_all_statuses = $request->boolean('include_all_statuses');

        // Get current academic year if not specified
        if (! $annee_universitaire_id) {
            $annee_universitaire_id = ESBTPAnneeUniversitaire::anneeCourante()->id ?? null;
        }

        // For view compatibility
        $annee_id = $annee_universitaire_id;

        $etudiant = ESBTPEtudiant::with('user')->findOrFail($id);
        $requestedInscriptionId = $request->filled('inscription_id') ? (int) $request->input('inscription_id') : null;
        $aggregationContext = $this->btsAnnualAggregationService->resolveStudentContext(
            $etudiant,
            $annee_universitaire_id,
            $requestedClasseId,
            $periode,
            $include_all_statuses,
            $requestedInscriptionId
        );
        $allYearInscriptions = $aggregationContext['all_inscriptions'] ?? collect();
        $inscription = $aggregationContext['inscription'];
        if ($requestedInscriptionId && $inscription?->classe?->isLMD()) {
            abort(422, 'Cette inscription est LMD : consultez les résultats LMD.');
        }
        if ($requestedInscriptionId && $requestedClasseId) {
            $classesDuParcours = array_merge(
                [(int) $inscription->classe_id],
                array_values($aggregationContext['classe_par_semestre'] ?? [])
            );
            abort_unless(
                in_array($requestedClasseId, array_map('intval', $classesDuParcours), true),
                422,
                'Cette classe ne correspond pas au parcours de cette inscription.'
            );
        }
        $inscriptionForAlert = $inscription ?? $allYearInscriptions->first();
        $classe_id = $aggregationContext['effective_classe_id'] ?? $requestedClasseId;

        // La classe suit la periode : elle vient du service, pas du selecteur.
        $classeParSemestre = $aggregationContext['classe_par_semestre'] ?? [];

        $classe = $classe_id ? ESBTPClasse::with(['filiere', 'niveau'])->find($classe_id) : null;
        // Get the academic year object for display
        $anneeUniversitaire = ESBTPAnneeUniversitaire::find($annee_universitaire_id);
        $inscriptionWorkflowAlert = InscriptionWorkflowAlertPresenter::fromInscription($inscriptionForAlert, $anneeUniversitaire);
        // Source de vérité : les inscriptions de l'étudiant. Par défaut on filtre sur
        // (status=active + workflow_step=etudiant_cree) car ce sont les inscriptions réelles
        // qui produisent des notes/bulletins. Le toggle include_all_statuses lève ce filtre.
        $inscriptionsQuery = $etudiant->inscriptions()
            ->when(! $include_all_statuses, function ($q) {
                $q->where('status', 'active')->where('workflow_step', 'etudiant_cree');
            })
            ->whereNotNull('classe_id');

        $inscriptionsScope = $inscriptionsQuery->get(['id', 'classe_id', 'annee_universitaire_id']);

        // Map année → classes pour permettre au front d'auto-changer l'année quand on
        // change la classe (et inversement).
        $inscriptionMap = $inscriptionsScope
            ->groupBy('classe_id')
            ->map(fn ($rows) => $rows->pluck('annee_universitaire_id')->unique()->values()->all())
            ->all();

        // IDs distincts pour les selects
        $studentClasseIds = $inscriptionsScope->pluck('classe_id')->unique()->values()->all();
        $studentAnneeIds = $inscriptionsScope->pluck('annee_universitaire_id')->unique()->values()->all();

        // Sécurité : inclut la classe/année courante affichée même si l'inscription a été archivée
        if ($classe_id && !in_array($classe_id, $studentClasseIds, true)) {
            $studentClasseIds[] = $classe_id;
        }
        if ($annee_universitaire_id && !in_array($annee_universitaire_id, $studentAnneeIds, true)) {
            $studentAnneeIds[] = $annee_universitaire_id;
        }

        $classes = empty($studentClasseIds)
            ? collect()
            : ESBTPClasse::with(['filiere', 'niveau'])
                ->whereIn('id', $studentClasseIds)
                ->orderBy('name')
                ->get();
        $anneesUniversitaires = empty($studentAnneeIds)
            ? collect()
            : ESBTPAnneeUniversitaire::whereIn('id', $studentAnneeIds)
                ->orderBy('annee_debut', 'desc')
                ->get();
        $periodes = [
            (object) ['id' => 'annuel', 'code' => 'annuel', 'nom' => 'Annuel'],
            (object) ['id' => '1', 'code' => 'semestre1', 'nom' => 'Semestre 1'],
            (object) ['id' => '2', 'code' => 'semestre2', 'nom' => 'Semestre 2'],
        ];
        $btsJourney = $this->btsUiPresenter->forInscription($inscriptionForAlert);

        // Get notes for the student
        $notesQuery = ESBTPNote::where('etudiant_id', $id)
            ->with(['evaluation', 'evaluation.matiere', 'matiere']);

        $notesQuery->whereHas('evaluation', function ($query) use ($annee_universitaire_id, $classe_id, $periode) {
            if ($annee_universitaire_id) {
                $query->where('annee_universitaire_id', $annee_universitaire_id);
            }
            if ($classe_id) {
                $query->where('classe_id', $classe_id);
            }
            if ($periode !== 'annuel') {
                $query->whereIn('periode', [$periode, $periode === 'semestre1' ? '1' : '2']);
            }
        });

        // Si un semestre est spécifié, filtrer par ce semestre
        if ($semestre) {
            \Log::info('Filtrage par semestre:', ['semestre' => $semestre]);
            $notesQuery->where(function ($q) use ($semestre, $periode) {
                $q->where('semestre', $semestre)
                    ->orWhere('semestre', $periode)
                    ->orWhereHas('evaluation', function ($query) use ($semestre) {
                        $query->where('periode', 'semestre'.$semestre)
                            ->orWhere('periode', $semestre);
                    });
            });
        }

        $notes = $notesQuery->get();

        \Log::info('Student Result Notes', [
            'student_id' => $id,
            'semestre' => $semestre ? $semestre : 'Toutes les périodes',
            'include_all_statuses' => $include_all_statuses,
            'notes_count' => $notes->count(),
        ]);

        // Group notes by matière (subject)
        $notesByMatiere = [];
        $totalPoints = 0;
        $totalCoefficients = 0;
        $nonNumericNotes = 0;
        $classeMatieresIds = [];
        if ($classe) {
            $classeMatieresIds = \App\Models\ESBTPMatiere::with(['filieres:id', 'niveaux:id'])
                ->where('is_active', true)
                ->get()
                ->filter(function ($matiere) use ($classe) {
                    return $matiere->filieres->pluck('id')->contains($classe->filiere_id)
                        && $matiere->niveaux->pluck('id')->contains($classe->niveau_etude_id);
                })
                ->pluck('id')
                ->all();
        }

        foreach ($notes as $note) {
            if (! $note->evaluation || (! $note->matiere && ! $note->evaluation->matiere)) {
                \Log::warning('Note without evaluation or matière', ['note_id' => $note->id]);

                continue; // Skip notes without evaluation or matière
            }

            // CORRECTION: Prioriser l'ID de matière stocké directement sur la note si disponible
            $matiere_id = $note->matiere_id;
            if (! $matiere_id && $note->evaluation && $note->evaluation->matiere) {
                $matiere_id = $note->evaluation->matiere->id;
            }

            // Skip if we still can't determine the matiere_id
            if (! $matiere_id) {
                \Log::warning('Cannot determine matiere_id for note', ['note_id' => $note->id]);

                continue;
            }

            // Utiliser la matière déjà eager-loaded via evaluation.matiere
            $matiere = $note->matiere ?: $note->evaluation?->matiere;
            if (! $matiere) {
                \Log::warning("Matiere with ID {$matiere_id} not found for note ID {$note->id} - skipping note");

                continue;
            }

            // CINQUIEME calcul de moyenne du depot, et il a son propre
            // `$notesByMatiere`. Les onglets semestriels le remplacent ensuite
            // par le snapshot, qui est filtre — mais la branche annuelle
            // `annual_incomplete` ne le remplace PAS : elle se contente de
            // renommer les libelles. Une ECUE notee ressortait donc dans
            // « Resultats par matiere » et pesait dans la moyenne du pied de
            // tableau, pendant que le KPI d'en-tete affichait, lui, la valeur
            // filtree. Deux chiffres contradictoires sur un seul ecran — le
            // defaut meme que ce chantier existe pour tuer.
            //
            // Le filtre est pose a l'INGESTION, pas dans la branche : il couvre
            // ainsi les trois branches et tout futur lecteur de ce tableau.
            //
            // Sans classe (nullable), impossible de savoir de quel systeme releve
            // la note : on n'ecarte rien plutot que d'ecarter au hasard.
            if ($classe && ! CoherenceSystemeAcademique::matiereRetenue($matiere, $classe, 'resultats etudiant/note')) {
                continue;
            }

            // Initialize if this is the first note for this matière
            if (! isset($notesByMatiere[$matiere_id])) {
                $notesByMatiere[$matiere_id] = [
                    'matiere' => $matiere, // Use the freshly retrieved matiere
                    'notes' => [],
                    'calculations' => [], // Add storage for calculations
                    'total_points' => 0,
                    'total_coefficients' => 0,
                    // `null` = aucune note exploitable, distinct d'une moyenne de 0 :
                    // la moyenne generale plus bas compte la seconde, pas la premiere.
                    'moyenne' => null,
                    'origin' => in_array($matiere_id, $classeMatieresIds, true) ? 'classe' : 'notes',
                ];
                \Log::debug("Initialized new entry in notesByMatiere for matiere {$matiere->name} (ID: {$matiere->id})");
            }

            // CORRECTION AMÉLIORÉE: Vérification supplémentaire pour s'assurer que nous traitons la bonne note
            \Log::debug("Note {$note->id} VALUE CHECK: note field = {$note->note}, valeur field = {$note->valeur}");

            // Une absence ne compte pas dans la moyenne de la matiere, comme a
            // la generation officielle (`computeMoyenneFromNotesData()`). Elle
            // restait comptee pour 0 ici : 14 et une absence rendaient 7, la ou
            // le bulletin imprime 14. Gardee pour l'affichage, et comptee pour
            // trancher le cas « absences seulement » plus bas.
            if ($note->is_absent) {
                $notesByMatiere[$matiere_id]['notes'][] = $note;
                $notesByMatiere[$matiere_id]['absences'] = ($notesByMatiere[$matiere_id]['absences'] ?? 0) + 1;

                continue;
            }

            // Only use notes with evaluations that have a valid bareme
            if ($note->evaluation->bareme > 0) {
                // CORRECTION AMÉLIORÉE: Accès direct aux valeurs numériques pour éviter tout problème de
                // conversion ou de référence. Utiliser la fonction floatval pour s'assurer que nous avons une valeur numérique.
                $noteValue = is_numeric($note->note) ? floatval($note->note) : (is_numeric($note->valeur) ? floatval($note->valeur) : 0);
                $bareme = $note->evaluation->bareme > 0 ? floatval($note->evaluation->bareme) : 20;

                if ($noteValue === 'Absent' || ! is_numeric($noteValue)) {
                    $normalized = 0;
                    $nonNumericNotes++;
                } else {
                    $normalized = ($noteValue / $bareme) * 20;
                }

                $coefficient = $note->evaluation->coefficient ? floatval($note->evaluation->coefficient) : 1;
                $ponderation = $normalized * $coefficient;

                \Log::debug("CALCULATION for note {$note->id}: noteValue={$noteValue}, coefficient={$coefficient}, bareme={$bareme} => ponderation={$ponderation}");

                // CORRECTION AMÉLIORÉE: Ajouter explicitement les valeurs aux tableaux en utilisant des structures claires
                // Cela évite tout problème de référence ou de partage d'objets en mémoire
                $noteRef = [
                    'id' => $note->id,
                    'value' => $noteValue,
                    'coefficient' => $coefficient,
                    'ponderation' => $ponderation,
                    'normalized' => $normalized,
                ];

                // Store both the calculation structure AND the original note object to maintain view compatibility
                $notesByMatiere[$matiere_id]['notes'][] = $note; // Keep the full note object for the view
                $notesByMatiere[$matiere_id]['calculations'][] = $noteRef; // Store calculations separately
                $notesByMatiere[$matiere_id]['total_points'] += $ponderation;
                $notesByMatiere[$matiere_id]['total_coefficients'] += $coefficient;
            }
        }

        // Calculate average for each matière and overall weighted average.
        // Bug historique : `total_coefficients` était utilisé à la fois pour le calcul
        // interne de la moyenne matière (somme des coefs évals) ET pour l'affichage
        // du coeff dans la liste. On dissocie maintenant `matiere_coefficient` (coeff
        // de la matière dans la classe via BulletinService) du total interne d'évals.
        $moyenneGenerale = 0;
        $countValidMatieres = 0;

        foreach ($notesByMatiere as $matiere_id => &$matiereData) {
            // Coefficient introuvable : la page reste lisible au coefficient 1.
            $matiereData['matiere_coefficient'] = $this->coefficientOfficielOuNull((int) $matiere_id, $classe, $annee_universitaire_id) ?: 1;

            if ($matiereData['total_coefficients'] > 0) {
                $matiereData['moyenne'] = $matiereData['total_points'] / $matiereData['total_coefficients'];

                // For overall average, we treat each matière equally
                // You might want to adjust this to use matière coefficients
                $moyenneGenerale += $matiereData['moyenne'];
                $countValidMatieres++;
            } elseif (($matiereData['absences'] ?? 0) > 0) {
                // Absences seulement : 0 ou « pas de moyenne », selon le reglage.
                $matiereData['moyenne'] = app(\App\Services\NoteCalculationService::class)->moyenneSansNoteComptable();
            }
        }

        // Calculate the overall moyenne générale
        $moyenneGenerale = $countValidMatieres > 0 ? $moyenneGenerale / $countValidMatieres : 0;

        // NOUVELLE LOGIQUE: Intégrer les moyennes manuelles depuis esbtp_resultats (même logique que previewMoyennes)
        $resultats = \App\Models\ESBTPResultat::where('etudiant_id', $id)
            ->when($classe_id, function ($query) use ($classe_id) {
                return $query->where('classe_id', $classe_id);
            })
            ->when($periode !== 'annuel', function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->when($annee_universitaire_id, function ($query) use ($annee_universitaire_id) {
                return $query->where('annee_universitaire_id', $annee_universitaire_id);
            })
            ->with('matiere')
            ->get();

        // Intégrer les moyennes manuelles (elles l'emportent sur les calculées - priorité Manuel)
        $moyenneGeneraleRecalculee = 0;
        $countMatieresFinales = 0;

        foreach ($resultats as $resultat) {
            if (! $resultat->matiere) {
                continue;
            }

            // Second chemin d'ingestion du meme tableau — voir le commentaire
            // jumeau dans la boucle des notes. Dans `BulletinService`, filtrer
            // un seul des deux chemins revenait a n'en filtrer aucun.
            if ($classe && ! CoherenceSystemeAcademique::matiereRetenue($resultat->matiere, $classe, 'resultats etudiant/moyenne enregistree')) {
                continue;
            }

            $matiere_id = $resultat->matiere_id;

            // Si la matière n'existe pas encore dans notesByMatiere, la créer
            if (! isset($notesByMatiere[$matiere_id])) {
                $matiereCoefOfficiel = $this->coefficientOfficielOuNull((int) $matiere_id, $classe, $annee_universitaire_id) ?: ($resultat->coefficient ?: 1);

                $notesByMatiere[$matiere_id] = [
                    'matiere' => $resultat->matiere,
                    'notes' => [],
                    'calculations' => [],
                    'total_points' => 0,
                    'total_coefficients' => $resultat->coefficient,
                    'matiere_coefficient' => $matiereCoefOfficiel,
                    'moyenne' => null,
                ];
            }

            // Les moyennes manuelles écrasent toujours les calculées
            $notesByMatiere[$matiere_id]['moyenne'] = $resultat->moyenne;
            $notesByMatiere[$matiere_id]['source'] = 'manuelle';
            $notesByMatiere[$matiere_id]['total_coefficients'] = $resultat->coefficient;
            // Conserve matiere_coefficient déjà calculé (officiel) — NE PAS l'écraser
            if (! isset($notesByMatiere[$matiere_id]['matiere_coefficient'])) {
                $notesByMatiere[$matiere_id]['matiere_coefficient'] = $resultat->coefficient ?: 1;
            }
        }

        // Marquer les moyennes calculées qui n'ont pas été écrasées
        foreach ($notesByMatiere as $matiere_id => &$matiereData) {
            if (! isset($matiereData['source'])) {
                $matiereData['source'] = 'calculee';
            }
        }
        unset($matiereData);

        // NE PAS ajouter ici les matières sans note ni résultat manuel : Marcel ne veut
        // voir QUE les matières qui ont au moins une note évaluée OU une moyenne manuelle.
        // (Précédente version polluait la liste avec des matières fantômes 'aucune_saisie'
        // affichées 0.00/20 INSUFFISANT alors qu'aucune saisie n'existe.)

        // Recalculer la moyenne générale PONDÉRÉE par le COEFFICIENT DE LA MATIÈRE
        // (source canonique = esbtp_matiere_coefficients via BulletinService).
        // Bug historique : utilisait total_coefficients = somme des coefs ÉVALUATIONS
        // → erroné. Le coef d'une éval pondère uniquement les notes INTRA-matière
        // (moyenne matière). Le coef MATIÈRE pondère la moyenne matière dans la
        // moyenne générale du bulletin. Les 2 niveaux sont distincts (BulletinService::calculerMoyennePonderee).
        $sommePoints = 0;
        $sommeCoefs = 0;
        foreach ($notesByMatiere as $matiere_id => $matiereData) {
            $matCoef = $matiereData['matiere_coefficient'] ?? $matiereData['total_coefficients'] ?? 1;
            // Une moyenne de 0 est une moyenne : elle compte. Seule l'absence de
            // moyenne (`null`) est ecartee. Le filtre `> 0` d'avant faisait passer
            // 14 (coef 2) et 0 (coef 1) pour 14,00 au lieu de 9,33.
            if ($matiereData['moyenne'] !== null && $matCoef > 0) {
                $sommePoints += $matiereData['moyenne'] * $matCoef;
                $sommeCoefs += $matCoef;
            }
        }
        // Rien de compte = aucune note : `null`, pas 0. Les zeros comptant desormais, la somme suffit.
        $moyenneGenerale = $sommeCoefs > 0 ? $sommePoints / $sommeCoefs : null;

        \Log::info('Student Result Calculations', [
            'student_id' => $id,
            'matieres_count' => count($notesByMatiere),
            'moyenne_generale' => $moyenneGenerale,
            'non_numeric_notes' => $nonNumericNotes,
        ]);

        // Calcul de la note d'assiduité (cohérent avec le bulletin PDF)
        $afficherNoteAssiduite = \App\Helpers\SettingsHelper::drapeau('bulletin_show_attendance_note', true);
        $noteAssiduite = 0;
        $moyenneAvecAssiduite = $moyenneGenerale;

        if ($afficherNoteAssiduite && $classe && $anneeUniversitaire) {
            $absences = $this->absenceService->calculerDetailAbsences(
                $etudiant->id,
                $classe->id,
                $anneeUniversitaire->date_debut ?? null,
                $anneeUniversitaire->date_fin ?? null,
                $anneeUniversitaire->id,
                $periode ?: 'annuel'
            );
            $noteAssiduite = $this->bulletinService->resolveAttendanceNote($absences['justifiees'] ?? 0, $absences['non_justifiees'] ?? 0);
            $moyenneAvecAssiduite = $moyenneGenerale === null ? null : $moyenneGenerale + $noteAssiduite;
        }

        $semesterWeights = $this->bulletinService->getSemesterWeights($classe);
        $annualSnapshot = $classe
            ? $this->currentResultSnapshotService->getAnnualSnapshot($etudiant->id, $classe->id, $annee_universitaire_id)
            : null;

        // Moyennes semestrielles incluant l'assiduité : le snapshot vivant fait foi, son `null` veut dire
        // « aucune note ». Pas de repli. Il rendait la moyenne courante (0 faute de note) sur l'onglet ouvert,
        // un bulletin officiel périmé sur l'autre, et sans classe il lisait les notes de toutes les années
        // jusqu'à lever « Classe invalide ». Le bulletin officiel d'un semestre reste lisible dans le bandeau
        // « Officiel » de l'onglet de CE semestre ; la moyenne annuelle suit la politique configuree
        // (S1+S2 ou S2 de specialite pour un etudiant oriente).
        $moyenneSemestre1 = $annualSnapshot['semester_snapshots']['semestre1']['effective_total'] ?? null;
        $moyenneSemestre2 = $annualSnapshot['semester_snapshots']['semestre2']['effective_total'] ?? null;
        $annualState = $annualSnapshot['state'] ?? null;
        $annualClassMap = $annualSnapshot['class_map'] ?? [];
        $annualS1ClassId = (int) ($annualClassMap['semestre1_classe_id'] ?? $classe?->id ?? 0);
        $annualS2ClassId = (int) ($annualClassMap['semestre2_classe_id'] ?? $classe?->id ?? 0);
        $moyenneAnnuelle = in_array($annualState, ['annual_complete', 'annual_complete_no_coefficients'], true)
            ? ($annualSnapshot['effective_total'] ?? null)
            : ($classe
                ? $this->bulletinService->calculateConfiguredAnnualAverage(
                    $moyenneSemestre1,
                    $moyenneSemestre2,
                    $semesterWeights,
                    $annualS1ClassId,
                    $annualS2ClassId
                )
                : null);
        $detailUiState = $this->buildAnnualDetailUiState(
            $periode,
            $moyenneSemestre1,
            $moyenneSemestre2,
            $moyenneAnnuelle,
            $annualState
        );
        $bulletinWorkflowPeriode = $detailUiState['bulletin_workflow_periode'];
        $bulletinWorkflowPeriodeLabel = $detailUiState['bulletin_workflow_periode_label'];
        if (! $classe) {
            // Sans coefficient officiel, jauge et pied de tableau afficheraient une moyenne au coefficient 1, verdict compris.
            \Log::warning('Resultats etudiant : fiche ouverte sans classe, aucune moyenne affichee', ['etudiant_id' => $etudiant->id, 'annee_universitaire_id' => $annee_universitaire_id]);
            $moyenneGenerale = $moyenneAvecAssiduite = null;
            $detailUiState['state'] = 'annual_unresolved';
            $detailUiState['display_average'] = null;
        }
        $bulletinConsistency = $classe
            ? $this->bulletinConsistencyService->getSnapshot(
                $etudiant->id,
                $classe->id,
                $annee_universitaire_id,
                $bulletinWorkflowPeriode
            )
            : null;

        // Matieres dont la moyenne persiste alors qu'aucune note ne la porte
        // plus sur cette periode. Le calcul « courant » les inclut lui aussi --
        // il fusionne les moyennes enregistrees -- donc aucun ecart n'apparait
        // entre l'officiel et le courant : les deux affichent la meme valeur
        // periemee. C'est pourquoi il faut le dire ici explicitement.
        $moyennesSansNote = $classe
            ? $this->bulletinService->moyennesSansNotePourEtudiant(
                (int) $etudiant->id,
                (int) $classe->id,
                (int) $annee_universitaire_id,
                (string) $bulletinWorkflowPeriode
            )
            : [];

        if ($bulletinConsistency && in_array($periode, ['semestre1', 'semestre2'], true)) {
            $moyenneGenerale = $bulletinConsistency['current_recomputed_raw_total'] ?? $moyenneGenerale;
            $noteAssiduite = $bulletinConsistency['current_recomputed_note_assiduite'] ?? $noteAssiduite;
            $moyenneAvecAssiduite = $bulletinConsistency['current_recomputed_effective_total'] ?? $moyenneAvecAssiduite;

            $notesByMatiere = $this->moyennesDeLApercu->notesDetailleesDepuisLeSnapshot($bulletinConsistency['current_subjects'] ?? [], $notes);
            $detailUiState = $this->buildAnnualDetailUiState($periode, $moyenneSemestre1, $moyenneSemestre2, $moyenneAnnuelle);
        } elseif ($bulletinConsistency && ($detailUiState['state'] ?? null) === 'annual_incomplete') {
            $notesByMatiere = $this->overlayConsistencySubjectLabels(
                $notesByMatiere,
                $bulletinConsistency['current_subjects'] ?? []
            );
        } elseif (
            $bulletinConsistency
            && $periode === 'annuel'
            && ($detailUiState['state'] ?? null) === 'standard'
            && $notes->isNotEmpty()
        ) {
            $mappedSubjects = $this->moyennesDeLApercu->notesDetailleesDepuisLeSnapshot(
                $bulletinConsistency['current_subjects'] ?? [],
                $notes
            );

            if (! empty($mappedSubjects)) {
                $notesByMatiere = $mappedSubjects;
            }

            $moyenneGenerale = null;
            $moyenneAvecAssiduite = null;
            $detailUiState['state'] = 'annual_unresolved';
            $detailUiState['display_average'] = null;
        }

        // Onglet annuel : la moyenne affichee est annuelle alors que $notesByMatiere reste
        // scope au semestre primaire. On expose donc le detail par semestre (S1 tronc commun
        // + S2 specialite) pour que chaque tableau se reconcilie avec sa propre moyenne.
        $annualSubjectBlocks = $periode === 'annuel'
            ? $this->buildAnnualSubjectBlocks($annualSnapshot, $notes)
            : [];

        // Les classes de chaque semestre, pour que la page dise le parcours au
        // lieu de le laisser deviner.
        $parcoursSemestres = collect($classeParSemestre)
            ->filter()
            ->map(fn ($id) => ESBTPClasse::select('id', 'name')->find($id))
            ->filter()
            ->all();

        // Rang de la moyenne annuelle COMPLETE dans la classe propriétaire,
        // qui est par défaut la spécialisation S2, et non le TC du S1.
        $rangAnnuel = null;
        $classeRangAnnuel = null;
        if ($annee_universitaire_id && $annualSnapshot
            && in_array($annualSnapshot['state'] ?? '', ['annual_complete', 'annual_complete_no_coefficients'], true)) {
            $mapRang = $annualSnapshot['class_map'] ?? [];
            if (! empty($mapRang['semestre1_classe_id']) && ! empty($mapRang['semestre2_classe_id'])) {
                $classeRangId = app(\App\Domain\BtsTroncCommun\BtsAnnualRankingPolicy::class)->classeDeRang($mapRang);
                $rangAnnuel = app(\App\Services\RankingService::class)->calculerRangPourEtudiant(
                    (int) $etudiant->id, $classeRangId, (int) $annee_universitaire_id, 'annuel'
                );
                $classeRangAnnuel = ESBTPClasse::find($classeRangId);
            }
        }

        return view('esbtp.resultats.etudiant', compact(
            'etudiant',
            'inscription',
            'classe',
            'classe_id',
            'parcoursSemestres',
            'anneeUniversitaire',
            'notes',
            'notesByMatiere',
            'moyennesSansNote',
            'annualSubjectBlocks',
            'moyenneGenerale',
            'moyenneAvecAssiduite',
            'noteAssiduite',
            'afficherNoteAssiduite',
            'semestre',
            'periode',
            'annee_universitaire_id',
            'annee_id',
            'classes',
            'anneesUniversitaires',
            'inscriptionMap',
            'periodes',
            'moyenneSemestre1',
            'moyenneSemestre2',
            'moyenneAnnuelle',
            'rangAnnuel',
            'classeRangAnnuel',
            'semesterWeights',
            'include_all_statuses',
            'detailUiState',
            'bulletinWorkflowPeriode',
            'bulletinWorkflowPeriodeLabel',
            'bulletinConsistency',
            'inscriptionWorkflowAlert',
            'btsJourney'
        ));
    }

    /**
     * Coefficient officiel de la matiere dans la classe, ou null. Sans classe
     * (inscription supprimee, lien du chatbot), rien a lire : la page le journalise une fois.
     */
    private function coefficientOfficielOuNull(int $matiereId, ?ESBTPClasse $classe, $anneeId): ?float
    {
        try {
            return $classe ? $this->bulletinService->getCoefficientForCombination($matiereId, (int) $classe->id, (int) $anneeId) : null;
        } catch (\RuntimeException $e) {
            \Log::warning('Resultats etudiant : coefficient introuvable, repli applique', ['matiere_id' => $matiereId, 'classe_id' => $classe?->id, 'raison' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Le total de la cohorte, et ses KPI en page 1 seulement : ils portent sur
     * toute la cohorte et ne changent pas d'une page a l'autre, et l'ecran ne
     * les lit qu'en page 1 (`updateKpis()` ignore un `null`). Les pages
     * suivantes rendent la cle `kpis` a `null`.
     *
     * @return array{0: int, 1: ?array}
     */
    private function totalEtKpis($studentsQuery, int $page, $classeId, $anneeId, $semestre): array
    {
        if ($page !== 1) {
            return [(clone $studentsQuery)->count(), null];
        }

        $studentIds = (clone $studentsQuery)->pluck('id');

        $kpis = $this->bulletinService->computeResultatsKpis($studentIds, $classeId, $anneeId, $semestre);

        return [$studentIds->count(), app(\App\Domain\Bulletins\EtatDesResultats::class)->completer($kpis)];
    }

    /**
     * La reponse JSON d'une page de la liste : `html` pour l'ecran (tableau
     * complet en page 1, lignes seules ensuite) et le contrat du defilement
     * infini (App\Support\ListeInfinie), lu par public/js/liste-infinie.js,
     * qui ne demande que les pages suivantes.
     */
    private function reponseDeLaListe(Request $request, $etudiants, array $viewData, int $total, int $page, int $perPage, ?array $kpis): \Illuminate\Http\JsonResponse
    {
        $paginateurListe = new \Illuminate\Pagination\LengthAwarePaginator(
            $etudiants, $total, max(1, $perPage), max(1, $page), ['path' => $request->url()]
        );
        $viewData['paginateurListe'] = $paginateurListe;

        $html = view($page === 1 ? 'esbtp.resultats.partials.liste-etudiants' : 'esbtp.resultats.partials.lignes-etudiants', $viewData)->render();

        return response()->json([
            'html' => $html,
            'total' => $total,
            'current_page' => $page,
            'has_more' => ($page * $perPage) < $total,
            'loaded_count' => $etudiants->count(),
            'kpis' => $kpis,
            'success' => true,
            'rows_html' => $page === 1 ? null : $html,
            'pagination' => \App\Support\ListeInfinie::pagination($paginateurListe),
        ]);
    }

    /**
     * Load students with lazy loading pagination for AJAX requests
     */
    public function loadEtudiants(Request $request)
    {
        $page = $request->get('page', 1);
        $perPage = $request->get('per_page', 50);
        $classe_id = $request->get('classe_id');
        $semestre = $request->get('semestre');
        $detail_periode = $semestre ? 'semestre'.$semestre : 'annuel';
        $annee_universitaire_id = $request->get('annee_universitaire_id');
        $include_all_statuses = $request->get('include_all_statuses', true);

        try {
            // La periode decide de la cohorte : au semestre 1, une classe de
            // tronc commun porte encore ses etudiants passes en specialite.
            $studentsQuery = $this->bulletinService->buildEtudiantsQuery($classe_id, $annee_universitaire_id, $include_all_statuses, $detail_periode);
            [$total, $kpis] = $this->totalEtKpis($studentsQuery, (int) $page, $classe_id, $annee_universitaire_id, $semestre);
            $etudiants = (clone $studentsQuery)->skip(($page - 1) * $perPage)->take($perPage)->get();

            $moyennes = [];
            $rangs = [];
            $bulletins = [];
            $annualValueStatuses = [];
            $coefficientsMissingMap = [];
            $effectifsRang = [];

            if ($etudiants->count() > 0) {
                $calcul = $this->moyennesDeLaListe->calculer($etudiants, $classe_id, $annee_universitaire_id, $semestre);
                $moyennes = $calcul['moyennes'];
                $rangs = $calcul['rangs'];
                $effectifsRang = $calcul['effectifs_rang'];
                $annualValueStatuses = $calcul['statuts_annuels'];
                $coefficientsMissingMap = $calcul['coefficients_manquants'];

                $this->bulletinService->getStudentBulletins($etudiants, $classe_id, $annee_universitaire_id, $semestre, $bulletins);

                // Sans classe choisie, la liste affiche la classe de chaque eleve :
                // chargee ici en une requete plutot qu'une par ligne au rendu.
                if (! $classe_id) {
                    $etudiants->loadMissing('inscriptions.classe');
                }
            }

            // Determine which template to use
            $classe = $classe_id ? ESBTPClasse::find($classe_id) : null;
            $viewData = compact('etudiants', 'moyennes', 'rangs', 'bulletins', 'classe', 'annualValueStatuses', 'effectifsRang') + [
                'annee_id' => $annee_universitaire_id,
                'detail_periode' => $detail_periode,
                'include_all_statuses' => (bool) $include_all_statuses,
                'attendanceNoteEnabled' => $this->bulletinService->isAttendanceNoteEnabled(),
                'studentWorkflowAlerts' => InscriptionWorkflowAlertPresenter::forStudents($etudiants, $annee_universitaire_id, $classe_id),
                'coefficientsMissingMap' => $coefficientsMissingMap,
            ];

            return $this->reponseDeLaListe($request, $etudiants, $viewData, (int) $total, (int) $page, (int) $perPage, $kpis);

        } catch (\Exception $e) {
            \Log::error('Erreur lors du chargement lazy des étudiants', [
                'error' => $e->getMessage(),
                'page' => $page,
                'classe_id' => $classe_id,
            ]);

            return response()->json([
                'error' => 'Erreur lors du chargement des étudiants',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Affiche l'interface d'édition groupée des résultats d'une classe
     *
     * @param  ESBTPClasse  $classe
     * @return \Illuminate\Http\Response
     */
    public function editResultatsClasse(ResultatsFilterRequest $request, $id)
    {
        $semestre = $request->semestre;
        $periode = $semestre ? 'semestre'.$semestre : null;
        $annee_universitaire_id = $request->annee_universitaire_id;
        $include_all_statuses = $request->has('include_all_statuses');

        // Get current academic year if not specified
        if (! $annee_universitaire_id) {
            $annee_universitaire_id = ESBTPAnneeUniversitaire::where('is_current', true)->first()->id ?? null;
        }

        $classe_id = $id;
        $classe = ESBTPClasse::with(['matieres' => function ($query) {
            $query->withPivot('coefficient');
        }, 'filiere', 'niveau'])->findOrFail($classe_id);

        // Meme refus que sur l'apercu individuel : cette grille ecrit dans
        // `esbtp_resultats`, la table du bulletin BTS. Sur une classe LMD
        // atteinte par URL forgee, elle rendait soit une grille vide, soit —
        // sur une instance mixte ou le parcours LMD pointe une vraie filiere
        // BTS — une grille INSAUVEGARDABLE, le garde refusant toute la classe.
        // C'est litteralement le defaut que ce chantier a nomme deux commits
        // plus tot, sur la methode voisine du meme fichier.
        abort_if(
            CoherenceSystemeAcademique::classeEstLmd($classe->systeme_academique),
            422,
            'Cette classe est LMD. Utilisez /esbtp/lmd/bulletins pour ses releves.'
        );

        // Get students through inscriptions
        $studentsQuery = ESBTPEtudiant::whereHas('inscriptions', function ($query) use ($classe_id, $annee_universitaire_id, $include_all_statuses) {
            $query->where('classe_id', $classe_id)
                ->where('annee_universitaire_id', $annee_universitaire_id);

            if (! $include_all_statuses) {
                $query->where('status', 'active');
            }
        })->with('user');

        $students = $studentsQuery->get()->sortBy(function ($student) {
            return $student->nom.' '.$student->prenoms;
        })->values();

        // Get enseignants from planning général based on class filiere + niveau combination
        // Récupérer les planifications pour la combinaison filière + niveau de cette classe
        $planifications = \DB::table('esbtp_planifications_academiques')
            ->where('filiere_id', $classe->filiere_id)
            ->where('niveau_etude_id', $classe->niveau_etude_id)
            ->where('annee_universitaire_id', $annee_universitaire_id)
            ->pluck('id');

        // Récupérer les enseignants assignés dans ces planifications (via planning général)
        $enseignantIdsFromPlanning = \DB::table('esbtp_planification_teachers')
            ->whereIn('planification_id', $planifications)
            ->pluck('teacher_id')
            ->unique();

        // Récupérer les enseignants avec leurs infos complètes
        $enseignants = \App\Models\ESBTPTeacher::with('user')
            ->whereIn('id', $enseignantIdsFromPlanning)
            ->where('is_active', true)
            ->get();

        // Fallback: si aucun enseignant trouvé dans planning général, prendre tous les actifs
        if ($enseignants->isEmpty()) {
            \Log::warning('Aucun enseignant trouvé dans planning général pour classe', [
                'classe_id' => $classe_id,
                'filiere_id' => $classe->filiere_id,
                'niveau_id' => $classe->niveau_etude_id,
            ]);
            $enseignants = \App\Models\ESBTPTeacher::with('user')->where('is_active', true)->get();
        }

        // Get all matieres for the class based on filiere + niveau combination
        $classeFiliereId = $classe->filiere_id;
        $classeNiveauId = $classe->niveau_etude_id;

        // `btsOnly()` : ce croisement des deux pivots PLATS est le troisieme
        // chemin par lequel une ECUE arrivait sur cet ecran. Sa grille poste vers
        // `bulkUpdateMoyennes()`, dont la transaction evite l'etat partiel — mais
        // une valeur saisie sur l'ECUE faisait refuser TOUTE la classe.
        $matieres = ESBTPMatiere::with(['filieres:id,name,code', 'niveaux:id,name,code'])
            ->btsOnly()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->filter(function (ESBTPMatiere $matiere) use ($classeFiliereId, $classeNiveauId) {
                if (! $classeFiliereId || ! $classeNiveauId) {
                    return false;
                }

                return $matiere->filieres->pluck('id')->contains($classeFiliereId)
                    && $matiere->niveaux->pluck('id')->contains($classeNiveauId);
            })
            ->values()
            ->map(function (ESBTPMatiere $matiere) use ($classe, $annee_universitaire_id) {
                // Récupérer le coefficient SANS lancer d'exception
                try {
                    $coefficient = $this->bulletinService->getCoefficientForCombination(
                        $matiere->id,
                        $classe->id,
                        $annee_universitaire_id
                    );
                } catch (\RuntimeException $exception) {
                    // Fallback: utiliser 1 comme valeur par défaut au lieu de bloquer
                    $coefficient = 1;
                    \Log::info("Coefficient manquant pour matière {$matiere->id} dans editResultatsClasse, utilisation du défaut: 1");
                }

                $matiere->pivot = (object) [
                    'coefficient' => $coefficient,
                ];

                return $matiere;
            });

        // Get existing resultats for this class/periode/annee
        $resultats = \App\Models\ESBTPResultat::where('classe_id', $classe_id)
            ->when($periode, function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->when($annee_universitaire_id, function ($query) use ($annee_universitaire_id) {
                return $query->where('annee_universitaire_id', $annee_universitaire_id);
            })
            ->with(['etudiant', 'matiere'])
            ->get()
            ->groupBy('etudiant_id');

        // NOUVELLE LOGIQUE: Calculer les moyennes automatiques depuis les évaluations pour chaque étudiant
        $moyennesCalculees = [];
        foreach ($students as $student) {
            $moyennesCalculees[$student->id] = $this->bulletinService->calculateMoyennesForStudent(
                $student->id,
                $classe_id,
                $periode,
                $annee_universitaire_id,
                $matieres
            );
        }

        // Get absences from bulletins table (not esbtp_absences which is for cours tracking)
        $absences = ESBTPBulletin::whereIn('etudiant_id', $students->pluck('id'))
            ->where('classe_id', $classe_id)
            ->when($periode, function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->when($annee_universitaire_id, function ($query) use ($annee_universitaire_id) {
                return $query->where('annee_universitaire_id', $annee_universitaire_id);
            })
            ->get()
            ->keyBy('etudiant_id');

        // Périodes disponibles
        $periodes = [
            'semestre1' => 'Premier Semestre',
            'semestre2' => 'Deuxième Semestre',
        ];

        // Récupérer toutes les années universitaires
        $annees_universitaires = ESBTPAnneeUniversitaire::orderBy('annee_debut', 'desc')->get();
        $anneeUniversitaire = ESBTPAnneeUniversitaire::find($annee_universitaire_id);

        // KPIs
        //
        // Le numerateur se compte sur les MEMES matieres que le denominateur.
        // Depuis que `$matieres` est filtre, une ligne heritee sur une matiere
        // d'un autre systeme gonflait le compte sans gonfler l'attendu : 30
        // eleves x 10 matieres = 300 attendus, 330 lignes, soit 110 % de
        // completion.
        $idsDesMatieresAffichees = $matieres->pluck('id')->all();

        $resultatsComptes = $resultats->sum(function ($group) use ($idsDesMatieresAffichees) {
            return $group->whereIn('matiere_id', $idsDesMatieresAffichees)->count();
        });

        $kpis = [
            'total_students' => $students->count(),
            'total_matieres' => $matieres->count(),
            'total_resultats' => $resultatsComptes,
            'completion_rate' => $students->count() > 0 && $matieres->count() > 0
                ? round(($resultatsComptes / ($students->count() * $matieres->count())) * 100, 1)
                : 0,
        ];

        // Récupérer les enseignants spécifiques à chaque matière depuis planning général
        $enseignantsParMatiere = [];
        foreach ($matieres as $matiere) {
            // Récupérer la planification pour cette matière + combinaison classe
            $planification = \DB::table('esbtp_planifications_academiques')
                ->where('matiere_id', $matiere->id)
                ->where('filiere_id', $classe->filiere_id)
                ->where('niveau_etude_id', $classe->niveau_etude_id)
                ->where('annee_universitaire_id', $annee_universitaire_id)
                ->first();

            if ($planification) {
                // Récupérer les enseignants assignés dans cette planification
                $enseignantIds = \DB::table('esbtp_planification_teachers')
                    ->where('planification_id', $planification->id)
                    ->pluck('teacher_id');

                // Récupérer les enseignants avec leurs infos complètes
                $enseignantsMatiere = \App\Models\ESBTPTeacher::with('user')
                    ->whereIn('id', $enseignantIds)
                    ->where('is_active', true)
                    ->get();

                $enseignantsParMatiere[$matiere->id] = $enseignantsMatiere;
            } else {
                // Fallback: utiliser tous les enseignants si planning non configuré
                $enseignantsParMatiere[$matiere->id] = $enseignants;
            }
        }

        // Récupérer les professeurs déjà assignés depuis les bulletins pour pré-remplir le modal
        $professeursGroupes = [];

        // Prendre un bulletin exemple pour cette classe/période (peu importe l'étudiant car professeurs identiques)
        $sampleBulletin = ESBTPBulletin::where('classe_id', $classe_id)
            ->when($periode, function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->when($annee_universitaire_id, function ($query) use ($annee_universitaire_id) {
                return $query->where('annee_universitaire_id', $annee_universitaire_id);
            })
            ->whereNotNull('professeurs')
            ->first();

        if ($sampleBulletin && $sampleBulletin->professeurs) {
            // Décode le JSON: {"matiere_id": "Teacher Name", ...}
            $professeursJson = json_decode($sampleBulletin->professeurs, true) ?: [];

            \Log::info('📋 Professeurs déjà assignés récupérés depuis bulletin', [
                'bulletin_id' => $sampleBulletin->id,
                'professeurs_json' => $professeursJson,
            ]);

            // Mapper les noms vers les IDs des enseignants
            foreach ($professeursJson as $matiereId => $teacherName) {
                // Ignorer les valeurs null ou vides
                if (empty($teacherName)) {
                    continue;
                }

                // Chercher l'enseignant par nom dans la liste des enseignants disponibles pour cette matière
                $enseignantsDeMatiere = $enseignantsParMatiere[$matiereId] ?? collect();

                $foundTeacher = $enseignantsDeMatiere->first(function ($enseignant) use ($teacherName) {
                    return $enseignant->user && $enseignant->user->name === $teacherName;
                });

                if ($foundTeacher) {
                    $professeursGroupes[$matiereId] = $foundTeacher->id;
                    \Log::debug("✅ Mapped matiere {$matiereId}: '{$teacherName}' → teacher_id {$foundTeacher->id}");
                } else {
                    \Log::warning("⚠️ Could not find teacher_id for matiere {$matiereId}: '{$teacherName}'");
                }
            }

            \Log::info('🔄 Mapping professeurs groupés final', [
                'professeursGroupes' => $professeursGroupes,
            ]);
        } else {
            \Log::info('ℹ️ Aucun bulletin avec professeurs trouvé pour pré-remplir le modal', [
                'classe_id' => $classe_id,
                'periode' => $periode,
                'annee_universitaire_id' => $annee_universitaire_id,
            ]);
        }

        $attendanceNoteRules = $this->bulletinService->getAttendanceNoteSettings();
        $attendanceRule = $this->bulletinService->getAttendanceNoteRule()->toArray();
        $attendanceNoteEnabled = $this->bulletinService->isAttendanceNoteEnabled();

        return view('esbtp.resultats.classe-edit', compact(
            'classe',
            'students',
            'matieres',
            'enseignants',
            'enseignantsParMatiere',
            'professeursGroupes',
            'resultats',
            'absences',
            'semestre',
            'periode',
            'periodes',
            'annee_universitaire_id',
            'annees_universitaires',
            'anneeUniversitaire',
            'include_all_statuses',
            'kpis',
            'moyennesCalculees',
            'attendanceNoteRules',
            'attendanceRule',
            'attendanceNoteEnabled'
        ));
    }

    /**
     * Récupérer les moyennes existantes pour les étudiants sélectionnés
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMoyennes(GetMoyennesRequest $request)
    {
        $periode = $request->semestre ? 'semestre'.$request->semestre : null;

        $query = ESBTPResultat::where('classe_id', $request->classe_id)
            ->where('annee_universitaire_id', $request->annee_universitaire_id)
            ->when($periode, function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->whereIn('etudiant_id', $request->etudiant_ids);

        // Handle single matiere_id or multiple matiere_ids
        if ($request->has('matiere_id') && $request->matiere_id) {
            $query->where('matiere_id', $request->matiere_id);
        } elseif ($request->has('matiere_ids') && ! empty($request->matiere_ids)) {
            $query->whereIn('matiere_id', $request->matiere_ids);
        }

        $resultats = $query->get();

        // NOUVELLE LOGIQUE: Calculer les moyennes automatiques pour enrichir les résultats
        // Récupérer les matières concernées
        $matiereIds = $request->has('matiere_id') && $request->matiere_id
            ? [$request->matiere_id]
            : ($request->has('matiere_ids') ? $request->matiere_ids : []);

        $matieres = ! empty($matiereIds)
            ? ESBTPMatiere::whereIn('id', $matiereIds)->get()
            : ESBTPMatiere::where('is_active', true)->get();

        // Calculer les moyennes pour chaque étudiant
        $moyennesCalculees = [];
        foreach ($request->etudiant_ids as $etudiantId) {
            if ($periode) {
                $snapshot = $this->currentResultSnapshotService->getSemesterSnapshot(
                    $etudiantId,
                    $request->classe_id,
                    $request->annee_universitaire_id,
                    $periode
                );
                $moyennesCalculees[$etudiantId] = collect($snapshot['subjects'] ?? [])
                    ->keyBy('matiere_id')
                    ->map(fn (array $subject) => [
                        'moyenne' => $subject['moyenne'] ?? null,
                        'source' => $subject['source'] ?? 'calculee',
                    ])
                    ->all();
            } else {
                $moyennesCalculees[$etudiantId] = $this->bulletinService->calculateMoyennesForStudent(
                    $etudiantId,
                    $request->classe_id,
                    $periode,
                    $request->annee_universitaire_id,
                    $matieres
                );
            }
        }

        // Enrichir les résultats avec les moyennes calculées et la source
        $resultatsEnriched = [];
        foreach ($resultats as $resultat) {
            $resultatArray = $resultat->toArray();
            $matiereId = $resultat->matiere_id;
            $etudiantId = $resultat->etudiant_id;

            // Ajouter la moyenne calculée et la source
            if (isset($moyennesCalculees[$etudiantId][$matiereId])) {
                $resultatArray['moyenne_calculee'] = $moyennesCalculees[$etudiantId][$matiereId]['moyenne'];
                $resultatArray['source'] = $moyennesCalculees[$etudiantId][$matiereId]['source'];
            } else {
                $resultatArray['moyenne_calculee'] = null;
                $resultatArray['source'] = 'manuelle';
            }

            $resultatsEnriched[] = $resultatArray;
        }

        // Ajouter les moyennes calculées pour les matières sans résultat existant
        foreach ($request->etudiant_ids as $etudiantId) {
            if (! isset($moyennesCalculees[$etudiantId])) {
                continue;
            }

            foreach ($moyennesCalculees[$etudiantId] as $matiereId => $moyenneData) {
                // Vérifier si ce couple (etudiant, matiere) existe déjà dans les résultats
                $exists = collect($resultatsEnriched)->contains(function ($r) use ($etudiantId, $matiereId) {
                    return $r['etudiant_id'] == $etudiantId && $r['matiere_id'] == $matiereId;
                });

                if (! $exists && $moyenneData['moyenne'] !== null) {
                    // Ajouter un résultat virtuel avec moyenne calculée
                    $resultatsEnriched[] = [
                        'id' => null,
                        'etudiant_id' => $etudiantId,
                        'matiere_id' => $matiereId,
                        'classe_id' => $request->classe_id,
                        'annee_universitaire_id' => $request->annee_universitaire_id,
                        'periode' => $periode,
                        'moyenne' => $moyenneData['moyenne'], // Pré-remplir avec moyenne calculée
                        'moyenne_calculee' => $moyenneData['moyenne'],
                        'source' => $moyenneData['source'],
                        'coefficient' => null,
                        'rang' => null,
                        'appreciation' => null,
                    ];
                }
            }
        }

        return response()->json([
            'success' => true,
            'resultats' => $resultatsEnriched,
        ]);
    }

    /**
     * Récupérer les absences existantes pour les étudiants sélectionnés
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAbsences(GetAbsencesRequest $request)
    {
        $periode = $request->semestre ? 'semestre'.$request->semestre : null;

        // Sélectionner seulement les colonnes de la table, pas les accessors
        // pour éviter l'erreur "Call to a member function getRelationExistenceQuery() on null"
        $bulletins = ESBTPBulletin::select([
            'id',
            'etudiant_id',
            'classe_id',
            'annee_universitaire_id',
            'periode',
            'absences_justifiees',
            'absences_non_justifiees',
            'total_absences',
        ])
            ->where('classe_id', $request->classe_id)
            ->where('annee_universitaire_id', $request->annee_universitaire_id)
            ->when($periode, function ($query) use ($periode) {
                return $query->where('periode', $periode);
            })
            ->whereIn('etudiant_id', $request->etudiant_ids)
            ->get();

        return response()->json([
            'success' => true,
            'bulletins' => $bulletins,
        ]);
    }

    /**
     * Récupérer le coefficient d'une matière pour une classe (AJAX)
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMatiereCoefficient(Request $request)
    {

        try {
            $classe = ESBTPClasse::findOrFail($request->classe_id);
            $anneeUniversitaire = ESBTPAnneeUniversitaire::where('is_current', true)->first();

            if (!$anneeUniversitaire) {
                return response()->json([
                    'success' => false,
                    'message' => 'Aucune année universitaire active trouvée.',
                    'coefficient' => 1,
                    'is_configured' => false
                ]);
            }

            // Récupérer le coefficient SANS lancer d'exception
            $cacheKey = $request->matiere_id . '|' . $request->classe_id . '|' . $anneeUniversitaire->id;

            // Utiliser le cache si disponible
            if (isset($this->coefficientCache[$cacheKey])) {
                $coefficient = $this->coefficientCache[$cacheKey];
                $isConfigured = true;
            } else {
                // Requête directe SANS exception
                $coefficient = ESBTPMatiereCoefficient::where('matiere_id', $request->matiere_id)
                    ->where('filiere_id', $classe->filiere_id)
                    ->where('niveau_etude_id', $classe->niveau_etude_id)
                    ->where('annee_universitaire_id', $anneeUniversitaire->id)
                    ->value('coefficient');

                if ($coefficient !== null) {
                    $this->coefficientCache[$cacheKey] = (float) $coefficient;
                    $isConfigured = true;
                } else {
                    $coefficient = 1; // Fallback sans exception
                    $isConfigured = false;
                }
            }

            return response()->json([
                'success' => true,
                'coefficient' => $coefficient,
                'is_configured' => $isConfigured,
                'message' => $isConfigured 
                    ? 'Coefficient trouvé dans la configuration' 
                    : 'Aucun coefficient configuré pour cette combinaison. Valeur par défaut: 1'
            ]);

        } catch (\Exception $e) {
            \Log::error('Erreur récupération coefficient matière: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la récupération du coefficient: ' . $e->getMessage(),
                'coefficient' => 1,
                'is_configured' => false
            ], 500);
        }
    }

    /**
     * Mise à jour groupée des moyennes par matière
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateMoyennes(BulkUpdateMoyennesRequest $request)
    {
        abort_unless(auth()->user()?->can('bulletins.edit'), 403);

        // Meme refus que ses trois methodes soeurs de ce fichier : cet
        // enregistrement ecrit dans `esbtp_resultats`, la table du bulletin BTS.
        // Ici le garde du modele ne rattrape PAS : sur une classe LMD, une ECUE
        // est parfaitement coherente, donc `estCoherente('LMD', ecue)` rend vrai
        // et un envoi forge ecrirait des lignes de bulletin BTS pour une classe
        // LMD. C'est la seule des quatre ou ce refus n'est pas redondant avec le
        // garde du modele.
        // `withTrashed()` et `abort_unless`, parce que c'est le SEUL des quatre
        // gardes sans second rempart. La regle `exists:esbtp_classes,id` du
        // FormRequest interroge la table SANS le scope de soft-delete : une
        // classe LMD archivee passe la validation, et un `find()` nu rendait
        // alors `null`. Le `&&` court-circuitait le garde, en silence, et le
        // garde du modele ne rattrape pas — sur une classe LMD, une ECUE EST
        // coherente. Des lignes de bulletin BTS partaient pour une classe LMD.
        $classeDuLot = \App\Models\ESBTPClasse::withTrashed()->find($request->classe_id);

        if (! $classeDuLot) {
            CoherenceSystemeAcademique::coherenceNonVerifiable('enregistrement groupe/classe introuvable', [
                'classe_id' => $request->classe_id,
            ], portee: ['classe_id']);
        }

        abort_unless(
            $classeDuLot && ! CoherenceSystemeAcademique::classeEstLmd($classeDuLot->systeme_academique),
            422,
            'Classe introuvable, ou classe LMD : utilisez /esbtp/lmd/bulletins pour ses releves.'
        );

        \DB::beginTransaction();
        try {
            $updated = 0;
            $created = 0;

            // Convertir semestre en periode
            $periode = 'semestre'.$request->semestre;

            // Le formulaire de saisie des notes ne modifie pas les coefficients.
            // Les lignes existantes conservent leur coefficient ; une création
            // utilise la même résolution de maquette que la saisie individuelle.
            $saisies = collect($request->moyennes)->filter(fn ($ligne) =>
                isset($ligne['moyenne']) && $ligne['moyenne'] !== '');
            $cle = fn ($ligne) => (int) data_get($ligne, 'etudiant_id').':'.(int) data_get($ligne, 'matiere_id');

            if ($saisies->count() !== $saisies->unique($cle)->count()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'moyennes' => 'Une moyenne est présente plusieurs fois dans la saisie.',
                ]);
            }

            // Verrouiller les dossiers dans un ordre stable, y compris ceux
            // sans résultat existant. Une lecture par lot d'étudiants.
            $etudiants = $saisies->pluck('etudiant_id')->map(fn ($id) => (int) $id)->unique()->sort()->values();
            foreach ($etudiants->chunk(100) as $ids) {
                $verrouilles = ESBTPEtudiant::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
                if ($verrouilles->count() !== $ids->count()) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'moyennes' => 'Un dossier étudiant n’est plus disponible. Actualisez la page.',
                    ]);
                }
            }

            // Une lecture des résultats existants par lot, pas une recherche
            // updateOrCreate par cellule. Garder les événements Eloquent.
            foreach ($saisies->chunk(100) as $lot) {
                $traces = [];
                $existantes = ESBTPResultat::query()
                    ->where('classe_id', $request->classe_id)
                    ->where('annee_universitaire_id', $request->annee_universitaire_id)
                    ->periodeMetier($periode)
                    // Deux IN indépendants lisent le produit cartésien des
                    // identifiants. Borner aux couples réellement soumis.
                    ->where(function ($query) use ($lot) {
                        foreach ($lot->groupBy('etudiant_id') as $etudiantId => $lignes) {
                            $query->orWhere(fn ($couple) => $couple
                                ->where('etudiant_id', $etudiantId)
                                ->whereIn('matiere_id', $lignes->pluck('matiere_id')->unique()->values()));
                        }
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->groupBy($cle);

                foreach ($lot as $moyenneData) {
                    $lignes = $existantes->get($cle($moyenneData), collect());
                    if ($lignes->count() > 1) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'moyennes' => 'Des résultats en double existent pour ce dossier. Faites vérifier les données avant de réessayer.',
                        ]);
                    }

                    $resultat = $lignes->first();
                    if ($resultat && $resultat->periode !== $periode) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'moyennes' => 'Période historique non canonique : faites vérifier le dossier avant toute saisie.',
                        ]);
                    }
                    if ($resultat) {
                        $avant = TraceSaisieMoyenne::etat($resultat);
                        if (! $resultat->update(['moyenne' => $moyenneData['moyenne']])) {
                            throw new \RuntimeException('Modification de moyenne non enregistrée.');
                        }
                        $traces[] = TraceSaisieMoyenne::ligne($resultat, $avant, 'modifiee', (int) auth()->id(), 'web_groupe');
                        $updated++;

                        continue;
                    }

                    try {
                        $coefficient = $this->bulletinService->getCoefficientForCombination(
                            (int) $moyenneData['matiere_id'],
                            (int) $request->classe_id,
                            (int) $request->annee_universitaire_id,
                            $periode,
                            (int) $moyenneData['etudiant_id']
                        );
                    } catch (CoefficientMissingException $exception) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'moyennes' => 'Coefficient manquant pour une matière. Configurez-le avant de saisir les moyennes.',
                        ]);
                    }

                    $resultat = ESBTPResultat::create([
                        'etudiant_id' => $moyenneData['etudiant_id'],
                        'classe_id' => $request->classe_id,
                        'matiere_id' => $moyenneData['matiere_id'],
                        'periode' => $periode,
                        'annee_universitaire_id' => $request->annee_universitaire_id,
                        'moyenne' => $moyenneData['moyenne'],
                        'coefficient' => $coefficient,
                    ]);
                    $traces[] = TraceSaisieMoyenne::ligne($resultat, null, 'creee', (int) auth()->id(), 'web_groupe');
                    $created++;
                }
                TraceSaisieMoyenne::enregistrer($traces);
            }

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => "✅ Moyennes mises à jour avec succès. ($created créées, $updated modifiées)",
                'stats' => [
                    'created' => $created,
                    'updated' => $updated,
                ],
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            // AVANT le catch large, et c'est le piege §5 de
            // `klassci-local-test-suite` : le garde de coherence de
            // `ESBTPResultat` leve une ValidationException, que le
            // `catch (\Exception)` ci-dessous transformait en 500. Le texte du
            // message survivait, donc l'utilisateur lisait la bonne phrase —
            // mais le contrat HTTP etait faux, et un appelant qui distingue
            // 422 de 500 se trompait de conduite.
            \DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'errors' => $e->errors(),
            ], 422);
        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update moyennes: '.$e->getMessage(), [
                'request_data' => $request->all(),
                'exception' => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des moyennes: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mise à jour groupée des professeurs
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateProfesseurs(BulkUpdateProfesseursRequest $request)
    {
        \Log::info('🔵 bulkUpdateProfesseurs - START', [
            'request_data' => $request->all(),
        ]);

        \DB::beginTransaction();
        try {
            // Créer un tableau associatif matiere_id => teacher_name
            $professeursMap = [];
            foreach ($request->professeurs as $profData) {
                if (isset($profData['enseignant_id']) && $profData['enseignant_id']) {
                    // Récupérer le nom du professeur depuis esbtp_teachers
                    $teacher = \App\Models\ESBTPTeacher::with('user')->find($profData['enseignant_id']);
                    if ($teacher && $teacher->user) {
                        $professeursMap[$profData['matiere_id']] = $teacher->user->name;
                        \Log::info('✅ Teacher found', [
                            'matiere_id' => $profData['matiere_id'],
                            'teacher_id' => $profData['enseignant_id'],
                            'teacher_name' => $teacher->user->name,
                        ]);
                    }
                }
            }

            \Log::info('📋 professeursMap created', [
                'count' => count($professeursMap),
                'data' => $professeursMap,
            ]);

            // Récupérer TOUS les étudiants actifs de la classe
            $etudiants = \App\Models\ESBTPEtudiant::whereHas('inscriptions', function ($q) use ($request) {
                $q->where('classe_id', $request->classe_id)
                    ->where('annee_universitaire_id', $request->annee_universitaire_id)
                    ->where('status', 'active');
            })->get();

            $updated = 0;
            $created = 0;

            foreach ($etudiants as $etudiant) {
                // Récupérer ou créer le bulletin pour cet étudiant
                $bulletin = \App\Models\ESBTPBulletin::firstOrCreate(
                    [
                        'etudiant_id' => $etudiant->id,
                        'classe_id' => $request->classe_id,
                        'periode' => $request->periode,
                        'annee_universitaire_id' => $request->annee_universitaire_id,
                    ],
                    [
                        'professeurs' => json_encode($professeursMap),
                        'created_by' => auth()->id(),
                        'updated_by' => auth()->id(),
                    ]
                );

                // Si le bulletin existait déjà, fusionner les professeurs
                if (! $bulletin->wasRecentlyCreated) {
                    $professeursExistants = json_decode($bulletin->professeurs, true) ?: [];

                    // FIX: S'assurer que c'est un tableau associatif (objet JSON), pas un tableau indexé
                    // Si $professeursExistants est un tableau indexé [0=>val1, 1=>val2], le convertir en objet vide
                    if (array_keys($professeursExistants) === range(0, count($professeursExistants) - 1)) {
                        // C'est un tableau indexé, réinitialiser
                        \Log::warning('⚠️ Professeurs existants était un tableau indexé, réinitialisation', [
                            'bulletin_id' => $bulletin->id,
                            'before' => $professeursExistants,
                        ]);
                        $professeursExistants = [];
                    }

                    // Fusion en préservant les clés matiere_id
                    $professeursFusionnes = $professeursExistants + $professeursMap;
                    // array_replace pour que les nouvelles valeurs écrasent les anciennes
                    $professeursFusionnes = array_replace($professeursExistants, $professeursMap);

                    // Encoder en JSON - préserver format objet même si toutes les clés sont nulles
                    $professeursJson = json_encode($professeursFusionnes);
                    // Si c'est un tableau vide [], le forcer en objet {}
                    if ($professeursJson === '[]') {
                        $professeursJson = '{}';
                    }

                    \Log::info('📝 Updating bulletin', [
                        'bulletin_id' => $bulletin->id,
                        'etudiant_id' => $etudiant->id,
                        'before' => $bulletin->professeurs,
                        'after' => $professeursJson,
                        'before_type' => gettype(json_decode($bulletin->professeurs)),
                        'after_type' => gettype(json_decode($professeursJson)),
                    ]);

                    // FORCE update avec Query Builder au lieu d'Eloquent pour éviter le cache
                    $affected = \DB::table('esbtp_bulletins')
                        ->where('id', $bulletin->id)
                        ->whereNull('archived_at')
                        ->update([
                            'professeurs' => $professeursJson,
                            'updated_by' => auth()->id(),
                            'updated_at' => now(),
                        ]);

                    \Log::info('📝 Update result', [
                        'bulletin_id' => $bulletin->id,
                        'affected_rows' => $affected,
                        'professeurs_json_length' => strlen($professeursJson),
                    ]);

                    $updated++;
                } else {
                    \Log::info('🆕 Created bulletin', [
                        'bulletin_id' => $bulletin->id,
                        'etudiant_id' => $etudiant->id,
                        'professeurs' => $bulletin->professeurs,
                    ]);
                    $created++;
                }
            }

            \DB::commit();

            \Log::info('✅ bulkUpdateProfesseurs - SUCCESS', [
                'created' => $created,
                'updated' => $updated,
                'total_students' => $etudiants->count(),
                'professeurs_count' => count($professeursMap),
            ]);

            return response()->json([
                'success' => true,
                'message' => '✅ Professeurs assignés avec succès pour '.count($professeursMap)." matière(s) - $created bulletin(s) créé(s), $updated bulletin(s) mis à jour",
                'stats' => [
                    'created_bulletins' => $created,
                    'updated_bulletins' => $updated,
                    'total_students' => $etudiants->count(),
                    'updated_matieres' => count($professeursMap),
                ],
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update professeurs: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des professeurs: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mise à jour groupée des absences
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateAbsences(BulkUpdateAbsencesRequest $request)
    {
        \DB::beginTransaction();
        try {
            $updated = 0;
            $created = 0;
            $periode = 'semestre'.$request->semestre;

            foreach ($request->absences as $absenceData) {
                $justifiees = floatval($absenceData['absences_justifiees'] ?? 0);
                $nonJustifiees = floatval($absenceData['absences_non_justifiees'] ?? 0);

                if ($justifiees == 0 && $nonJustifiees == 0) {
                    continue;
                }

                // Calculer la note d'assiduité selon le barème
                $noteAssiduite = $this->bulletinService->resolveAttendanceNote($justifiees, $nonJustifiees);

                // Create or update bulletin avec les absences
                $bulletin = ESBTPBulletin::updateOrCreate(
                    [
                        'etudiant_id' => $absenceData['etudiant_id'],
                        'classe_id' => $request->classe_id,
                        'periode' => $periode,
                        'annee_universitaire_id' => $request->annee_universitaire_id,
                    ],
                    [
                        'absences_justifiees' => $justifiees,
                        'absences_non_justifiees' => $nonJustifiees,
                        'total_absences' => $justifiees + $nonJustifiees,
                        'note_assiduite' => $noteAssiduite,
                        'absences_type' => 'manuel',
                        'updated_by' => \Auth::id(),
                    ]
                );

                if ($bulletin->wasRecentlyCreated) {
                    $bulletin->created_by = \Auth::id();
                    $bulletin->save();
                    $created++;
                } else {
                    $updated++;
                }
            }

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => "✅ Absences mises à jour avec succès. ($created bulletins créés, $updated modifiés)",
                'stats' => [
                    'created' => $created,
                    'updated' => $updated,
                ],
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update absences: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des absences: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mise à jour groupée des matières (configuration)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateMatieres(BulkUpdateMatieresRequest $request)
    {
        \DB::beginTransaction();
        try {
            $classe = ESBTPClasse::findOrFail($request->classe_id);
            $updated = 0;

            foreach ($request->matieres as $matiereData) {
                // Update pivot table coefficient
                $classe->matieres()->updateExistingPivot(
                    $matiereData['matiere_id'],
                    ['coefficient' => $matiereData['coefficient']]
                );
                $updated++;
            }

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => "✅ Configuration des matières mise à jour avec succès. ($updated matières modifiées)",
                'stats' => [
                    'updated' => $updated,
                ],
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update matières: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des matières: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mise à jour groupée des coefficients des matières
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateCoefficients(BulkUpdateCoefficientsRequest $request)
    {
        \DB::beginTransaction();
        try {
            $classe = ESBTPClasse::findOrFail($request->classe_id);
            $updated = 0;

            foreach ($request->coefficients as $matiereId => $coefficient) {
                // Update pivot table coefficient
                $classe->matieres()->updateExistingPivot(
                    $matiereId,
                    ['coefficient' => floatval($coefficient)]
                );
                $updated++;
            }

            \DB::commit();

            return response()->json([
                'success' => true,
                'message' => "✅ Coefficients mis à jour avec succès. ($updated matières modifiées)",
                'stats' => [
                    'updated' => $updated,
                ],
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update coefficients: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour des coefficients: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Mise à jour groupée de la configuration des matières (coefficients + types d'enseignement)
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function bulkUpdateMatieresConfig(BulkUpdateMatieresConfigRequest $request)
    {
        \DB::beginTransaction();
        try {
            $classe = ESBTPClasse::findOrFail($request->classe_id);
            $periode = 'semestre'.$request->semestre;
            $updatedCoeff = 0;
            $updatedTypes = 0;

            $autorisees = collect(app(\App\Services\BulletinInlineConfigurationService::class)
                ->data((int) $classe->id, (int) $request->annee_universitaire_id, $periode)['matieres'])
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
            $soumises = array_unique(array_map('intval', array_merge(
                array_keys($request->coefficients ?? []), array_keys($request->matiere_types ?? [])
            )));
            if (array_diff($soumises, $autorisees)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'matiere_types' => 'Une matière ne relève pas de cette classe et de cette période.',
                ]);
            }

            // Le pivot historique n'alimente pas le coefficient du bulletin.
            // Conserver la surcharge propre à classe/année/semestre.
            if ($request->has('coefficients') && is_array($request->coefficients)) {
                foreach ($request->coefficients as $matiereId => $coefficient) {
                    $query = [
                        'matiere_id' => (int) $matiereId,
                        'classe_id' => (int) $request->classe_id,
                        'periode' => $periode,
                        'annee_universitaire_id' => (int) $request->annee_universitaire_id,
                    ];
                    $existing = ESBTPConfigMatiere::withTrashed()->where($query)->first();
                    $config = $existing?->config ?? [];
                    for ($i = 0; $i < 3 && is_string($config); $i++) $config = json_decode($config, true);
                    $config = is_array($config) ? $config : [];
                    $config['coefficient'] = (float) $coefficient;
                    $enregistrement = ESBTPConfigMatiere::withTrashed()->updateOrCreate($query, [
                        'config' => $config,
                        'created_by' => \Auth::id(), 'updated_by' => \Auth::id(),
                    ]);
                    if ($enregistrement->trashed()) $enregistrement->restore();
                    $updatedCoeff++;
                }
            }

            // Mise à jour des types d'enseignement dans esbtp_config_matiere (même logique que saveConfigMatieresTypeFormation)
            if ($request->has('matiere_types') && is_array($request->matiere_types)) {
                foreach ($request->matiere_types as $matiereId => $type) {
                    $query = [
                        'matiere_id' => (int) $matiereId,
                        'classe_id' => (int) $request->classe_id,
                        'periode' => $periode,
                        'annee_universitaire_id' => (int) $request->annee_universitaire_id,
                    ];
                    $existing = ESBTPConfigMatiere::withTrashed()->where($query)->first();
                    $config = $existing?->config ?? [];
                    for ($i = 0; $i < 3 && is_string($config); $i++) $config = json_decode($config, true);
                    $config = is_array($config) ? $config : [];
                    if ($type === 'none') {
                        unset($config['type'], $config['type_formation']);
                    } else {
                        $config['type'] = $type;
                    }
                    if ($config === []) {
                        ESBTPConfigMatiere::withTrashed()->where($query)->forceDelete();
                    } else {
                        $enregistrement = ESBTPConfigMatiere::withTrashed()->updateOrCreate($query, [
                            'config' => $config, 'created_by' => \Auth::id(),
                            'updated_by' => \Auth::id(),
                        ]);
                        if ($enregistrement->trashed()) $enregistrement->restore();
                    }
                    $updatedTypes++;
                }
            }

            \DB::commit();

            $messages = [];
            if ($updatedCoeff > 0) {
                $messages[] = "$updatedCoeff coefficient(s) modifié(s)";
            }
            if ($updatedTypes > 0) {
                $messages[] = "$updatedTypes type(s) d'enseignement configuré(s)";
            }

            $message = count($messages) > 0
                ? '✅ Configuration mise à jour : '.implode(', ', $messages)
                : '✅ Configuration mise à jour avec succès';

            return response()->json([
                'success' => true,
                'message' => $message,
                'stats' => [
                    'coefficients_updated' => $updatedCoeff,
                    'types_updated' => $updatedTypes,
                ],
            ]);

        } catch (\Illuminate\Validation\ValidationException $e) {
            \DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('❌ Erreur bulk update config matières: '.$e->getMessage(), [
                'request_data' => $request->all(),
                'exception' => config('app.debug') ? $e->getTraceAsString() : null,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Erreur lors de la mise à jour de la configuration: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Prévisualise les moyennes d'un étudiant pour une classe, période et année universitaire données
     * Permet de modifier les moyennes avant génération du bulletin.
     *
     * @return \Illuminate\Http\Response
     */
    public function previewMoyennes(Request $request)
    {
        // Vérifier les permissions
        if (! Auth::check() || ! auth()->user()->can('bulletins.edit')) {
            abort(403, 'Vous n\'avez pas les permissions nécessaires pour modifier les moyennes.');
        }

        $etudiantId = $request->etudiant_id;
        $classeId = $request->classe_id;
        $anneeUniversitaireId = $request->annee_universitaire_id;
        $periode = $this->periodeDeLApercu($request->periode);

        try {
            $etudiant = ESBTPEtudiant::findOrFail($etudiantId);
            $classe = ESBTPClasse::with('matieres')->findOrFail($classeId);
            $anneeUniversitaire = ESBTPAnneeUniversitaire::findOrFail($anneeUniversitaireId);

            // CET ECRAN EST BTS, COMME LES POINTS D'ENTREE FRERES de
            // `ESBTPBulletinController` (`store`, `preflightClasseBulletins`,
            // `previewBulletin`) et la generation en arriere-plan
            // (`ESBTPBulletinTacheController::lancerGeneration`). Il ecrit dans
            // `esbtp_resultats`, qui est la table du bulletin BTS.
            //
            // Une premiere version rendait cet ecran BILINGUE — `lmdOnly()` sur
            // une classe LMD — et c'etait pire qu'inutile : la selection de
            // classe exclut deja les classes LMD (deux `where` plus haut dans ce
            // fichier), donc la branche etait inatteignable ; et si une URL
            // forgee l'atteignait, elle rendait l'ecran ENREGISTRABLE pour une
            // classe LMD, la ou le garde de `ESBTPResultat` refusait avant. Elle
            // n'aurait pas ferme une porte, elle en aurait ouvert une.
            //
            // Voir `.claude/rules/lmd-bts-bulletin-separation.md`. Le predicat
            // plutot qu'une comparaison en ligne : la colonne est nullable, la
            // casse a deja diverge dans ce depot, et `CoherenceSystemeAcademique`
            // existe pour que cette phrase n'ait qu'UN endroit.
            abort_if(
                CoherenceSystemeAcademique::classeEstLmd($classe->systeme_academique),
                422,
                'Cette classe est LMD. Utilisez /esbtp/lmd/bulletins pour ses releves.'
            );

            // QUATRE SOURCES, UNE PRESEANCE, ET ELLE EST ECRITE AILLEURS.
            // Cet assemblage tenait ici sur 500 lignes et sa preseance ne se
            // lisait que dans l'ordre de quatre boucles separees par des
            // requetes. Voir `App\Domain\Bulletins\MoyennesDeLApercu`, dont
            // l'en-tete porte le pourquoi de chaque chemin.
            $apercu = $this->moyennesDeLApercu->assembler(
                $etudiant,
                $classe,
                $anneeUniversitaire,
                $periode
            );

            return view('esbtp.resultats.moyennes-preview', [
                'etudiant' => $etudiant,
                'classe' => $classe,
                'periode' => $periode,
                'anneeUniversitaire' => $anneeUniversitaire,
                'notesByMatiere' => $apercu['notes_par_matiere'],
                'resultatsData' => $apercu['lignes'],
            ]);
        } catch (HttpExceptionInterface $exception) {
            // AVANT le `catch (\RuntimeException)`, et c'est tout l'objet de ce
            // bloc : `Symfony\…\HttpException` HERITE de `RuntimeException`.
            // Le `abort_if(… LMD, 422)` pose plus haut tombait donc dans le
            // catch suivant, et l'utilisateur recevait un 302 portant
            // « Cette classe est LMD. […] Configurez les coefficients avant de
            // continuer. » — on l'envoyait configurer des coefficients pour une
            // classe LMD, c'est-a-dire exactement la boucle absurde que le reste
            // de ce chantier supprime.
            //
            // C'est le piege §5 de `.claude/rules/klassci-local-test-suite.md`,
            // nomme mot pour mot : « abort(422) avale -> 302 ». Il vaut pour tout
            // `abort()` futur pose dans ce `try`, pas seulement pour celui-ci.
            throw $exception;
        } catch (\RuntimeException $exception) {
            $redirectUrl = route('esbtp.resultats.etudiant', ['etudiant' => $etudiantId])
                . '?classe_id=' . ($classeId ?? '')
                . '&annee_universitaire_id=' . ($anneeUniversitaireId ?? '')
                . '&periode=' . str_replace('semestre', '', $periode)
                . '&open_coeff_modal=1';

            return redirect($redirectUrl)
                ->with('error', $exception->getMessage().' Configurez les coefficients avant de continuer.');
        }
    }

    /**
     * La periode de l'apercu, ramenee aux trois seules valeurs que la base porte.
     *
     * Une cascade de six `if` faisait ce travail, en tenant DEUX variables
     * (`$periode` et `$periodePourBDD`) dont les quatre branches finissaient
     * toujours par poser la meme valeur. Le gabarit recevait la premiere, la
     * requete la seconde : deux noms pour une valeur, donc une divergence qui
     * n'attendait qu'une cinquieme branche.
     */
    private function periodeDeLApercu(mixed $periode): string
    {
        return match ((string) $periode) {
            '2', 'semestre2' => 'semestre2',
            'annuel' => 'annuel',
            // `semestre1` par defaut : une periode vide ou inconnue ne doit pas
            // ouvrir un ecran vide, elle doit ouvrir le premier semestre.
            default => 'semestre1',
        };
    }

    /**
     * Met à jour les moyennes des étudiants
     *
     * @return \Illuminate\Http\Response
     */
    public function updateMoyennes(UpdateMoyennesRequest $request)
    {
        // Vérifier les permissions
        if (! Auth::check() || ! auth()->user()->can('bulletins.edit')) {
            abort(403, 'Vous n\'avez pas les permissions nécessaires pour modifier les moyennes.');
        }

        $etudiantId = $request->etudiant_id;
        $classeId = $request->classe_id;
        $periode = $request->periode;
        $anneeUniversitaireId = $request->annee_universitaire_id;

        // Le FormRequest refuse les périodes inconnues ; les alias sont canoniques.
        $periodePourBDD = $this->periodeDeLApercu($periode);

        // Ajouter une matière modifie potentiellement le catalogue et la maquette,
        // pas seulement la moyenne d'un étudiant.
        if (! empty($request->nouvelles_matieres)) {
            abort_unless(auth()->user()->can('bulletins.configure') && auth()->user()->can('matieres.edit'), 403);
            if (collect($request->nouvelles_matieres)->contains('matiere_type', 'nouvelle')) {
                abort_unless(auth()->user()->can('matieres.create'), 403);
            }
        }

        // Récupérer l'étudiant, la classe et l'année universitaire
        $etudiant = \App\Models\ESBTPEtudiant::findOrFail($etudiantId);
        $classe = \App\Models\ESBTPClasse::findOrFail($classeId);
        $anneeUniversitaire = \App\Models\ESBTPAnneeUniversitaire::findOrFail($anneeUniversitaireId);

        // Meme refus qu'a l'apercu, et AVANT la transaction : cet ecran ecrit
        // dans `esbtp_resultats`, la table du bulletin BTS.
        abort_if(
            CoherenceSystemeAcademique::classeEstLmd($classe->systeme_academique),
            422,
            'Cette classe est LMD. Utilisez /esbtp/lmd/bulletins pour ses releves.'
        );

        // TOUT OU RIEN, et un refus qui se dit.
        //
        // Cette boucle ecrit une ligne PAR MATIERE. Sans transaction, le garde
        // de `ESBTPResultat` (une ECUE dans une classe BTS) levait au milieu :
        // les matieres deja traitees restaient enregistrees, les suivantes
        // jamais, et chaque nouvelle tentative laissait un etat partiel
        // different. C'est la symetrie de `bulkUpdateMoyennes()`, juste au-dessus
        // dans ce fichier, qui manquait ici.
        //
        // Le `catch (ValidationException)` vient AVANT le catch large : un catch
        // large transforme un refus metier en 500 et avale son message.
        \DB::beginTransaction();

        try {
            // Même ordre de verrouillage que la saisie groupée et le job.
            ESBTPEtudiant::withTrashed()->whereKey($etudiantId)->lockForUpdate()->firstOrFail(['id']);

            // Une lecture du dossier par période, partagée par les deux
            // formulaires (lignes affichées et matières supplémentaires).
            $lignesExistantes = ESBTPResultat::query()
                ->where('etudiant_id', $etudiantId)
                ->where('classe_id', $classeId)
                ->where('annee_universitaire_id', $anneeUniversitaireId)
                ->periodeMetier($periodePourBDD)
                ->lockForUpdate()
                ->get()
                ->groupBy('matiere_id');
            $matieresTraitees = [];
            $traces = [];

            if ($request->has('resultats') && is_array($request->resultats)) {
                foreach ($request->resultats as $resultatData) {
                    $lignes = $lignesExistantes->get((int) $resultatData['matiere_id'], collect());
                    $resultat = $lignes->first();
                    if ($lignes->count() > 1
                        || ($resultat && $resultat->periode !== $periodePourBDD)
                        || (! empty($resultatData['id']) && (int) $resultatData['id'] !== (int) ($resultat?->id ?? 0))) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'resultats' => 'Une moyenne ne correspond plus au dossier affiché ou existe en double. Actualisez la page avant de réessayer.',
                        ]);
                    }
                    $matiereId = (int) $resultatData['matiere_id'];
                    $matieresTraitees[$matiereId] = true;
                    $moyenne = $resultatData['moyenne'];
                    // Récupérer le coefficient depuis le formulaire (priorité haute)
                    $coefficient = isset($resultatData['coefficient']) && $resultatData['coefficient'] > 0 
                        ? floatval($resultatData['coefficient']) 
                        : null;
                
                    // Si pas de coefficient dans le formulaire, essayer de récupérer depuis la matière
                    if ($coefficient === null) {
                        try {
                            // LA PERIODE ET L'ELEVE, PARCE QUE C'EST ICI QU'ON ECRIT.
                            // Sans eux, `getCoefficientForCombination()` normalise a
                            // `semestre1` et n'atteint jamais le repli Tronc Commun :
                            // enregistrer depuis l'onglet du SECOND semestre gravait le
                            // coefficient du premier. L'apercu, lui, avait ete corrige ;
                            // l'ecrivain de cet ecran etait reste en arriere — et le
                            // commentaire d'alors nommait meme le mauvais ecrivain
                            // (`bulkUpdateMoyennes()`, qui sert `classe-edit`, pas cet
                            // ecran-ci : son formulaire poste vers `moyennes-update`).
                            $coefficient = $this->bulletinService->getCoefficientForCombination(
                                $matiereId,
                                $classeId,
                                $anneeUniversitaireId,
                                $periodePourBDD,
                                $etudiantId
                            );
                        } catch (CoefficientMissingException $exception) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'resultats' => "Coefficient manquant pour la matière #{$matiereId}. Renseignez-le avant d'enregistrer.",
                            ]);
                        }
                    }
                    $appreciation = trim((string) ($resultatData['appreciation'] ?? ''));
                    if ($appreciation === '') {
                        $appreciation = app(AppreciationScaleService::class)->labelFor((float) $moyenne, 'bts');
                    }
                    if ($resultat) {
                        $avant = TraceSaisieMoyenne::etat($resultat);
                        if (! $resultat->update([
                            'moyenne' => $moyenne,
                            'coefficient' => $coefficient,
                            'appreciation' => $appreciation,
                        ])) {
                            throw new \RuntimeException('Modification de moyenne non enregistrée.');
                        }
                        $traces[] = TraceSaisieMoyenne::ligne($resultat, $avant, 'modifiee', (int) auth()->id(), 'web_individuel');

                        continue;
                    }

                    // Sinon, créer un nouveau résultat
                    $resultat = \App\Models\ESBTPResultat::create([
                        'etudiant_id' => $etudiantId,
                        'classe_id' => $classeId,
                        'matiere_id' => $matiereId,
                        'periode' => $periodePourBDD,
                        'annee_universitaire_id' => $anneeUniversitaireId,
                        'moyenne' => $moyenne,
                        'coefficient' => $coefficient,
                        'appreciation' => $appreciation,
                    ]);
                    $traces[] = TraceSaisieMoyenne::ligne($resultat, null, 'creee', (int) auth()->id(), 'web_individuel');
                }
            }

            // NOUVELLE LOGIQUE: Traiter les nouvelles matières ajoutées dynamiquement
            if ($request->has('nouvelles_matieres') && is_array($request->nouvelles_matieres)) {
                foreach ($request->nouvelles_matieres as $nouvelleMatiereData) {
                    $matiereType = $nouvelleMatiereData['matiere_type'];
                    $moyenne = $nouvelleMatiereData['moyenne'];
                    $coefficient = null;
                    $appreciation = trim((string) ($nouvelleMatiereData['appreciation'] ?? ''));
                    if ($appreciation === '') {
                        $appreciation = app(AppreciationScaleService::class)->labelFor((float) $moyenne, 'bts');
                    }

                    if ($matiereType === 'existante') {
                        // Utiliser une matière existante
                        $matiereId = $nouvelleMatiereData['matiere_existante_id'];
                        $matiere = \App\Models\ESBTPMatiere::findOrFail($matiereId);

                        // Récupérer le coefficient depuis le formulaire (priorité haute)
                        $coefficient = isset($nouvelleMatiereData['coefficient']) && $nouvelleMatiereData['coefficient'] > 0 
                            ? floatval($nouvelleMatiereData['coefficient']) 
                            : null;
                    
                        // Si pas de coefficient dans le formulaire, essayer de récupérer depuis la matière
                        if ($coefficient === null) {
                            try {
                                // Meme raison qu'au-dessus : on ECRIT, donc la periode
                                // et l'eleve ne sont pas facultatifs.
                                $coefficient = $this->bulletinService->getCoefficientForCombination(
                                    $matiereId,
                                    $classeId,
                                    $anneeUniversitaireId,
                                    $periodePourBDD,
                                    $etudiantId
                                );
                            } catch (CoefficientMissingException $exception) {
                                throw \Illuminate\Validation\ValidationException::withMessages([
                                    'nouvelles_matieres' => "Coefficient manquant pour la matière #{$matiereId}. Renseignez-le avant d'enregistrer.",
                                ]);
                            }
                        }

                        // Associer la matière à la classe si ce n'est pas déjà fait
                        $classe->matieres()->syncWithoutDetaching([$matiere->id]);
                    } elseif ($matiereType === 'nouvelle') {
                        // Créer une nouvelle matière
                        $nomMatiere = $nouvelleMatiereData['nom_nouvelle'];
                        $coefficient = $nouvelleMatiereData['coefficient'];
                        $matiere = \App\Models\ESBTPMatiere::firstOrCreate(
                            ['name' => $nomMatiere],
                            [
                                'code' => mb_strtoupper(mb_substr($nomMatiere, 0, 3, 'UTF-8'), 'UTF-8').'_'.uniqid(), // time() collisionnait
                                'description' => 'Matière ajoutée manuellement via le bulletin',
                                'coefficient' => $coefficient,
                                'type_formation' => 'generale',
                                'is_active' => true,
                            ]
                        );

                        if (! $matiere->wasRecentlyCreated) {
                            throw \Illuminate\Validation\ValidationException::withMessages([
                                'nouvelles_matieres' => 'Une matière porte déjà ce nom. Sélectionnez-la comme matière existante.',
                            ]);
                        }

                        // Même convention annuelle que getCoefficientForCombination :
                        // le repli historique annuel lit le premier semestre.
                        ESBTPMatiereCoefficient::updateOrCreate([
                            'matiere_id' => $matiere->id,
                            'filiere_id' => $classe->filiere_id,
                            'niveau_etude_id' => $classe->niveau_etude_id,
                            'annee_universitaire_id' => $anneeUniversitaireId,
                            'periode' => $periodePourBDD === 'annuel' ? 'semestre1' : $periodePourBDD,
                        ], [
                            'coefficient' => $coefficient,
                            'created_by' => auth()->id(),
                            'updated_by' => auth()->id(),
                        ]);

                        // Associer la matière à la classe
                        $classe->matieres()->syncWithoutDetaching([$matiere->id]);
                    } else {
                        continue; // Type invalide, ignorer
                    }

                    // Les ajouts ne doivent ni écraser une moyenne déjà
                    // affichée, ni créer une seconde ligne pour cette matière.
                    $matiereId = (int) $matiere->id;
                    if ($lignesExistantes->has($matiereId) || isset($matieresTraitees[$matiereId])) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'nouvelles_matieres' => 'Cette matière possède déjà une moyenne dans ce dossier ou figure deux fois dans le formulaire.',
                        ]);
                    }
                    $matieresTraitees[$matiereId] = true;

                    $resultat = ESBTPResultat::create([
                        'etudiant_id' => $etudiantId,
                        'classe_id' => $classeId,
                        'matiere_id' => $matiere->id,
                        'periode' => $periodePourBDD,
                        'annee_universitaire_id' => $anneeUniversitaireId,
                        'moyenne' => $moyenne,
                        'coefficient' => $coefficient,
                        'appreciation' => $appreciation,
                    ]);
                    $traces[] = TraceSaisieMoyenne::ligne($resultat, null, 'creee', (int) auth()->id(), 'web_individuel');
                }
            }

            TraceSaisieMoyenne::enregistrer($traces);
            \DB::commit();
        } catch (\Illuminate\Validation\ValidationException $e) {
            \DB::rollBack();

            return redirect()->back()
                ->withInput()
                ->withErrors($e->errors());
        } catch (\Throwable $e) {
            \DB::rollBack();

            \Log::error('Echec de l\'enregistrement des moyennes.', [
                'etudiant_id' => $etudiantId,
                'classe_id' => $classeId,
                'periode' => $periodePourBDD,
                'message' => $e->getMessage(),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', "Les moyennes n'ont pas pu etre enregistrees. Aucune modification n'a ete conservee.");
        }

        // Rediriger vers la page des résultats de l'étudiant
        return redirect()->route('esbtp.resultats.etudiant', [
            'etudiant' => $etudiantId,
            'classe_id' => $classeId,
            'periode' => $periode, // Utiliser la période originale pour la redirection
            'annee_universitaire_id' => $anneeUniversitaireId,
        ])->with('success', 'Les moyennes ont été mises à jour avec succès.');
    }

    /**
     * Supprime une moyenne manuelle d'un étudiant
     *
     * @return \Illuminate\Http\Response
     */
    public function deleteMoyenne(DeleteMoyenneRequest $request)
    {
        // Vérifier les permissions
        if (! Auth::check() || ! auth()->user()->can('bulletins.delete')) {
            abort(403, 'Vous n\'avez pas les permissions nécessaires pour supprimer les moyennes.');
        }

        $etudiantId = $request->etudiant_id;
        $classeId = $request->classe_id;
        $matiereId = $request->matiere_id;
        $periode = $request->periode;
        $anneeUniversitaireId = $request->annee_universitaire_id;

        // Normaliser la période
        $periodePourBDD = $this->periodeDeLApercu($periode);
        $classe = ESBTPClasse::findOrFail($classeId);
        abort_if(
            CoherenceSystemeAcademique::classeEstLmd($classe->systeme_academique),
            422,
            'Cette classe est LMD. Utilisez /esbtp/lmd/bulletins pour ses releves.'
        );

        try {
            return \DB::transaction(function () use ($etudiantId, $classeId, $matiereId, $periodePourBDD, $anneeUniversitaireId) {
                ESBTPEtudiant::withTrashed()->whereKey($etudiantId)->lockForUpdate()->firstOrFail(['id']);
                // Les archives et suppressions antérieures ne sont jamais
                // candidates à une suppression de la moyenne active.
                $lignes = ESBTPResultat::query()->where([
                    'etudiant_id' => $etudiantId,
                    'classe_id' => $classeId,
                    'matiere_id' => $matiereId,
                    'annee_universitaire_id' => $anneeUniversitaireId,
                ])->periodeMetier($periodePourBDD)->orderBy('id')->limit(2)->lockForUpdate()->get();
                if ($lignes->count() > 1) {
                    return redirect()->back()->with('error', 'Plusieurs résultats actifs existent. Faites vérifier le dossier.');
                }
                $resultat = $lignes->first();
                if ($resultat && $resultat->periode !== $periodePourBDD) {
                    return redirect()->back()->with('error', 'Période historique non canonique : faites vérifier le dossier.');
                }
                if (! $resultat) {
                    return redirect()->back()->with('error', 'Moyenne non trouvée ou déjà supprimée.');
                }
                $matiereName = $resultat->matiere->name ?? 'Inconnue';

                // Préserver le contrat de suppression définitive explicite
                // de la moyenne active ; ne pas supprimer un historique.
                $avant = TraceSaisieMoyenne::etat($resultat);
                $trace = TraceSaisieMoyenne::ligne($resultat, $avant, 'retiree', (int) auth()->id(), 'web_retrait');
                if (! $resultat->forceDelete()) {
                    throw new \RuntimeException('Suppression de moyenne non enregistrée.');
                }
                TraceSaisieMoyenne::enregistrer([$trace]);

                return redirect()->back()->with('success', "La moyenne de la matière \"{$matiereName}\" a été supprimée définitivement.");
            });
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la suppression de la moyenne: '.$e->getMessage());

            return redirect()->back()->with('error', 'Une erreur est survenue lors de la suppression.');
        }
    }

    /**
     * Prévisualise le bulletin depuis la page résultats étudiant
     */
    public function previewBulletinEtudiantNew(Request $request, $etudiantId)
    {
        try {
            // Validation des paramètres
            $validator = Validator::make($request->all(), [
                'classe_id' => 'required|exists:esbtp_classes,id',
                'annee_universitaire_id' => 'required|exists:esbtp_annee_universitaires,id',
                'periode' => 'nullable|in:semestre1,semestre2,1,2',
            ]);

            if ($validator->fails()) {
                return redirect()->back()->withErrors($validator)->withInput();
            }

            // Déterminer la période
            $periode = $request->periode ?? 'semestre1';
            if (in_array($periode, ['1', '2'])) {
                $periode = 'semestre'.$periode;
            }

            // Utiliser le service pour générer les données
            $donnees = $this->bulletinService->genererDonneesBulletin(
                $etudiantId,
                $request->classe_id,
                $request->annee_universitaire_id,
                $periode
            );

            // Ajouter le logo (la photo étudiant est déjà dans $donnees via le service)
            $logoBase64 = $this->bulletinService->prepareLogoBase64($donnees['settings']['school_logo'] ?? null);
            $donnees['logoBase64'] = $logoBase64;
            $donnees['showInscriptionWorkflowAlert'] = true;

            return view($this->bulletinService->getBulletinTemplateView(), $donnees);

        } catch (CoefficientMissingException $e) {
            $context = $this->buildCoefficientIssueContext($e->getContext(), $request);
            $message = $this->formatCoefficientIssueMessage($context);

            return redirect()->back()
                ->with('error', $message)
                ->with('coefficient_missing_context', $context);
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'Configuration bulletin manquante')) {
                $bulletin = ESBTPBulletin::where('etudiant_id', $etudiantId)
                    ->where('classe_id', $request->classe_id)
                    ->where('periode', $periode)
                    ->where('annee_universitaire_id', $request->annee_universitaire_id)
                    ->first();

                if ($bulletin && $bulletin->config_matieres && ! $bulletin->professeurs) {
                    return redirect()->route('esbtp.bulletins.edit-professeurs', [
                        'etudiant_id' => $etudiantId,
                        'classe_id' => $request->classe_id,
                        'periode' => $periode,
                        'annee_universitaire_id' => $request->annee_universitaire_id,
                    ])->with('error', 'Professeurs manquants. Veuillez les configurer avant la prévisualisation.');
                }

                $configMatieresUrl = route('esbtp.bulletins.config-matieres', [
                    'classe_id' => $request->classe_id,
                    'periode' => $periode,
                    'annee_universitaire_id' => $request->annee_universitaire_id,
                    'bulletin' => $etudiantId,
                ]);

                return redirect($configMatieresUrl)->with('error', $e->getMessage());
            }

            return redirect()->back()->with('error', 'Erreur lors de la génération de la preview : '.$e->getMessage());
        }
    }
    private function normalizeBtsPeriode(?string $rawPeriode): array
    {
        return match ($rawPeriode) {
            '1', 'semestre1' => ['periode' => 'semestre1', 'semestre' => '1'],
            '2', 'semestre2' => ['periode' => 'semestre2', 'semestre' => '2'],
            'annuel', '', null => ['periode' => 'annuel', 'semestre' => null],
            default => ['periode' => 'semestre1', 'semestre' => '1'],
        };
    }

    private function buildAnnualDetailUiState(
        string $periode,
        ?float $moyenneSemestre1,
        ?float $moyenneSemestre2,
        ?float $moyenneAnnuelle,
        ?string $annualSnapshotState = null
    ): array {
        $hasSemestre1 = $moyenneSemestre1 !== null;
        $hasSemestre2 = $moyenneSemestre2 !== null;
        $snapshotComplete = in_array($annualSnapshotState, ['annual_complete', 'annual_complete_no_coefficients'], true);
        $annualComplete = $periode === 'annuel'
            && $moyenneAnnuelle !== null
            && ($snapshotComplete || ($hasSemestre1 && $hasSemestre2));
        $annualIncomplete = $periode === 'annuel' && ! $annualComplete && ($hasSemestre1 || $hasSemestre2);
        $primarySemester = $annualComplete
            ? 'semestre2'
            : ($hasSemestre1 ? 'semestre1' : ($hasSemestre2 ? 'semestre2' : null));
        $primarySemesterLabel = $primarySemester === 'semestre2' ? 'Semestre 2' : 'Semestre 1';
        $primaryAverage = $primarySemester === 'semestre2' ? $moyenneSemestre2 : $moyenneSemestre1;

        return [
            'state' => $annualComplete ? 'annual_complete' : ($annualIncomplete ? 'annual_incomplete' : 'standard'),
            'has_semestre1' => $hasSemestre1,
            'has_semestre2' => $hasSemestre2,
            'primary_semester' => $primarySemester,
            'primary_semester_label' => $primarySemester ? $primarySemesterLabel : null,
            'primary_average' => $primaryAverage,
            'display_average' => $periode === 'annuel'
                ? ($annualComplete ? $moyenneAnnuelle : $primaryAverage)
                : ($periode === 'semestre2' ? $moyenneSemestre2 : $moyenneSemestre1),
            'bulletin_workflow_periode' => $periode === 'annuel' ? ($primarySemester ?? 'semestre1') : $periode,
            'bulletin_workflow_periode_label' => $periode === 'annuel'
                ? ($primarySemesterLabel ?? 'Semestre 1')
                : ($periode === 'semestre2' ? 'Semestre 2' : 'Semestre 1'),
            'bulletin_action_label' => $periode === 'annuel'
                ? 'Annuel'
                : ($periode === 'semestre2' ? 'Semestre 2' : 'Semestre 1'),
        ];
    }

    /**
     * Construit le detail par semestre affiche sur l'onglet annuel.
     *
     * La moyenne annuelle suit la politique BTS configuree : S1+S2, ou S2 de specialite
     * seulement apres orientation. Elle n'est jamais une moyenne directe de toutes les
     * matieres de l'annee ; il n'existe donc pas de liste de matieres annuelle
     * (le service met sa cle 'subjects' a vide en annual_complete).
     * On rend un bloc par semestre, chacun avec ses matieres, sa moyenne et sa decision,
     * pour que les chiffres affiches se reconcilient toujours avec les lignes affichees.
     *
     * Les donnees viennent du snapshot annuel deja charge : aucune requete supplementaire,
     * hormis la resolution des noms de classes (S1 = tronc commun, S2 = specialite).
     */
    private function buildAnnualSubjectBlocks(?array $annualSnapshot, Collection $notes): array
    {
        $semesterSnapshots = $annualSnapshot['semester_snapshots'] ?? [];
        if (empty($semesterSnapshots)) {
            return [];
        }

        $classMap = $annualSnapshot['class_map'] ?? [];
        $labels = ['semestre1' => 'Semestre 1', 'semestre2' => 'Semestre 2'];
        $blocks = [];

        foreach ($labels as $key => $label) {
            $snapshot = $semesterSnapshots[$key] ?? null;
            $subjects = $snapshot['subjects'] ?? [];

            if (empty($subjects)) {
                continue;
            }

            // Pas de repli de coefficient ici : les onglets semestriels affichent deja le
            // coefficient brut du snapshot (0 quand la matiere n'est pas configuree), et cette
            // valeur correspond a la ponderation reellement utilisee pour la moyenne du semestre.
            // Forcer 1 ferait diverger l'annuel de l'onglet semestriel pour la meme donnee.
            $mapped = $this->moyennesDeLApercu->notesDetailleesDepuisLeSnapshot($subjects, $notes);

            $blocks[] = [
                'key' => $key,
                'label' => $label,
                'classe_id' => $classMap[$key.'_classe_id'] ?? null,
                'classe_name' => null,
                'subjects' => $mapped,
                'subjects_notes_count' => collect($subjects)->pluck('notes_count', 'matiere_id')->all(),
                'average' => $snapshot['effective_total'] ?? $snapshot['raw_total'] ?? null,
            ];
        }

        // Un seul semestre disponible : le tableau standard suffit, pas de decoupage en blocs.
        if (count($blocks) < 2) {
            return [];
        }

        // Noms de classes resolus seulement une fois le decoupage confirme (S1 = tronc commun,
        // S2 = specialite) : pas de requete inutile quand on retombe sur le tableau standard.
        $classeIds = array_values(array_filter(array_column($blocks, 'classe_id')));
        $classeNames = $classeIds
            ? ESBTPClasse::whereIn('id', $classeIds)->pluck('name', 'id')
            : collect();

        return array_map(function (array $block) use ($classeNames) {
            $block['classe_name'] = $block['classe_id'] ? ($classeNames[$block['classe_id']] ?? null) : null;

            return $block;
        }, $blocks);
    }

    private function overlayConsistencySubjectLabels(array $notesByMatiere, array $subjects): array
    {
        foreach ($subjects as $subject) {
            $matiereId = $subject['matiere_id'] ?? null;
            if (! $matiereId || ! isset($notesByMatiere[$matiereId])) {
                continue;
            }

            $notesByMatiere[$matiereId]['matiere'] = (object) [
                'id' => $matiereId,
                'name' => $subject['matiere'] ?? ($notesByMatiere[$matiereId]['matiere']->name ?? 'Matière inconnue'),
                'code' => $notesByMatiere[$matiereId]['matiere']->code ?? null,
            ];
        }

        return $notesByMatiere;
    }

    private function buildBtsDecisionLabel(?float $average, ?string $state): string
    {
        if ($state === 'annual_incomplete') {
            return 'Partiel';
        }

        if ($average === null) {
            return 'Aucune note';
        }

        if ($average >= 10) {
            return 'Admis';
        }

        return $average >= 8 ? 'Rattrapage' : 'Ajourné';
    }
}
