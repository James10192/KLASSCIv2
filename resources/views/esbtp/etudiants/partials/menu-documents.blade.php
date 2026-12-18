@can('diplomes.view')
    <li><a class="dropdown-item" href="{{ route('esbtp.diplomes.index', ['etudiant_id' => $etudiant->id]) }}"><i class="fas fa-graduation-cap fa-fw me-2"></i>Diplômes et attestations</a></li>
@endcan
@foreach([
    'certificat' => [$peutCertificat, 'Certificat de scolarité', 'certificat', 'certificates.print'],
    'attestation' => [$peutAttestation, 'Attestation de fréquentation', 'attestation-frequentation', 'attestations.print'],
] as $type => [$autorise, $titre, $route, $permission])
    @if($autorise)
        @if($type === 'attestation' && $peutCertificat)<li><hr class="dropdown-divider"></li>@endif
        <li><h6 class="dropdown-header">{{ $titre }}</h6></li>
        <li><a class="dropdown-item" href="{{ route('esbtp.etudiants.'.$route.'.preview', $etudiant) }}" data-preparation-document="{{ $type }}" data-pdf-intent="prepare">
            <i class="fas fa-list-check fa-fw me-2" aria-hidden="true"></i>Vérifier le dossier
        </a></li>
        @canany(['documents.print', $permission])
            <li><a class="dropdown-item" href="{{ route('esbtp.etudiants.'.$route.'.preview', $etudiant) }}" data-preparation-document="{{ $type }}" data-pdf-intent="preview">
                <i class="fas fa-eye fa-fw me-2" aria-hidden="true"></i>Aperçu PDF
            </a></li>
            <li><a class="dropdown-item" href="{{ route('esbtp.etudiants.'.$route.'.preview', $etudiant) }}" data-preparation-document="{{ $type }}" data-pdf-intent="download">
                <i class="fas fa-download fa-fw me-2" aria-hidden="true"></i>Télécharger PDF
            </a></li>
        @endcanany
    @endif
@endforeach
