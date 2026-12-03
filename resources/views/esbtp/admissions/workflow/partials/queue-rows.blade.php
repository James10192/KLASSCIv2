@inject('presentateur', 'App\\Services\\Admissions\\ManagedWorkflowPresenter')
        @forelse($candidatures as $candidature)
            <div class="miw-row" data-dossier-id="{{ $candidature->id }}">
                <div>
                    <div class="miw-name">{{ $candidature->nom }} {{ $candidature->prenoms }}</div>
                    <div class="miw-muted">{{ $candidature->referencePubliqueAffichee() ?: 'Dossier #'.$candidature->id }} · {{ $candidature->telephone ?: 'sans téléphone' }}</div>
                </div>
                <div>
                    <div>{{ $candidature->filiere?->name ?: 'Filière à confirmer' }}</div>
                    <div class="miw-muted">{{ $candidature->niveau?->name ?: 'Niveau à confirmer' }} · {{ $candidature->anneeUniversitaire?->name ?: 'année ?' }}</div>
                </div>
                <div>
                    <div class="miw-step">{{ $candidature->managedWorkflow ? $presentateur->prochaineEtape($candidature->managedWorkflow) : 'Premier passage au guichet.' }}</div>
                    <div class="miw-muted">Acceptée le {{ optional($candidature->traite_at)->format('d/m/Y') ?: '—' }}</div>
                </div>
                <a class="miw-btn" href="{{ route('esbtp.admissions.workflow.show', $candidature) }}">
                    <i class="fas fa-folder-open" aria-hidden="true"></i> Ouvrir
                </a>
            </div>
        @empty
            <div class="miw-empty">
                <i class="fas fa-check-circle fa-2x mb-2" aria-hidden="true"></i>
                <div><strong>{{ $recherche !== '' ? 'Aucun dossier ne correspond.' : 'Aucun dossier à cette étape.' }}</strong></div>
                <div class="miw-muted">Dernier contrôle : {{ now()->format('H:i') }}</div>
            </div>
        @endforelse
