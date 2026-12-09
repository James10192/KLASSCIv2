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
    @php
        $diagnostic = $analyse['diagnostic_maquette'] ?? null;
        $statutsMatiere = ['complete' => 'Évaluations renseignées', 'partielle' => 'Notes manquantes', 'non_evaluee' => 'Sans évaluation', 'programmee' => 'Évaluation programmée', 'hors_maquette' => 'Hors maquette', 'non_applicable' => 'Non applicable'];
        $statutsNote = ['missing' => 'Manquante', 'absent' => 'Absence', 'exempt' => 'Dispense', 'not_applicable' => 'Non applicable'];
    @endphp
    @if($diagnostic === null || $diagnostic === [])
        <div class="mt-1"><i class="fas fa-info-circle" aria-hidden="true"></i> Couverture détaillée indisponible ou non autorisée : la moyenne ne prouve pas que toutes les notes sont présentes.</div>
    @else
        <details class="mt-2">
            <summary class="fw-semibold">Maquette et notes de l'année quittée</summary>
            <p class="mt-2 mb-1">Référentiel actuellement configuré pour les classes du parcours. La décision proposée ne certifie pas la complétude.</p>
            @foreach($diagnostic as $semestre)
                <div class="border-top mt-2 pt-2">
                    <strong>S{{ $semestre['semestre'] }} @isset($semestre['classe']) · {{ $semestre['classe'] }} @endisset</strong>
                    @if($semestre['etat'] === 'hors_perimetre')
                        <div>Détail hors de votre périmètre.</div>
                    @elseif($semestre['etat'] === 'indisponible')
                        <div>Diagnostic indisponible.</div>
                    @else
                        @if($semestre['etat'] !== 'complet')
                            <div>Maquette semestrielle non confirmée : référentiel incomplet ou absent.</div>
                        @endif
                        @if(!$semestre['moyennes_disponibles'])
                            <div>Les moyennes par élément LMD ne sont pas encore raccordées à ce diagnostic.</div>
                        @endif
                        @forelse($semestre['matieres'] as $matiere)
                            <details class="border-bottom py-1">
                                <summary>{{ $matiere['nom'] }} · {{ $statutsMatiere[$matiere['statut']] ?? 'À vérifier' }}
                                    @if($matiere['moyenne'] !== null) · {{ $fmtMoyenne($matiere['moyenne']) }}/20 @endif
                                    @if($matiere['source'] === 'manuelle') · Moyenne manuelle @endif
                                </summary>
                                @forelse($matiere['notes'] as $note)
                                    <div class="ps-3">{{ $note['titre'] }} :
                                        @if($note['statut'] === 'numeric' && $note['note'] !== null)
                                            {{ $fmtMoyenne($note['note']) }}@if($note['bareme']) / {{ $note['bareme'] }} @endif
                                        @elseif($note['statut'] === 'numeric')
                                            Saisie déclarée, note chiffrée non retrouvée
                                        @else
                                            {{ $statutsNote[$note['statut']] ?? 'À vérifier' }}
                                        @endif
                                    </div>
                                @empty
                                    <div class="ps-3">Aucune évaluation retrouvée dans ce périmètre.</div>
                                @endforelse
                            </details>
                        @empty
                            <div>Aucune matière retrouvée : vérifier le référentiel.</div>
                        @endforelse
                    @endif
                </div>
            @endforeach
        </details>
    @endif
</div>
