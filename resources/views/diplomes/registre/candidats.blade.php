@forelse($candidats as $candidat)
    <article class="dip-card dip-line">
        <div>
            <strong>{{ $candidat['nom'] }} {{ $candidat['prenoms'] }}</strong>
            <span class="dip-badge">{{ $candidat['matricule'] }}</span>
            <p>Moyennes sur 20 · {{ $candidat['moyenne'] }}</p>
        </div>
        <div>
            <p>{{ $candidat['decision'] ?: 'Décision à saisir' }} {{ $candidat['mention'] }}</p>
            @if($candidat['dossier_id'])
                <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.show', $candidat['dossier_id']) }}">Ouvrir le dossier</a>
            @else
                @can('diplomes.create')
                    <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.create', ['session_id' => $session->id, 'matricule' => $candidat['matricule']]) }}">Saisir la décision</a>
                @endcan
            @endif
        </div>
    </article>
@empty
    <p class="dip-card">{{ $session->classe_id ? 'Aucun étudiant inscrit dans cette classe pour l’année sélectionnée.' : 'Les candidats apparaîtront après la première saisie par matricule.' }}</p>
@endforelse
@include('diplomes.registre.suite', ['pages' => $candidats])
