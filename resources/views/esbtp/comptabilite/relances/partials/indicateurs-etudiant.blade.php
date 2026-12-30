{{-- ════════════════════════════════════════════════════════════
     KPI STRIP
════════════════════════════════════════════════════════════ --}}
<div class="kpi-strip">
    <div class="kpi-card total">
        <div class="kpi-icon"><i class="fas fa-file-invoice-dollar"></i></div>
        <div class="kpi-value">{{ number_format($totalDu, 0, ',', ' ') }} <span>FCFA</span></div>
        <div class="kpi-label">Total dû</div>
    </div>
    <div class="kpi-card paye">
        <div class="kpi-icon"><i class="fas fa-check-circle"></i></div>
        <div class="kpi-value">{{ number_format($totalPaye, 0, ',', ' ') }} <span>FCFA</span></div>
        <div class="kpi-label">Encaissé</div>
    </div>
    <div class="kpi-card restant">
        <div class="kpi-icon"><i class="fas fa-hourglass-half"></i></div>
        <div class="kpi-value">{{ number_format($soldeRestant, 0, ',', ' ') }} <span>FCFA</span></div>
        <div class="kpi-label">Échu avec reports</div>
        @if($ligne->aVentiler > 0)
            <div class="kpi-label">À ventiler · {{ number_format($ligne->aVentiler, 0, ',', ' ') }} FCFA, dont {{ number_format($ligne->creditAnnuel, 0, ',', ' ') }} de crédit annuel</div>
        @endif
        <div class="kpi-label">Reste annuel, échéances futures incluses : {{ number_format($resteAnnuel, 0, ',', ' ') }} FCFA</div>
        @if(($reliquatAnterieur ?? 0) > 0)
            <div class="kpi-label" style="margin-top:.2rem;">dont {{ number_format($reliquatAnterieur, 0, ',', ' ') }} de reliquat des années précédentes</div>
        @endif
    </div>
</div>
