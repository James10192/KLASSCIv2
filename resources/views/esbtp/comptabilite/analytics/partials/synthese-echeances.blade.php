<div class="an-gap-summary">
    <div class="an-gap-summary-item">
        <div class="an-gap-summary-label">Attendu cumulé</div>
        <div class="an-gap-summary-value">{{ number_format($totalExpected, 0, ',', ' ') }} <span class="an-gap-summary-unit">FCFA</span></div>
    </div>
    <div class="an-gap-summary-item">
        <div class="an-gap-summary-label">Imputé aux échéances</div>
        <div class="an-gap-summary-value">{{ number_format($totalPaid, 0, ',', ' ') }} <span class="an-gap-summary-unit">FCFA</span></div>
    </div>
    <div class="an-gap-summary-item">
        <div class="an-gap-summary-label">Reste par tranche</div>
        <div class="an-gap-summary-value an-gap-summary-value--gap">{{ number_format($totalGap, 0, ',', ' ') }} <span class="an-gap-summary-unit">FCFA</span></div>
    </div>
    <div class="an-gap-summary-item">
        <div class="an-gap-summary-label">Taux de recouvrement</div>
        <div class="an-gap-summary-value">{{ $globalRate !== null ? number_format($globalRate, 1, ',', ' ') . ' %' : '—' }}</div>
    </div>
</div>
