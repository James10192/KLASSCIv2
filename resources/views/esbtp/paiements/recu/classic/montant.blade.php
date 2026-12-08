<table class="amount-section" width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td class="amount-label">Montant du paiement</td>
        <td class="amount-value">{{ number_format($paiement->montant, 0, ',', ' ') }} <span>FCFA</span></td>
        <td class="amount-words">{{ ucfirst(\App\Services\NumberToWords::convert($paiement->montant)) }} Francs CFA</td>
    </tr>
</table>
