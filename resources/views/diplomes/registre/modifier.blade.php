@if($verrouille)
    <small>Annulez les attestations valides avant de corriger cette décision.</small>
@else
    <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.edit', $dossier) }}">Corriger le dossier</a>
@endif
