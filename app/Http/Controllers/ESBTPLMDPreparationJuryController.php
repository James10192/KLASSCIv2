<?php

namespace App\Http\Controllers;

use App\Domain\Exports\ExportableReport;
use App\Domain\Exports\Reports\PreparationJuryReport;
use App\Domain\Exports\Reports\ReleveDetailleReport;
use App\Domain\Releves\ReleveDetailleAssembler;
use App\Models\ESBTPAnneeUniversitaire;
use App\Models\ESBTPClasse;
use App\Models\ESBTPInscription;
use App\Models\ESBTPLMDBulletin;
use App\Services\ExportRenderer;
use App\Services\LMD\PvSemestreDetailleAssembler;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Documents de préparation du jury, tirés des bulletins LMD calculés, avant ou
 * sans jury : le tableau d'une classe (une ligne par étudiant) ou les fiches
 * (une page ou une feuille par étudiant). Lecture seule : ni décision, ni numéro de PV, ni publication.
 */
class ESBTPLMDPreparationJuryController extends Controller
{
    /** Au-delà, l'hébergement mutualisé ne termine pas la génération. */
    public const PDF_MAX_LIGNES = 150;
    public const EXCEL_MAX_LIGNES = 1500;
    public const FICHES_MAX = 60;

    /** Les classes et semestres qui ont des bulletins calculés dans l'année. */
    public function perimetres(Request $request)
    {
        $annee = $this->annee($request);
        $contexte = $request->validate([
            'classe_id' => ['required_with:semestre', 'integer', 'min:1'],
            'semestre' => ['required_with:classe_id', 'integer', 'between:1,10'],
        ]);
        $classeId = $contexte['classe_id'] ?? null;
        $semestreFixe = isset($contexte['semestre']) ? (int) $contexte['semestre'] : null;
        $perimetres = $this->effectifs($annee->id)
            ->when($classeId, fn ($query) => $query->where('classe_id', $classeId))
            ->toBase()->get();
        if ($semestreFixe && ! $perimetres->contains('semestre', $semestreFixe)) {
            $perimetres = collect();
        }
        $classes = ESBTPClasse::with(['filiere:id,name', 'niveau:id,name'])->whereKey($perimetres->pluck('classe_id')->unique())->get()->keyBy('id');
        $inscrits = $this->inscrits($annee->id, $classes->keys());

        return response()->view('esbtp.lmd.partials.preparation-jury-perimetres', [
            'semestreFixe' => $semestreFixe,
            'groupes' => $perimetres->filter(fn ($p) => $classes->has($p->classe_id))
                ->groupBy('classe_id')
                ->map(fn (Collection $lignes, int $id) => ['classe' => $classes[$id], 'inscrits' => (int) ($inscrits[$id] ?? 0), 'semestres' => $lignes->sortBy('semestre')])
                ->sortBy(fn ($g) => $g['classe']->name, SORT_NATURAL | SORT_FLAG_CASE),
        ]);
    }

    public function exporter(Request $request, string $format, ExportRenderer $renderer)
    {
        $annee = $this->annee($request);
        $valide = $request->validate([
            'selection' => ['required', 'array', 'min:1', 'max:40'],
            'selection.*' => ['required', 'distinct', 'regex:/^[1-9]\d{0,9}-([1-9]|10)$/'],
            'presentation' => ['sometimes', 'in:tableau,fiches'],
            'etudiant_id' => ['sometimes', 'integer', 'min:1'],
        ], ['selection.required' => 'Choisissez au moins une classe et un semestre.', 'selection.max' => 'Choisissez 40 tableaux au plus.']);

        $choix = collect($valide['selection'])->map(fn ($s) => array_map('intval', explode('-', $s)));
        $classes = ESBTPClasse::where('systeme_academique', 'LMD')->whereKey($choix->pluck(0)->unique())->get()->keyBy('id');
        abort_if($choix->contains(fn ($c) => ! $classes->has($c[0])), 422, 'Une des classes choisies n’est pas une classe LMD.');

        $effectifs = $this->effectifs($annee->id)->whereIn('classe_id', $classes->keys())->toBase()->get()->keyBy(fn ($p) => $p->classe_id.'-'.$p->semestre);
        abort_if($choix->contains(fn ($c) => ! $effectifs->has(implode('-', $c))), 422, 'Un des semestres choisis n’a aucun bulletin calculé.');
        $fiches = ($valide['presentation'] ?? 'tableau') === 'fiches';
        $etudiantId = $fiches ? (int) ($valide['etudiant_id'] ?? 0) ?: null : null;
        // Le tableau porte aussi les inscrits sans bulletin : ils comptent dans le plafond.
        $inscrits = $fiches ? collect() : $this->inscrits($annee->id, $classes->keys());
        $total = $etudiantId ? $choix->count() : $choix->sum(fn ($c) => max($effectifs[implode('-', $c)]->total, $inscrits[$c[0]] ?? 0));
        [$maximum, $refus] = match (true) {
            $fiches => [self::FICHES_MAX, 'Plus de %d fiches : choisissez moins de classes.'],
            $format === 'pdf' => [self::PDF_MAX_LIGNES, 'Plus de %d lignes : choisissez moins de classes, ou téléchargez en Excel.'],
            default => [self::EXCEL_MAX_LIGNES, 'Plus de %d lignes : choisissez moins de classes.'],
        };
        abort_if($total > $maximum, 422, sprintf($refus, $maximum));

        $choix = $choix->sortBy(fn ($c) => [$classes[$c[0]]->name, $c[1]])->values();
        $report = $fiches
            ? $this->fiches($choix->map(fn ($c) => app(ReleveDetailleAssembler::class)->pourClasseLmd($classes[$c[0]], $annee, $c[1], $etudiantId)))
            : new PreparationJuryReport($choix->map(fn ($c) => app(PvSemestreDetailleAssembler::class)->pourPreparation($classes[$c[0]], $annee, $c[1]))->all());

        return match (true) {
            $format === 'excel' => $renderer->excelDownload($report),
            $request->boolean('inline') => $renderer->pdfPreview($report),
            default => $renderer->pdfDownload($report),
        };
    }

    /** Plusieurs classes ou semestres dans un document : chaque fiche porte alors les siens. */
    private function fiches(Collection $payloads): ExportableReport
    {
        $etudiants = $payloads->flatMap(fn ($p) => $p['etudiants'])->all();
        abort_if($etudiants === [], 422, 'Aucun bulletin calculé pour ce choix.');
        $payload = array_replace($payloads[0], ['etudiants' => $etudiants], $payloads->count() > 1 ? ['classe' => null, 'periode' => null] : []);

        return new ReleveDetailleReport($payload, 'fiches-'.Str::slug(count($etudiants) === 1 ? $etudiants[0]['nom'] : ($payload['classe'] ?? $payloads->count().'-classes')), fiches: true);
    }

    private function inscrits(int $anneeId, Collection $classeIds): Collection
    {
        return ESBTPInscription::query()->whereHas('etudiant')
            ->where('annee_universitaire_id', $anneeId)->where('status', 'active')->whereIn('classe_id', $classeIds)
            ->groupBy('classe_id')->selectRaw('classe_id, count(distinct etudiant_id) as total')->toBase()->pluck('total', 'classe_id');
    }

    private function effectifs(int $anneeId)
    {
        return ESBTPLMDBulletin::query()->cohorteInterannuelle()
            ->where('annee_universitaire_id', $anneeId)->whereNotNull('classe_id')->whereNotNull('semestre')
            ->groupBy('classe_id', 'semestre')->selectRaw('classe_id, semestre, count(*) as total');
    }

    private function annee(Request $request): ESBTPAnneeUniversitaire
    {
        $request->validate(['annee_universitaire_id' => ['required', 'integer']]);

        return ESBTPAnneeUniversitaire::findOrFail($request->integer('annee_universitaire_id'));
    }
}
