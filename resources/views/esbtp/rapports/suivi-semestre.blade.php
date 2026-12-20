@php
    $stats = $report['stats'] ?? null;
    $bands = ['Moins de 8', '8 à moins de 10', '10 à moins de 14', '14 et plus'];
    $note = static fn ($value) => $value === null ? '—' : number_format($value, 2, ',', ' ');
@endphp
<section class="rp-detail rp-sem" id="rp-principal">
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
                    <div class="rp-control">
                    <span>Suivi</span>
                    <x-au-select data-rp-mode label="Suivi des matières" value="all" :placeholder-is-first-option="false"
                        :options=" ['all'=>'Toutes les matières', 'missing'=>'Sans saisie', 'partial'=>'À vérifier', 'low'=>'Moyenne sous 10/20', 'absent'=>'Avec absences']" />
                </div>
                    <output aria-live="polite">{{ count($lignes) }} / {{ count($lignes) }}</output>
                    <small>Ces filtres concernent uniquement le tableau. Le PDF couvre tout le semestre.</small>
                </div>
            @endif
            <div class="table-responsive" role="region" aria-label="{{ $titre }} du semestre" tabindex="0">
                @php
                    $colonnes = ['classe' => 'Classe'];
                    if ($parMatiere) {
                        $colonnes['matiere'] = 'Matière';
                    }
                    $colonnes += ['evaluations' => 'Évaluations passées', 'vides' => 'Sans saisie'];
                    if ($stats) {
                        $colonnes += [
                            'saisies' => 'Avec saisie', 'partielles' => 'À vérifier*',
                            'notes' => 'Notes', 'absences' => 'Absences', 'moyenne' => 'Moyenne / 20',
                        ];
                    }
                @endphp
                <table class="rp-matrix" role="table">
                    <thead role="rowgroup"><tr role="row">
                        @foreach($colonnes as $libelle)
                            <th scope="col" role="columnheader">{{ $libelle }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody role="rowgroup">
                    @foreach($lignes as $ligne)
                        <tr role="row" @if($parMatiere) data-missing="{{ (int) ($ligne['vides'] > 0) }}" data-partial="{{ (int) ($ligne['partielles'] > 0) }}" data-low="{{ (int) ($ligne['moyenne'] !== null && $ligne['moyenne'] < 10) }}" data-absent="{{ (int) ($ligne['absences'] > 0) }}" @endif>
                            <th scope="row" role="rowheader">{{ $ligne['classe'] }}</th>
                            @if($parMatiere)<td role="cell" data-label="{{ $colonnes['matiere'] }}" class="rp-subject">{{ $ligne['matiere'] }}</td>@endif
                            <td role="cell" data-label="{{ $colonnes['evaluations'] }}">{{ $ligne['evaluations'] }}</td>
                            <td role="cell" data-label="{{ $colonnes['vides'] }}" @class(['rp-gap' => $ligne['vides']])>{{ $ligne['vides'] }}</td>
                            @if($stats)
                                <td role="cell" data-label="{{ $colonnes['saisies'] }}">{{ $taux($ligne['evaluations'] - $ligne['vides'], $ligne['evaluations']) }}</td>
                                <td role="cell" data-label="{{ $colonnes['partielles'] }}" @class(['rp-gap' => $ligne['partielles']])>{{ $ligne['partielles'] }}</td>
                                <td role="cell" data-label="{{ $colonnes['notes'] }}">{{ $ligne['notes'] }}</td>
                                <td role="cell" data-label="{{ $colonnes['absences'] }}">{{ $ligne['absences'] }}</td>
                                <td role="cell" data-label="{{ $colonnes['moyenne'] }}">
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
        <p class="rp-empty" role="status"><i class="fas fa-calendar-minus" aria-hidden="true"></i>Aucune évaluation passée pour ce semestre de {{ $report['annee'] }}.</p>
    @endif
    <p>Évaluations antérieures au {{ now()->format('d/m/Y') }}, hors brouillons et annulations. « Sans saisie » signifie qu’aucune note active n’est enregistrée.</p>
</section>
