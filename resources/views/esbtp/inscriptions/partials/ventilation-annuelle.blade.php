@if($bilan['a_ventiler'] > 0)
    <div role="note" style="font-size:12px;line-height:1.5;margin:9px 0">
        Reste par frais : <strong>{{ number_format($bilan['reste_par_frais'], 0, ',', ' ') }} FCFA</strong>.
        Versements à rapprocher : <strong>{{ number_format($bilan['a_ventiler'], 0, ',', ' ') }} FCFA</strong>.
        @if($bilan['credit'] > 0)
            Dont crédit annuel de {{ number_format($bilan['credit'], 0, ',', ' ') }} FCFA.
        @endif
        Vérifier la ventilation avant tout nouvel encaissement.
    </div>
@endif
