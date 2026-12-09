{{-- Synthèse des valeurs déjà calculées par le service de réinscription. --}}
@php
    $fmtMoyenne = static fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
    $semestres = $syntheseMoyennes['semestres'];
@endphp
<div class="small mt-2">
    @if(is_array($semestres))
        <div class="d-flex flex-wrap gap-2">
            <span>S1 : <strong>{{ $fmtMoyenne($semestres['semestre1'] ?? null) }}</strong></span>
            <span>S2 : <strong>{{ $fmtMoyenne($semestres['semestre2'] ?? null) }}</strong></span>
            <span>Annuelle : <strong>{{ $fmtMoyenne($syntheseMoyennes['moyenne_annuelle']) }}</strong></span>
            @if(isset($semestres['poids']['semester1'], $semestres['poids']['semester2']))
                <span>Poids S1 / S2 : {{ $semestres['poids']['semester1'] }} / {{ $semestres['poids']['semester2'] }}</span>
            @endif
        </div>
    @endif
    <div class="mt-1">Moyenne de décision : <strong>{{ $fmtMoyenne($syntheseMoyennes['moyenne_decision']) }}</strong> · {{ $syntheseMoyennes['source'] }}</div>
    <div class="mt-1"><i class="fas fa-info-circle" aria-hidden="true"></i> Couverture de la maquette non vérifiée : des notes ou matières peuvent manquer.</div>
</div>
