{{-- Le QR contient l’adresse de vérification du registre, propre à cette émission. --}}
<div style="width:33mm;margin:0 auto;page-break-inside:avoid;text-align:center;font-family:DejaVu Sans;font-size:7pt;line-height:1.15;color:#18212b;background:#fff">
    <strong>CEV · KLASSCI</strong>
    @if((!$brouillon || !empty($donnees['simulation_cev'])) && filled($code))
        @if($brouillon)<div>TEST · Sans valeur officielle</div>@endif
        <div style="padding:2.5mm 0;line-height:0">
            <img src="{{ $code }}" width="94" height="94" style="width:25mm;height:25mm" alt="Vérifier le document dans le registre">
        </div>
        <div style="word-wrap:break-word">{{ $numero }}</div>
    @else
        <div style="padding:10.5mm 0;border:0.25mm dashed #8492a0;margin:2mm 0">Sans valeur officielle</div>
        <div>QR réservé à l’original</div>
    @endif
</div>
