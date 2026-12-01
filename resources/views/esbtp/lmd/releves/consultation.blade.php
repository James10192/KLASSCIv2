@extends('layouts.app')
@section('title', 'Relevés LMD')
@section('content')
<div class="dashboard-acasi">
    <div class="main-card p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div><h1>Relevés de notes LMD</h1><p>{{ $classe->name }} · {{ $annee->display_name }}</p></div>
            <a class="btn-acasi secondary" href="{{ route('esbtp.lmd.resultats.classe', ['classe'=>$classe, 'annee_universitaire_id'=>$annee->id]) }}">Retour aux résultats</a>
        </div>
        <div class="alert alert-info">Document de consultation : résultats des bulletins déjà calculés, avec leur état de publication. Aucun relevé officiel n'est émis. Un semestre absent reste visible. Les autorisations d’impression et contrôles de solde des bulletins restent applicables.</div>
        @if($etudiants->isEmpty() || $semestres === [])
            <p>Aucun étudiant inscrit ou aucun semestre configuré pour cette classe.</p>
        @else
            <form id="lmd-releve-selection" method="GET" action="{{ route('esbtp.lmd.releves.consultation.exporter', $classe) }}" target="_blank">
                <input type="hidden" name="annee_universitaire_id" value="{{ $annee->id }}">
                <fieldset class="mb-4"><legend class="h5">Périodes académiques</legend>
                    @foreach($semestres as $s)
                        <label class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="semestres[]" value="{{ $s }}" checked> Semestre {{ $s }}</label>
                    @endforeach
                </fieldset>
                @can('lmd.notes.view')
                    <fieldset class="mb-3"><legend class="h5">Contenu du relevé</legend>
                        <label class="form-check"><input class="form-check-input" type="checkbox" name="detail" value="1"> Inclure les notes détaillées des évaluations terminées</label>
                        <small class="text-muted">Les moyennes restent celles du bulletin calculé ; les évaluations affichées sont les saisies courantes.</small>
                    </fieldset>
                @endcan
                <fieldset class="mb-3"><legend class="h5">Étudiants</legend>
                    @if($canBulk)
                        <label class="form-check"><input class="form-check-input" type="radio" name="scope" value="classe" @checked(!$selection)> Toute la classe ({{ $etudiants->count() }})</label>
                    @endif
                    <label class="form-check"><input class="form-check-input" type="radio" name="scope" value="selection" @checked($selection || !$canBulk)> {{ $canBulk ? 'Étudiants sélectionnés' : 'Un étudiant' }}</label>
                </fieldset>
                <div class="border rounded p-3 mb-3" x-data="{ recherche: '' }">
                    <label for="lmd-releve-search" class="form-label">Rechercher un étudiant</label>
                    <input id="lmd-releve-search" type="search" class="form-control mb-2" x-model="recherche" placeholder="Nom ou matricule">
                    @if($canBulk)
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-releve-lot>Choisir le prochain lot de 10</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-releve-reset>Effacer la sélection</button>
                            <span class="small text-muted align-self-center" id="lmd-releve-lot-info" aria-live="polite"></span>
                        </div>
                    @endif
                    <div style="max-height:320px;overflow:auto">
                        @foreach($etudiants as $e)
                            <label class="form-check py-1" data-nom="{{ mb_strtolower($e->nom.' '.$e->prenoms.' '.$e->matricule) }}" x-show="!recherche || $el.dataset.nom.includes(recherche.toLowerCase())">
                                <input class="form-check-input" type="{{ $canBulk ? 'checkbox' : 'radio' }}" name="etudiants[]" value="{{ $e->id }}" @checked($selection === (int) $e->id)>
                                {{ $e->nom }} {{ $e->prenoms }} · {{ $e->matricule }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <p class="text-muted">Pour les gros effectifs, sélectionnez des groupes successifs. PDF : {{ \App\Domain\Releves\LmdReleveConsultation::PDF_MAX_PERIODES }} étudiant-semestres maximum ; Excel : {{ \App\Domain\Releves\LmdReleveConsultation::EXCEL_MAX_PERIODES }}. Les limites de lignes sont également vérifiées.</p>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <x-export-modal
                        :preview-url="route('esbtp.lmd.releves.consultation.exporter', ['classe'=>$classe,'format'=>'preview'])"
                        :pdf-url="route('esbtp.lmd.releves.consultation.exporter', ['classe'=>$classe,'format'=>'pdf'])"
                        :excel-url="route('esbtp.lmd.releves.consultation.exporter', ['classe'=>$classe,'format'=>'excel'])"
                        button-class="btn-acasi primary" label="Exporter les relevés"/>
                    <noscript>
                        <button name="format" value="preview" class="btn-acasi secondary">Aperçu PDF</button>
                        <button name="format" value="pdf" class="btn-acasi primary">PDF</button>
                        <button name="format" value="excel" class="btn-acasi secondary">Excel</button>
                    </noscript>
                </div>
            </form>
        @endif
    </div>
</div>
@endsection
@push('scripts')
<script>
window.exportFilters = function () {
    const form = document.getElementById('lmd-releve-selection');
    if (!form) return {};
    const data = new FormData(form);
    const filters = {annee_universitaire_id: data.get('annee_universitaire_id'), scope: data.get('scope'), detail: data.get('detail')};
    data.getAll('semestres[]').forEach((v, i) => filters['semestres['+i+']'] = v);
    if (filters.scope === 'selection') data.getAll('etudiants[]').forEach((v, i) => filters['etudiants['+i+']'] = v);
    return filters;
};
document.getElementById('lmd-releve-selection')?.addEventListener('change', function (event) {
    if (event.target.name === 'etudiants[]') {
        const scope = this.querySelector('[name="scope"][value="selection"]');
        if (scope) scope.checked = true;
    }
});
const lmdForm = document.getElementById('lmd-releve-selection');
if (lmdForm) {
    let cursor = 0;
    const boxes = Array.from(lmdForm.querySelectorAll('input[name="etudiants[]"]'));
    const status = document.getElementById('lmd-releve-lot-info');
    lmdForm.querySelector('[data-releve-lot]')?.addEventListener('click', () => {
        if (cursor >= boxes.length) cursor = 0;
        const debut = cursor;
        cursor = Math.min(cursor + 10, boxes.length);
        boxes.forEach((box, index) => box.checked = index >= debut && index < cursor);
        lmdForm.querySelector('[name="scope"][value="selection"]').checked = true;
        if (status) status.textContent = (debut + 1) + '–' + cursor + ' sur ' + boxes.length + ' étudiants (ordre alphabétique)';
    });
    lmdForm.querySelector('[data-releve-reset]')?.addEventListener('click', () => {
        boxes.forEach(box => box.checked = false);
        cursor = 0;
        if (status) status.textContent = '';
    });
}
</script>
@endpush
