<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\AttestationDiplome;
use App\Domain\Diplomes\DemandeDiplome;
use App\Domain\Diplomes\DossierDiplome;
use App\Domain\Diplomes\ModeleDiplome;
use App\Http\Controllers\Controller;
use App\Models\ESBTPEtudiant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DemandesController extends Controller
{
    private function etudiant(Request $request): ESBTPEtudiant
    {
        $profils = ESBTPEtudiant::where('user_id', $request->user()->id)->limit(2)->get();
        abort_unless($profils->count() === 1, 403);

        return $profils->first();
    }

    public function mes(Request $request)
    {
        $etudiant = $this->etudiant($request);
        $demandes = DemandeDiplome::where('etudiant_id', $etudiant->id)
            ->with('dossier.attestations')->latest('id')->cursorPaginate(12);
        $personnel = false;

        if ($request->ajax()) {
            return view('diplomes.suivi', compact('demandes', 'personnel'));
        }

        $dossiers = DossierDiplome::where('etudiant_id', $etudiant->id)->where('statut', 'valide')
            ->where('decision', 'admis')->with('attestations')->latest('id')->get();

        return view('diplomes.mes', compact('dossiers', 'demandes', 'personnel'));
    }

    public function store(Request $request)
    {
        $etudiant = $this->etudiant($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(AttestationDiplome::TYPES))],
            'dossier_id' => ['nullable', 'integer'],
            'objet' => ['required_without:dossier_id', 'nullable', 'string', 'min:3', 'max:255'],
        ]);
        // Même verrou de dossier que traiter() et la correction du matricule.
        return DB::transaction(function () use ($data, $etudiant) {
            $dossier = empty($data['dossier_id']) ? null : DossierDiplome::where('etudiant_id', $etudiant->id)
                ->where('statut', 'valide')->where('decision', 'admis')->lockForUpdate()->findOrFail($data['dossier_id']);
            if ($dossier?->attestations()->where('type', $data['type'])->where('statut', 'valide')->exists()) {
                return back()->with('message', 'Votre original est déjà disponible ci-dessous.');
            }

            $objet = $dossier ? $dossier->diplome : trim($data['objet']);
            // Une demande directe peut ensuite être détachée. Son ancienne clé ne doit
            // pas bloquer une nouvelle demande si le dossier revient au même étudiant.
            $cle = $dossier ? bin2hex(random_bytes(32)) : hash('sha256', implode('|', [
                ModeleDiplome::instance(), $etudiant->id, $data['type'], 'historique:'.mb_strtolower($objet),
            ]));
            // Une demande historique conserve sa clé initiale après rattachement.
            $identite = $dossier
                ? ['etudiant_id' => $etudiant->id, 'type' => $data['type'], 'dossier_id' => $dossier->id]
                : ['cle' => $cle];
            $demande = DemandeDiplome::firstOrCreate($identite, [
                'cle' => $cle,
                'etudiant_id' => $etudiant->id, 'dossier_id' => $dossier?->id,
                'type' => $data['type'], 'objet' => $objet,
            ]);

            return back()->with('message', $demande->wasRecentlyCreated
                ? 'Demande transmise à la scolarité.' : 'Cette demande figure déjà dans votre suivi.');
        }, 3);
    }

    public function index(Request $request)
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '';
        $demandes = DemandeDiplome::with(['etudiant', 'dossier.attestations'])
            ->when($q !== '', fn ($query) => $query->whereHas('etudiant', fn ($e) => $e->where('matricule', $q)))
            ->latest('id')->cursorPaginate(12)->withQueryString();
        $personnel = true;

        return view($request->ajax() ? 'diplomes.suivi' : 'diplomes.demandes', compact('demandes', 'personnel', 'q'));
    }

    public function traiter(Request $request, DemandeDiplome $demande)
    {
        $data = $request->validate([
            'dossier_id' => ['nullable', 'integer', 'required_without:reponse'],
            'reponse' => ['nullable', 'string', 'max:800'],
        ]);
        DB::transaction(function () use ($demande, $request, $data) {
            $id = $data['dossier_id'] ?? null;
            $dossier = $id ? DossierDiplome::lockForUpdate()->find($id) : null;
            $ligne = DemandeDiplome::lockForUpdate()->findOrFail($demande->id);
            if ($id !== null) {
                if (! $dossier || $dossier->etudiant_id !== $ligne->etudiant_id
                    || ($ligne->dossier_id && $ligne->dossier_id != $id && $ligne->rattachementValide())) {
                    throw ValidationException::withMessages(['dossier_id' => 'Choisissez un dossier de cet étudiant encore disponible pour le rattachement.']);
                }
                if (DemandeDiplome::where('dossier_id', $id)->where('type', $ligne->type)
                    ->where('etudiant_id', $ligne->etudiant_id)->whereKeyNot($ligne->id)->exists()) {
                    throw ValidationException::withMessages(['dossier_id' => 'Une demande de ce type est déjà rattachée à ce dossier.']);
                }
                $ligne->dossier_id = $dossier->id;
            }
            $ligne->reponse = $data['reponse'] ?? $ligne->reponse;
            $ligne->traite_par = $request->user()->id;
            $ligne->save();
        });

        if ($request->expectsJson()) {
            $ligne = $demande->fresh(['etudiant', 'dossier.attestations']);
            return response()->json(['html' => view('diplomes.suivi', [
                'personnel' => true, 'demandes' => collect([$ligne]), 'fragment' => true,
            ])->render()]);
        }

        return back()->with('message', 'Suivi mis à jour.');
    }
}
