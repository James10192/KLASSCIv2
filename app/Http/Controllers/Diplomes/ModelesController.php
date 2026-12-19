<?php

namespace App\Http\Controllers\Diplomes;

use App\Domain\Diplomes\SimulationCev;
use App\Domain\Diplomes\IdentiteModele;
use App\Helpers\SettingsHelper;
use Illuminate\Validation\ValidationException;
use App\Domain\Diplomes\ConfigurationModele;
use App\Domain\Diplomes\ImagesModele;
use App\Domain\Diplomes\ModeleDiplome;
use App\Domain\Diplomes\RenduDiplome;
use App\Domain\Diplomes\VersionsModeles;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ModelesController extends Controller
{
    public function index(Request $request)
    {
        $type = $this->type($request);
        $source = $request->filled('version')
            ? ModeleDiplome::where('type', $type)->findOrFail($request->integer('version'))
            : ModeleDiplome::where('type', $type)->latest('version')->first();
        $publication = ModeleDiplome::where('type', $type)->where('actif', true)->value('version');
        $config = $source?->configuration ?? ConfigurationModele::initiale($type);
        $pdf = SettingsHelper::getPdfSettings();
        $identite = IdentiteModele::reglages($type, $pdf);
        $logoEcole = filled(SettingsHelper::get('school_logo')) && $pdf['show_logo'];
        $signatureEcole = filled($pdf['signature_director']) && $pdf['show_director_signature'];
        $versions = $this->versions($type);
        $vue = $request->ajax() ? 'editeur' : 'index';

        return response()->view('esbtp.diplomes.modeles.'.$vue, compact(
            'type', 'source', 'publication', 'config', 'versions', 'identite', 'logoEcole', 'signatureEcole'
        ))->header('Cache-Control', 'private, no-store');
    }

    public function historique(Request $request)
    {
        $type = $this->type($request);
        $versions = $this->versions($type);

        return response()->json([
            'html' => view('esbtp.diplomes.modeles.historique', compact('type', 'versions'))->render(),
            'suite' => $versions->nextPageUrl(),
        ]);
    }

    public function store(Request $request, ImagesModele $images, VersionsModeles $versions)
    {
        $type = $this->type($request);
        $regles = ['source_id' => ['nullable', 'integer'], 'config' => ['required', 'array']];
        foreach (ImagesModele::CHAMPS as $cle => $nom) {
            $regles[$cle] = ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1536', 'dimensions:max_width=1800,max_height=1800'];
        }
        $request->validate($regles + [
            'import_logo' => ['sometimes', 'boolean'],
            'import_signature' => ['sometimes', 'boolean'],
        ]);
        $source = $request->filled('source_id')
            ? ModeleDiplome::where('type', $type)->findOrFail($request->integer('source_id'))
            : null;
        $config = ConfigurationModele::valider($type, $request->input('config'), false);
        foreach (ImagesModele::CHAMPS as $cle => $nom) {
            if ($fichier = $request->file($cle)) {
                $config[$cle] = $images->enregistrer($fichier);
            } elseif ($cle !== 'cachet' && $request->boolean('import_'.$cle)) {
                $pdf = SettingsHelper::getPdfSettings();
                $actif = $pdf[$cle === 'logo' ? 'show_logo' : 'show_director_signature'];
                if (!$actif || !($empreinte = $images->importerEcole($cle))) {
                    throw ValidationException::withMessages([$cle => $nom.' indisponible dans les paramètres PDF. Vérifiez le fichier ou désactivez son import.']);
                }
                $config[$cle] = $empreinte;
            } elseif (! $request->boolean('retirer_'.$cle) && isset($source->configuration[$cle])) {
                $config[$cle] = $source->configuration[$cle];
            }
        }
        $version = $versions->creer($type, $config, $source, $request->user()->id);
        $url = route('esbtp.diplomes.modeles.index', ['type' => $type, 'version' => $version->id]);

        return $request->expectsJson()
            ? response()->json(['url' => $url, 'version' => $version->version], 201)
            : redirect($url)->with('success', 'Brouillon enregistré.');
    }

    public function apercu(Request $request, ModeleDiplome $modele, RenduDiplome $rendu)
    {
        $lien = null;
        if ($request->boolean('simulation')) {
            abort_unless($request->user()->can('diplomes.view'), 403);
            $lien = SimulationCev::lien($modele);
        }
        $contenu = $rendu->exemple($modele, $lien);
        if (!$lien && ! $modele->apercu_le && ! $modele->publie_le) {
            $modele->forceFill(['apercu_le' => now()])->save();
        }

        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'X-Simulation-Cev' => $lien ?? '',
            'Content-Disposition' => 'inline; filename="apercu-brouillon.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function publier(Request $request, ModeleDiplome $modele, VersionsModeles $versions)
    {
        $versions->publier($modele, $request->user()->id);
        $url = route('esbtp.diplomes.modeles.index', ['type' => $modele->type]);

        return $request->expectsJson()
            ? response()->json(['url' => $url, 'version' => $modele->version])
            : redirect($url)->with('success', 'Modèle publié.');
    }

    private function type(Request $request): string
    {
        $request->validate(['type' => ['sometimes', 'required', Rule::in(array_keys(ModeleDiplome::TYPES))]]);

        return $request->input('type', 'diplome');
    }

    private function versions(string $type)
    {
        return ModeleDiplome::where('type', $type)
            ->orderByDesc('id')
            ->cursorPaginate(8, ['id', 'type', 'version', 'created_at', 'created_by', 'source_id', 'publie_le', 'publie_par', 'actif'])
            ->withPath(route('esbtp.diplomes.modeles.historique'))->appends(['type' => $type]);
    }
}
