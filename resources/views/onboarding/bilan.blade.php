@php
    $simulation = $demo ?? false;
    $classes = [];
    foreach ($mode === 'mixte' ? ['bts', 'lmd'] : [$mode] as $branch) {
        $classes[$branch] = $simulation ? ($branches[$branch] ?? null) : ($branches[$branch]->name ?? null);
    }
    $nombre = count(array_filter($classes));
    $inscrit = $simulation ? !empty($data['student']) : (bool) $state->enrolled_at;
    $afficherEquipe = $simulation || isset($staffCount);
    $equipe = $simulation ? !empty($data['staff']) : !empty($staffCount);
@endphp
<div class="ob-summary">
    <header class="obs-head">
        <span class="obs-seal" aria-hidden="true"><i class="fas fa-check"></i></span>
        <div>
            <p>{{ $simulation ? 'Bilan de la simulation' : 'Bilan de la mise en service' }}</p>
            <h1>{{ match($nombre) { 2 => 'Vos deux classes sont prêtes', 1 => 'Votre première classe est prête', default => 'Votre rentrée à préparer' } }}</h1>
        </div>
        <span class="obs-year"><i class="far fa-calendar" aria-hidden="true"></i>{{ $year->display_name }}</span>
    </header>
    <section class="obs-section">
        <div class="obs-title">
            <h2>Formations</h2>
            <a href="{{ $url('academique') }}">Revoir les formations <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
        </div>
        @foreach($classes as $branch => $nom)
            <div class="obs-row">
                <span class="obs-code">{{ strtoupper($branch) }}</span>
                <strong>{{ $nom ?: 'À compléter' }}</strong>
                @if($nom)
                    <span class="obs-ok"><i class="fas fa-circle-check" aria-hidden="true"></i> Prête</span>
                @endif
            </div>
        @endforeach
    </section>
    <section class="obs-section">
        <h2>{{ $afficherEquipe ? 'Inscription et équipe' : 'Inscription' }}</h2>
        <div class="obs-people">
            <div class="obs-person">
                <i class="fas fa-user-graduate" aria-hidden="true"></i>
                <div>
                    <p>Première inscription</p>
                    @if($simulation && $inscrit)
                        <strong>Awa Exemple</strong>
                        <span>{{ $data['student'] }}</span>
                    @else
                        <strong>{{ $inscrit ? 'Inscription enregistrée' : 'Reportée' }}</strong>
                    @endif
                </div>
            </div>
            @if($afficherEquipe)
            <div class="obs-person">
                <i class="fas fa-user-tie" aria-hidden="true"></i>
                <div>
                    <p>{{ $simulation ? 'Invitation du personnel' : 'Invitations du personnel' }}</p>
                    @if($simulation && $equipe)
                        <strong>Camille Exemple</strong>
                        <span>{{ $data['staff'] }}</span>
                    @else
                        <strong>{{ $equipe ? ($staffCount === 1 ? '1 invitation' : $staffCount.' invitations') : 'À compléter plus tard' }}</strong>
                    @endif
                </div>
            </div>
            @endif
        </div>
    </section>
    @if($simulation)
        <p class="obs-note"><i class="fas fa-circle-info" aria-hidden="true"></i>Vous êtes en démonstration. Aucun compte créé, aucune invitation envoyée. Terminer effacera cet essai.</p>
    @endif
    <div class="obs-actions">
        <a href="{{ $url('personnel') }}"><i class="fas fa-arrow-left" aria-hidden="true"></i> Précédent</a>
        <button class="ob-primary" type="submit">{{ $simulation ? 'Terminer la démo' : 'Accéder à mon tableau de bord' }} <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
    </div>
</div>
