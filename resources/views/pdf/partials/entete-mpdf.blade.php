{{-- mPDF ignore les marges des div imbriqués dans un td. Une ligne par bloc évite que le filet traverse le titre. --}}
@php
    $adresse = implode(' · ', array_filter([$school['address'], $school['city'], $school['country']]));
    $contacts = implode(' · ', array_filter([
        $school['phone'] ? 'Tél. : '.$school['phone'] : null, $school['email'], $school['website'],
    ]));
    $info = 'background-color: '.$hdrBg.'; color: '.$hdrText.';';
    $logoLargeur = null;
    if ($logoSrc && ($dimensions = @getimagesizefromstring($image)) && $dimensions[1] > 0) {
        // Les anciens réglages à zéro ne masquent pas le logo : l’option d’affichage reste indépendante.
        $hauteur = ($pdf['logo_size'] ?? 0) > 0 ? $logoMaxHeight : 60;
        $logoLargeur = max(1, min(112, round($hauteur * $dimensions[0] / $dimensions[1])));
    }
@endphp
<table width="100%" style="border-collapse: collapse; font-family: dejavusans; line-height: 1.35;">
    <tr>
        <td width="15%" rowspan="3" style="{{ $info }} text-align: center; vertical-align: middle; padding: 10px; border-right: 1px solid #fff;">
            @if($logoSrc)
                <img src="{{ $logoSrc }}" alt="Logo" width="{{ $logoLargeur ?? 78 }}" style="padding: 6px; background-color: #fff;">
            @else
                <strong style="font-size: 20pt;">{{ $school['acronym'] ?: mb_substr($school['name'] ?? config('app.name'), 0, 1) }}</strong>
            @endif
        </td>
        <td width="85%" colspan="2" style="{{ $info }} padding: 11px 16px 8px; font-size: 8pt;">
            <strong style="font-size: 13pt;">{{ $school['name'] ?? config('app.name') }}</strong>
            @if($adresse)<br>{{ $adresse }}@endif
            @if($contacts)<br>{{ $contacts }}@endif
        </td>
    </tr>
    <tr>
        <td colspan="2" style="{{ $info }} border-top: 1px solid #fff; padding: 8px 16px 4px; font-size: 11pt;">
            <strong>{{ $titleUpper }}</strong>
            @if($subtitle) &nbsp; · &nbsp; <span style="font-size: 8pt;">{{ $subtitle }}</span>@endif
        </td>
    </tr>
    <tr>
        <td width="46%" style="{{ $info }} font-size: 8pt; padding: 2px 0 11px 16px;">
            Généré le {{ now()->format('d/m/Y à H:i') }}
        </td>
        <td width="39%" style="{{ $info }} font-size: 8pt; padding: 2px 16px 11px 0; text-align: right;">
            @auth Établi par {{ auth()->user()->name }} @endauth
        </td>
    </tr>
</table>
