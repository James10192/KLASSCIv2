@can('paiements.rembourser_trop_percu')
    @if($item['is_configured'] && empty($item['satisfied_in_kind']) && $item['montant_attendu'] > 0)
        @if($creditRemboursable >= 1 && !in_array($inscription->status, \App\Models\ESBTPInscription::STATUTS_ANNULES, true))
            <button type="button" class="btn btn-sm btn-outline-primary ms-1"
                    data-remboursement="{{ route('esbtp.inscriptions.remboursements.choix', [$inscription, $item['category']->id]) }}"
                    data-frais="{{ $item['category']->id }}" data-libelle="{{ $item['category']->name }}"
                    aria-haspopup="dialog" aria-controls="rbt-piece">
                <i class="fas fa-hand-holding-dollar me-1" aria-hidden="true"></i>Effectuer un remboursement
            </button>
        @else
            <small class="d-block text-muted">Aucun montant remboursable après déduction des frais et reliquats.</small>
        @endif
    @endif
@endcan
