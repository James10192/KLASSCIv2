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

    $params = $report['annee_id'] ? ['annee' => $report['annee_id']] : [];
    if ($semestriel) {
        $params['periode'] = $report['periode'];
        $indicateurs = [[
            'icon' => 'fa-calendar-xmark',
            'label' => 'Classes sans planning annuel',
            'value' => $report['edt_manquants'],
            'hint' => 'Aucun planning enregistré',
        ]];
        if ($report['avec_solde']) {
            $indicateurs[] = [
                'icon' => 'fa-user-clock',
                'label' => 'Étudiants avec solde restant',
                'value' => $report['etudiants_non_soldes'],
                'hint' => 'Solde de l’année, échéances à venir incluses',
            ];
        }
    }
    $sansEnseignant = $kind === 'rentree' ? collect($report['detail'])->where('inscriptions', '>', 0)->where('enseignants', 0)->count() : 0;
@endphp

<noscript><style>
    :is(#rp-annee) .au-select-trigger { display: none; }
    :is(#rp-annee) .au-select-native { position: static; width: 100%; height: auto; opacity: 1; pointer-events: auto; clip: auto; }
</style></noscript>
<div class="main-content" id="rapport-pedagogique">

    <x-role-hero
        :icon="$heroIcon"
        :title="$title"
        :subtitle="$semestriel ? $report['periode_label'].' · '.($report['annee'] ?? 'Année non sélectionnée') : ($kind === 'annuel' ? 'Résultats et suivi des évaluations' : 'Inscriptions, plannings et affectations').' · '.($report['annee'] ?? 'Année non sélectionnée')"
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
                'value' => $report['inscrits_valides'] ?? '—',
                'label' => 'Inscriptions validées',
            ],
            [
                'icon' => 'fa-chalkboard',
                'value' => $report['classes'] ?? '—',
                'label' => 'Classes',
            ],
            [
                'icon' => 'fa-user-tie',
                'value' => $report['enseignants'] ?? '—',
                'label' => 'Enseignants',
            ],
            [
                'icon' => $kind === 'annuel' ? 'fa-pen-clip' : 'fa-chalkboard-user',
                'value' => $report['annee_id'] ? ($kind === 'annuel' ? $report['evaluations'] : $sansEnseignant) : '—',
                'label' => $kind === 'annuel' ? 'Évaluations passées' : 'Classes sans enseignant',
            ],
        ]">
        @if($previewRoute && $report['annee_id'])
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

    <form method="get" id="rp-annee" class="rp-toolbar">
        <div class="rp-control">
        <label for="rp-selection">Année du rapport</label>
        <x-au-select :native-fallback="true" id="rp-selection" name="annee" label="Année du rapport" required
            :value="$report['annee_id']" :placeholder-is-first-option="!$report['annee_id']"
            placeholder="Sélectionner une année" :options="$annees->pluck('name', 'id')" />
        </div>
        @if($semestriel)
            <div class="rp-control">
            <label for="rp-periode">Semestre</label>
            <x-au-select :native-fallback="true" id="rp-periode" name="periode" label="Semestre" required
                :value="$report['periode']" :placeholder-is-first-option="false" :options="$report['periodes']" />
            </div>
        @endif
        <button class="rp-submit" type="submit"><i class="fas fa-sliders" aria-hidden="true"></i> Afficher</button>
        <span role="status"></span>
    </form>
    @if($report['annee_id'])
    @if($semestriel)
        @include('esbtp.rapports.suivi-semestre')
        <h2 class="rp-year">Bilan annuel · {{ $report['annee'] }}</h2>
        <p>{{ $report['inscrits_valides'] }} inscriptions validées · {{ $report['classes'] }} classes · {{ $report['enseignants'] }} enseignants</p>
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
    @else
        @include('esbtp.rapports.bilan-classes')
    @endif
    @else
        <section class="rp-detail">
            <h2>Choisissez une année pour afficher le rapport</h2>
            <p>Les résultats et les options d’export PDF apparaîtront après sélection.</p>
        </section>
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
    const subjects = controls.closest('details');
    const rows = (subjects || controls.closest('.rp-bilan')).querySelectorAll('tbody tr');
    let count = 0;
    for (const row of rows) {
        const label = row.cells[0].textContent + (subjects ? ' ' + row.cells[1].textContent : '');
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
    @include('esbtp.rapports.styles-pilotage')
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


    .rp-year { font-size: 1.1rem; color: #0453cb; }
    .rp-detail p { line-height: 1.6; color: #475569; }
    .rp-year { margin-top: 16px; }
    @media print { #rp-annee { display: none !important; } .rp-detail .table-responsive { overflow: visible; } }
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
