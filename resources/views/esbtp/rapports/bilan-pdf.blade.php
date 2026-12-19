<style>.sem .suivi td { padding:4px; }
.sem.compact { line-height:1.25; }
.sem.compact p { margin:3px 0; }
.sem.compact h2 { margin:8px 0 4px; }
.sem.compact td, .sem.compact th { padding:4px; }
.sem.compact .bands td { padding:2px 5px; }
</style>
<div class="sem {{ $kind === 'annuel' && count($report['detail']) <= 4 ? 'compact' : '' }}">
@if(empty($report['annee_id']))
    <p>Aucune année courante définie. Sélectionnez une année pour calculer les indicateurs.</p>
@else
@php
    $annuel = $kind === 'annuel';
    $stats = $report['stats'] ?? null;
    $fmt = static fn ($n) => $n === null ? '—' : number_format($n, 2, ',', ' ');
    $pct = static fn ($n, $total) => $total ? number_format(100 * $n / $total, 1, ',', ' ').' %' : '—';
    $planifiees = $report['classes'] - $report['edt_manquants'];
    $saisies = $report['evaluations'] - $report['notes_manquantes'];
    $lignes = collect($report['detail']);
    $sansProf = $lignes->where('inscriptions', '>', 0)->where('enseignants', 0)->count();
    $chapitreSepare = $annuel && $lignes->count() > 4 && !empty($stats['notes']);
@endphp
<table class="scores"><tr>
    <td><b>{{ $report['inscrits_valides'] }}</b>Inscriptions validées</td>
    <td><b>{{ $report['etudiants_distincts'] }}</b>Étudiants distincts</td>
    <td><b>{{ $report['classes'] }}</b>Classes avec inscrits</td>
    <td><b>{{ $report['enseignants'] }}</b>Enseignants planifiés</td>
</tr></table>
<h2><span>01</span> Inscriptions et organisation des cours</h2>
<p>{{ $report['actifs'] }} dossiers actifs − {{ $report['non_finalises'] }} non finalisés = {{ $report['inscrits_valides'] }} inscriptions validées.</p>
<table class="grid">
    <thead><tr><th class="left" style="width:38%">Indicateur</th><th>Avancement</th><th>Part</th><th style="width:28%">Suivi</th></tr></thead>
    <tbody>
    <tr><td class="left">Dossiers actifs validés</td><td>{{ $report['inscrits_valides'] }} / {{ $report['actifs'] }}</td><td>{{ $pct($report['inscrits_valides'], $report['actifs']) }}</td><td>{{ $report['non_finalises'] }} à finaliser</td></tr>
    <tr><td class="left">Classes avec planning annuel</td><td>{{ $planifiees }} / {{ $report['classes'] }}</td><td>{{ $pct($planifiees, $report['classes']) }}</td><td>{{ $report['edt_manquants'] }} sans planning</td></tr>
    @if($annuel)
    <tr><td class="left">Évaluations avec saisie</td><td>{{ $saisies }} / {{ $report['evaluations'] }}</td><td>{{ $pct($saisies, $report['evaluations']) }}</td><td>{{ $report['notes_manquantes'] }} sans saisie</td></tr>
    @else
    <tr><td class="left">Classes avec enseignant</td><td>{{ $report['classes'] - $sansProf }} / {{ $report['classes'] }}</td><td>{{ $pct($report['classes'] - $sansProf, $report['classes']) }}</td><td>{{ $sansProf }} sans enseignant</td></tr>
    @endif
    </tbody>
</table>
<p class="small">Un étudiant peut avoir plusieurs inscriptions. Un planning enregistré dans l’année compte même s’il a expiré. Les enseignants sont comptés une fois sur l’année, même s’ils interviennent dans plusieurs classes.</p>
@if($report['avec_solde'])
    <p>Étudiants avec solde restant · <b>{{ $report['etudiants_non_soldes'] ?? 'Indisponible' }}</b> (échéances futures comprises, hors dépôts en nature).</p>
@endif
@if($annuel && $stats)
<div class="section">
    <h2><span>02</span> Résultats de l’année · tous semestres confondus</h2>
    <table class="scores"><tr>
        <td><b>{{ $fmt($stats['moyenne']) }}</b>Moyenne sur 20</td>
        <td><b>{{ $stats['notes'] }}</b>Notes exploitables</td>
        <td><b>{{ $stats['absences'] }}</b>Absences enregistrées</td>
        <td><b>{{ $stats['hors_bareme'] }}</b>Notes exclues</td>
    </tr></table>
    @if($stats['notes'])
        @include('esbtp.rapports.repartition-pdf')
    @else
        <p>Aucune note exploitable sur cette année.</p>
    @endif
</div>
@else
<div class="focus"><b>Préparation des cours</b>
    @if($report['evaluations'])
        <p>Évaluations passées avec saisie · {{ $saisies }} sur {{ $report['evaluations'] }}. Sans saisie · {{ $report['notes_manquantes'] }}.</p>
    @endif
    <p>Vérifier les dossiers à finaliser et les classes sans planning. Pour chaque planning enregistré, contrôler les dates et l’affectation des enseignants avant la reprise.</p>
</div>
@endif
@if($chapitreSepare)
<div class="focus">
    <b>Points de contrôle avant clôture</b>
    @if($report['notes_manquantes'])
        <p>Évaluations sans saisie · {{ $report['notes_manquantes'] }}. Classes à relancer en priorité · {{ $lignes->where('vides', '>', 0)->sortByDesc('vides')->take(3)->map(fn ($ligne) => $ligne['classe'].' ('.$ligne['vides'].')')->join(', ') }}.</p>
    @else
        <p>Toutes les évaluations passées ont au moins une saisie.</p>
    @endif
    <p>{{ $stats['partielles'] }} évaluations avec moins de saisies que d’inscrits. Vérifier les groupes convoqués et les dispenses.</p>
</div>
@endif
@forelse($lignes->chunk(19) as $lot)
<div class="{{ $annuel && $lignes->count() <= 4 ? 'section' : '' }}">
<div class="chapter-start" @if($chapitreSepare && $loop->first) style="page-break-before:always" @endif>
    <h2><span>{{ $annuel ? '03' : '02' }}</span> {{ $annuel ? 'Suivi pédagogique' : 'Organisation par classe' }} · {{ $report['annee'] }}{{ $loop->first ? '' : ' (suite)' }}</h2>
@if($annuel && $loop->first)
<div class="small">
    <b>Lecture du rapport · {{ now()->format('d/m/Y') }}</b>
    <p>Seules les évaluations antérieures à ce jour sont retenues, hors brouillons et annulations. Une première saisie ne garantit pas que toutes les notes sont renseignées.</p>
    <p>* Moins de saisies que d’inscrits dans la classe. Vérifier les sous-groupes avant relance. Les absences et les notes hors barème sont exclues des moyennes. Un tiret indique une valeur indisponible.</p>
</div>
@endif
</div>
<table class="grid subject suivi">
    <thead><tr>
        <th class="left" style="width:{{ $annuel ? 22 : 29 }}%">Classe</th><th>Inscrits</th><th>Planning</th>
        @if($annuel)
            <th>Éval.</th><th>Sans saisie</th><th>À vérifier*</th><th>Notes</th><th>Abs.</th><th>Moy. /20</th>
        @else
            <th>Enseignants</th><th>Part des inscriptions</th>
        @endif
    </tr></thead>
    <tbody>
    @foreach($lot as $ligne)
        <tr>
            <td class="left">{{ $ligne['classe'] }}</td><td>{{ $ligne['inscriptions'] }}</td>
            <td class="{{ $ligne['planning'] ? '' : 'flag' }}">{{ $ligne['planning'] ? 'Oui' : 'Non' }}</td>
            @if(!$annuel)
                <td>{{ $ligne['enseignants'] }}</td><td>{{ $pct($ligne['inscriptions'], $report['inscrits_valides']) }}</td>
            @else
                <td>{{ $ligne['evaluations'] }}</td><td class="{{ $ligne['vides'] ? 'flag' : '' }}">{{ $ligne['vides'] }}</td>
                <td>{{ $ligne['partielles'] }}</td><td>{{ $ligne['notes'] }}</td><td>{{ $ligne['absences'] }}</td><td>{{ $fmt($ligne['moyenne']) }}</td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
</div>
@empty
    <p>Aucune classe à afficher pour l’année sélectionnée.</p>
@endforelse

@endif
</div>
