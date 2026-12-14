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
    @can('academic_health.view')
        <details class="mt-2" data-maquette-url="{{ route('esbtp.reinscription.show', array_filter(['etudiant' => $analyse['inscription']->etudiant_id, 'diagnostic_maquette' => 1, 'inscription_source_id' => $analyse['inscription']->id, 'annee_cible_id' => $analyse['diagnostic_cible_id'] ?? null], fn ($v) => $v !== null)) }}">
            <summary class="fw-semibold">Maquette et notes de l'année quittée</summary>
            <div data-maquette-content role="status" aria-live="polite">Ouvrez pour consulter le détail.</div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-maquette-retry hidden>Réessayer</button>
            <noscript>Le détail nécessite JavaScript.</noscript>
        </details>
    @else
        <div class="mt-1">Couverture détaillée non autorisée : la moyenne ne prouve pas que toutes les notes sont présentes.</div>
    @endcan
</div>
@once
    @push('scripts')
        <script>
            (() => {
                document.querySelectorAll('[data-maquette-url]').forEach(panel => {
                    const content = panel.querySelector('[data-maquette-content]');
                    const retry = panel.querySelector('[data-maquette-retry]');
                    let loading = false;
                    let loaded = false;
                    const load = async () => {
                        if (loading || loaded) return;
                        loading = true;
                        retry.hidden = true;
                        content.textContent = 'Chargement du diagnostic…';
                        content.setAttribute('aria-busy', 'true');
                        try {
                            const response = await fetch(panel.dataset.maquetteUrl, {
                                credentials: 'same-origin',
                                cache: 'no-store',
                                headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
                            });
                            if (response.status === 403) {
                                content.textContent = 'Détail hors de votre périmètre ou non autorisé.';
                                loaded = true;
                                return;
                            }
                            if (response.status === 409) {
                                content.textContent = 'Le dossier a changé. Rechargez la fiche.';
                                loaded = true;
                                return;
                            }
                            if (!response.ok || response.redirected) throw new Error('Diagnostic indisponible');
                            const payload = await response.json();
                            if (typeof payload.html !== 'string') throw new Error('Réponse invalide');
                            content.innerHTML = payload.html;
                            loaded = true;
                        } catch (_) {
                            content.textContent = 'Diagnostic indisponible. La moyenne ne prouve pas la complétude.';
                            retry.hidden = false;
                        } finally {
                            loading = false;
                            content.removeAttribute('aria-busy');
                        }
                    };
                    panel.addEventListener('toggle', () => { if (panel.open) load(); });
                    retry.addEventListener('click', load);
                });
            })();
        </script>
    @endpush
@endonce
