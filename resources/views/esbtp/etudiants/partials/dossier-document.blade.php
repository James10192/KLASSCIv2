@php
    $attestation = $documentType === 'attestation';
    $documentId = $attestation ? $inscription?->id : null;
    $routeDocument = 'esbtp.etudiants.'.($attestation ? 'attestation-frequentation' : 'certificat');
    $parametres = ['etudiant' => $etudiant->id];
    if ($attestation) {
        $parametres['inscription_id'] = $documentId;
    }
    $blocage = $attestation
        ? (!$inscription ? 'Choisissez une inscription à attester.' : ($motifs[$documentId] ?? (!empty($alerteWorkflow) ? 'Validation du dossier requise avant émission.' : null)))
        : ($inscriptions->isEmpty() ? 'Aucune inscription exploitable pour ce certificat.' : (!empty($alertesCertificat) ? 'Vérifiez les périodes signalées dans le parcours universitaire.' : null));
    $printDecision = $blocage ? null : app(\App\Services\DocumentPrintGuard::class)->decide(auth()->user(), $documentType, (int) $etudiant->id, $documentId);
    $pret = $printDecision?->allowed ?? false;
    $peutImprimer = auth()->user()->canAny(['documents.print', $attestation ? 'attestations.print' : 'certificates.print']);
@endphp
<section class="kd-panel" data-selection="{{ $documentId }}">
    <div class="kd-scroll">
    <header>
        <i class="fas fa-user-graduate" aria-hidden="true"></i>
        <div><strong>{{ $etudiant->nom }} {{ $etudiant->prenoms }}</strong><small>Matricule · {{ $etudiant->matricule }}</small></div>
        @can('students.view')
            <a class="kd-return" href="{{ route('esbtp.etudiants.show', $etudiant->id) }}">Fiche étudiant</a>
        @endcan
    </header>
    <nav aria-label="Type de document">
        @foreach(['attestation' => 'Attestation de fréquentation', 'certificat' => 'Certificat de scolarité'] as $type => $titre)
            @if(\App\Services\DocumentPrintGuard::peutPreparer(auth()->user(), $type))
                <a data-context="{{ $type }}" aria-current="{{ $documentType === $type ? 'page' : 'false' }}"
                   href="{{ route('esbtp.etudiants.'.($type === 'attestation' ? 'attestation-frequentation' : 'certificat').'.preview', $etudiant->id) }}">{{ $titre }}</a>
            @endif
        @endforeach
    </nav>
    <div class="kd-instructions">
        <i class="fas fa-info-circle" aria-hidden="true"></i>
        <p>{{ $attestation ? 'Choisissez l’année et la classe à attester. Le PDF concerne uniquement cette inscription.' : 'Le certificat reprend le parcours universitaire. Vérifiez les périodes et les moyennes avant de l’émettre.' }}</p>
    </div>
    <h3>{{ $attestation ? 'Choisir une inscription' : 'Parcours universitaire' }}</h3>
    @if($attestation && !$inscriptions->contains(fn ($ligne) => $ligne->anneeUniversitaire?->is_current))
        <p>Aucune inscription pour l’année courante configurée. Vérifiez la période à attester.</p>
    @endif
    @if($attestation && !empty($hasFutureSousReserve))
        <p>Une préinscription future sous réserve figure au dossier.</p>
    @endif
    @if($attestation && $inscriptions->count() > 1)
        <div class="kd-picker">
            <label for="kd-inscription">Année et classe à attester</label>
            <select id="kd-inscription" data-kd-inscription class="form-select">
                <option value="">Choisir une inscription</option>
                @foreach($inscriptions as $ligne)
                    <option value="{{ $ligne->id }}" @selected($documentId === $ligne->id)>{{ $ligne->anneeUniversitaire?->display_name ?? 'Année inconnue' }} · {{ $ligne->classe?->name ?? 'Classe inconnue' }} · {{ $ligne->status }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="kd-grid">
        @forelse($inscriptions as $ligne)
            @if($attestation)
                <a class="kd-card" data-context="ligne-{{ $ligne->id }}" aria-current="{{ $documentId === $ligne->id ? 'true' : 'false' }}"
                   href="{{ route($routeDocument.'.preview', ['etudiant' => $etudiant->id, 'inscription_id' => $ligne->id]) }}">
            @else
                <article class="kd-card">
            @endif
                <strong>{{ $ligne->anneeUniversitaire?->display_name ?? $ligne->anneeUniversitaire?->name ?? 'Année inconnue' }}</strong>
                <span>{{ $ligne->classe?->name ?? 'Classe inconnue' }} · {{ $ligne->niveauEtude?->name ?? '—' }}</span>
                <small>{{ $ligne->filiere?->name ?? 'Filière inconnue' }}</small>
                <small>{{ ucfirst($ligne->status ?? 'Statut inconnu') }} @if($ligne->is_sous_reserve) · Sous réserve @endif</small>
            @if($attestation)
                <b class="{{ !empty($motifs[$ligne->id]) ? 'kd-warn' : '' }}">{{ $motifs[$ligne->id] ?? 'Inscription éligible' }}</b>
                </a>
            @else
                @if(isset($alertesCertificat[$ligne->id]))
                    <b class="kd-warn">{{ $alertesCertificat[$ligne->id] }}</b>
                    @can('inscriptions.view')
                        <a class="kd-resolution-link" href="{{ route('esbtp.inscriptions.show', $ligne->id) }}" target="_blank" rel="noopener">Consulter l’inscription <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                    @endcan
                @endif
                <b>Moyenne annuelle · {{ $ligne->moyenne_generale_calculee !== null ? number_format($ligne->moyenne_generale_calculee, 2, ',', ' ').' / 20' : '—' }}</b>
                </article>
            @endif
        @empty
            <p class="kd-empty">Aucune inscription disponible.</p>
        @endforelse
    </div>
    @unless($attestation)
        @include('esbtp.etudiants.partials.moyennes-document')
    @endunless
    @if($attestation && $inscription && !empty($regularisable) && auth()->user()->can('inscriptions.edit_completed') && auth()->user()->can('inscriptions.edit') && auth()->user()->can('documents.approve'))
        <details class="doc-history">
            <summary>Régulariser cette inscription sur justificatif</summary>
            <form method="POST" action="{{ route('esbtp.etudiants.attestation.regulariser', ['etudiant' => $etudiant->id, 'inscription' => $inscription->id]) }}">
                @csrf
                <label class="d-block my-2">Justificatif de validation historique
                    <textarea class="form-control" name="justification" minlength="20" maxlength="1000" required></textarea>
                </label>
                <button class="btn-acasi primary" type="submit">Confirmer la régularisation</button>
            </form>
        </details>
    @endif
    </div>
    <footer>
        <div class="kd-status {{ $pret ? 'kd-status--ready' : 'kd-status--blocked' }}" data-document-status="{{ $pret ? 'ready' : 'blocked' }}" tabindex="-1" role="status">
            <i class="fas {{ $pret ? 'fa-check-circle' : 'fa-info-circle' }}" aria-hidden="true"></i>
            <div>
                <strong>{{ $pret ? 'Document prêt à être émis' : 'Document non disponible pour le moment' }}</strong>
                @if($attestation && $inscription)
                    <small>{{ $inscription->anneeUniversitaire?->display_name ?? $inscription->anneeUniversitaire?->name ?? '—' }} · {{ $inscription->classe?->name ?? '—' }}</small>
                @endif
                @if($blocage)
                    <p>{{ $blocage }} @if($attestation && $inscriptions->count() > 1) Vous pouvez choisir une autre inscription. @endif</p>
                    @if($attestation && $inscription)
                        @can('inscriptions.view')
                            <a class="kd-resolution-link" href="{{ route('esbtp.inscriptions.show', $inscription->id) }}" target="_blank" rel="noopener">Consulter l’inscription <i class="fas fa-external-link-alt" aria-hidden="true"></i></a>
                        @endcan
                    @endif
                @elseif(!$pret && !$printDecision->isUnpaid() && !$printDecision->needsApprovalRequest())
                    <p>{{ $printDecision->message() }}</p>
                @elseif($pret)
                    <p>Ouvrez le PDF pour le consulter ou imprimez-le après téléchargement.</p>
                @endif
            </div>
        </div>
        @if($printDecision && !$pret)
            @include('esbtp.documents._request-approval', ['etudiantId' => $etudiant->id, 'documentId' => $documentId])
        @endif
        @if($peutImprimer)
            <div class="kd-actions" aria-label="Actions PDF">
                @if($pret)
                    <a data-pdf-action="preview" href="{{ route($routeDocument.'.preview-pdf', $parametres) }}" class="btn-acasi secondary" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> Aperçu PDF / Imprimer</a>
                    <a data-pdf-action="download" href="{{ route($routeDocument, $parametres) }}" class="btn-acasi primary"><i class="fas fa-download" aria-hidden="true"></i> Télécharger PDF</a>
                @else
                    <button type="button" class="btn-acasi secondary" data-pdf-action="preview" disabled><i class="fas fa-eye" aria-hidden="true"></i> Aperçu PDF</button>
                    <button type="button" class="btn-acasi primary" data-pdf-action="download" disabled><i class="fas fa-download" aria-hidden="true"></i> Télécharger PDF</button>
                @endif
            </div>
        @endif
    </footer>
</section>
