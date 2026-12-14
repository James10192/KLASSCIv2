<div class="doc-toolbar no-print mb-3">
    <div>
        <div class="doc-toolbar-title"><i class="fas fa-eye"></i>Préparation du certificat de scolarité</div>
        <div class="doc-toolbar-sub">{{ $etudiant->nom }} {{ $etudiant->prenoms }} — {{ $etudiant->matricule }}</div>
    </div>
    <div class="doc-toolbar-btns d-flex flex-wrap gap-2">
        @if(empty($integre))
        @can('students.view')
        <a href="{{ route('esbtp.etudiants.show', $etudiant->id) }}" class="btn-acasi secondary">
            <i class="fas fa-arrow-left me-1"></i>Retour
        </a>
        @endcan
        @if(\App\Services\DocumentPrintGuard::peutPreparer(auth()->user(), 'attestation'))
        <a href="{{ route('esbtp.etudiants.attestation-frequentation.preview', $etudiant->id) }}" class="btn-acasi info">
            <i class="fas fa-file-contract me-1"></i>Attestation
        </a>
        @endif
        @endif
        @php $printDecision = app(\App\Services\DocumentPrintGuard::class)->decide(auth()->user(), 'certificat', (int) $etudiant->id); $printAllowed = $printDecision->allowed; @endphp
        @include('esbtp.documents._request-approval', [
            'documentType' => 'certificat',
            'etudiantId' => $etudiant->id,
            'printDecision' => $printDecision,
        ])
        @if($printAllowed)
        <a href="{{ route('esbtp.etudiants.certificat.preview-pdf', $etudiant->id) }}" class="btn-acasi info" target="_blank" rel="noopener" title="Aperçu PDF dans un nouvel onglet">
            <i class="fas fa-eye me-1"></i>Aperçu PDF
        </a>
        <a href="{{ route('esbtp.etudiants.certificat', $etudiant->id) }}" class="btn-acasi success">
            <i class="fas fa-file-pdf me-1"></i>Générer PDF
        </a>
        <a href="{{ route('esbtp.etudiants.certificat.preview-pdf', $etudiant->id) }}" target="_blank" rel="noopener" class="btn-acasi info">
            <i class="fas fa-print me-1"></i>Imprimer
        </a>
        @endif
    </div>
</div>

@php
    $moyennesHistoriques = $inscriptions->filter(
        fn ($inscription) => (bool) ($inscription->moyenne_historique_saisissable ?? false)
    );
@endphp
@if(auth()->user()->can('bulletins.edit') && auth()->user()->can('students.view'))
@if($moyennesHistoriques->isNotEmpty())
<div class="doc-history no-print">
    <div class="doc-history-head">
        <i class="fas fa-clock-rotate-left"></i>
        <div>
            <div class="doc-history-title">Completer une ancienne moyenne annuelle</div>
            <div class="doc-history-help">Uniquement pour une annee BTS terminee dont la moyenne annuelle ne peut pas etre reconstruite depuis les semestres. Cette saisie ne modifie aucune note et devient secondaire des que S1/S2 permettent un calcul officiel.</div>
        </div>
    </div>
    @foreach($moyennesHistoriques as $inscription)
    <form method="POST"
          action="{{ route('esbtp.etudiants.certificat.moyenne-historique', ['etudiant' => $etudiant->id, 'inscription' => $inscription->id]) }}"
          class="doc-history-row d-flex flex-wrap align-items-center gap-2 py-2">
        @csrf
        @method('PATCH')
        <div class="doc-history-label">
            <strong>{{ $inscription->anneeUniversitaire?->display_name ?? 'Annee historique' }}</strong>
            <span>{{ $inscription->classe?->name ?? $inscription->niveauEtude?->name ?? 'BTS' }}</span>
        </div>
        <input class="doc-history-input" type="number" name="moyenne" min="0" max="20" step="0.01"
               value="{{ $inscription->moyenne_historique_existante !== null ? number_format((float) $inscription->moyenne_historique_existante, 2, '.', '') : '' }}"
               placeholder="Moyenne /20" required aria-label="Moyenne annuelle sur 20">
        <button class="btn-acasi primary" type="submit"><i class="fas fa-save me-1"></i>Enregistrer</button>
    </form>
    @endforeach
</div>
@endif
@endif

<section class="main-card p-3 p-md-4">
    <h2 class="h5">Inscriptions du dossier</h2>
    <p class="text-muted">Cette page permet de préparer le document et son approbation. Seul le PDF autorisé constitue le document imprimable.</p>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>Année</th><th>Classe</th><th>Moyenne annuelle /20</th></tr></thead>
            <tbody>
                @foreach($inscriptions as $ligne)
                    <tr><td>{{ $ligne->anneeUniversitaire?->display_name ?? $ligne->anneeUniversitaire?->name ?? '—' }} @if($ligne->is_sous_reserve)<small>(Sous réserve)</small>@endif</td><td>{{ $ligne->classe?->name ?? '—' }}</td><td>{{ $ligne->moyenne_generale_calculee !== null ? number_format($ligne->moyenne_generale_calculee, 2, ',', ' ') : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

