<table class="bands">
@foreach(['Moins de 8','De 8 à moins de 10','De 10 à moins de 14','De 14 à 20'] as $i=>$label)
@php($nb = $stats['tranches'][$i])
<tr><td class="label">{{ $label }}</td><td><div class="track">@if($nb)<div style="width:{{ 100*$nb/$stats['notes'] }}%;background:{{ ['#a55036','#d39945','#4582ae','#08766c'][$i] }}"></div>@endif</div></td>
<td class="figure"><b>{{ $nb }}</b></td><td class="figure">{{ $pct($nb,$stats['notes']) }}</td></tr>
@endforeach
</table>
<p class="small">Notes publiées ou non, sans pondération. Un étudiant peut avoir plusieurs notes.</p>
