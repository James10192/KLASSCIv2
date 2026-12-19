@can('diplomes.issue')
    <a data-dip-lot-link class="dip-btn secondary" href="{{ route('esbtp.diplomes.lot', request()->only(['session_id','etudiant_id','statut','q'])) }}"><i class="fas fa-layer-group"></i> Émettre en lot</a>
@endcan
