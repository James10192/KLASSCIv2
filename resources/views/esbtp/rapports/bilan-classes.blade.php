@php
    $annuel = $kind === 'annuel';
    $lignes = collect($report['detail']);
    $stats = $report['stats'] ?? null;
    $taux = static fn ($part, $total) => $total ? number_format(100 * $part / $total, 1, ',', ' ').' %' : '—';
    $moyenne = static fn ($valeur) => $valeur === null ? '—' : number_format($valeur, 2, ',', ' ');
    $couvertes = $report['classes'] - $report['edt_manquants'];
    $saisies = $report['evaluations'] - $report['notes_manquantes'];
    $sansProf = $lignes->where('inscriptions', '>', 0)->where('enseignants', 0)->count();
    $mesures = [
        ['Dossiers finalisés', $report['inscrits_valides'], $report['actifs'], 'dossiers actifs'],
        ['Classes avec planning', $couvertes, $report['classes'], 'classes avec inscrits'],
        $annuel ? ['Évaluations avec saisie', $saisies, $report['evaluations'], 'évaluations passées']
                : ['Classes avec enseignant', $report['classes'] - $sansProf, $report['classes'], 'classes avec inscrits'],
    ];
@endphp
<section class="rp-detail rp-sem rp-bilan" id="rp-principal">
    <h2>{{ $annuel ? 'Bilan pédagogique' : 'Préparation de la rentrée' }} · {{ $report['annee'] }}</h2>
    @if(!$report['actifs'] && !$report['classes'] && !$report['evaluations'])
        <p class="rp-empty" role="status"><i class="fas fa-calendar-minus" aria-hidden="true"></i>Aucun dossier actif ni évaluation passée pour cette année. Sélectionnez une autre année pour consulter les données disponibles.</p>
    @else
    <div class="rp-ratios">
        @foreach($mesures as [$libelle, $part, $total, $unite])
            <div>
                <span>{{ $libelle }}</span>
                <strong>{{ $taux($part, $total) }}</strong>
                @if($total)
                    <progress aria-label="{{ $libelle }}" value="{{ $part }}" max="{{ $total }}"></progress>
                    <small>{{ $part }} sur {{ $total }} {{ $unite }}</small>
                @else
                    <small>0 {{ $unite }}</small>
                @endif
            </div>
        @endforeach
    </div>
    @endif
    @if($annuel && $stats && $report['evaluations'])
        <div class="rp-overview">
            <div>
                <span>Moyenne des {{ $stats['notes'] }} notes exploitables</span>
                <div class="rp-mean">{{ $moyenne($stats['moyenne']) }} <small>/ 20</small></div>
                <span>{{ $stats['absences'] }} absences aux évaluations · {{ $stats['hors_bareme'] }} notes hors barème exclues</span>
            </div>
            @if($stats['notes'])
                <div>
                    <strong>{{ $taux($stats['tranches'][2] + $stats['tranches'][3], $stats['notes']) }} des notes atteignent 10/20</strong>
                    <div class="rp-spectrum" aria-hidden="true">
                        @foreach($stats['tranches'] as $i => $n)
                            <i class="rp-band-{{ $i }}" style="flex:{{ $n }}"></i>
                        @endforeach
                    </div>
                    <ul class="rp-key">
                        @foreach(['Moins de 8','8 à moins de 10','10 à moins de 14','14 et plus'] as $i => $texte)
                            <li><i class="rp-band-{{ $i }}"></i>{{ $texte }} <strong>{{ $stats['tranches'][$i] }}</strong></li>
                        @endforeach
                    </ul>
                </div>
            @else
                <p>Aucune note exploitable pour calculer une moyenne.</p>
            @endif
        </div>
    @endif
    @if($report['actifs'] || $report['classes'] || $report['evaluations'])
    <div class="rp-actions">
        <strong>Suivi des dossiers</strong>
        <span>{{ $report['non_finalises'] }} à finaliser</span>
        <span>{{ $report['etudiants_distincts'] }} étudiants distincts</span>
        @if($report['avec_solde'])
            <span>Étudiants avec solde restant · {{ $report['etudiants_non_soldes'] ?? 'Indisponible' }}</span>
        @endif
    </div>
    @endif
    @if(!$annuel && $report['evaluations'])
        <p>Depuis la rentrée, {{ $saisies }} évaluations sur {{ $report['evaluations'] }} ont au moins une saisie. Sans saisie · {{ $report['notes_manquantes'] }}.</p>
    @endif
</section>
<section class="rp-detail rp-sem rp-bilan" id="rp-detail">
    <h2>{{ $annuel ? 'Résultats par classe' : 'Organisation des classes' }}</h2>
    @if($lignes->isEmpty())
        <p class="rp-empty"><i class="fas fa-school" aria-hidden="true"></i>Aucune classe à afficher pour cette année.</p>
    @else
        <div class="rp-filter">
            <label>Classe<input type="search" data-rp-search placeholder="Rechercher une classe"></label>
            <div class="rp-control">
                    <span>Suivi</span>
                    <x-au-select data-rp-mode label="Suivi des classes" value="all" :placeholder-is-first-option="false"
                        :options=" ['all'=>'Toutes les classes', 'unplanned'=>'Sans planning ('.$report['edt_manquants'].')', 'unstaffed'=>'Sans enseignant ('.$sansProf.')']
                        + ($annuel ? ['missing'=>'Saisies manquantes', 'partial'=>'Saisies à vérifier', 'low'=>'Moyenne sous 10/20', 'absent'=>'Avec absences'] : [])" />
                </div>
            <output aria-live="polite">{{ $lignes->count() }} / {{ $lignes->count() }}</output>
            <small>Le filtre s’applique au tableau. Le PDF conserve toutes les classes.</small>
        </div>
        <div class="table-responsive" role="region" aria-label="Classes de l’année" tabindex="0">
            @php
                $colonnes = [
                    'classe' => 'Classe', 'inscriptions' => 'Inscriptions',
                    'planning' => 'Planning', 'enseignants' => 'Enseignants',
                ];
                $colonnes += $annuel ? [
                    'evaluations' => 'Évaluations', 'vides' => 'Sans saisie', 'partielles' => 'À vérifier',
                    'notes' => 'Notes', 'absences' => 'Absences', 'moyenne' => 'Moy. / 20',
                ] : ['part' => 'Part des inscriptions'];
            @endphp
            <table class="rp-matrix" role="table">
                <thead role="rowgroup"><tr role="row">
                    @foreach($colonnes as $libelle)
                        <th scope="col" role="columnheader">{{ $libelle }}</th>
                    @endforeach
                </tr></thead>
                <tbody role="rowgroup">
                @foreach($lignes as $ligne)
                    <tr role="row" data-unplanned="{{ (int) ($ligne['inscriptions'] && !$ligne['planning']) }}"
                        data-unstaffed="{{ (int) ($ligne['inscriptions'] && !$ligne['enseignants']) }}"
                        @if($annuel)
                            data-missing="{{ (int) ($ligne['vides'] > 0) }}"
                            data-partial="{{ (int) ($ligne['partielles'] > 0) }}"
                            data-low="{{ (int) ($ligne['moyenne'] !== null && $ligne['moyenne'] < 10) }}"
                            data-absent="{{ (int) ($ligne['absences'] > 0) }}"
                        @endif>
                        <th scope="row" role="rowheader">{{ $ligne['classe'] }}</th>
                        <td role="cell" data-label="{{ $colonnes['inscriptions'] }}">{{ $ligne['inscriptions'] }}</td>
                        <td role="cell" data-label="{{ $colonnes['planning'] }}" @class(['rp-gap' => !$ligne['planning']])>{{ $ligne['planning'] ? 'Enregistré' : 'Absent' }}</td>
                        <td role="cell" data-label="{{ $colonnes['enseignants'] }}" @class(['rp-gap' => !$ligne['enseignants']])>{{ $ligne['enseignants'] }}</td>
                        @if($annuel)
                            <td role="cell" data-label="{{ $colonnes['evaluations'] }}">{{ $ligne['evaluations'] }}</td>
                            <td role="cell" data-label="{{ $colonnes['vides'] }}" @class(['rp-gap' => $ligne['vides']])>{{ $ligne['vides'] }}</td>
                            <td role="cell" data-label="{{ $colonnes['partielles'] }}" @class(['rp-gap' => $ligne['partielles']])>{{ $ligne['partielles'] }}</td>
                            <td role="cell" data-label="{{ $colonnes['notes'] }}">{{ $ligne['notes'] }}</td><td role="cell" data-label="{{ $colonnes['absences'] }}">{{ $ligne['absences'] }}</td>
                            <td role="cell" data-label="{{ $colonnes['moyenne'] }}"><strong>{{ $moyenne($ligne['moyenne']) }}</strong></td>
                        @else
                            <td role="cell" data-label="{{ $colonnes['part'] }}">
                                @if($report['inscrits_valides'])
                                    <meter aria-hidden="true" min="0" max="{{ $report['inscrits_valides'] }}" value="{{ $ligne['inscriptions'] }}"></meter>
                                @endif
                                {{ $taux($ligne['inscriptions'], $report['inscrits_valides']) }}
                            </td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p>Les filtres de planning et d’affectation portent sur les classes avec inscriptions validées. Un enseignant peut intervenir dans plusieurs classes.</p>
        @if($annuel)
            <p>Chaque note exploitable compte une fois, ramenée sur 20 sans coefficient. « À vérifier » indique moins de saisies que d’inscrits. Un groupe réduit peut expliquer cet écart.</p>
        @endif
    @endif
</section>
