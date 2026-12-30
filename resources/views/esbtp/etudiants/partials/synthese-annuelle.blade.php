<div class="fin-hero-grid">
    {{-- KPI 1 : Total attendu --}}
    <div class="fin-kpi-block">
        <div class="fin-kpi-label">
            <i class="fas fa-file-invoice-dollar"></i>
            Attendu de l’année
        </div>
        <div class="fin-kpi-amount neutral">
            {{ number_format($finTotalAttendu, 0, ',', ' ') }}
            <span class="fin-kpi-currency">FCFA</span>
        </div>
        <div class="fin-kpi-sub">
            {{ $finNbPaiements }} transaction(s)
            · Hors arriérés
        </div>
    </div>

    {{-- Séparateur vertical --}}
    <div class="fin-sep"></div>

    {{-- KPI 2 : Total payé --}}
    <div class="fin-kpi-block">
        <div class="fin-kpi-label">
            <i class="fas fa-check-circle"></i>
            Net validé de l’année
        </div>
        <div class="fin-kpi-amount paid">
            {{ number_format($finTotalPaye, 0, ',', ' ') }}
            <span class="fin-kpi-currency">FCFA</span>
        </div>
        @if($finEnAttente > 0)
        <div class="fin-kpi-sub fin-kpi-sub-warn">
            <i class="fas fa-clock"></i>
            + {{ number_format($finEnAttente, 0, ',', ' ') }} FCFA en attente
        </div>
        @else
        <div class="fin-kpi-sub">
            Paiements validés uniquement
        </div>
        @endif
    </div>

    {{-- Séparateur vertical --}}
    <div class="fin-sep"></div>

    {{-- KPI 3 : Solde --}}
    <div class="fin-kpi-block">
        <div class="fin-kpi-label">
            <i class="fas fa-balance-scale"></i>
            {{ $finSolde < 0 ? 'Crédit annuel' : 'Solde de l’année' }}
        </div>
        <div class="fin-kpi-amount {{ $finSolde > 0 ? 'due' : ($finSolde < 0 ? 'excess' : 'zero') }}">
            {{ number_format(abs($finSolde), 0, ',', ' ') }}
            <span class="fin-kpi-currency">FCFA</span>
        </div>
        <div class="fin-kpi-sub {{ $finSolde > 0 ? 'fin-kpi-sub-danger' : '' }}">
            @if($finSolde > 0)
                <i class="fas fa-exclamation-circle"></i> Reste à régler
            @elseif($finSolde < 0)
                <i class="fas fa-info-circle"></i> Trop-perçu
            @else
                <i class="fas fa-check"></i> Situation apurée
            @endif
        </div>
    </div>
</div>

@if(($finLigneAnnuelle['reporte'] ?? 0) > 0)
    <div>Dont {{ number_format($finLigneAnnuelle['reporte'], 0, ',', ' ') }} FCFA déjà reportés, suivis dans la situation globale.</div>
@endif
@include('esbtp.inscriptions.partials.ventilation-annuelle', ['bilan' => $finAnnuel])
