@if(isset($images['logo']) && ($config['position_logo'] ?? 'left') === $position)
    @php($hauteurLogo = isset($config['hauteur_logo']) ? $config['hauteur_logo'].'px' : ($classique ? '20mm' : '24mm'))
    @if($position === 'center')
        <div style="text-align:center"><img src="{{ $images['logo'] }}" style="max-height:{{ $hauteurLogo }};max-width:42mm" alt=""></div>
    @else
        <td style="width:{{ $classique ? 24 : 29 }}mm;text-align:center;vertical-align:middle">
            <img src="{{ $images['logo'] }}" style="max-width:{{ $classique ? 21 : 26 }}mm;max-height:{{ $hauteurLogo }}" alt="">
        </td>
    @endif
@endif
