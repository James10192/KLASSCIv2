@forelse($historique as $evenement)
    <article class="py-2 border-bottom">
        <div class="dip-line">
            <strong>{{ $evenement->action }}</strong>
            <time datetime="{{ $evenement->created_at->toAtomString() }}">{{ $evenement->created_at->format('d/m/Y à H:i') }}</time>
        </div>
        <small>{{ $evenement->acteur?->name ?: 'Compte archivé' }}</small>
        @if(isset($evenement->details['donnees']['mode_validation']))
            <p>{{ $evenement->details['donnees']['automatique'] ? 'Validation automatique à la saisie' : ($evenement->details['donnees']['auto_validation'] ? 'Auto-validation confirmée' : 'Validation indépendante') }}</p>
        @endif
        @if($evenement->details['motif'] ?? null)<p>{{ $evenement->details['motif'] }}</p>@endif
        @if($evenement->details['reference'] ?? null)<p>{{ $evenement->details['reference'] }}</p>@endif
        @if(isset($evenement->details['avant'], $evenement->details['apres']))
            <details>
                <summary>Voir les changements</summary>
                @foreach(['matricule'=>'Matricule','diplome'=>'Diplôme','mention'=>'Mention','specialite'=>'Spécialité','decision'=>'Décision','reference_pv'=>'PV','page_pv'=>'Page','date_jury'=>'Date du jury','annee'=>'Année'] as $champ => $libelle)
                    @if(($evenement->details['avant'][$champ] ?? '') !== ($evenement->details['apres'][$champ] ?? ''))
                        <p>{{ $libelle }} · {{ $evenement->details['avant'][$champ] ?? '—' }} → {{ $evenement->details['apres'][$champ] ?? '—' }}</p>
                    @endif
                @endforeach
                @if(($evenement->details['avant']['empreinte'] ?? '') !== ($evenement->details['apres']['empreinte'] ?? ''))
                    <p>Nouvelle pièce justificative</p>
                @endif
            </details>
        @endif
    </article>
@empty
    <p>Aucun événement enregistré.</p>
@endforelse
@include('diplomes.registre.suite', ['pages' => $historique])
