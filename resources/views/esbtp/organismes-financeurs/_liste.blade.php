<div data-of-rows class="d-grid gap-3">
@forelse($organismes as $organisme)
    <article class="main-card p-3" data-of-id="{{ $organisme->id }}">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <div class="text-break"><h2 class="h5 mb-1">{{ $organisme->nom }}</h2><p class="text-muted mb-1">{{ $organisme->code }} · {{ $organisme->categorie ?: 'Catégorie non renseignée' }}</p></div>
            <span class="status-badge-{{ $organisme->is_active ? 'success' : 'warning' }} align-self-start">{{ $organisme->is_active ? 'Actif' : 'Archivé' }}</span>
        </div>
        @if($montants !== null)
            <p class="mb-0">
                Versé, net des avoirs : <strong class="text-nowrap">{{ number_format($montants[$organisme->id]['net'], 0, ',', ' ') }} FCFA</strong>
                @if($montants[$organisme->id]['en_attente'] > 0)
                    · à valider : <strong class="text-nowrap">{{ number_format($montants[$organisme->id]['en_attente'], 0, ',', ' ') }} FCFA</strong>
                @endif
                · <a href="{{ route('esbtp.paiements.index', ['organisme_financeur_id' => $organisme->id]) }}">Voir les paiements</a>
            </p>
        @endif
        <details class="mt-2">
            <summary>Coordonnées et observations</summary>
            <dl class="row mb-0 mt-2 text-break">
                @foreach(['email'=>'E-mail','telephone'=>'Téléphone','adresse'=>'Adresse','responsable'=>'Responsable','observations'=>'Observations'] as $champ => $label)
                    <dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $organisme->{$champ} ?: '—' }}</dd>
                @endforeach
            </dl>
        </details>
        <div class="mt-3 d-flex flex-wrap gap-2 align-items-start">
            @can('organismes_financeurs.edit')
                <details class="flex-grow-1">
                    <summary class="btn-acasi secondary">Modifier</summary>
                    <form method="POST" action="{{ route('esbtp.organismes-financeurs.update', ['organisme' => $organisme->id] + request()->only(['q', 'actif', 'categorie'])) }}" data-of-mutation class="mt-3">
                        @csrf @method('PUT')
                        @include('esbtp.organismes-financeurs._champs', ['organisme' => $organisme])
                        <button type="submit" class="btn-acasi primary mt-3">Enregistrer</button>
                    </form>
                </details>
            @endcan
            @can('organismes_financeurs.archive')
                <form method="POST" action="{{ route('esbtp.organismes-financeurs.statut', ['organisme' => $organisme->id] + request()->only(['q', 'actif', 'categorie'])) }}" data-of-mutation>
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_active" value="{{ $organisme->is_active ? 0 : 1 }}">
                    <button class="btn-acasi secondary" type="submit">{{ $organisme->is_active ? 'Archiver' : 'Réactiver' }}</button>
                </form>
            @endcan
        </div>
    </article>
@empty
    <p class="text-muted py-4 text-center">Aucun organisme ne correspond à ces critères.</p>
@endforelse
</div>
<div data-of-pagination class="mt-3">
    <p class="text-muted small">{{ $organismes->total() }} organisme(s)</p>
    @if($organismes->nextPageUrl())
        <a class="btn-acasi secondary" data-of-next href="{{ $organismes->nextPageUrl() }}">Charger plus</a>
    @endif
    <noscript>{{ $organismes->links() }}</noscript>
</div>
