@can('paiements.rembourser_trop_percu')
    @if($item['is_configured'] && empty($item['satisfied_in_kind']))
        <button type="button" class="btn btn-sm btn-outline-primary ms-1"
                data-remboursement="{{ route('esbtp.inscriptions.remboursements.choix', [$inscription, $item['category']->id]) }}"
                data-frais="{{ $item['category']->id }}" data-libelle="{{ $item['category']->name }}"
                aria-haspopup="dialog" aria-controls="rbt-piece">
            <i class="fas fa-hand-holding-dollar me-1" aria-hidden="true"></i>Effectuer un remboursement
        </button>
    @endif
@endcan
