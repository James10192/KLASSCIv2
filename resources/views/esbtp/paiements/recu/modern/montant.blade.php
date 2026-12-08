<table class="amount-section" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="amount-main">
            <div class="amount-label">Montant du paiement</div>
            <div class="amount-value">{{ number_format($paiement->montant, 0, ',', ' ') }} <span>FCFA</span></div>
        </td>
        <td class="amount-words">
            <div class="amount-label">Montant en lettres</div>
            {{ ucfirst(\App\Services\NumberToWords::convert($paiement->montant)) }} Francs CFA
        </td>
    </tr>
</table>
