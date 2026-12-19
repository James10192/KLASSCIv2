@extends('layouts.app')

@section('title', $title.' - KLASSCI')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/dashboard-moderne.css') }}?v={{ @filemtime(public_path('css/dashboard-moderne.css')) ?: '1' }}">
@endpush

@section('content')
@php
    $kind = $kind ?? ($report['kind'] ?? null);
    $semestriel = $kind === 'trimestre';
    $pdfRoute = match($kind) {
        'rentree' => 'esbtp.rapports.rentree.pdf',
        'trimestre' => 'esbtp.rapports.semestre.pdf',
        'annuel' => 'esbtp.rapports.annuel.pdf',
        default => null,
    };
    $previewRoute = $pdfRoute ? $pdfRoute.'-preview' : null;

    $heroIcon = match($kind) {
        'rentree' => 'fa-door-open',
        'trimestre' => 'fa-calendar-week',
        'annuel' => 'fa-book',
        default => 'fa-chart-line',
    };

    // Les effectifs figurent déjà dans l’en-tête. Seuls les points de suivi ont une carte.
    $indicateurs = [
        [
            'icon' => 'fa-calendar-xmark',
            'label' => 'Classes sans planning annuel',
            'value' => $report['edt_manquants'],
            'hint' => 'Aucun planning enregistré',
        ],
        'solde' => [
            'icon' => 'fa-user-clock',
            'label' => 'Étudiants avec solde restant',
            'value' => $report['etudiants_non_soldes'],
            'hint' => 'Effectif seul, aucun montant',
        ],
        'notes' => [
            'icon' => 'fa-pen-clip',
            'label' => 'Évaluations sans saisie',
            'value' => $report['notes_manquantes'],
            'hint' => 'Évaluations passées sans aucune note',
        ],
    ];

    if (! $report['avec_solde']) {
        unset($indicateurs['solde']);
    }
    $params = $report['annee_id'] ? ['annee' => $report['annee_id']] : [];
    if ($semestriel) {
        $params['periode'] = $report['periode'];
        unset($indicateurs['notes']);
        if (isset($indicateurs['solde'])) {
            $indicateurs['solde']['hint'] = 'Solde de l’année, échéances à venir incluses';
        }
    }
    $aSurveiller = collect($indicateurs)->filter(fn ($i) => $i['value'] > 0);
@endphp

<noscript><style>
    :is(#rp-annee) .au-select-trigger { display: none; }
    :is(#rp-annee) .au-select-native { position: static; width: 100%; height: auto; opacity: 1; pointer-events: auto; clip: auto; }
</style></noscript>
<div class="main-content" id="rapport-pedagogique">

    <x-role-hero
        :icon="$heroIcon"
        :title="$title"
        :subtitle="$semestriel ? $report['periode_label'].' · '.($report['annee'] ?? 'Année non sélectionnée') : 'Effectifs et pilotage pédagogique'.($report['annee'] ? ' · '.$report['annee'] : '').'. Aucun montant n\'apparaît dans ce rapport.'"
        :kpis="$semestriel ? [
            [
                'icon' => 'fa-calendar-check',
                'value' => $report['evaluations'] ?? '—',
                'label' => 'Évaluations passées du semestre',
            ],
            [
                'icon' => 'fa-pen-clip',
                'value' => $report['notes_manquantes'] ?? '—',
                'label' => 'Sans saisie ce semestre',
                'tone' => $report['notes_manquantes'] > 0 ? 'alert' : null,
            ],
        ] : [
            [
                'icon' => 'fa-user-graduate',
                'value' => $report['inscrits_valides'],
                'label' => 'Inscriptions validées',
            ],
            [
                'icon' => 'fa-chalkboard',
                'value' => $report['classes'],
                'label' => 'Classes',
            ],
            [
                'icon' => 'fa-user-tie',
                'value' => $report['enseignants'],
                'label' => 'Enseignants',
            ],
            [
                'icon' => 'fa-triangle-exclamation',
                'value' => $aSurveiller->count(),
                'label' => 'Points à surveiller',
                'tone' => $aSurveiller->count() > 0 ? 'alert' : null,
            ],
        ]">
        @if($previewRoute)
            <x-slot:actions>
                <x-pdf-actions
                    :preview-url="route($previewRoute, $params)"
                    :download-url="route($pdfRoute, $params)"
                    label="rapport"
                    button-class="rdx-btn"
                    download-class="rdx-btn rdx-btn--white" />
            </x-slot:actions>
        @endif
    </x-role-hero>

    <form method="get" id="rp-annee" class="d-flex align-items-center gap-2 mb-3 flex-wrap">
        <label for="rp-selection">Année du rapport</label>
        <x-au-select :native-fallback="true" id="rp-selection" name="annee" label="Année du rapport" required
            :value="$report['annee_id']" :placeholder-is-first-option="!$report['annee_id']"
            placeholder="Sélectionner une année" :options="$annees->pluck('name', 'id')" />
        @if($semestriel)
            <label for="rp-periode">Semestre</label>
            <x-au-select :native-fallback="true" id="rp-periode" name="periode" label="Semestre" required
                :value="$report['periode']" :placeholder-is-first-option="false" :options="$report['periodes']" />
        @endif
        <button class="btn-acasi primary" type="submit">Afficher</button>
        <span role="status"></span>
    </form>
    @if($report['annee_id'])
    @if($semestriel)
        @include('esbtp.rapports.suivi-semestre')
        <h2 class="rp-year">Bilan annuel · {{ $report['annee'] }}</h2>
        <p>{{ $report['inscrits_valides'] }} inscriptions validées · {{ $report['classes'] }} classes · {{ $report['enseignants'] }} enseignants</p>
    @elseif($aSurveiller->isNotEmpty())
        <div class="rp-flag">
            <span class="rp-flag-icon"><i class="fas fa-triangle-exclamation"></i></span>
            <div>
                <div class="rp-flag-title">
                    {{ $aSurveiller->count() }} point{{ $aSurveiller->count() > 1 ? 's' : '' }} à traiter avant la clôture
                </div>
                <div class="rp-flag-text">
                    {{ $aSurveiller->map(fn ($i) => mb_strtolower($i['label']).' ('.$i['value'].')')->join(', ', ' et ') }}.
                </div>
            </div>
        </div>
    @endif

    <div class="rp-grid">
        @foreach($indicateurs as $ind)
            @php $alerte = $ind['value'] > 0; @endphp
            <div class="rp-card {{ $alerte ? 'rp-card--warn' : '' }}">
                <div class="rp-card-icon"><i class="fas {{ $ind['icon'] }}"></i></div>
                <div class="rp-card-value">{{ $ind['value'] ?? '—' }}</div>
                <div class="rp-card-label">{{ $ind['label'] }}</div>
                <div class="rp-card-hint">{{ $ind['hint'] }}</div>
                @if($alerte)
                    <span class="rp-card-badge">À traiter</span>
                @elseif($ind['value'] === null)
                    <span class="rp-card-badge">Indisponible</span>
                @else
                    <span class="rp-card-badge rp-card-badge--ok">Aucun cas</span>
                @endif
            </div>
        @endforeach
    </div>
    @endif
    @include('esbtp.rapports.rapprochement')
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('input', event => {
    const controls = event.target.closest('#rapport-pedagogique .rp-filter');
    if (!controls) return;
    const normalize = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const search = normalize(controls.querySelector('[data-rp-search]').value.trim());
    const mode = controls.querySelector('[data-rp-mode]').value;
    const rows = controls.closest('details').querySelectorAll('tbody tr');
    let count = 0;
    for (const row of rows) {
        const label = row.cells[0].textContent + ' ' + row.cells[1].textContent;
        row.hidden = !normalize(label).includes(search) || (mode !== 'all' && row.dataset[mode] !== '1');
        if (!row.hidden) count++;
    }
    controls.querySelector('output').textContent = count ? count + ' / ' + rows.length : 'Aucun résultat';
});

document.addEventListener('submit', async function (event) {
    const form = event.target;
    if (form.id !== 'rp-annee') return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;
    const url = new URL(form.action);
    url.search = new URLSearchParams(new FormData(form));
    form.setAttribute('aria-busy', 'true');
    form.querySelectorAll('button, select').forEach(control => control.disabled = true);
    form.querySelector('[role=status]').textContent = 'Calcul en cours…';
    try {
        const response = await fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest'}});
        if (!response.ok || response.redirected) throw new Error();
        const next = new DOMParser().parseFromString(await response.text(), 'text/html').getElementById('rapport-pedagogique');
        if (!next) throw new Error();
        document.getElementById('rapport-pedagogique').replaceWith(next);
        history.replaceState(null, '', url);
        requestAnimationFrame(() => next.querySelector('.au-select-trigger')?.focus());
    } catch {
        form.reset();
        form.querySelectorAll('select').forEach(select => select.dispatchEvent(new Event('change')));
        form.querySelector('[role=status]').textContent = 'Rapport inchangé. Réessayez.';
    } finally {
        form.removeAttribute('aria-busy');
        form.querySelectorAll('button, select').forEach(control => control.disabled = false);
    }
});
</script>
@endpush

@push('styles')
<style>
    /* Namespace rp-* : rapports de pilotage académique */
    .rp-sem { min-width: 0; color: #193350; font-variant-numeric: tabular-nums; }
    .rp-sem h2 { color: #153253; font-weight: 700; }
    .rp-sem p { font-size: .84rem; margin: .45rem 0 0; }
    .rp-progress, .rp-filter { display:flex; align-items:center; flex-wrap:wrap; gap:1rem; padding:1rem; margin:1rem 0; background:#eff6fc; border-radius:10px; font-size:.88rem; }
    .rp-progress > div { flex:1 1 240px; min-width:0; overflow-wrap:anywhere; }
    .rp-progress strong { display:block; font-size:1.05rem; margin-bottom:.4rem; }
    .rp-progress progress { width:100%; display:block; accent-color:#08796d; margin-bottom:.4rem; }
    .rp-filter label { display:grid; gap:.3rem; margin:0; max-width:100%; }
    .rp-filter input, .rp-filter select { min-width:0; width:100%; background:white; color:#153253; border:1px solid #9ab2ca; border-radius:6px; padding:.55rem; }
    .rp-filter small { flex:1 1 200px; }
    .rp-matrix tr[hidden] { display:none; }
    @media print { .rp-filter { display:none; } .rp-matrix tr[hidden] { display:table-row !important; } }
    .rp-overview { display:grid; grid-template-columns: minmax(220px, 2fr) 3fr; gap: 1.25rem; align-items: center; margin: 1rem 0; }
    .rp-overview span, .rp-key { font-size: .84rem; color: #445974; }
    .rp-mean { font-size: 2rem; font-weight: 700; line-height: 1.25; }
    .rp-mean small { font-size: 1rem; font-weight: 500; }
    .rp-spectrum { display:flex; height: 16px; border-radius: 4px; overflow: hidden; margin: .6rem 0; }
    .rp-key { display:grid; grid-template-columns: 1fr 1fr; gap: .3rem 1.4rem; padding:0; margin:0; }
    .rp-key li { display:flex; align-items:center; gap:.45rem; }
    .rp-key strong { margin-left:auto; }
    .rp-key i { width:10px; height:10px; border-radius:2px; }
    .rp-band-0 { background:#aa4658; }
    .rp-band-1 { background:#de9935; }
    .rp-band-2 { background:#3683c6; }
    .rp-band-3 { background:#097267; }
    .rp-matrix { width:100%; font-size:.875rem; }
    .rp-matrix :is(th,td) { padding:.7rem; text-align:right; border-bottom:1px solid #dce4ef; white-space:nowrap; }
    .rp-matrix th:first-child { text-align:left; position:sticky; left:0; background:#fff; }
    .rp-matrix thead th { background:#edf3fa; color:#304966; font-weight:600; font-size:.81rem; }
    .rp-matrix thead th:first-child { background:#edf3fa; }
    .rp-matrix .rp-gap { color:#98470a; background:#fff7e9; font-weight:700; }
    .rp-matrix meter { width:5rem; vertical-align:middle; margin-right:.5rem; }
    .rp-matrix meter::-webkit-meter-optimum-value { background:#097267; }
    .rp-sem summary { padding:.8rem 0; font-weight:600; color:#064fa7; cursor:pointer; }
    @media (max-width: 850px) {
        .rp-overview { grid-template-columns:1fr; }
        .rp-key { grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); }
        .rp-matrix th:first-child { min-width:7rem; max-width:8rem; white-space:normal; overflow-wrap:break-word; }
    }
    @media screen and (max-width: 480px) {
        .rp-matrix th:first-child { position:static; }
    }
    @media print {
        .rp-sem .rp-matrix { table-layout:fixed; font-size:9pt; }
        .rp-sem .rp-matrix :is(th,td) {
            white-space:normal; overflow-wrap:anywhere; padding:4px;
            position:static; min-width:0; max-width:none;
        }
        .rp-sem .rp-matrix thead th { font-size:8pt; }
        .rp-sem .rp-matrix meter { display:none; }
        .rp-sem .rp-matrix tr { break-inside:avoid; }
    }
    #rp-annee .au-select { flex: 0 1 185px; }
    .rp-detail { margin-top: 12px; padding: 16px; border: 1px solid #e2e8f0; border-radius: 14px; background: white; }
    .rp-year, .rp-detail h2 { font-size: 1.1rem; color: #0453cb; }
    .rp-detail p { line-height: 1.6; color: #475569; }
    .rp-year { margin-top: 16px; }
    .rp-table { width: 100%; margin-bottom: 16px; }
    .rp-table th, .rp-table td { padding: 8px; border-bottom: 1px solid #e2e8f0; }
    @media print { #rp-annee { display: none !important; } .rp-detail .table-responsive { overflow: visible; } }
    .rp-flag {
        display: flex; align-items: flex-start; gap: .85rem;
        background: #fff; border: 1px solid #e2e8f0;
        border-left: 4px solid #b45309; border-radius: 12px;
        padding: .9rem 1.1rem; margin-bottom: 1.25rem;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .04);
    }
    .rp-flag-icon {
        width: 38px; height: 38px; border-radius: 10px; flex-shrink: 0;
        background: rgba(245, 158, 11, .12); color: #b45309;
        display: flex; align-items: center; justify-content: center; font-size: .9rem;
    }
    .rp-flag-title { font-size: .9rem; font-weight: 700; color: #1e293b; }
    .rp-flag-text { font-size: .8rem; color: #64748b; margin-top: .15rem; }

    .rp-grid {
        display: grid; gap: 1rem;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
    }
    @media (max-width: 1200px) {
        .rp-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .rp-card {
        position: relative;
        background: #fff; border: 1px solid #e2e8f0; border-radius: 14px;
        padding: 12px 16px;
        box-shadow: 0 1px 3px rgba(15, 23, 42, .04);
        transition: box-shadow .2s ease;
    }
    .rp-card:hover { box-shadow: 0 8px 24px rgba(4, 83, 203, .07); }
    .rp-card--warn { border-color: rgba(245, 158, 11, .35); background: rgba(245, 158, 11, .03); }
    .rp-card-icon {
        width: 36px; height: 36px; border-radius: 10px; float: left; margin-right: 12px;
        background: rgba(4, 83, 203, .08); color: #0453cb;
        display: flex; align-items: center; justify-content: center; font-size: .92rem;
    }
    .rp-card--warn .rp-card-icon { background: rgba(245, 158, 11, .12); color: #b45309; }
    .rp-card-value { font-size: 2rem; font-weight: 700; color: #1e293b; line-height: 1; }
    .rp-card--warn .rp-card-value { color: #b45309; }
    .rp-card-label { font-size: .84rem; font-weight: 600; color: #1e293b; margin-top: .4rem; }
    .rp-card-hint { font-size: .74rem; color: #64748b; margin-top: .15rem; }
    .rp-card-badge {
        position: absolute; top: 1rem; right: 1rem;
        font-size: .66rem; font-weight: 700; letter-spacing: .3px;
        padding: .15rem .45rem; border-radius: 5px;
        background: rgba(245, 158, 11, .14); color: #b45309;
    }
    .rp-card-badge--ok { background: rgba(16, 185, 129, .12); color: #047857; }

    @media (max-width: 768px) {
        .rp-grid { grid-template-columns: 1fr; }
    }
</style>
@endpush
