<section class="dm-identity" aria-label="Identité de l’établissement">
    <div class="dm-brand">
        <span aria-hidden="true" class="dm-palette">
            @foreach(['couleur', 'encre', 'accent_cadre'] as $cle)
                @if(preg_match('/^#[a-f0-9]{6}$/i', $identite[$cle] ?? ''))
                    <i style="background:{{ $identite[$cle] }}"></i>
                @endif
            @endforeach
        </span>
        <div>
            <small>Paramètres de l’établissement</small>
            <strong>{{ $identite['etablissement'] }}</strong>
            @if(filled($identite['entete']))<div class="dm-muted">{{ $identite['entete'] }}</div>@endif
        </div>
    </div>
    <div class="dm-actions">
        <button type="button" class="btn-acasi secondary" data-dm-identity="{{ json_encode($identite) }}">
            <i class="fas fa-sync-alt" aria-hidden="true"></i> Reprendre les paramètres
        </button>
        @can('system.manage')
            <a href="{{ route('esbtp.settings.index') }}" target="_blank" rel="noopener" class="btn-acasi secondary">
                <i class="fas fa-sliders-h" aria-hidden="true"></i> Paramètres
            </a>
        @endcan
    </div>
    <p class="dm-muted">Les modifications seront enregistrées dans une nouvelle version. Les documents déjà émis restent inchangés.</p>
</section>
