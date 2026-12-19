@forelse($versions as $version)
    <div class="dm-version">
        <div>
            <strong>Version {{ $version->version }}</strong>
            @if($version->actif)<span class="dm-flag">Publiée</span>
            @elseif($version->publie_le)<span class="dm-muted">Ancienne publication</span>
            @else<span class="dm-muted">Brouillon</span>@endif
            <div class="dm-muted">{{ $version->created_at->format('d/m/Y H:i') }} · Auteur nº {{ $version->created_by }}</div>
            @if($version->publie_le)<div class="dm-muted">Publication du {{ $version->publie_le->format('d/m/Y H:i') }} par nº {{ $version->publie_par }}</div>@endif
        </div>
        <a class="btn-acasi secondary" data-dm-link href="{{ route('esbtp.diplomes.modeles.index', ['type' => $type, 'version' => $version->id]) }}">
            {{ $version->publie_le && !$version->actif ? 'Reprendre cette version' : 'Ouvrir' }} <i class="fas fa-arrow-right" aria-hidden="true"></i>
        </a>
    </div>
@empty
    <p class="dm-muted">Aucune version enregistrée pour ce document.</p>
@endforelse
