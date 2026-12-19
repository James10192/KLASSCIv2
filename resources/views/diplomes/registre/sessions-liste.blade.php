@forelse($sessions as $jury)
    <article class="dip-card">
        <div class="dip-line">
            <strong>{{ $jury->reference }} · {{ $jury->promotion }}</strong>
            <span class="dip-badge">{{ $jury->preuve ? 'PV signé déposé' : 'Scan attendu' }}</span>
        </div>
        <div class="dip-line">
            <div>
                <p>{{ $jury->type_jury }} · {{ $jury->date_jury->format('d/m/Y') }} · {{ $jury->annee->display_name }}</p>
                {{ $jury->diplome }} · {{ $jury->classe?->name ?: 'Saisie par matricule' }} · {{ $jury->dossiers_count }} dossier(s)
            </div>
            <a class="dip-btn secondary" href="{{ route('esbtp.diplomes.sessions.show', $jury) }}">Ouvrir la session</a>
        </div>
    </article>
@empty
    <p class="dip-card">Aucune session à afficher.</p>
@endforelse
@include('diplomes.registre.suite', ['pages' => $sessions])
