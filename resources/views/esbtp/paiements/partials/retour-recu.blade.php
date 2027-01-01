@canany(['paiements.create', 'paiements.create.non_cash', 'paiements.create.mobile_money', 'paiements.create.prise_en_charge'])
    <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 py-2"
            data-payment-url="{{ url('/esbtp/inscriptions') }}"
            data-retrieve-receipt="{{ $inscriptionId }}" aria-haspopup="dialog"
            title="Consulter mon dernier versement pour cette inscription">
        <i class="fas fa-receipt" aria-hidden="true"></i> Retrouver le reçu
    </button>
@endcanany
