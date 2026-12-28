<?php

namespace App\Http\Controllers;

use App\Domain\Exports\Reports\SyntheseDepartementsReport;
use App\Services\ExportRenderer;
use App\Services\LMD\HarmonisationSeance;
use App\Services\LMD\SyntheseDepartements;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Cell;

final class SyntheseDepartementsController extends Controller
{
    public function __construct(private SyntheseDepartements $service)
    {
        $this->middleware(function ($request, $next) {
            abort_unless($request->user()?->is_active && HarmonisationSeance::options()['active'], 403);

            return $next($request);
        });
    }

    private function donnees(Request $r): array
    {
        $filtres = $r->validate(array_fill_keys(['annee', 'departement', 'domaine', 'mention', 'parcours', 'niveau', 'classe'], 'nullable|integer|min:0'));

        return $this->service->lire($r->user(), $filtres);
    }

    public function index(Request $r)
    {
        return response()->json($this->donnees($r))->header('Cache-Control', 'private, no-store');
    }

    public function excel(Request $r, ExportRenderer $renderer)
    {
        $data = $this->donnees($r);
        abort_if($data['rows']->isEmpty(), 422, 'Aucun jury à exporter.');
        $binder = Cell::getValueBinder();
        try {
            $file = $renderer->excelDownload(new SyntheseDepartementsReport($data));
            $file->headers->set('Cache-Control', 'private, no-store');

            return $file;
        } finally {
            Cell::setValueBinder($binder);
        }
    }

    public function diffuser(Request $r)
    {
        $data = $r->validate(['source' => 'required|integer|min:1', 'cibles' => 'required|array|min:1|max:200', 'cibles.*' => 'integer|min:1|distinct', 'signature' => 'nullable|string|size:64']);

        return response()->json($this->service->diffuser($r->user(), $data['source'], array_map('intval', $data['cibles']), $data['signature'] ?? null))->header('Cache-Control','private, no-store');
    }
}
