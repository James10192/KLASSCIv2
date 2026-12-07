@php
    $fiche = $organisme->only(['id', 'code', 'nom', 'categorie', 'email', 'telephone', 'adresse', 'responsable', 'observations', 'is_active']);
@endphp
<article class="ofi-card" data-of-id="{{ $organisme->id }}" data-of-fiche="{{ json_encode($fiche) }}">
    <div class="ofi-carte-tete">
        <div class="text-break"><h2>{{ $organisme->nom }}</h2><p>{{ $organisme->code }} · {{ $organisme->categorie ?: 'Catégorie non renseignée' }}</p></div>
        <span class="ofi-statut {{ $organisme->is_active ? 'ofi-statut--actif' : '' }}">{{ $organisme->is_active ? 'Actif' : 'Archivé' }}</span>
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
    <div class="ofi-actions">
        <button type="button" class="ofi-btn" data-of-ouvrir="voir">Coordonnées</button>
        @can('organismes_financeurs.edit')<button type="button" class="ofi-btn" data-of-ouvrir="modifier">Modifier</button>@endcan
        @can('organismes_financeurs.archive')<button type="button" class="ofi-btn" data-of-ouvrir="statut">{{ $organisme->is_active ? 'Archiver' : 'Réactiver' }}</button>@endcan
    </div>
</article>
