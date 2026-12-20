@extends('layouts.app')
@section('title', 'Dossier de diplôme')
@include('diplomes.presentation')
@section('content')
<main class="dip-wrap dip-parcours">
    <div class="dip-line">
        <a href="{{ route('esbtp.diplomes.index') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Registre des diplômes</a>
        @if($dossier->session_id)
            <a href="{{ route('esbtp.diplomes.sessions.show',$dossier->session_id) }}">Retour au PV {{ $dossier->reference_pv }}</a>
        @endif
    </div>
    <h1>Dossier n° {{ $dossier->id }} · {{ $dossier->matricule }}</h1>
    @include('diplomes.retour')
    <section class="dip-card">
        <div class="dip-line">
            <h2><i class="fas fa-user-graduate" aria-hidden="true"></i>{{ $dossier->identiteAffichee() }}</h2>
                @if($dossier->identiteModifiee())<p class="dip-alert">La fiche étudiant diffère de l’identité validée affichée.</p>@endif
            <span class="dip-badge">{{ ['valide'=>'Validé','a_verifier'=>'À vérifier','correction'=>'En correction'][$dossier->statut] }}</span>
        </div>
        @if($motif = $dossier->blocage())<p class="dip-alert">{{ $motif }}</p>@endif
        <div class="dip-grid dip-facts">
            @php $fiche = $dossier->statut === 'valide' ? $dossier->donnees_approuvees : $dossier->donnees(); @endphp
            <div><strong>Civilité</strong><p>{{ ($fiche['civilite'] ?? '') ?: '—' }}</p></div>
            <div><strong>Date et lieu de naissance</strong><p>{{ ($fiche['date_naissance'] ?? '') ?: '—' }} · {{ ($fiche['lieu_naissance'] ?? '') ?: '—' }}</p></div>
            <div><strong>Nationalité</strong><p>{{ ($fiche['nationalite'] ?? '') ?: '—' }}</p></div>
            </div>
        <h3 class="dip-facts-title">Décision et formation</h3>
        <div class="dip-grid dip-facts">
            <div><strong>Type de jury</strong><p>{{ ($fiche['type_jury'] ?? '') ?: '—' }}</p></div>
            <div><strong>Décision du jury</strong><p>{{ $dossier::DECISIONS[$dossier->decision] }}</p></div>
            <div><strong>Diplôme</strong><p>{{ $dossier->diplome }}</p></div>
            <div><strong>Spécialité</strong><p>{{ $dossier->specialite ?: '—' }}</p></div>
            <div><strong>Mention</strong><p>{{ $dossier->mention ?: '—' }}</p></div>
            <div><strong>Promotion et date du jury</strong><p>{{ $dossier->annee }} · {{ $dossier->date_jury->format('d/m/Y') }}</p></div>
            <div><strong>Pièce de référence</strong><p>{{ $dossier->reference_pv ?: 'Justificatif historique' }}{{ $dossier->page_pv ? ' · page '.$dossier->page_pv : '' }}</p></div>
        </div>
        <div class="dip-actions">
            @canany(['diplomes.create','diplomes.approve'])
                @if($dossier->source()->preuve)
                    <a class="dip-btn secondary" data-registre-preuve aria-controls="registre-apercu" aria-expanded="false" rel="noopener" target="_blank" href="{{ route('esbtp.diplomes.justificatif', $dossier) }}{{ $dossier->page_pv ? '#page='.$dossier->page_pv : '' }}">
                        <i class="fas fa-file-alt"></i> {{ $dossier->session_id ? 'Comparer au PV signé' : 'Consulter le justificatif' }}
                    </a>
                @endif
            @endcanany
            @can('diplomes.create')
                <span id="dip-correction">
                    @include('diplomes.registre.modifier')
                </span>
            @endcan
        </div>
    </section>
    @include('diplomes.registre.apercu')
    @can('diplomes.approve')
        @if($dossier->statut === 'a_verifier')
            <section class="dip-card">
                <h2><i class="fas fa-clipboard-check" aria-hidden="true"></i>Contrôle de la direction</h2>
                @php $participant = \App\Domain\Diplomes\CircuitValidation::participant($dossier, auth()->id()); @endphp
                @if($participant && \App\Domain\Diplomes\CircuitValidation::mode() === 'independante')
                    <p>Un autre responsable doit contrôler ce dossier car vous avez participé à la saisie ou au dépôt de la pièce.</p>
                @else
                    @if($participant)
                        <p>Vous avez participé à la préparation de ce dossier. Votre confirmation sera enregistrée comme auto-validation.</p>
                    @endif
                    <div class="dip-grid">
                        <form method="post" action="{{ route('esbtp.diplomes.controle',$dossier) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $dossier->revision }}">
                            <input type="hidden" name="action" value="valider">
                            <input type="hidden" name="controle" value="{{ $dossier->empreinteControle() }}">
                            <p><label><input required type="checkbox" name="compare" value="1"> J’ai vérifié le matricule, l’identité, la décision et les mentions sur la pièce signée.</label></p>
                            <button class="dip-btn" @disabled($dossier->date_jury->isAfter(today()) || !$dossier->source()->preuve || !$dossier->etudiant_id || $dossier->decision === 'en_attente' || ($dossier->session_id && !$dossier->page_pv))>{{ $participant ? 'Confirmer mon auto-validation' : 'Valider la décision' }}</button>
                        </form>
                        <form method="post" action="{{ route('esbtp.diplomes.controle',$dossier) }}">
                            @csrf
                            <input type="hidden" name="revision" value="{{ $dossier->revision }}">
                            <input type="hidden" name="action" value="retour">
                            <label class="dip-field">Écart constaté<textarea required name="motif" minlength="5" maxlength="600">{{ old('motif') }}</textarea></label>
                            <button class="dip-btn secondary">Renvoyer en correction</button>
                        </form>
                    </div>
                @endif
            </section>
        @endif
    @endcan
    @include('diplomes.emission.actions', ['dossier' => $dossier, 'blocage' => $motif])
    <section class="dip-card">
        <h2><i class="fas fa-history" aria-hidden="true"></i>Historique du dossier</h2>
        <div data-dip-results id="dip-journal">@include('diplomes.registre.historique')</div>
        <p id="dip-journal-etat" role="status"></p>
    </section>
</main>
@endsection
@push('scripts')
<script>
document.addEventListener('diplomes:actualiser', async () => {
    const etat = document.getElementById('dip-journal-etat');
    etat.textContent = 'Actualisation de l’historique…';
    try {
        const reponse = await fetch(@js(route('esbtp.diplomes.historique',$dossier)), {
            headers: {'X-Requested-With':'XMLHttpRequest', 'Accept':'application/json'}
        });
        if (!reponse.ok || reponse.redirected) throw new Error();
        const donnees = await reponse.json();
        document.getElementById('dip-journal').innerHTML = donnees.html;
        const correction = document.getElementById('dip-correction');
        if (correction) correction.innerHTML = donnees.actions;
        etat.textContent = '';
        document.dispatchEvent(new CustomEvent('diplomes:journal-charge'));
    } catch {
        etat.textContent = 'Actualisation impossible. Rechargez la fiche pour consulter le dernier état.';
    }
});
</script>
@endpush
