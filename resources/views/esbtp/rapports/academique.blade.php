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
            'label' => 'Classes sans planning annuel',
            'value' => $report['edt_manquants'],
            'hint' => 'Aucun planning enregistré',
        ]];
        if ($report['avec_solde']) {
            $indicateurs[] = [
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
        :subtitle="$semestriel ? $report['periode_label'].' · '.($report['annee'] ?? 'Année non sélectionnée') : ($report['annee'] ?? 'Année non sélectionnée')"
        :kpis="$semestriel ? [
            [
                'icon' => 'fa-calendar-check',
                'value' => $report['evaluations'] ?? '—',
                'label' => 'Évaluations passées',
            ],
            [
                'icon' => 'fa-pen-clip',
                'value' => $report['notes_manquantes'] ?? '—',
                'label' => 'Sans saisie',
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
        <label for="rp-selection">Année<span class="rp-label-context"> du rapport</span></label>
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
        <button class="rp-submit" type="submit" aria-label="Afficher le rapport"><i class="fas fa-sliders" aria-hidden="true"></i> <span>Afficher</span></button>
        <span role="status"></span>
    </form>
    <div class="rp-sheet">
    @if($report['annee_id'])
        <fieldset class="rp-views">
            <legend class="visually-hidden">Section du rapport</legend>
            <label><input type="radio" name="rp-view" value="principal" aria-controls="rp-principal" checked>
                <span><i class="fas fa-chart-bar" aria-hidden="true"></i>{{ $semestriel ? 'Semestre' : 'Synthèse' }}</span>
            </label>
            <label><input type="radio" name="rp-view" value="detail" aria-controls="rp-detail">
                <span><i class="fas fa-table" aria-hidden="true"></i>{{ $semestriel ? 'Année' : 'Classes' }}</span>
            </label>
            <label><input type="radio" name="rp-view" value="calcul" aria-controls="rp-calcul">
                <span><i class="fas fa-calculator" aria-hidden="true"></i>Calculs</span>
            </label>
        </fieldset>
    @if($semestriel)
        @include('esbtp.rapports.suivi-semestre')
        <section class="rp-detail" id="rp-detail">
            <h2>Bilan annuel · {{ $report['annee'] }}</h2>
            <p>{{ $report['inscrits_valides'] }} inscriptions validées · {{ $report['classes'] }} classes · {{ $report['enseignants'] }} enseignants</p>
            <ul class="rp-checks">
                @foreach($indicateurs as $ind)
                    <li>
                        <strong>{{ $ind['value'] ?? '—' }}</strong>
                        <div>{{ $ind['label'] }}<small>{{ $ind['hint'] }}</small></div>
                        @if($ind['value'] > 0)
                            <span class="rp-pending">À traiter</span>
                        @else
                            <span>{{ $ind['value'] === null ? 'Indisponible' : 'Aucun cas' }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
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
        const current = document.getElementById('rapport-pedagogique');
        const active = current.querySelector('.rp-views input:checked');
        if (active) {
            const choice = [...next.querySelectorAll('.rp-views input')].find(input => input.value === active.value);
            if (choice) choice.checked = true;
        }
        current.replaceWith(next);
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


    @media print { #rp-annee { display: none !important; } .rp-detail .table-responsive { overflow: visible; } }
</style>
@endpush
