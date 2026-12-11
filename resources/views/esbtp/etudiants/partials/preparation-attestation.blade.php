<div class="doc-toolbar no-print mb-3">
    <div>
        <div class="doc-toolbar-title"><i class="fas fa-eye"></i>Préparation de l’attestation de fréquentation</div>
        <div class="doc-toolbar-sub">{{ $etudiant->nom }} {{ $etudiant->prenoms }} — {{ $etudiant->matricule }}</div>
    </div>
    <div class="doc-toolbar-btns d-flex flex-wrap gap-2">
        @if(empty($integre))
        @can('students.view')
        <a href="{{ route('esbtp.etudiants.show', $etudiant->id) }}" class="btn-acasi secondary">
            <i class="fas fa-arrow-left me-1"></i>Retour
        </a>
        @endcan
        @if(\App\Services\DocumentPrintGuard::peutPreparer(auth()->user(), 'certificat'))
        <a href="{{ route('esbtp.etudiants.certificat.preview', $etudiant->id) }}" class="btn-acasi info">
            <i class="fas fa-certificate me-1"></i>Certificat
        </a>
        @endif
        @endif
        @php $printDecision = app(\App\Services\DocumentPrintGuard::class)->decide(auth()->user(), 'attestation', (int) $etudiant->id); $printAllowed = $printDecision->allowed; @endphp
        @include('esbtp.documents._request-approval', [
            'documentType' => 'attestation',
            'etudiantId' => $etudiant->id,
            'printDecision' => $printDecision,
        ])
        @if($printAllowed && empty($alerteWorkflow))
        <a href="{{ route('esbtp.etudiants.attestation-frequentation.preview-pdf', $etudiant->id) }}" class="btn-acasi info" target="_blank" rel="noopener" title="Aperçu PDF dans un nouvel onglet">
            <i class="fas fa-eye me-1"></i>Aperçu PDF
        </a>
        <a href="{{ route('esbtp.etudiants.attestation-frequentation', $etudiant->id) }}" class="btn-acasi success">
            <i class="fas fa-file-pdf me-1"></i>Générer PDF
        </a>
        <a href="{{ route('esbtp.etudiants.attestation-frequentation.preview-pdf', $etudiant->id) }}" target="_blank" rel="noopener" class="btn-acasi info">
            <i class="fas fa-print me-1"></i>Imprimer
        </a>
        @endif
    </div>
</div>

<section class="main-card p-3 p-md-4">
    <h2 class="h5">Inscription retenue</h2>
    <p class="text-muted">Cette page prépare la demande et l'approbation. Seul le PDF autorisé constitue le document imprimable.</p>
    @if(!empty($alerteWorkflow) && !empty($hasFutureSousReserve))
        <div class="alert alert-info">Pré-inscription sous réserve pour une année future : vérifier le dossier avant émission.</div>
    @elseif(!empty($alerteWorkflow))
        <div class="alert alert-warning">Aucune inscription active et finalisée trouvée. Vérifiez le dossier avant émission.</div>
    @endif
    <dl class="row mb-0">
        <dt class="col-sm-4">Année universitaire</dt><dd class="col-sm-8">{{ $inscription->anneeUniversitaire?->display_name ?? $inscription->anneeUniversitaire?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Classe</dt><dd class="col-sm-8">{{ $inscription->classe?->name ?? '—' }}</dd>
        <dt class="col-sm-4">Filière</dt><dd class="col-sm-8">{{ $inscription->filiere?->name ?? '—' }}</dd>
    </dl>
</section>

