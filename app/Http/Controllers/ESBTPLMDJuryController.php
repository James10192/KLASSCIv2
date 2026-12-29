<?php

namespace App\Http\Controllers;

use App\Domain\OfficialDocuments\Services\OfficialDocumentDownloadService;
use App\Domain\OfficialDocuments\Services\LegacyJuryPvReconciliationService;
use App\Domain\OfficialDocuments\Services\JuryPvRenderer;
use App\Domain\OfficialDocuments\Services\OfficialDocumentService;
use App\Domain\OfficialDocuments\Models\OfficialDocument;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPEtudiant;
use App\Models\ESBTPLMDJury;
use App\Models\ESBTPLMDJuryDecision;
use App\Models\ESBTPLMDJuryMembre;
use App\Models\ESBTPLMDParcours;
use App\Models\ESBTPLMDSession;
use App\Models\User;
use App\Services\JuryDeliberationService;
use App\Services\LMD\PerimetreJury;
use App\Services\LMD\JuryDecisionPresentation;
use App\Services\LMD\JuryReviewToken;
use App\Services\LMD\ApprovedAnnualJuryEvidence;
use App\Services\LMD\JuryReviewProjection;
use Illuminate\Support\Facades\DB;
use App\Services\Security\SeparationOfDutiesService;
use App\Support\ListeInfinie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class ESBTPLMDJuryController extends Controller
{
    public function __construct(
        private readonly JuryDeliberationService $delib,
        private readonly OfficialDocumentService $officialDocuments,
        private readonly OfficialDocumentDownloadService $officialDownloads,
        private readonly LegacyJuryPvReconciliationService $legacyReconciliation,
        private readonly JuryPvRenderer $pvRenderer,
        private readonly SeparationOfDutiesService $sod,
    )
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View|JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.view'), 403);

        $annee = $this->resolveAnnee($request);

        $dep = $request->integer('departement_id');
        // Une tranche sans filtre de rattachement ne rend aucun sélecteur.
        if ($dep || $request->integer('parcours_id') || ! ListeInfinie::demandee($request)) {
            [$classes, $departements] = PerimetreJury::catalogue($request->user(), [$annee->id]);
        }
        abort_if($dep && ! $departements->contains('id', $dep), 403);

        // Une deliberation est confidentielle : celui qui ne fait que consulter ne
        // voit que les jurys dont il est membre. Ceux qui president, deliberent ou
        // publient gardent la vue d'ensemble dont leur fonction a besoin.
        $limiteAuxSiens = $this->limiteAuxJurysDuMembre();
        $membreDe = fn ($q) => $q->whereHas('membres', fn ($m) => $m->where('user_id', auth()->id()));

        // Base filtree prise AVANT la pagination : paginate() pose limit et
        // offset sur le constructeur, et les compteurs doivent suivre les filtres.
        $base = ESBTPLMDJury::query()
            ->where('annee_universitaire_id', $annee->id)
            ->when($limiteAuxSiens, $membreDe)
            ->when((int) $request->input('classe_id'), fn ($q, $id) => $q->where('classe_id', $id))
            ->when($dep, fn ($q) => $q->whereIn('classe_id', $classes->where('departement_id', $dep)->modelKeys()))
            ->when($request->integer('parcours_id'), fn ($q, $id) => $q->where(fn ($p) => $p
                ->where('parcours_id', $id)
                ->orWhere(fn ($c) => $c->whereNull('parcours_id')->whereIn('classe_id', $classes->where('parcours_id', $id)->modelKeys()))))
            ->when((int) $request->input('semestre'), fn ($q, $s) => $q->where('semestre', $s));

        $jurys = (clone $base)
            ->with(['parcours', 'classe', 'membres'])
            ->orderByDesc('date_jury')
            // Departage stable : la liste se charge par tranches.
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        if (ListeInfinie::demandee($request)) {
            return ListeInfinie::reponse($jurys, fn ($j) => view('esbtp.lmd.jurys._ligne', compact('j'))->render());
        }

        // Les compteurs suivent le meme perimetre que la liste, filtres compris,
        // sinon la page annoncerait des jurys qu'elle n'affiche pas.
        $compteur = fn (?string $status = null) => (clone $base)
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->count();

        $kpis = [
            'total' => $compteur(),
            'preparation' => $compteur('preparation'),
            'en_cours' => $compteur('en_cours'),
            'publies' => $compteur('publie'),
        ];

        $parcours = ESBTPLMDParcours::orderBy('name')->get(['id', 'name']);
        $sessions = ESBTPLMDSession::where('annee_universitaire_id', $annee->id)->orderByDesc('date_debut')->get(['id', 'libelle']);
        $annees = ESBTPAnneeUniversitaire::orderByDesc('id')->get(['id', 'name', 'libelle', 'is_current', 'start_date', 'end_date']);

        // La vue doit savoir si la liste est bornee aux jurys de l'utilisateur :
        // sinon un enseignant sans jury lit « Aucun jury », ce qui est faux de son
        // point de vue, et se voit proposer d'en creer un — la seule action qui
        // lui soit fermee.
        return view('esbtp.lmd.jurys.index', compact(
            'jurys', 'kpis', 'parcours', 'classes', 'departements', 'sessions', 'annee', 'annees', 'limiteAuxSiens'
        ));
    }

    /**
     * Le simple consultant est-il borne aux jurys dont il est membre ?
     *
     * La regle vit sur le modele : la meme deliberation s'ouvre aussi depuis
     * l'export du proces-verbal annuel, et une garde posee d'un seul cote
     * laisserait l'autre porte ouverte.
     */
    private function limiteAuxJurysDuMembre(): bool
    {
        return ! ESBTPLMDJury::utilisateurVoitTousLesJurys(auth()->user());
    }

    /**
     * Refuse l'ouverture d'un jury dont le simple consultant n'est pas membre.
     */
    private function assertPeutConsulterJury(ESBTPLMDJury $jury): void
    {
        $jury->assertConsultablePar(auth()->user());
    }

    public function show(ESBTPLMDJury $jury): View
    {
        $this->assertPeutConsulterJury($jury);

        $jury->load([
            'anneeUniversitaire', 'parcours', 'classe', 'session',
            'membres.user', 'decisions.etudiant',
        ]);

        $quorum = $this->delib->verifierQuorum($jury);
        $readiness = $this->delib->verifierReadiness($jury);
        $stats = $this->delib->buildStatistiques($jury);

        $enseignants = User::query()
            ->select('id', 'name', 'email', 'username')
            ->with('roles:id,name')
            ->orderBy('name')
            ->get();
        $officialDocument = $this->officialDocuments->existingJuryPv($jury);

        return view('esbtp.lmd.jurys.show', compact('jury', 'quorum', 'readiness', 'stats', 'enseignants', 'officialDocument'));
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.preside'), 403);

        $data = $request->validate([
            'annee_universitaire_id' => ['required', 'integer', 'exists:esbtp_annee_universitaires,id'],
            'session_id' => ['nullable', 'integer', 'min:1'],
            'parcours_id' => ['nullable', 'integer', 'exists:esbtp_lmd_parcours,id'],
            'departement_id' => ['nullable', 'integer', 'min:1'],
            'classe_id' => ['required_with:departement_id', 'nullable', 'integer', 'min:1'],
            'semestre' => ['nullable', 'integer', 'between:1,'.\App\Models\ESBTPNiveauEtude::SEMESTRE_LMD_MAX],
            'libelle' => ['required', 'string', 'max:255'],
            'date_jury' => ['nullable', 'date'],
            'observations' => ['nullable', 'string', 'max:2000'],
            'reprendre_composition' => ['nullable', 'boolean'],
        ], [
            'classe_id.required_with' => 'Choisissez une classe de ce département.',
        ]);
        $data = PerimetreJury::verifier($data, $request->user());
        $reprendre = (bool) ($data['reprendre_composition'] ?? false);
        unset($data['reprendre_composition']);
        $data['status'] = 'preparation';
        $data['created_by'] = auth()->id();

        $jury = ESBTPLMDJury::create($data);
        $repris = $reprendre ? $this->delib->reprendreLaDerniereComposition($jury) : 0;

        if ($request->expectsJson()) {
            return response()->json(['redirect' => route('esbtp.lmd.jurys.show', $jury)], 201);
        }

        return redirect()
            ->route('esbtp.lmd.jurys.show', $jury)
            ->with('success', "Jury créé : {$jury->libelle}".($repris ? " — {$repris} membre(s) repris du dernier jury, à confirmer." : ''));
    }

    public function destroy(ESBTPLMDJury $jury): RedirectResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.preside'), 403);
        abort_if($jury->isLocked(), 422, 'PV déjà généré , suppression interdite');

        $jury->delete();

        return redirect()->route('esbtp.lmd.jurys.index')->with('success', 'Jury supprimé.');
    }

    /**
     * Ajoute un membre au jury.
     */
    public function addMembre(Request $request, ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.preside'), 403);
        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'role' => ['required', 'in:president,assesseur,secretaire,consultatif'],
            'present' => ['nullable', 'boolean'],
        ]);

        $membre = $this->delib->addOrUpdateMembre($jury, $data);

        return response()->json([
            'success' => true,
            'membre' => [
                'id' => $membre->id,
                'user_id' => $membre->user_id,
                'user_name' => $membre->user?->name,
                'role' => $membre->role,
                'present' => $membre->present,
                'has_signed' => $membre->hasSigned(),
                'can_sign' => $membre->canBeSignedBy((int) auth()->id()) && ! $membre->hasSigned() && ! $jury->isLocked(),
            ],
            'quorum' => $this->delib->verifierQuorum($jury->fresh('membres')),
            'readiness' => $this->delib->verifierReadiness($jury->fresh()),
        ]);
    }

    public function removeMembre(ESBTPLMDJury $jury, ESBTPLMDJuryMembre $membre): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.preside'), 403);
        abort_if($membre->jury_id !== $jury->id, 404);
        $this->delib->removeMembre($jury, $membre);

        return response()->json([
            'success' => true,
            'quorum' => $this->delib->verifierQuorum($jury->fresh('membres')),
            'readiness' => $this->delib->verifierReadiness($jury->fresh()),
        ]);
    }

    /** Catalogue limité au périmètre exact du jury, sans contenu de maquette. */
    public function referencesCalcul(ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        abort_if($jury->isLocked(), 409, 'Le jury est verrouillé.');
        $curseur = request()->validate(['avant' => ['nullable', 'integer', 'min:1'],
            'semestre' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $avant = $curseur['avant'] ?? null;
        if ($jury->semestre === null && $jury->classe_id) {
            return $this->referencesAnnuelles($jury, $curseur);
        }
        $epinglee = $jury->decisions()->where('academic_calculation_proof->source', 'approved_jury_policy')
            ->orderBy('id')->first(['id', 'academic_calculation_proof'])?->academic_calculation_proof;
        $lignes = collect();
        if ($jury->classe_id && $jury->semestre) {
            $lignes = DB::table('esbtp_academic_reference_versions as r')
                ->join('esbtp_academic_reference_approvals as a', 'a.reference_id', '=', 'r.id')
                ->where('r.classe_id', $jury->classe_id)->where('r.annee_universitaire_id', $jury->annee_universitaire_id)
                ->where('r.periode', 'semestre'.$jury->semestre)->where('r.systeme', 'LMD')
                ->where('a.status', 'approved')
                ->whereRaw('a.id = (SELECT MAX(h.id) FROM esbtp_academic_reference_approvals h WHERE h.reference_id = r.id)')
                ->when($epinglee !== null, fn ($q) => $q->where('r.id', $epinglee['reference_id'])->where('a.id', $epinglee['approval_id']))
                ->when($avant !== null && $epinglee === null, fn ($q) => $q->where('r.version', '<', (int) $avant))
                ->orderByDesc('r.version')->limit(26)
                ->get(['r.id as reference_id', 'r.version', 'r.capturee_le', 'a.id as approval_id', 'a.empreinte']);
        }

        $page = $lignes->take(25)->values();

        return response()->json([
            'references' => $page, 'limite_atteinte' => $lignes->count() > 25,
            'suivant' => $lignes->count() > 25 ? (int) $page->last()->version : null,
            'reference_epinglee' => $epinglee !== null,
        ])->header('Cache-Control', 'no-store');
    }

    private function referencesAnnuelles(ESBTPLMDJury $jury, array $curseur): JsonResponse
    {
        try {
            $semestres = ApprovedAnnualJuryEvidence::semestres($jury);
        } catch (\LogicException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $semestre = isset($curseur['semestre']) ? (int) $curseur['semestre'] : null;
        abort_if(($semestre !== null && ! in_array($semestre, $semestres, true))
            || (isset($curseur['avant']) && $semestre === null), 422, 'Curseur annuel hors périmètre.');
        $epinglee = $jury->decisions()->where('academic_calculation_proof->source', ApprovedAnnualJuryEvidence::SOURCE)
            ->orderBy('id')->first(['id', 'academic_calculation_proof'])?->academic_calculation_proof;
        $groupes = [];
        foreach ($semestre === null ? $semestres : [$semestre] as $s) {
            $selection = collect($epinglee['references'] ?? [])->firstWhere('semestre', $s);
            $lignes = DB::table('esbtp_academic_reference_versions as r')
                ->join('esbtp_academic_reference_approvals as a', 'a.reference_id', '=', 'r.id')
                ->where('r.classe_id', $jury->classe_id)->where('r.annee_universitaire_id', $jury->annee_universitaire_id)
                ->where('r.periode', 'semestre'.$s)->where('r.systeme', 'LMD')->where('a.status', 'approved')
                ->whereRaw('a.id = (SELECT MAX(h.id) FROM esbtp_academic_reference_approvals h WHERE h.reference_id = r.id)')
                ->when($epinglee !== null, fn ($q) => $q->where('r.id', $selection['reference_id'] ?? 0)
                    ->where('a.id', $selection['approval_id'] ?? 0)->where('a.empreinte', $selection['empreinte'] ?? ''))
                ->when(isset($curseur['avant']) && $epinglee === null, fn ($q) => $q->where('r.version', '<', (int) $curseur['avant']))
                ->orderByDesc('r.version')->limit(26)
                ->get(['r.id as reference_id', 'r.version', 'r.capturee_le', 'a.id as approval_id', 'a.empreinte']);
            $page = $lignes->take(25)->values();
            $groupes[] = ['semestre' => $s, 'references' => $page,
                'suivant' => $lignes->count() > 25 ? (int) $page->last()->version : null];
        }
        return response()->json(['annuel' => true, 'groupes' => $groupes, 'references' => [],
            'reference_epinglee' => $epinglee !== null, 'suivant' => null])->header('Cache-Control', 'no-store');
    }

    public function revoirReference(Request $request, ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        if ($jury->semestre === null) {
            return $this->revoirReferenceAnnuelle($request, $jury);
        }
        $data = $request->validate([
            'references' => ['prohibited'],
            'reference_id' => ['required', 'integer', 'min:1'],
            'approval_id' => ['required', 'integer', 'min:1'],
            'empreinte' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        try {
            $revue = $this->delib->revoirDecisionsAvecReference($jury, (int) $data['reference_id'], (int) $data['approval_id'], $data['empreinte'], true);
        } catch (\LogicException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        try {
            $revue['projection'] = JuryReviewProjection::conserver($revue['exemples']);
        } catch (\RuntimeException $e) {
            Log::warning('Projection temporaire de revue indisponible.', ['jury_id' => $jury->id]);
            return response()->json(['success' => false, 'message' => 'La revue détaillée est temporairement indisponible. Réessayez.'], 503);
        }
        $revue['exemples'] = array_slice($revue['exemples'], 0, 25);
        $revue['suivant'] = $revue['effectif'] > 25 ? 2 : null;
        $revue['jeton'] = JuryReviewToken::creer((int) $jury->id, (int) auth()->id(), $revue);
        unset($revue['empreinte_revue'], $revue['projection']);

        return response()->json($revue)->header('Cache-Control', 'no-store');
    }

    private function revoirReferenceAnnuelle(Request $request, ESBTPLMDJury $jury): JsonResponse
    {
        $data = $request->validate([
            'reference_id' => ['prohibited'], 'approval_id' => ['prohibited'], 'empreinte' => ['prohibited'],
            'references' => ['required', 'array', 'list', 'size:2'],
            'references.*' => ['required', 'array:semestre,reference_id,approval_id,empreinte'],
            'references.*.semestre' => ['required', 'integer', 'min:1', 'max:10', 'distinct'],
            'references.*.reference_id' => ['required', 'integer', 'min:1', 'distinct'],
            'references.*.approval_id' => ['required', 'integer', 'min:1', 'distinct'],
            'references.*.empreinte' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        $selections = array_map(fn ($r) => ['semestre' => (int) $r['semestre'], 'reference_id' => (int) $r['reference_id'],
            'approval_id' => (int) $r['approval_id'], 'empreinte' => $r['empreinte']], $data['references']);
        try {
            $revue = $this->delib->revoirDecisionsAnnuellesAvecReferences($jury, $selections, true);
        } catch (\LogicException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        try {
            $projection = JuryReviewProjection::conserver($revue['exemples']);
        } catch (\RuntimeException $e) {
            Log::warning('Projection temporaire annuelle indisponible.', ['jury_id' => $jury->id]);
            return response()->json(['success' => false, 'message' => 'La revue détaillée est temporairement indisponible. Réessayez.'], 503);
        }
        $revue['jeton'] = JuryReviewToken::creer((int) $jury->id, (int) auth()->id(), [
            'selection' => $revue['references'], 'empreinte_revue' => $revue['empreinte_revue'], 'projection' => $projection,
        ], 'calcul_annuel');
        $revue['exemples'] = array_slice($revue['exemples'], 0, 25);
        $revue['suivant'] = $revue['effectif'] > 25 ? 2 : null;
        $revue['aggregate_verification_available'] = true;
        unset($revue['empreinte_revue']);
        return response()->json($revue)->header('Cache-Control', 'no-store');
    }

    public function pageRevueReference(Request $request, ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);
        abort_if($jury->isLocked(), 409, 'Le jury est verrouillé.');
        $data = $request->validate(['jeton' => ['required', 'string', 'max:4096'], 'page' => ['required', 'integer', 'min:1', 'max:1000000']]);
        $revue = JuryReviewToken::lire($data['jeton'], (int) $jury->id, (int) auth()->id(), $jury->semestre === null ? 'calcul_annuel' : 'calcul');

        return response()->json(JuryReviewProjection::page($revue['projection'] ?? null, (int) $data['page']))
            ->header('Cache-Control', 'no-store');
    }

    public function appliquerAuto(ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);

        if (! request()->boolean('confirmed')) {
            return response()->json([
                'success' => false,
                'message' => 'La revue des décisions automatiques est obligatoire avant application.',
                'readiness' => $this->delib->verifierReadiness($jury->fresh()),
            ], 422);
        }

        $data = request()->validate([
            'jeton_revue' => ['nullable', 'string', 'max:4096'],
            'votes' => ['sometimes', 'array'],
            'votes.*.etudiant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'votes.*.decision' => ['required', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::DECISIONS)],
            'votes.*.motif' => ['required', 'string', 'min:5', 'max:1000'],
            'votes.*.vote_resultat' => ['required', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::VOTE_RESULTATS)],
            // La sélection approuvée ne doit jamais venir de paramètres libres à l'application.
            'reference_id' => ['prohibited'], 'approval_id' => ['prohibited'], 'empreinte' => ['prohibited'], 'references' => ['prohibited'],
        ]);
        try {
            if (! empty($data['jeton_revue']) && $jury->semestre === null) {
                $resultat = $this->delib->confirmerDecisionsAnnuellesAvecReferences($jury, $data['jeton_revue'], $data['votes'] ?? []);
            } elseif (! empty($data['jeton_revue'])) {
                $revue = JuryReviewToken::lire($data['jeton_revue'], (int) $jury->id, (int) auth()->id());
                $selection = $revue['selection'];
                $resultat = $this->delib->confirmerDecisionsAvecReference($jury, $selection['reference_id'],
                    $selection['approval_id'], $selection['empreinte'], $revue['empreinte_revue'], $data['votes'] ?? []);
            } else {
                abort_if(! empty($data['votes']), 422, 'Votes hors périmètre de revue.');
                $resultat = $this->delib->appliquerDecisionsAutoDetaillees($jury);
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            if ($e->getStatusCode() === 403) {
                throw $e;
            }
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\LogicException $e) {
            // Quorum, jury verrouillé : des refus métier dont le message est fait pour l'écran.
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'quorum' => $this->delib->verifierQuorum($jury->fresh()),
            ], 422);
        } catch (\Throwable $e) {
            Log::warning('Échec du calcul automatique des décisions du jury.', ['jury_id' => $jury->id, 'exception' => $e]);
            return response()->json(['success' => false, 'message' => 'Les décisions n’ont pas pu être calculées.'], 422);
        }

        $incompletes = $resultat['incompletes'];
        $actualise = $jury->fresh('decisions.etudiant');

        return response()->json([
            'success' => true,
            'created_count' => $resultat['ecrites'],
            'incompletes' => $incompletes,
            'message' => $resultat['ecrites'].' décision(s) calculée(s).'
                .($incompletes === [] ? '' : ' '.count($incompletes).' dossier(s) incomplet(s) sans décision automatique : complétez les notes ou tranchez à la main avec un motif.'),
            'stats' => $this->delib->buildStatistiques($actualise),
            'readiness' => $this->delib->verifierReadiness($actualise),
            'decisions' => $actualise->decisions->map(fn ($d) => JuryDecisionPresentation::ligne($d))->values(),
            'statut' => $actualise->libelleStatut(),
        ])->header('Cache-Control', 'no-store');
    }

    public function overrideDecision(Request $request, ESBTPLMDJury $jury, ESBTPEtudiant $etudiant): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.deliberate'), 403);

        $data = $request->validate([
            'decision' => ['required', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::DECISIONS)],
            'motif' => ['required', 'string', 'min:5', 'max:1000'],
            'vote_resultat' => ['nullable', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::VOTE_RESULTATS)],
        ]);

        try {
            $decision = $this->delib->overrideDecision(
                $jury, $etudiant, $data['decision'], $data['motif'], $data['vote_resultat'] ?? null
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\LogicException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                ->header('Cache-Control', 'no-store');
        } catch (\Throwable $e) {
            Log::warning('Échec de la décision manuelle du jury.', ['jury_id' => $jury->id, 'exception' => $e]);
            return response()->json(['success' => false, 'message' => 'La décision n’a pas pu être enregistrée.'], 422)
                ->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'success' => true,
            'decision' => JuryDecisionPresentation::ligne($decision->load('etudiant')),
            'stats' => $this->delib->buildStatistiques($jury->fresh('decisions')),
            'readiness' => $this->delib->verifierReadiness($jury->fresh()),
        ])->header('Cache-Control', 'no-store');
    }

    public function signerMembre(Request $request, ESBTPLMDJury $jury, ESBTPLMDJuryMembre $membre): JsonResponse
    {
        // Signer n'est pas deliberer. Un enseignant membre du jury doit pouvoir
        // apposer sa signature sans detenir le droit de modifier une decision ;
        // enregistrerSignature() verifie ensuite, sous verrou, qu'il est bien le
        // membre vise (canBeSignedBy). Les detenteurs de lmd.jury.deliberate
        // conservent l'acces : la garde est elargie, jamais restreinte.
        $user = auth()->user();
        abort_unless($user?->can('lmd.jury.sign') || $user?->can('lmd.jury.deliberate'), 403);
        abort_if($membre->jury_id !== $jury->id, 404);
        $data = $request->validate([
            'signature_data' => ['required', 'string', 'max:200000'],
        ]);
        try {
            $this->decodePngSignature($data['signature_data']);
        } catch (\InvalidArgumentException $exception) {
            abort(422, 'La signature PNG fournie est invalide.');
        }

        try {
            $this->delib->enregistrerSignature($membre, $data['signature_data'], (int) auth()->id(), $request->ip(), substr((string) $request->userAgent(), 0, 500));
        } catch (\App\Exceptions\RefusJury $exception) {
            Log::notice('Signature de jury refusée.', ['jury_id' => $jury->id, 'member_id' => $membre->id, 'exception' => $exception]);
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Impossible d’enregistrer la signature. Réessayez dans un instant.'], 500);
        }

        return response()->json([
            'success' => true,
            'membre' => [
                'id' => $membre->id,
                'has_signed' => true,
                'can_sign' => false,
                'signature_at' => $membre->fresh()->signature_at?->toIso8601String(),
            ],
            'readiness' => $this->delib->verifierReadiness($jury->fresh()),
        ]);
    }

    public function kpis(ESBTPLMDJury $jury): JsonResponse
    {
        $this->assertPeutConsulterJury($jury);

        return response()->json([
            'stats' => $this->delib->buildStatistiques($jury->fresh('decisions')),
            'quorum' => $this->delib->verifierQuorum($jury->fresh('membres')),
            'readiness' => $this->delib->verifierReadiness($jury->fresh()),
        ]);
    }

    public function genererPv(ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish')
            || (request()->routeIs('harmonisation.emettre') && auth()->user()?->can('lmd.harmonisation.issue')
                && \App\Services\LMD\HarmonisationSeance::autorise(auth()->user(), $jury)), 403);

        $readiness = $this->delib->verifierReadiness($jury);
        if (! $readiness['ok']) {
            return response()->json([
                'success' => false,
                'message' => 'Jury non pret : '.implode(', ', $readiness['reasons']),
                'readiness' => $readiness,
            ], 422);
        }

        if ($jury->publie_par && $message = $this->sod->violation('lmd.jury.generate_pv_after_publication', $jury->publie_par, auth()->user())) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        try {
            $path = $this->delib->genererPvDeliberation($jury);
        } catch (\Throwable $e) {
            Log::error('Echec de l emission du PV officiel.', ['jury_id' => $jury->id, 'exception' => $e]);
            return response()->json(['success' => false, 'message' => 'Le PV officiel n a pas pu etre emis. Verifiez les prerequis du jury.'], 422);
        }

        $document = $this->officialDocuments->existingJuryPv($jury);
        $actualise = $jury->fresh();
        return response()->json([
            'success' => true,
            'jury' => $this->etatJury($actualise),
            'pv' => [
                'numero' => $actualise->pv_numero,
                'reference' => $document?->reference,
                'version' => $document?->version,
                'status' => $document?->status,
                'genere_at' => $actualise->pv_genere_at?->toIso8601String(),
                'checksum_sha256' => $document?->checksum_sha256,
                'issued_at' => $document?->issued_at?->toIso8601String(),
                'download_url' => route('esbtp.lmd.jurys.pv-download', $jury),
            ],
        ]);
    }
    public function revoirRectificationPv(ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish'), 403);
        try {
            $resultat = DB::transaction(function () use ($jury): array {
                $locked = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);
                $document = $this->officialDocuments->existingJuryPv($locked);
                abort_unless($document, 422, 'Aucun PV officiel existant ne peut être rectifié.');
                $document = OfficialDocument::query()->lockForUpdate()->findOrFail($document->id);
                abort_unless($document->isAccessible(true), 409, 'Le PV a changé.');
                if ($message = $this->sod->violation('lmd.jury.rectify_pv', $document->issued_by, auth()->user())) {
                    abort(403, $message);
                }
                if (! $this->pvSousReferenceApprouvee($document)) {
                    return ['requise' => false];
                }
                $revue = $this->delib->revoirRectificationApprouvee($locked);
                $this->assertReferencesAnnuellesDuPv($document, $revue['selection']);
                $revue['jeton'] = JuryReviewToken::creer((int) $locked->id, (int) auth()->id(), $revue, 'rectification', (int) $document->id);
                unset($revue['empreinte_revue'], $revue['selection']);

                return ['requise' => true, 'version_pv' => (int) $document->version] + $revue;
            });
        } catch (\LogicException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($resultat)->header('Cache-Control', 'no-store');
    }

    private function pvSousReferenceApprouvee(OfficialDocument $document): bool
    {
        return collect($document->snapshot['decisions'] ?? [])->contains(
            fn ($d) => in_array($d['calculation_proof']['source'] ?? null, ['approved_jury_policy', 'approved_annual_jury_policy'], true)
        );
    }

    /** Les références du rectificatif restent celles de l'instantané scellé. */
    private function assertReferencesAnnuellesDuPv(OfficialDocument $document, array $selection): void
    {
        $decisions = collect($document->snapshot['decisions'] ?? []);
        $annuelles = $decisions->filter(fn ($d) => ($d['calculation_proof']['source'] ?? null) === ApprovedAnnualJuryEvidence::SOURCE);
        $selectionAnnuelle = array_is_list($selection);
        if ($annuelles->isEmpty() && ! $selectionAnnuelle) {
            return;
        }
        if (! $selectionAnnuelle || count($selection) !== 2 || $annuelles->isEmpty()
            || $annuelles->count() !== $decisions->count()
            || $annuelles->contains(fn ($d) => ($d['calculation_proof']['references'] ?? null) != $selection)) {
            throw new \LogicException('Les références annuelles du PV scellé et de la revue divergent.');
        }
    }

    public function rectifierPv(Request $request, ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish'), 403);

        $data = $request->validate([
            'motif' => ['required', 'string', 'min:12', 'max:1000'],
            'jeton_rectification' => ['nullable', 'string', 'max:4096'],
            'votes' => ['sometimes', 'array'],
            'votes.*.etudiant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'votes.*.decision' => ['required', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::DECISIONS)],
            'votes.*.motif' => ['required', 'string', 'min:5', 'max:1000'],
            'votes.*.vote_resultat' => ['required', \Illuminate\Validation\Rule::in(ESBTPLMDJuryDecision::VOTE_RESULTATS)],
        ]);

        $previousDocument = $this->officialDocuments->existingJuryPv($jury);
        if (! $previousDocument) {
            return response()->json([
                'success' => false,
                'message' => 'Aucun PV officiel existant ne peut etre rectifie.',
            ], 422);
        }

        if ($message = $this->sod->violation('lmd.jury.rectify_pv', $previousDocument->issued_by, auth()->user())) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        try {
            // Rectifier, c'est d'abord rouvrir la délibération. Les décisions
            // sont verrouillées depuis l'émission du PV v1 et personne ne les
            // déverrouillait : le PV rectificatif rebâtissait ses chiffres sur
            // des colonnes gelées, et certifiait une moyenne que le relevé
            // réémis contredisait. Les décisions que le jury a reprises à son
            // compte ne sont pas touchées.
            //
            // Les DEUX gestes dans UNE transaction, et c'est la partie qui
            // compte. Chacun ouvre la sienne ; enchaînés, la réouverture était
            // déjà validée quand l'émission échouait — et elle échoue justement
            // sur le chemin le plus probable, celui d'une réclamation aboutie
            // qui a rouvert une feuille de notes que le garde exige verrouillée.
            // Le jury restait alors déverrouillé et réécrit, sous un PV v1
            // toujours valide qui certifie les anciens chiffres.
            //
            // On ne peut pas non plus interroger le garde AVANT de rouvrir : il
            // signalerait la divergence que la réouverture vient précisément
            // réparer, et aucune rectification ne passerait jamais.
            $document = DB::transaction(function () use ($jury, $data, $previousDocument) {
                $locked = ESBTPLMDJury::query()->lockForUpdate()->findOrFail($jury->id);
                $actuel = $this->officialDocuments->existingJuryPv($locked);
                abort_unless($actuel && (int) $actuel->id === (int) $previousDocument->id, 409, 'Le PV a changé. Recommencez la revue.');
                $actuel = OfficialDocument::query()->lockForUpdate()->findOrFail($actuel->id);
                abort_unless($actuel->isAccessible(true), 409, 'Le PV a changé.');
                if ($message = $this->sod->violation('lmd.jury.rectify_pv', $actuel->issued_by, auth()->user())) {
                    abort(403, $message);
                }
                if ($this->pvSousReferenceApprouvee($actuel)) {
                    abort_unless(! empty($data['jeton_rectification']), 409, 'Une revue du PV approuvé est obligatoire.');
                    $revue = JuryReviewToken::lire($data['jeton_rectification'], (int) $locked->id, (int) auth()->id(), 'rectification', (int) $actuel->id);
                    $this->assertReferencesAnnuellesDuPv($actuel, $revue['selection']);
                    $this->delib->confirmerRectificationApprouvee($locked, $data['motif'], $revue['empreinte_revue'], $data['votes'] ?? []);
                } else {
                    abort_if(! empty($data['jeton_rectification']) || ! empty($data['votes']), 422, 'Votes hors périmètre.');
                    $this->delib->rouvrirLaDeliberation($locked, $data['motif']);
                }

                return $this->officialDocuments->issueJuryPv($locked, auth()->user(), $data['motif']);
            });
        } catch (\App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException $e) {
            // Ce refus-là est utile : il nomme ce qui manque. L'avaler dans le
            // message générique en faisait un mur, alors que le nouveau motif de
            // concordance est écrit pour indiquer la sortie.
            Log::warning('Rectification du PV refusee par le garde d emission.', [
                'jury_id' => $jury->id,
                'raisons' => $e->reasons,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Le PV rectificatif ne peut pas etre emis en l etat.',
                'reasons' => $e->reasons,
            ], 422);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], $e->getStatusCode());
        } catch (\LogicException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Echec de la rectification du PV officiel.', ['jury_id' => $jury->id, 'exception' => $e]);
            return response()->json([
                'success' => false,
                'message' => 'Le PV rectificatif n a pas pu etre emis. Verifiez le motif et les prerequis du jury.',
            ], 422);
        }

        $actualise = $jury->fresh('decisions.etudiant');
        return response()->json([
            'success' => true,
            'jury' => $this->etatJury($actualise),
            'decisions' => $actualise->decisions->map(fn ($d) => JuryDecisionPresentation::ligne($d))->values(),
            'stats' => $this->delib->buildStatistiques($actualise),
            'message' => 'PV rectificatif emis. La version precedente est conservee comme remplacee.',
            'document' => [
                'reference' => $document->reference,
                'version' => (int) $document->version,
                'status' => $document->status,
                'checksum_sha256' => $document->checksum_sha256,
                'issued_at' => $document->issued_at?->toIso8601String(),
                'pv_numero' => $actualise->pv_numero,
                'supersedes_document_id' => $document->supersedes_document_id,
            ],
        ]);
    }
    public function publier(ESBTPLMDJury $jury): JsonResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.publish'), 403);
        $document = $this->officialDocuments->existingJuryPv($jury);
        if ($message = $this->sod->violation('lmd.jury.publish', $document?->issued_by ?? $jury->pv_genere_par, auth()->user())) {
            return response()->json(['success' => false, 'message' => $message], 403);
        }

        try {
            $this->delib->publierDecisions($jury);
        } catch (\App\Domain\OfficialDocuments\Exceptions\JuryPvNotIssuableException $e) {
            return response()->json(['success' => false,
                'message' => 'Les données ne correspondent plus au PV officiel. Une rectification est nécessaire.',
                'reasons' => $e->reasons], 422);
        } catch (\Throwable $e) {
            Log::error('Echec de la publication du jury.', ['jury_id' => $jury->id, 'exception' => $e]);
            return response()->json(['success' => false, 'message' => 'Le jury n a pas pu etre publie.'], 422);
        }

        return response()->json([
            'success' => true,
            'jury' => $this->etatJury($jury->fresh()),
        ]);
    }

    private function etatJury(ESBTPLMDJury $jury): array
    {
        return [
            'id' => (int) $jury->id,
            'status' => $jury->status,
            'statut' => $jury->libelleStatut(),
            'locked' => $jury->isLocked(),
            'pv_numero' => $jury->pv_numero,
            'pv_genere' => $jury->pv_genere_at !== null,
            'publie_at' => $jury->publie_at?->toIso8601String(),
        ];
    }
    public function pvDownload(ESBTPLMDJury $jury): RedirectResponse
    {
        $this->assertPeutConsulterJury($jury);
        $document = $this->officialDocuments->existingJuryPv($jury);
        abort_unless($document, 404, 'Aucun document officiel disponible.');
        return redirect()->away($this->officialDownloads->signedUrl($document));
    }

    public function pvPreview(ESBTPLMDJury $jury): Response
    {
        $this->assertPeutConsulterJury($jury);
        $document = $this->officialDocuments->existingJuryPv($jury);
        abort_unless($document && is_array($document->snapshot), 404, 'Aucun document officiel disponible.');
        $pdf = $this->pvRenderer->render($document->snapshot, (string) $document->reference);

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.($document->original_name ?? 'pv.pdf').'"',
        ]);
    }

    public function reconcileLegacyPv(Request $request, ESBTPLMDJury $jury): JsonResponse|RedirectResponse
    {
        abort_unless(auth()->user()?->can('lmd.jury.documents.reconcile'), 403);
        try {
            $document = $this->legacyReconciliation->reconcile($jury, auth()->user());
        } catch (\Throwable $exception) {
            Log::error('Échec de la réconciliation du PV historique.', ['jury_id' => $jury->id, 'exception' => $exception]);
            if ($request->expectsJson()) return response()->json(['success' => false, 'message' => 'Le PV historique n a pas pu être réconcilié.'], 422);
            return back()->with('error', 'Le PV historique n a pas pu être réconcilié.');
        }
        if (! $request->expectsJson()) return back()->with('success', 'Le PV historique est maintenant inscrit dans le registre officiel.');
        return response()->json(['success' => true, 'document' => ['reference' => $document->reference, 'version' => $document->version, 'status' => $document->status]]);
    }

    private function decodePngSignature(string $signatureData): string
    {
        if (! preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/]+={0,2})$/D', $signatureData, $matches)) {
            throw new \InvalidArgumentException('La signature doit être une image PNG encodée en data URL.');
        }

        $binary = base64_decode($matches[1], true);
        if ($binary === false || $binary === '' || strlen($binary) > 150000) {
            throw new \InvalidArgumentException('La signature PNG est invalide ou dépasse la taille autorisée.');
        }

        if (! str_starts_with($binary, "\x89PNG\r\n\x1a\n")) {
            throw new \InvalidArgumentException('La signature doit contenir une image PNG réelle.');
        }

        $image = @getimagesizefromstring($binary);
        if ($image === false || ($image['mime'] ?? null) !== 'image/png' || $image[0] > 4096 || $image[1] > 4096) {
            throw new \InvalidArgumentException('La signature doit contenir une image PNG valide de taille raisonnable.');
        }

        return $binary;
    }

    private function resolveAnnee(Request $request): ESBTPAnneeUniversitaire
    {
        if ($id = $request->integer('annee_universitaire_id')) {
            return ESBTPAnneeUniversitaire::findOrFail($id);
        }
        $current = ESBTPAnneeUniversitaire::where('is_current', true)->first();

        return $current ?? ESBTPAnneeUniversitaire::orderByDesc('id')->firstOrFail();
    }
}
