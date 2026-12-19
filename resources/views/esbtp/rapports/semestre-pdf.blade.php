<div class="sem">
@if(empty($report['annee_id']))
    <p>Aucune année sélectionnée. Choisissez une année universitaire avant l’export.</p>
@else
@php
    $stats = $report['stats'];
    $fmt = fn ($n) => $n === null ? '—' : number_format($n, 2, ',', ' ');
    $pct = fn ($n, $total) => $total ? number_format(100 * $n / $total, 1, ',', ' ').' %' : '—';
    $total = $report['evaluations'];
    $vides = $report['notes_manquantes'];
    $groupes = collect($report['matieres'])->groupBy('classe_id');
    $avecNotes = $total - $vides;
@endphp
<table class="scores"><tr>
    <td><b>{{ $total }}</b>Évaluations passées</td>
    <td><b>{{ $stats['notes'] }}</b>Notes exploitables</td>
    <td><b>{{ $fmt($stats['moyenne']) }}</b>Moyenne sur 20</td>
    <td><b>{{ $pct($avecNotes, $total) }}</b>Évaluations avec saisie</td>
</tr></table>
@if(!$total)
    <p>Aucune évaluation passée pour ce semestre de {{ $report['annee'] }}.</p>
@else
<h2><span>01</span> Suivi des évaluations par classe</h2>
<table class="grid">
<thead><tr><th class="left" style="width:24%">Classe</th><th>Inscrits</th><th>Éval.</th><th>Sans saisie</th><th>À vérifier*</th><th>Notes</th><th>Moy. /20</th></tr></thead>
<tbody>
@foreach($report['detail'] as $row)
<tr><td class="left">{{ $row['classe'] }}</td><td>{{ $row['inscriptions'] }}</td><td>{{ $row['evaluations'] }}</td>
<td class="{{ $row['vides'] ? 'flag' : '' }}">{{ $row['vides'] }}</td><td>{{ $row['partielles'] }}</td><td>{{ $row['notes'] }}</td><td><b>{{ $fmt($row['moyenne']) }}</b></td></tr>
@endforeach
<tr class="total"><td class="left">Semestre</td><td>—</td><td>{{ $total }}</td><td>{{ $vides }}</td><td>{{ $stats['partielles'] }}</td><td>{{ $stats['notes'] }}</td><td>{{ $fmt($stats['moyenne']) }}</td></tr>
</tbody></table>
<p class="small">* Saisie commencée avec moins de participants que d’inscrits annuels. Vérifier le groupe concerné avant toute relance.</p>
@if($stats['notes'])
<div class="section">
<h2><span>02</span> Répartition des notes sur 20</h2>
@include('esbtp.rapports.repartition-pdf')
</div>
@endif
<div class="focus"><b>Suivi pédagogique</b><br>
@if($vides)
    À relancer · {{ collect($report['matieres'])->where('vides','>',0)->sortByDesc('vides')->take(3)->map(fn ($m) => $m['classe'].' — '.$m['matiere'])->implode(' / ') }}.
    @if(collect($report['matieres'])->where('vides','>',0)->count()>3) Voir la suite par matière. @endif
@else
    Toutes les évaluations ont au moins une saisie.
@endif
@if($stats['partielles'])
    <br>Effectif à vérifier · {{ collect($report['matieres'])->where('partielles','>',0)->sortByDesc('partielles')->take(2)->map(fn ($m) => $m['classe'].' — '.$m['matiere'])->implode(' / ') }}.
    @if(collect($report['matieres'])->where('partielles','>',0)->count()>2) Voir la suite par matière. @endif
@endif
</div>
@endif
<div class="section">
<h2><span>{{ $total ? ($stats['notes'] ? '03' : '02') : '01' }}</span> Bilan annuel · {{ $report['annee'] }}</h2>
<table class="scores"><tr>
<td><b>{{ $report['inscrits_valides'] }}</b>Inscriptions validées</td>
<td><b>{{ $report['classes'] }}</b>Classes</td>
<td><b>{{ $report['enseignants'] }}</b>Enseignants planifiés</td>
<td><b>{{ $report['edt_manquants'] }}</b>Classes sans planning</td>
</tr></table>
<p>{{ $report['actifs'] }} dossiers actifs − {{ $report['non_finalises'] }} non finalisés = {{ $report['inscrits_valides'] }} inscriptions validées, pour {{ $report['etudiants_distincts'] }} étudiants distincts.</p>
@if($report['avec_solde'])
<p>Étudiants avec solde restant, échéances à venir incluses · <b>{{ $report['etudiants_non_soldes'] ?? 'Indisponible' }}</b></p>
@endif
<p class="small">Un enseignant est compté dès qu’une séance est planifiée sur l’année.</p>
</div>
@if($groupes->isNotEmpty())
<div class="chapter">
<div class="chapter-start">
<div class="rule">{{ $report['annee'] }} &nbsp; / &nbsp; {{ $report['periode_label'] }} &nbsp; / &nbsp; SUIVI PÉDAGOGIQUE</div>
<h2>Détail par matière</h2>
<p>Pour chaque classe, comparer le nombre d’évaluations aux saisies reçues. Les nombres en orange indiquent les évaluations sans aucune saisie.</p>
</div>
@foreach($groupes as $lignes)
@php($numeroClasse = sprintf('%02d', $loop->iteration))
@foreach($lignes->chunk(10) as $lot)
@if($loop->last && $loop->parent->last)<div class="section">@endif
<div class="section">
<h2><span>{{ $numeroClasse }}</span> {{ $lignes->first()['classe'] }}{{ $loop->first ? '' : ' (suite)' }}</h2>
<table class="grid subject">
<thead><tr><th class="left" style="width:33%">Matière</th><th>Éval.</th><th>Sans saisie</th><th>À vérifier*</th><th>Notes</th><th>Abs.</th><th>Moy. /20</th></tr></thead>
<tbody>
@foreach($lot as $m)
<tr><td class="left">{{ $m['matiere'] }}</td><td>{{ $m['evaluations'] }}</td><td class="{{ $m['vides'] ? 'flag' : '' }}">{{ $m['vides'] }}</td><td>{{ $m['partielles'] }}</td><td>{{ $m['notes'] }}</td><td>{{ $m['absences'] }}</td><td>{{ $fmt($m['moyenne']) }}</td></tr>
@endforeach
</tbody></table>
</div>
@endforeach
@endforeach
<div class="focus"><b>Lecture des résultats</b>
<p>* Comparer l’effectif saisi à celui du groupe réellement convoqué. Une évaluation réservée à un sous-groupe peut être complète.</p>
<p>Les notes sont ramenées sur 20. Absences enregistrées · {{ $stats['absences'] }}. Notes hors barème exclues · {{ $stats['hors_bareme'] }}. Le tiret indique une moyenne indisponible.</p>
<p>La période retenue est celle de chaque évaluation antérieure au {{ now()->format('d/m/Y') }}. Les brouillons et les annulations sont exclus.</p></div>
@if($groupes->isNotEmpty())</div>@endif
</div>
@endif
@endif
</div>
