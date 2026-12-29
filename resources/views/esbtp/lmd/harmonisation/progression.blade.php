@if(count($jurys))
    <section class="jhm-sheet jhm-stack" x-show="enabled" x-cloak aria-labelledby="jhm-progress-title">
        <div class="jhm-bar">
            <h2 id="jhm-progress-title"><i class="fas fa-list-check" aria-hidden="true"></i> Avancement des délibérations</h2>
            <small>Tous les jurys de votre périmètre, avant recherche</small>
        </div>
        @foreach(collect($jurys)->groupBy(fn($j) => $j['annee'].'/'.($j['semestre'] ?: 'annuel')) as $periode)
            @php($premier = $periode->first())
            @php($finis = $periode->where('termine', true)->count())
            <details class="jhm-progress">
                <summary>
                    {{ $premier['periode'] ?: 'Année universitaire' }} (n° {{ $premier['annee'] }}) ·
                    {{ $premier['semestre'] ? 'Semestre '.$premier['semestre'] : 'Jury annuel' }}
                    <span>{{ $finis }} / {{ $periode->count() }} terminés</span>
                    <progress aria-label="Jurys terminés" max="{{ $periode->count() }}" value="{{ $finis }}"></progress>
                </summary>
                @foreach($periode->groupBy('departement') as $nom => $groupe)
                    @php($attente = $groupe->sum('total') - $groupe->sum('valides'))
                    <div class="jhm-bar py-2 border-bottom">
                        <strong>{{ $nom ?: 'Autres classes' }}</strong>
                        <span>{{ $groupe->where('termine', true)->count() }} / {{ $groupe->count() }} terminés ·
                            {{ $attente }} {{ $attente > 1 ? 'propositions' : 'proposition' }} en attente</span>
                    </div>
                @endforeach
            </details>
        @endforeach
        <small>Un jury est compté comme terminé dès l’émission de son PV ou sa clôture. La publication reste distincte.</small>
    </section>
@endif
