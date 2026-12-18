<section class="dip-card">
    <input type="hidden" name="type" value="{{ $type }}">
    <h2>{{ \App\Domain\Diplomes\AttestationDiplome::TYPES[$type] }}</h2>
    @forelse($dossiers as $dossier)
        @php
            $dernier = $dossier->attestations->sortByDesc('id')->first();
            $motif = $dernier ? ($dernier->statut === 'valide' ? 'Original existant' : 'Réémission individuelle requise') : $dossier->blocage();
        @endphp
        <div class="dip-line">
            <label>@unless($motif)<input type="checkbox" name="selection[]" value="{{ $dossier->id }}">@endunless
                {{ $dossier->matricule }} · {{ $dossier->identiteAffichee() }} · {{ $dossier->diplome }}
                @if($dossier->identiteModifiee())<span class="dip-alert">Identité modifiée depuis la validation</span>@endif
            </label>
            <a href="{{ route('esbtp.diplomes.show',$dossier) }}">N° {{ $dossier->id }}</a>
            <span class="dip-badge">{{ $motif ? 'Exclu · '.$motif : 'Prêt à émettre' }}</span>
        </div>
    @empty<p>Aucun dossier pour ces critères.</p>@endforelse
</section>
@if($dossiers->hasMorePages())<a class="dip-btn secondary" data-dip-next href="{{ $dossiers->nextPageUrl() }}">Charger plus</a>@endif
