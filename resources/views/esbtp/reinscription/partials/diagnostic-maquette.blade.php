    @php
        $fmtMoyenne = static fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
        $statutsMatiere = ['complete' => 'Évaluations renseignées', 'partielle' => 'Notes manquantes', 'manquante' => 'Aucune note renseignée', 'a_verifier' => 'Saisie à vérifier', 'non_evaluee' => 'Sans évaluation', 'programmee' => 'Évaluation programmée', 'hors_maquette' => 'Hors maquette', 'non_applicable' => 'Non applicable'];
        $statutsNote = ['missing' => 'Manquante', 'absent' => 'Absence', 'exempt' => 'Dispense', 'not_applicable' => 'Non applicable'];
    @endphp
    @if($diagnostic === null || $diagnostic === [])
        <div class="mt-1"><i class="fas fa-info-circle" aria-hidden="true"></i> Couverture détaillée indisponible ou non autorisée : la moyenne ne prouve pas que toutes les notes sont présentes.</div>
    @else
        <div class="mt-2">
            <p class="mt-2 mb-1">Référentiel des classes du parcours. La décision proposée et les moyennes courantes ne certifient pas à elles seules la complétude historique.</p>
            @foreach($diagnostic as $semestre)
                <div class="border-top mt-2 pt-2">
                    <strong>S{{ $semestre['semestre'] }} @isset($semestre['classe']) · {{ $semestre['classe'] }} @endisset</strong>
                    @if($semestre['etat'] === 'hors_perimetre')
                        <div>Détail hors de votre périmètre.</div>
                    @elseif($semestre['etat'] === 'indisponible')
                        <div>Diagnostic indisponible.</div>
                    @else
                        @if(!empty($semestre['reference_id']))
                            <div class="small">Dernière maquette conservée le {{ $semestre['reference_capturee_le'] }} (v{{ $semestre['reference_version'] ?? 1 }}, réf. {{ $semestre['reference_id'] }}).</div>
                        @else
                            <div class="small">Maquette actuelle, historique non figé : les matières de cette année ne sont pas certifiées.</div>
                        @endif
                        @if($semestre['etat'] !== 'complet')
                            <div>Maquette semestrielle non confirmée : référentiel incomplet ou absent.</div>
                        @endif
                        @if(!$semestre['moyennes_disponibles'])
                            <div>Moyennes par matière indisponibles pour ce semestre.</div>
                        @endif
                        <div class="small mb-1">{{ $semestre['matieres_attendues'] }} matière(s) au référentiel · {{ $semestre['matieres_a_verifier'] }} à vérifier · {{ $semestre['notes_manquantes'] }} note(s) manquante(s)</div>
                        @forelse($semestre['matieres'] as $matiere)
                            <details class="border-bottom py-1">
                                <summary>{{ $matiere['nom'] }} · {{ $statutsMatiere[$matiere['statut']] ?? 'À vérifier' }}
                                    @if($matiere['moyenne'] !== null) · {{ $fmtMoyenne($matiere['moyenne']) }}/20 @endif
                                    @if($matiere['source'] === 'manuelle') · Moyenne manuelle
                                    @elseif($matiere['source'] === 'bulletin_publie') · Bulletin publié
                                    @elseif($matiere['source'] === 'calcul_lmd_regles_conservees') · Calcul non publié, pondération et rattrapage conservés
                                    @elseif($matiere['source'] === 'calcul_lmd_courant') · Calcul courant (non publié)
                                    @endif
                                </summary>
                                @if($matiere['rattrapage'] !== null)
                                    <div class="ps-3">Session normale : {{ $fmtMoyenne($matiere['session_normale']) }} · Rattrapage : {{ $fmtMoyenne($matiere['rattrapage']) }} · Retenue : {{ $fmtMoyenne($matiere['moyenne']) }}/20</div>
                                @endif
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
        </div>
    @endif
