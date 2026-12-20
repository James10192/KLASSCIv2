<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\CandidatsJury;
use App\Domain\Diplomes\EvenementRegistre;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\PreuveDiplome;
use App\Domain\Diplomes\RenduDiplome;
use App\Domain\Diplomes\SessionJury;
use App\Http\Controllers\Controller;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SessionJuryController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $query = SessionJury::with(['classe:id,name', 'annee'])->withCount('dossiers');
        if ($request->filled('q')) {
            $texte = addcslashes(trim($request->input('q')), '%_\\').'%';
            $query->where(fn ($q) => $q->where('reference', 'like', $texte)->orWhere('promotion', 'like', $texte));
        }
        $sessions = $query->orderByDesc('id')->cursorPaginate(20)->withQueryString();

        return view('diplomes.registre.'.($request->ajax() ? 'sessions-liste' : 'sessions'), compact('sessions'));
    }

    public function create(Request $request)
    {
        $classes = ESBTPClasse::withoutEagerLoads()->orderBy('name')->pluck('name', 'id');
        $annees = ESBTPAnneeUniversitaire::orderByDesc('is_current')->orderByDesc('id')->get();
        $classeId = $request->integer('classe_id') ?: null;
        $anneeId = $request->integer('annee_universitaire_id') ?: $annees->first()?->id;

        return view('diplomes.registre.session-formulaire', compact('classes', 'annees', 'classeId', 'anneeId'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100', Rule::unique('diplome_sessions')->where('instance', ModeleDiplome::instance())],
            'date_jury' => 'required|date_format:Y-m-d',
            'promotion' => 'required|string|max:190',
            'type_jury' => 'required|string|max:100',
            'annee_universitaire_id' => ['required', 'integer', Rule::exists('esbtp_annee_universitaires', 'id')->whereNull('deleted_at')],
            'classe_id' => ['nullable', 'integer', Rule::exists('esbtp_classes', 'id')->whereNull('deleted_at')],
            'diplome' => 'required|string|max:190',
            'specialite' => 'nullable|string|max:190',
            'preuve' => ['nullable', ...PreuveDiplome::REGLES],
        ]);
        unset($data['preuve']);
        try {
            $session = PreuveDiplome::avecDepot($request->file('preuve'), function ($piece) use ($data) {
                return DB::transaction(function () use ($data, $piece) {
                    $session = SessionJury::create($data + $piece + [
                        'created_by' => auth()->id(), 'depose_par' => $piece ? auth()->id() : null,
                    ]);
                    EvenementRegistre::tracer($session, 'Session créée', ['empreinte' => $session->empreinte]);

                    return $session;
                });
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['reference' => 'Cette référence est déjà utilisée.']);
        }

        return to_route('esbtp.diplomes.sessions.show', $session)->with('message', 'Session créée.');
    }

    public function show(Request $request, SessionJury $session, CandidatsJury $service)
    {
        $session->load(['classe', 'annee'])->loadCount('dossiers');
        $candidats = $service->page($session);

        return view('diplomes.registre.'.($request->ajax() ? 'candidats' : 'session'), compact('session', 'candidats'));
    }

    public function deposer(Request $request, SessionJury $session)
    {
        $request->validate(['preuve' => ['required', ...PreuveDiplome::REGLES]]);
        PreuveDiplome::avecDepot($request->file('preuve'), function ($piece) use ($session) {
            DB::transaction(function () use ($session, $piece) {
                $session = SessionJury::lockForUpdate()->findOrFail($session->id);
                if ($session->preuve) {
                    throw ValidationException::withMessages(['preuve' => 'Un exemplaire signé est déjà archivé pour cette session.']);
                }
                $session->update($piece + ['depose_par' => auth()->id()]);
                EvenementRegistre::tracer($session, 'PV signé déposé', ['empreinte' => $piece['empreinte']]);
            });
        });

        $message = 'PV signé archivé. Vérifiez les décisions par rapport au scan.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return to_route('esbtp.diplomes.sessions.show', $session)->with('message', $message);
    }

    public function preuve(SessionJury $session)
    {
        return PreuveDiplome::consulter($session);
    }

    public function imprimer(SessionJury $session, CandidatsJury $service, RenduDiplome $rendu)
    {
        $modele = $rendu->modelePublie('pv');
        $pdf = $rendu->pv($modele, $session->entete(), $service->impression($session), true);
        EvenementRegistre::tracer($session, 'Projet de PV imprimé', ['version' => $modele->version]);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="projet-pv-'.$session->id.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
