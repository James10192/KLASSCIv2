@forelse($dossiers as $ligne)
    @php($motif = $ligne->blocage())
    <article class="dip-card">
        <div class="dip-line">
            <div>
                <span class="dip-badge">{{ $ligne->matricule }}</span>
                <strong>{{ $ligne->identiteAffichee() }}</strong>
                @if($ligne->identiteModifiee())<p class="dip-alert">La fiche étudiant diffère de l’identité validée affichée.</p>@endif
            </div>
            <span class="dip-badge">{{ match ($ligne->statut) {
                'valide' => $ligne->decision === 'admis' ? ($motif ? 'À vérifier' : 'Prêt à émettre') : 'Sans admission',
                'correction' => 'En correction',
                default => 'À vérifier',
            } }}</span>
        </div>
        <div class="dip-line">
            <div>
                <strong>{{ $ligne->diplome }}{{ $ligne->specialite ? ' · '.$ligne->specialite : '' }}</strong>
                <p>{{ $ligne->annee }} · {{ $ligne->reference_pv ?: 'Justificatif manuel' }}{{ $ligne->page_pv ? ' · p. '.$ligne->page_pv : '' }} · {{ $ligne::DECISIONS[$ligne->decision] }}</p>
                @if($motif)<p>{{ $motif }}</p>@endif
            </div>
            <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.show', $ligne) }}">Dossier n° {{ $ligne->id }} <i class="fas fa-arrow-right"></i></a>
        </div>
    </article>
@empty
    <p class="dip-card">Aucun dossier trouvé. Vérifiez le matricule ou les filtres sélectionnés.</p>
@endforelse
@include('diplomes.registre.suite', ['pages' => $dossiers])
