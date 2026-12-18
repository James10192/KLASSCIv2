<div class="modal fade" id="bulkEditModal" tabindex="-1" aria-labelledby="bulkEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <form method="GET" action="{{ route('esbtp.emploi-temps.bulk-edit') }}" id="bulk-edit-form">
                <div class="modal-header">
                    <h5 class="modal-title" id="bulkEditModalLabel">
                        <i class="fas fa-layer-group me-2"></i>Modifier rapidement les séances
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted">Sélectionnez les classes avec un emploi du temps actif à modifier.</p>

                    {{-- Barre de recherche --}}
                    <div class="mb-3">
                        <input type="text" id="bulk-edit-search" class="form-control" placeholder="Rechercher une classe...">
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="bulk-edit-select-all">
                            <label class="form-check-label" for="bulk-edit-select-all">Tout sélectionner</label>
                        </div>
                        <span class="badge bg-light text-dark" id="bulk-edit-count">{{ $emploisTempsActifs->count() }} actif(s)</span>
                    </div>

                    @if($emploisTempsActifs->isEmpty())
                        <div class="alert alert-warning mb-0">
                            Aucun emploi du temps actif n'est disponible pour la modification rapide.
                        </div>
                    @else
                        <div class="list-group" style="max-height: 400px; overflow-y: auto;">
                            @foreach($emploisTempsActifs as $emploiTemps)
                                <label class="list-group-item d-flex align-items-center gap-3 bulk-edit-item"
                                       data-name="{{ strtolower($emploiTemps->classe->name ?? '') }}"
                                       data-titre="{{ strtolower($emploiTemps->titre ?? '') }}">
                                    <input class="form-check-input bulk-edit-checkbox" type="checkbox" name="ids[]" value="{{ $emploiTemps->id }}">
                                    <div class="flex-grow-1">
                                        <div class="fw-semibold">{{ $emploiTemps->classe->name ?? 'Classe non définie' }}</div>
                                        <div class="small text-muted">
                                            {{ $emploiTemps->titre ?? 'Emploi du temps' }}
                                            @if($emploiTemps->date_debut && $emploiTemps->date_fin)
                                                · {{ \Carbon\Carbon::parse($emploiTemps->date_debut)->format('d/m/Y') }} → {{ \Carbon\Carbon::parse($emploiTemps->date_fin)->format('d/m/Y') }}
                                            @endif
                                        </div>
                                    </div>
                                    <span class="badge bg-secondary">{{ $emploiTemps->libellePeriode() }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary" id="bulk-edit-submit" {{ $emploisTempsActifs->isEmpty() ? 'disabled' : '' }}>
                        <i class="fas fa-arrow-right me-1"></i>Ouvrir les emplois du temps
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
