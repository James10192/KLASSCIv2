<?php

namespace App\Http\Controllers;

use App\Domain\Exports\Reports\LmdReleveConsultationReport;
use App\Domain\Releves\LmdReleveConsultation;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPEtudiant;
use App\Services\ExportRenderer;
use Illuminate\Http\Request;

final class LmdReleveConsultationController extends Controller
{
    public function __construct(private readonly LmdReleveConsultation $releves) {}

    public function index(Request $request, ESBTPClasse $classe)
    {
        $v = $request->validate(['annee_universitaire_id' => ['required', 'integer', 'exists:esbtp_annee_universitaires,id'],
            'etudiant_id' => ['nullable', 'integer']]);
        $annee = ESBTPAnneeUniversitaire::findOrFail($v['annee_universitaire_id']);
        $ids = $this->releves->cohorte($classe, $annee);
        $selection = isset($v['etudiant_id']) ? (int) $v['etudiant_id'] : null;
        abort_if($selection !== null && ! $ids->containsStrict($selection), 422, 'Cet étudiant ne fait pas partie de cette cohorte.');
        $etudiants = ESBTPEtudiant::whereKey($ids->all())->orderBy('nom')->orderBy('prenoms')->get(['id','nom','prenoms','matricule']);
        $semestres = $this->releves->periodes($classe);
        $canBulk = $request->user()->can('lmd.bulletins.export.bulk');

        return view('esbtp.lmd.releves.consultation', compact('classe', 'annee', 'etudiants', 'semestres', 'selection', 'canBulk'));
    }

    public function exporter(Request $request, ESBTPClasse $classe, ExportRenderer $renderer)
    {
        $v = $request->validate([
            'annee_universitaire_id' => ['required','integer','exists:esbtp_annee_universitaires,id'],
            'semestres' => ['required','array','min:1','max:12'],
            'semestres.*' => ['required','integer','distinct','between:1,12'],
            'scope' => ['required','in:classe,selection'],
            'etudiants' => ['nullable','array','max:500'],
            'etudiants.*' => ['required','integer','distinct','min:1'],
            'format' => ['required','in:preview,pdf,excel'],
            'detail' => ['sometimes','boolean'],
        ]);
        $annee = ESBTPAnneeUniversitaire::findOrFail($v['annee_universitaire_id']);
        $ids = $v['scope'] === 'classe' ? $this->releves->cohorte($classe, $annee)->all() : ($v['etudiants'] ?? []);
        abort_if(($v['scope'] === 'classe' || count($ids) > 1) && ! $request->user()->can('lmd.bulletins.export.bulk'), 403);
        $detail = $request->boolean('detail');
        abort_if($detail && ! $request->user()->can('lmd.notes.view'), 403);
        $report = new LmdReleveConsultationReport($this->releves->assembler($classe, $annee, $ids, $v['semestres'], $v['format'], $request->user(), $detail));
        $response = match ($v['format']) {
            'excel' => $renderer->excelDownload($report),
            'preview' => $renderer->pdfPreview($report),
            'pdf' => $renderer->pdfDownload($report),
        };
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
