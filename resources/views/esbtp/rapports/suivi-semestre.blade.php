@php
    $stats = $report['stats'] ?? null;
    $bands = ['Moins de 8', '8 à moins de 10', '10 à moins de 14', '14 et plus'];
    $note = static fn ($value) => $value === null ? '—' : number_format($value, 2, ',', ' ');
@endphp
<section class="rp-detail rp-sem">
    <h2>Évaluations par classe · {{ $report['periode_label'] }}</h2>
    @if(count($report['detail']))
        @if($stats)
            @php
                $saisies = $stats['evaluations'] - $stats['vides'];
                $taux = static fn ($n, $total) => $total ? number_format(100 * $n / $total, 1, ',', ' ').' %' : '—';
                $auDessus = $stats['tranches'][2] + $stats['tranches'][3];
            @endphp
            <div class="rp-progress">
                <div>
                    <strong>{{ $taux($saisies, $stats['evaluations']) }} avec saisie</strong>
                    <progress max="{{ $stats['evaluations'] }}" value="{{ $saisies }}" aria-label="Évaluations avec saisie"></progress>
                    {{ $saisies }} sur {{ $stats['evaluations'] }} évaluations · {{ $stats['partielles'] }} à vérifier
                </div>
                <div>
                    <strong>{{ $stats['vides'] ? 'Saisies à relancer' : 'Toutes les évaluations ont une saisie' }}</strong>
                    @forelse(collect($report['detail'])->where('vides', '>', 0)->sortByDesc('vides') as $classe)
                        <span>{{ $classe['classe'] }} ({{ $classe['vides'] }}){{ $loop->last ? '' : ' · ' }}</span>
                    @empty
                        Vérifiez les groupes concernés avant la clôture.
                    @endforelse
                </div>
            </div>
            <div class="rp-overview">
                <div>
                    <span>Moyenne des {{ $stats['notes'] }} notes exploitables</span>
                    <div class="rp-mean">{{ $note($stats['moyenne']) }} <small>/ 20</small></div>
                    <span>Absences aux évaluations · {{ $stats['absences'] }} &nbsp; / &nbsp; Notes exclues · {{ $stats['hors_bareme'] }}</span>
                </div>
                @if($stats['notes'])
                    <div>
                        <strong>Répartition des notes sur 20</strong>
                        <p>{{ $auDessus }} notes sur {{ $stats['notes'] }} atteignent 10/20 ou plus ({{ $taux($auDessus, $stats['notes']) }}).</p>
                        <div class="rp-spectrum" aria-hidden="true">
                            @foreach($stats['tranches'] as $index => $total)
                                <i class="rp-band-{{ $index }}" style="flex: {{ $total }}"></i>
                            @endforeach
                        </div>
                        <ul class="rp-key">
                            @foreach($stats['tranches'] as $index => $total)
                                <li><i class="rp-band-{{ $index }}"></i>{{ $bands[$index] }} <strong>{{ $total }}</strong></li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p>Aucune note exploitable pour calculer une moyenne.</p>
                @endif
            </div>
        @endif
        @foreach(['Classes' => $report['detail'], 'Matières' => $report['matieres'] ?? []] as $titre => $lignes)
            @continue(!$lignes)
            @php $parMatiere = $titre === 'Matières'; @endphp
            @if($parMatiere)
                <details open>
                    <summary>Détail des matières par classe ({{ count($lignes) }})</summary>
                <div class="rp-filter">
                    <label>Classe ou matière <input type="search" placeholder="Rechercher…" data-rp-search></label>
                    <label>Afficher
                        <select data-rp-mode>
                            <option value="all">Toutes les matières</option>
                            <option value="missing">Sans saisie</option>
                            <option value="partial">À vérifier</option>
                            <option value="low">Moyenne sous 10/20</option>
                            <option value="absent">Avec absences</option>
                        </select>
                    </label>
                    <output aria-live="polite">{{ count($lignes) }} / {{ count($lignes) }}</output>
                    <small>Ces filtres concernent uniquement le tableau. Le PDF couvre tout le semestre.</small>
                </div>
            @endif
            <div class="table-responsive" role="region" aria-label="{{ $titre }} du semestre" tabindex="0">
                <table class="rp-matrix">
                    <thead><tr>
                        <th scope="col">Classe</th>
                        @if($parMatiere)<th scope="col">Matière</th>@endif
                        <th scope="col">Évaluations passées</th>
                        <th scope="col">Sans saisie</th>
                        @if($stats)
                            <th scope="col">Avec saisie</th>
                            <th scope="col">À vérifier*</th>
                            <th scope="col">Notes</th>
                            <th scope="col">Absences</th>
                            <th scope="col">Moyenne / 20</th>
                        @endif
                    </tr></thead>
                    <tbody>
                    @foreach($lignes as $ligne)
                        <tr @if($parMatiere) data-missing="{{ (int) ($ligne['vides'] > 0) }}" data-partial="{{ (int) ($ligne['partielles'] > 0) }}" data-low="{{ (int) ($ligne['moyenne'] !== null && $ligne['moyenne'] < 10) }}" data-absent="{{ (int) ($ligne['absences'] > 0) }}" @endif>
                            <th scope="row">{{ $ligne['classe'] }}</th>
                            @if($parMatiere)<td>{{ $ligne['matiere'] }}</td>@endif
                            <td>{{ $ligne['evaluations'] }}</td>
                            <td @class(['rp-gap' => $ligne['vides']])>{{ $ligne['vides'] }}</td>
                            @if($stats)
                                <td>{{ $taux($ligne['evaluations'] - $ligne['vides'], $ligne['evaluations']) }}</td>
                                <td @class(['rp-gap' => $ligne['partielles']])>{{ $ligne['partielles'] }}</td>
                                <td>{{ $ligne['notes'] }}</td>
                                <td>{{ $ligne['absences'] }}</td>
                                <td>
                                    @if($ligne['moyenne'] !== null)
                                        <meter min="0" max="20" value="{{ $ligne['moyenne'] }}" aria-hidden="true"></meter>
                                    @endif
                                    <strong>{{ $note($ligne['moyenne']) }}</strong>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($parMatiere)</details>@endif
        @endforeach
        @if($stats)
            <p>* Ces évaluations comportent des saisies, mais moins que l’effectif annuel de la classe. Vérifiez si elles visent un groupe réduit.</p>
            <p>Chaque note, publiée ou non, est ramenée sur 20 et compte une fois, sans coefficient. Les absences et les notes hors barème sont exclues. Un tiret indique une moyenne indisponible.</p>
        @endif
    @else
        <p role="status">Aucune évaluation passée pour ce semestre de {{ $report['annee'] }}.</p>
    @endif
    <p>Évaluations antérieures au {{ now()->format('d/m/Y') }}, hors brouillons et annulations. « Sans saisie » signifie qu’aucune note active n’est enregistrée.</p>
</section>
