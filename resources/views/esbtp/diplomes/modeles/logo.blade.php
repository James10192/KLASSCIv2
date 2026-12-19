@if(isset($images['logo']) && ($config['position_logo'] ?? 'left') === $position)
    @php
        // DomPDF peut imposer la hauteur maximale sans ajuster la largeur.
        [$largeur, $hauteur] = getimagesizefromstring(base64_decode(explode(',', $images['logo'], 2)[1]));
        $hauteurMax = isset($config['hauteur_logo']) ? $config['hauteur_logo'] * 25.4 / 96 : ($classique ? 20 : 24);
        $largeurMax = $position === 'center' ? 42 : ($classique ? 22 : 30);
        $largeurLogo = round(min($largeurMax, $hauteurMax * $largeur / $hauteur), 2);
    @endphp
    @if($position === 'center')
        <div style="text-align:center"><img src="{{ $images['logo'] }}" style="width:{{ $largeurLogo }}mm;height:auto" alt=""></div>
    @else
        <td style="width:{{ $classique ? 16 : 20 }}%;text-align:center;vertical-align:middle">
            <img src="{{ $images['logo'] }}" style="width:{{ $largeurLogo }}mm;height:auto" alt="">
        </td>
    @endif
@endif
