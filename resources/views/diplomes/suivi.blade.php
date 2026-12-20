@forelse($demandes as $demande)
    <article class="dip-card">
        <div class="dip-line">
            <strong>{{ \App\Domain\Diplomes\AttestationDiplome::TYPES[$demande->type] }}</strong>
            <span class="dip-badge">{{ $demande->etat() }}</span>
        </div>
        <p>{{ $demande->objet }} · {{ $demande->created_at->format('d/m/Y') }}</p>
        @if($demande->reponse)<p>Réponse de la scolarité — {{ $demande->reponse }}</p>@endif
        @if($personnel)
            <div class="dip-actions">
                <a href="{{ route('esbtp.diplomes.index',['etudiant_id'=>$demande->etudiant_id]) }}">{{ $demande->etudiant?->nom_complet }} · {{ $demande->etudiant?->matricule }}</a>
                @if($demande->rattachementValide())
                    <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.show',$demande->dossier_id) }}">Dossier n° {{ $demande->dossier_id }}</a>
                @elseif($demande->etudiant)
                    @can('diplomes.create')
                        <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.create',['etudiant_id'=>$demande->etudiant_id]) }}">Reprendre un ancien PV</a>
                    @endcan
                @endif
            </div>
            @can('diplomes.create')
                @unless($demande->original())
                <form method="post" class="dip-actions" data-dip-reply action="{{ route('esbtp.diplomes.demandes.traiter',$demande) }}">@csrf
                    @unless($demande->rattachementValide())<label class="dip-field">N° du dossier à rattacher<input type="number" min="1" name="dossier_id"></label>@endunless
                    <label class="dip-field">Message à l’étudiant<input name="reponse" maxlength="800" value="{{ $demande->reponse }}"></label>
                    <button class="dip-btn">Mettre à jour</button>
                </form>
                @endunless
            @endcan
        @elseif($doc = $demande->original())
            <a class="dip-btn" href="{{ route('esbtp.diplomes.download',$doc) }}">Télécharger l’original</a>
        @endif
    </article>
@empty
    <p class="dip-card dip-empty"><i class="fas fa-inbox" aria-hidden="true"></i><strong>Aucune demande pour le moment.</strong>
        @if($personnel && request()->filled('q'))Vérifiez le matricule ou affichez toutes les demandes.
        @elseif(!$personnel)Vos demandes apparaîtront ici après leur envoi.
        @else Les demandes envoyées par les étudiants apparaîtront ici.@endif</p>
@endforelse
@if(empty($fragment) && $demandes->hasMorePages())<a class="dip-btn secondary" data-dip-next href="{{ $demandes->nextPageUrl() }}">Charger plus</a>@endif
