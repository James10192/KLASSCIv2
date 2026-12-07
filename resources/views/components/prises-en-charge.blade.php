@props(['montants' => [], 'ligne' => false])
{{-- Part réglée par chaque organisme, nette des avoirs. --}}
@foreach($montants as $organisme => $montant)
    @continue(abs($montant) < 0.01)
    @if($ligne)
        <div class="d-flex align-items-center justify-content-between gap-2 text-small mt-2">
            <span class="color-secondary"><i class="fas fa-hand-holding-dollar me-1" aria-hidden="true"></i>{{ $organisme }}</span>
            <strong class="color-primary text-nowrap">{{ number_format($montant, 0, ',', ' ') }} FCFA</strong>
        </div>
    @else
        <small style="display:block;white-space:normal">{{ $organisme }} : <span style="white-space:nowrap">{{ number_format($montant, 0, ',', ' ') }}</span></small>
    @endif
@endforeach
